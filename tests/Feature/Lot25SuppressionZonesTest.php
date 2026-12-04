<?php

namespace Tests\Feature;

use App\Actions\Itineraires\MemoriserItineraire;
use App\Filament\Resources\Zones\Pages\ManageZones;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Itineraire;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Zone;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Suppression des zones (une ou en masse), sans jamais toucher à ce qui est vendu. */
class Lot25SuppressionZonesTest extends TestCase
{
    use RefreshDatabase;

    private function depart(array $noms, string $titre = 'A'): Depart
    {
        $e = Evenement::create(['titre' => $titre, 'slug' => 'e'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => '2026-12-20 18:00', 'statut' => 'publie']);
        $d = Depart::create(['evenement_id' => $e->id, 'commune_depart' => 'Abobo', 'depart_at' => '2026-12-20 16:00', 'places_total' => 30, 'places_reservees' => 0, 'max_par_commande' => 8, 'statut' => 'ferme']);
        foreach ($noms as $i => $n) {
            $z = Zone::firstOrCreate(['nom' => $n], ['prix_defaut' => 10, 'actif' => true]);
            $d->tarifs()->create(['zone_id' => $z->id, 'ordre' => $i, 'principal' => $i === 0, 'prix' => 2000, 'heure_ramassage' => '16:'.str_pad((string) ($i * 10), 2, '0', STR_PAD_LEFT), 'actif' => true]);
        }
        app(MemoriserItineraire::class)->depuisDepart($d);

        return $d->fresh();
    }

    public function test_suppression_en_masse_repare_departs_et_bibliotheque(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        $bon = $this->depart(['Zoo', 'Agripac'], 'Propre');                       // itinéraire propre
        $sale = $this->depart(['paiement exclusivement par Wave', 'Zoo', 'Agripac'], 'Import raté');
        $isolee = Zone::create(['nom' => 'un lien « Ma commune n’est pas dans la liste »', 'prix_defaut' => 10, 'actif' => true]);
        $this->assertSame(2, Itineraire::count());

        Livewire::test(ManageZones::class)
            ->callTableBulkAction('supprimer', Zone::whereIn('nom', ['paiement exclusivement par Wave', $isolee->nom])->get())
            ->assertNotified('2 zones supprimées');

        $this->assertSame(0, Zone::where('nom', 'like', '%Wave%')->count());
        $t = $sale->tarifs()->with('zone')->orderBy('ordre')->get();
        $this->assertSame(['Zoo', 'Agripac'], $t->pluck('zone.nom')->all());
        $this->assertSame([0, 1], $t->pluck('ordre')->all());
        $this->assertTrue($t->first()->principal);                                   // un point principal reste
        // L'itinéraire de l'import raté est devenu identique au propre : fusionnés, plus de doublon.
        $this->assertSame(1, Itineraire::count());
        $this->assertSame($bon->itineraire_id, $sale->fresh()->itineraire_id);
    }

    public function test_zone_vendue_jamais_supprimee(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        $d = $this->depart(['Zoo', 'Agripac']);
        $zoo = Zone::where('nom', 'Zoo')->first();
        Reservation::create(['ref' => 'CT1', 'user_id' => User::factory()->create()->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $zoo->id, 'quantite' => 1, 'prix_unitaire' => 2000, 'montant' => 2000, 'statut' => 'payee']);
        $vide = Zone::create(['nom' => 'Rien', 'prix_defaut' => 0, 'actif' => true]);

        Livewire::test(ManageZones::class)
            ->assertTableActionDisabled('supprimer', $zoo)
            ->callTableBulkAction('supprimer', [$zoo, $vide])
            ->assertNotified();

        $this->assertNotNull($zoo->fresh());
        $this->assertSame(2, $d->tarifs()->count());
        $this->assertNull($vide->fresh());
    }

    public function test_suppression_d_une_zone_et_itineraire_vide_retire(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        $d = $this->depart(['Seul arrêt bizarre 5 500 F']);
        $z = Zone::first();

        Livewire::test(ManageZones::class)->callTableAction('supprimer', $z)->assertNotified('1 zone supprimée');

        $this->assertSame(0, Zone::count());
        $this->assertSame(0, Itineraire::count());
        $this->assertNull($d->fresh()->itineraire_id);
    }

    public function test_filtres_et_desactivation_en_masse(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        $this->depart(['Zoo']);
        $sale = Zone::create(['nom' => 'Port-Bouët 6 500 F 8 500 F 9 500 F Grand-Bassam (Anyama & Songon absents)', 'prix_defaut' => 10, 'actif' => true]);
        $libre = Zone::create(['nom' => 'Libre', 'prix_defaut' => 0, 'actif' => true]);

        Livewire::test(ManageZones::class)
            ->filterTable('suspectes')->assertCanSeeTableRecords([$sale])->assertCanNotSeeTableRecords([$libre])
            ->resetTableFilters()
            ->filterTable('inutilisees')->assertCanSeeTableRecords([$sale, $libre])->assertCanNotSeeTableRecords(Zone::where('nom', 'Zoo')->get())
            ->resetTableFilters()
            ->callTableBulkAction('desactiver', [$sale, $libre]);

        $this->assertFalse($sale->fresh()->actif);
        $this->assertFalse($libre->fresh()->actif);
    }
}
