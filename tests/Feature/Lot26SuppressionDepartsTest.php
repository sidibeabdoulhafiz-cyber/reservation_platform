<?php

namespace Tests\Feature;

use App\Filament\Resources\Evenements\Pages\EditEvenement;
use App\Filament\Resources\Evenements\RelationManagers\DepartsRelationManager;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Zone;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Suppression des départs : les paniers abandonnés ne bloquent plus, l'argent n'est jamais effacé. */
class Lot26SuppressionDepartsTest extends TestCase
{
    use RefreshDatabase;

    private Evenement $e;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        $this->e = Evenement::create(['titre' => 'Himra', 'slug' => 'himra', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => '2026-12-26 20:00', 'statut' => 'publie']);
    }

    private function depart(string $nom, ?string $statutResa = null): Depart
    {
        $z = Zone::firstOrCreate(['nom' => 'Zoo'], ['prix_defaut' => 2000, 'actif' => true]);
        $d = Depart::create(['evenement_id' => $this->e->id, 'commune_depart' => $nom, 'depart_at' => '2026-12-26 12:00', 'places_total' => 28, 'places_reservees' => 0, 'max_par_commande' => 8, 'statut' => 'ouvert']);
        $d->tarifs()->create(['zone_id' => $z->id, 'ordre' => 0, 'principal' => true, 'prix' => 2000, 'actif' => true]);
        if ($statutResa) {
            Reservation::create(['ref' => 'RES-'.uniqid(), 'user_id' => User::factory()->create()->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $z->id, 'quantite' => 1, 'prix_unitaire' => 2000, 'montant' => 2000, 'statut' => $statutResa]);
        }

        return $d;
    }

    private function onglet()
    {
        return Livewire::test(DepartsRelationManager::class, ['ownerRecord' => $this->e, 'pageClass' => EditEvenement::class]);
    }

    public function test_depart_avec_panier_expire_non_paye_se_supprime(): void
    {
        $d = $this->depart('Abobo', 'expiree');   // le cas qui donnait « Erreur lors du chargement de la page »

        $this->onglet()->callAction(TestAction::make('supprimerDepart')->table($d))->assertNotified('Départ supprimé');

        $this->assertNull($d->fresh());
        $this->assertSame(0, Reservation::count());
        $this->assertSame(1, Zone::count());                              // l'arrêt (zone) reste
    }

    public function test_jamais_d_effacement_d_argent(): void
    {
        $paye = $this->depart('Payé', 'payee');
        $annuleAvecPaiement = $this->depart('Annulé', 'annulee');
        Reservation::where('depart_id', $annuleAvecPaiement->id)->first()->paiements()->create([
            'transaction_id' => 'T1', 'montant_declare' => 2000, 'montant_attendu' => 2000, 'quantite_deduite' => 1,
            'controle' => 'conforme', 'capture_path' => 'x', 'capture_hash' => 'h1', 'statut' => 'refuse',
        ]);

        $this->onglet()->callAction(TestAction::make('supprimerDepart')->table($paye))->assertNotified('Suppression impossible');
        $this->onglet()->callAction(TestAction::make('supprimerDepart')->table($annuleAvecPaiement))->assertNotified('Suppression impossible');

        $this->assertNotNull($paye->fresh());
        $this->assertNotNull($annuleAvecPaiement->fresh());
        $this->assertSame(2, Reservation::count());
    }

    public function test_suppression_en_masse_garde_ceux_qui_ont_de_l_argent(): void
    {
        $vide = $this->depart('Vide');
        $panier = $this->depart('Panier', 'annulee');
        $paye = $this->depart('Payé', 'payee');

        $this->onglet()->callTableBulkAction('supprimerDeparts', [$vide, $panier, $paye])->assertNotified('2 départs supprimés');

        $this->assertNull($vide->fresh());
        $this->assertNull($panier->fresh());
        $this->assertNotNull($paye->fresh());
    }

    public function test_page_departs_a_aussi_la_suppression(): void
    {
        $d = $this->depart('Abobo', 'expiree');
        Livewire::test(\App\Filament\Resources\Departs\Pages\ManageDeparts::class)
            ->callTableAction('supprimerDepart', $d)->assertNotified('Départ supprimé');
        $this->assertNull($d->fresh());
    }
}
