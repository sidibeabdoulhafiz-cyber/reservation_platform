<?php

namespace Tests\Feature;

use App\Actions\Departs\FusionnerDeparts;
use App\Filament\Resources\Departs\Pages\ManageDeparts;
use App\Filament\Widgets\Remboursements;
use App\Mail\DepartAnnule;
use App\Mail\DepartsADecider;
use App\Mail\InfoTrajet;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class Lot47FusionDepartsTest extends TestCase
{
    use RefreshDatabase;

    private Evenement $evt;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-10-01 20:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->evt = Evenement::create(['titre' => 'Foire', 'slug' => 'foire', 'lieu' => 'Parc des Expositions', 'ville' => 'Abidjan', 'debut_at' => '2027-10-02 20:00', 'statut' => 'publie']);
    }

    /** @return array{0: Depart, 1: ?Reservation} */
    private function depart(string $commune, int $personnes = 5, int $places = 20, string $heure = '18:00', array $plus = []): array
    {
        $z = Zone::firstOrCreate(['nom' => $commune], ['slug' => str($commune)->slug(), 'ville' => 'Abidjan', 'actif' => true]);
        $v = Vehicule::create(['nom' => 'Car '.$commune, 'capacite' => $places, 'actif' => true]);
        $d = Depart::create($plus + ['evenement_id' => $this->evt->id, 'vehicule_id' => $v->id, 'commune_depart' => $commune, 'depart_at' => '2027-10-02 '.$heure, 'places_total' => $places, 'places_reservees' => $personnes, 'max_par_commande' => 10, 'statut' => 'ouvert']);
        $d->tarifs()->create(['zone_id' => $z->id, 'prix' => 5000, 'ordre' => 1, 'actif' => true, 'heure_ramassage' => $heure, 'point_rdv' => 'Mairie '.$commune]);
        if (! $personnes) {
            return [$d, null];
        }
        $r = Reservation::create(['ref' => 'CT'.uniqid(), 'user_id' => User::factory()->create()->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $z->id, 'quantite' => $personnes, 'prix_unitaire' => 5000, 'montant' => 5000 * $personnes, 'statut' => 'payee']);
        foreach (range(1, $personnes) as $i) {
            $r->billets()->create(['numero' => 'T'.strtoupper(uniqid()).$i, 'depart_id' => $d->id, 'siege' => $i, 'statut' => 'valide']);
        }

        return [$d, $r];
    }

    public function test_quatre_communes_proposees_puis_regroupees_seulement_apres_validation(): void
    {
        $lignes = collect(['Adjamé', 'Treichville', 'Koumassi', 'Port-Bouët'])->map(fn ($c) => $this->depart($c));
        [$ids, $qr] = [$lignes->map(fn ($l) => $l[0]->id)->all(), \App\Models\Billet::orderBy('id')->pluck('numero')->all()];

        // La tâche automatique signale et propose, sans rien déplacer.
        $this->artisan('departs:evaluer-seuil')->assertSuccessful();
        Mail::assertSent(DepartsADecider::class, fn ($m) => str_contains($m->render(), 'regrouper Adjamé, Treichville, Koumassi, Port-Bouët dans un seul car (20 places sur 20)'));
        $page = Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee('un seul car pour 4 départs')->assertSee('20 places prises sur 20');
        $this->assertSame(4, Depart::where('statut', 'ouvert')->count());
        $this->assertSame($ids, Reservation::orderBy('id')->pluck('depart_id')->all());

        $z = fn ($nom) => Zone::where('nom', $nom)->value('id');
        $page->mountAction('fusionner', ['d' => $ids])->assertMountedActionModalSee(['Adjamé (5 pers.)', 'Personne n’est annulé', 'Point de ramassage gardé : Mairie Adjamé'])
            ->setActionData(['cible' => $ids[0], 'heure_'.$z('Adjamé') => '17:00', 'heure_'.$z('Treichville') => '17:20', 'heure_'.$z('Koumassi') => '17:40', 'heure_'.$z('Port-Bouët') => '18:00'])
            ->callMountedAction()->assertHasNoErrors();

        $cible = Depart::findOrFail($ids[0]);
        $this->assertSame([20, 'ouvert', '2027-10-02 17:00:00', 'Adjamé'], [$cible->places_reservees, $cible->statut, $cible->depart_at->toDateTimeString(), $cible->nom]);
        $this->assertSame(['Adjamé', 'Treichville', 'Koumassi', 'Port-Bouët'], $cible->tarifs()->with('zone')->get()->pluck('zone.nom')->all());
        $this->assertSame(3, Depart::where('statut', 'annule')->where('places_reservees', 0)->count());
        $this->assertSame(4, Reservation::where('statut', 'payee')->where('depart_id', $cible->id)->where('montant', 25000)->where('remboursement_a_faire', false)->count());
        // Mêmes QR codes, un siège différent par personne.
        $this->assertSame($qr, \App\Models\Billet::orderBy('id')->pluck('numero')->all());
        $this->assertSame(range(1, 20), \App\Models\Billet::where('depart_id', $cible->id)->orderBy('siege')->pluck('siege')->map(fn ($s) => (int) $s)->all());

        // Un seul message chacun ; aucun avis d'annulation.
        Mail::assertSent(InfoTrajet::class, 4);
        Mail::assertSent(InfoTrajet::class, fn ($m) => $m->hasTo($lignes[1][1]->user->email) && str_contains($h = $m->render(), 'samedi 2 octobre à 17h20, Treichville (Mairie Treichville)') && str_contains($h, 'Nouveau véhicule : Car Adjamé') && str_contains($h, 'point de ramassage ne change pas'));
        $this->assertSame(['Mairie Adjamé', 'Mairie Treichville', 'Mairie Koumassi', 'Mairie Port-Bouët'], $cible->tarifs()->pluck('point_rdv')->all());
        Mail::assertNotSent(DepartAnnule::class);
        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertDontSee('un seul car pour');
    }

    public function test_heures_proposees_pour_arriver_a_l_heure(): void
    {
        $d = collect([$this->depart('Adjamé')[0], $this->depart('Treichville')[0], $this->depart('Koumassi', 5, 20, '17:00')[0]]);
        $a = app(FusionnerDeparts::class)->arrets($d);
        $this->assertSame(['17:00', '17:50', '18:00'], $a->pluck('heure')->all());
        $this->assertSame('Koumassi', $a->first()['nom']);
    }

    public function test_un_depart_seul_est_rattache_a_un_car_qui_a_la_place(): void
    {
        [$hote, $rh] = $this->depart('Yopougon', 12, 20, '17:30');
        [$petit, $rp] = $this->depart('Adjamé', 3);
        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee('un seul car pour 2 départs')
            ->callAction('fusionner', arguments: ['d' => [$hote->id, $petit->id]])->assertHasNoErrors();
        $this->assertSame([15, 'annule'], [$hote->fresh()->places_reservees, $petit->fresh()->statut]);
        // Yopougon garde son rendez-vous : pas de message inutile.
        Mail::assertSent(InfoTrajet::class, 1);
        Mail::assertSent(InfoTrajet::class, fn ($m) => $m->hasTo($rp->user->email));
    }

    public function test_rien_n_est_propose_ni_fait_quand_ce_n_est_pas_possible(): void
    {
        [$a] = $this->depart('Adjamé', 8, 20);
        [$b] = $this->depart('Treichville', 3, 10, '09:00');   // trop loin dans la journée
        $f = app(FusionnerDeparts::class);
        $this->assertTrue($f->propositions(collect([$a, $b]))->isEmpty());

        [$c] = $this->depart('Koumassi', 9, 20);
        [$d] = $this->depart('Bingerville', 9, 20);
        $this->assertSame('Aucun de ces véhicules n’a assez de places pour 26 personnes.', $f->motifRefus(collect([$a, $c, $d])));
        $arrets = $f->arrets(collect([$a, $c]))->mapWithKeys(fn ($x) => [$x['zone_id'] => '18:00'])->all();
        try {
            $f->handle([$a->id, $c->id], $a->id, $arrets, $this->admin);
            $this->fail('Deux arrêts à la même heure doivent être refusés.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('même heure', $e->getMessage());
        }
        $this->assertSame(['ouvert', 'ouvert', 8, 9], [$a->fresh()->statut, $c->fresh()->statut, $a->fresh()->places_reservees, $c->fresh()->places_reservees]);
        Mail::assertNothingSent();

        $this->expectException(HttpException::class);
        $f->handle([$a->id, $c->id], $a->id, $arrets, User::factory()->create(['role' => 'client']));
    }

    public function test_le_point_de_ramassage_choisi_n_est_jamais_perdu(): void
    {
        [$a] = $this->depart('Adjamé', 5);
        [$b, $rb] = $this->depart('Adjamé', 4);
        $b->tarifs()->update(['point_rdv' => 'Liberté', 'lat' => 5.35, 'lng' => -4.02]);
        [$c] = $this->depart('Koumassi', 3);
        $f = app(FusionnerDeparts::class);

        // Même commune, deux endroits : jamais regroupés, mais Koumassi peut rejoindre un des deux.
        $this->assertStringContainsString('Mairie Adjamé et Liberté', $f->motifRefus(collect([$a, $b->fresh()])));
        $this->assertCount(2, $f->propositions(collect([$a, $b, $c]))->sole()['departs']);

        // Même endroit écrit autrement : c'est le même arrêt. Point absent d'un côté : celui choisi est gardé, avec son GPS.
        $b->tarifs()->update(['point_rdv' => ' mairie  adjame ']);
        $this->assertNull($f->motifRefus(collect([$a, $b->fresh()])));
        $b->tarifs()->update(['point_rdv' => 'Liberté']);
        $a->tarifs()->update(['point_rdv' => null]);
        $f->handle([$a->id, $b->id], $a->id, [$rb->zone_id => '18:00'], $this->admin);
        $arret = $a->tarifs()->sole();
        $this->assertSame(['Liberté', 5.35], [$arret->point_rdv, (float) $arret->lat]);
        $this->assertSame([$a->id, $arret->zone_id], [$rb->fresh()->depart_id, $rb->fresh()->zone_id]);
    }

    public function test_l_admin_choisit_lui_meme_les_departs_dans_la_liste(): void
    {
        [$a, $ra] = $this->depart('Adjamé', 12, 30);
        [$b, $rb] = $this->depart('Koumassi', 11, 20);
        $rb->update(['statut' => 'a_payer', 'expire_at' => now()->addMinutes(20)]);   // paiement en cours : suit aussi
        Livewire::actingAs($this->admin)->test(ManageDeparts::class)->selectTableRecords([$a->id, $b->id])
            ->callAction(TestAction::make('fusionnerDeparts')->table()->bulk())->assertHasNoErrors();
        $this->assertSame([23, $a->id, 'a_payer'], [$a->fresh()->places_reservees, $rb->fresh()->depart_id, $rb->fresh()->statut->value]);
    }
}
