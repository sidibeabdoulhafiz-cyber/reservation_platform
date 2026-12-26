<?php

namespace Tests\Feature;

use App\Actions\Departs\EvaluerSeuil;
use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\LeverAnnulation;
use App\Filament\Pages\Remboursements as PageRemboursements;
use App\Filament\Resources\Reservations\Pages\ManageReservations;
use App\Filament\Widgets\Remboursements;
use App\Livewire\Reservations\MyReservations;
use App\Livewire\Reservations\Suivi;
use App\Models\Alerte;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use App\Support\ListeRemboursements;
use App\Support\SuiviReprises;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class AnnulationJourJEtVoyageMaintenuTest extends TestCase
{
    use RefreshDatabase;

    private Depart $depart;

    private User $admin;

    private Zone $zone;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-10-01 20:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->zone = Zone::create(['nom' => 'Abobo', 'slug' => 'abobo', 'ville' => 'Abidjan', 'actif' => true]);
        $v = Vehicule::create(['nom' => 'Car', 'capacite' => 20, 'actif' => true]);
        $e = Evenement::create(['titre' => 'Concert', 'slug' => 'concert', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => '2027-10-02 20:00', 'statut' => 'publie']);
        $this->depart = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'commune_depart' => 'Abobo', 'depart_at' => '2027-10-02 10:00', 'places_total' => 20, 'places_reservees' => 0, 'max_par_commande' => 10, 'statut' => 'ouvert']);
        $this->depart->tarifs()->create(['zone_id' => $this->zone->id, 'prix' => 3500, 'ordre' => 1, 'actif' => true, 'heure_ramassage' => '10:00', 'point_rdv' => 'Mairie']);
    }

    private function resa(int $n = 2, bool $jourJ = false): Reservation
    {
        $r = Reservation::create(['ref' => 'CT'.uniqid(), 'user_id' => User::factory()->create(['tel' => '0700000001'])->id, 'type' => 'transport', 'depart_id' => $this->depart->id, 'zone_id' => $this->zone->id,
            'quantite' => $n, 'prix_unitaire' => 3500, 'montant' => 3500 * $n, 'statut' => $jourJ ? 'a_payer' : 'payee', 'jour_j_at' => $jourJ ? now() : null]);
        foreach (range(1, $n) as $i) {
            $r->billets()->create(['numero' => 'T'.strtoupper(uniqid()).$i, 'depart_id' => $this->depart->id, 'siege' => $this->depart->fresh()->places_reservees + $i, 'statut' => 'valide']);
        }
        $this->depart->fresh()->increment('places_reservees', $n);

        return $r->fresh();
    }

    public function test_le_client_jour_j_annule_seul_sans_remboursement(): void
    {
        $r = $this->resa(2, true);
        Livewire::actingAs($r->user)->test(MyReservations::class)->assertSee('annuler sans frais');
        Livewire::test(Suivi::class, ['reservation' => $r])->assertSee('Annuler ma réservation')->call('annuler')
            ->assertHasNoErrors()->assertSee('Votre annulation est enregistrée')->assertDontSee('Annuler ma réservation');

        $r->refresh();
        $this->assertSame(['annulee', false, null], [$r->statut->value, (bool) $r->remboursement_a_faire, $r->rembourse_at]);
        $this->assertNotNull($r->annulee_client_at);
        $this->assertSame(0, $this->depart->fresh()->places_reservees);
        $this->assertSame(2, $r->billets()->where('statut', 'annule')->whereNull('siege')->count());
        $this->assertCount(0, ListeRemboursements::aFaire());
        $this->assertSame(1, Alerte::where('user_id', $this->admin->id)->where('titre', 'like', '%a annulé son voyage')->count());

        $this->actingAs($this->admin);
        $this->assertNull(PageRemboursements::getNavigationBadge());
        Livewire::test(Remboursements::class)->assertDontSee($r->ref);
        Livewire::test(ManageReservations::class)->assertCanNotSeeTableRecords([$r])->filterTable('annulee_client_at', true)->assertCanSeeTableRecords([$r])->assertSee('Par le client le 01/10 à 20h00 · rien à rembourser');
    }

    public function test_pas_d_annulation_apres_le_depart_ni_pour_un_autre_client(): void
    {
        $r = $this->resa(1, true);
        $payee = $this->resa(1);
        foreach ([[$r, $payee->user], [$payee, $payee->user]] as [$cible, $acteur]) {
            try {
                app(CancelReservation::class)->handle($cible, $acteur);
                $this->fail('Refus attendu');
            } catch (HttpException $e) {
                $this->assertSame(403, $e->getStatusCode());
            }
        }
        // Page restée ouverte pendant que le car part.
        $page = Livewire::actingAs($r->user)->test(Suivi::class, ['reservation' => $r])->assertSee('Annuler ma réservation');
        $this->travelTo('2027-10-02 10:01');
        $page->call('annuler')->assertHasErrors('annulation')->assertSee('Le départ est passé')->assertDontSee('Annuler ma réservation');
        $this->assertSame('a_payer', $r->fresh()->statut->value);
        $this->assertSame(2, $this->depart->fresh()->places_reservees);
    }

    public function test_les_clients_confirmes_quittent_la_page_en_un_bouton(): void
    {
        $this->depart->update(['places_total' => 10]);   // assez rempli : absent de « Départs peu remplis »
        [$a, $b, $muet] = [$this->resa(), $this->resa(), $this->resa(1)];
        app(EvaluerSeuil::class)->annuler($this->depart, $this->admin);
        app(LeverAnnulation::class)->proposer([$a->id, $b->id, $muet->id], $this->admin);
        app(LeverAnnulation::class)->confirmer($a);
        app(LeverAnnulation::class)->confirmer($b);
        $avant = $a->fresh()->only(['statut', 'montant', 'depart_id', 'quantite']);

        $w = Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee(['Tous les confirmés', $a->ref, $b->ref])
            ->callAction('classer', arguments: ['r' => $a->id])->assertDontSee($a->ref)->assertSee($b->ref);
        $this->assertEquals($avant, $a->fresh()->only(array_keys($avant)));
        // Un client qui n'a pas répondu ne peut pas être sorti de cette façon.
        $this->assertSame(0, app(LeverAnnulation::class)->classer($this->admin, $muet->id));
        app(LeverAnnulation::class)->classer($this->admin);
        $w->call('actualiser')->assertDontSee($b->ref)->assertSee($muet->ref);
        $this->assertSame(['oui' => 4, 'attente' => 1, 'non' => 0], SuiviReprises::bilan());

        // Au téléphone : un seul bouton suffit, tout disparaît.
        $w->callAction('reactiver', arguments: ['r' => $muet->id])->assertDontSee($muet->ref)->assertDontSee('Réponses des clients');
        $this->assertSame('payee', $muet->fresh()->statut->value);
        $this->assertCount(0, ListeRemboursements::aFaire());
        $this->assertSame(5, $this->depart->fresh()->places_reservees);
        $this->expectException(HttpException::class);
        app(LeverAnnulation::class)->classer($a->user);
    }

    public function test_apres_le_depart_un_client_qui_a_voyage_sort_des_remboursements(): void
    {
        [$a, $b] = [$this->resa(), $this->resa(1)];
        app(EvaluerSeuil::class)->annuler($this->depart, $this->admin);
        $action = app(LeverAnnulation::class);
        $action->proposer([$a->id], $this->admin);
        $this->travelTo('2027-10-02 12:00');
        $mails = count(Mail::sent(\App\Mail\BilletsConfirmes::class));
        $this->assertSame('passe', $action->confirmer($a->fresh()), 'Le client seul ne peut plus, une fois le départ passé.');

        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee($a->ref)
            ->mountAction('reactiver', arguments: ['r' => $a->id])->assertMountedActionModalSee('a bien voyagé')->callMountedAction()->assertDontSee($a->ref);
        $this->assertSame(['payee', false], [$a->fresh()->statut->value, (bool) $a->fresh()->remboursement_a_faire]);
        $this->assertSame(2, $this->depart->fresh()->places_reservees);
        $this->assertSame(2, $a->billets()->where('statut', 'valide')->count());
        $this->assertCount($mails, Mail::sent(\App\Mail\BilletsConfirmes::class));

        // Départ resté annulé : personne n'a voyagé, le client reste à rembourser.
        $this->depart->fresh()->forceFill(['statut' => 'annule'])->saveQuietly();
        $this->assertSame('passe', $action->confirmer($b->fresh(), $this->admin));
        $this->assertTrue((bool) $b->fresh()->remboursement_a_faire);
    }
}
