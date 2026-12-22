<?php

namespace Tests\Feature;

use App\Actions\Departs\EvaluerSeuil;
use App\Actions\Departs\GererRenfort;
use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\CreateReservation;
use App\Actions\Reservations\ScanBillet;
use App\Actions\Reservations\SubmitPaymentProof;
use App\Actions\Reservations\ValidatePayment;
use App\Enums\ReservationStatus;
use App\Filament\Widgets\Remboursements;
use App\Filament\Widgets\VehiculesAPrevoir;
use App\Livewire\Reservations\Create;
use App\Livewire\Reservations\Suivi;
use App\Mail\BilletsConfirmes;
use App\Mail\DepartAnnule;
use App\Mail\VehiculeAPrevoir;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use App\Support\PaiementJourJ;
use App\Support\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class Lot33PlacesEtVehiculesTest extends TestCase
{
    use RefreshDatabase;

    private Depart $depart;

    private Evenement $evt;

    private User $admin;

    private int $recu = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $v = Vehicule::create(['nom' => 'Car Adjamé', 'capacite' => 28, 'actif' => true]);
        $z = Zone::create(['nom' => 'Adjamé', 'slug' => 'adjame', 'ville' => 'Abidjan', 'actif' => true]);
        $this->evt = Evenement::create(['titre' => 'Concert', 'slug' => 'concert', 'lieu' => 'Parc', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(4), 'statut' => 'publie']);
        $this->depart = Depart::create(['evenement_id' => $this->evt->id, 'vehicule_id' => $v->id, 'commune_depart' => 'Adjamé', 'depart_at' => now()->addDays(4)->subHours(2), 'places_total' => 28, 'places_reservees' => 0, 'max_par_commande' => 30, 'statut' => 'ouvert']);
        $this->depart->tarifs()->create(['zone_id' => $z->id, 'prix' => 5000, 'ordre' => 1, 'actif' => true]);
    }

    private function reserver(int $places, bool $payer = true): Reservation
    {
        $r = app(CreateReservation::class)->handle(User::factory()->create(['role' => 'client', 'actif' => true]),
            ['type' => 'transport', 'depart_id' => $this->depart->id, 'zone_id' => $this->depart->tarifs()->first()->zone_id, 'quantite' => $places]);
        if ($payer) {
            $n = ++$this->recu;
            $p = app(SubmitPaymentProof::class)->handle($r, $places * 5000, 'T_LOT33000'.$n, UploadedFile::fake()->image("r$n.jpg", 10 + $n, 10));
            app(ValidatePayment::class)->handle($p, $this->admin);
            Notifier::billetsConfirmes($r->refresh());
        }

        return $r->refresh();
    }

    public function test_les_places_restantes_sont_affichees_partout(): void
    {
        $r = $this->reserver(8);
        $this->get('/')->assertOk()->assertSee('20 places restantes');
        Livewire::test(Create::class, ['evenement' => $this->evt])->assertSee('Car Adjamé')->assertSee('20 places restantes sur 28')
            ->assertSee('remboursé à 100 %')->assertSet('reste', 20);
        Livewire::actingAs($r->user)->test(Suivi::class, ['reservation' => $r])->assertSee('Il reste 20 places dans votre véhicule')->assertSee('Remboursement garanti');
        Mail::assertSent(BilletsConfirmes::class, fn ($m) => str_contains($h = $m->render(), 'Remboursement garanti') && str_contains($h, 'Il reste 20 places'));
    }

    public function test_dix_places_demandees_quand_il_en_reste_une(): void
    {
        $this->reserver(27);
        $client = User::factory()->create(['role' => 'client', 'actif' => true]);
        Livewire::actingAs($client)->test(Create::class, ['evenement' => $this->evt])
            ->set('pourMoi', false)->set('quantite', 10)->set('passagers', array_map(fn ($i) => 'Passager Test'.$i, range(1, 10)))
            ->assertSet('maxQte', 30)->assertSee('Votre commande est acceptée')->call('reserve')->assertHasNoErrors()->assertRedirect();

        $r = $client->reservations()->sole();
        $this->assertNotNull($r->renfort_at);
        $this->assertSame(27, $this->depart->fresh()->places_reservees);   // premier véhicule jamais surchargé
        $this->assertNotNull(PaiementJourJ::refus($r));

        $p = app(SubmitPaymentProof::class)->handle($r, 50000, 'T_GROUPE10', UploadedFile::fake()->image('g.jpg', 99, 9));
        app(ValidatePayment::class)->handle($p, $this->admin);
        Notifier::billetsConfirmes($r->refresh());
        $this->assertSame(ReservationStatus::Payee, $r->statut);
        $this->assertSame(10, $r->billets()->whereNull('siege')->count());
        Mail::assertSent(VehiculeAPrevoir::class, 1);
        Livewire::actingAs($client)->test(Suivi::class, ['reservation' => $r])->assertSee('Un véhicule supplémentaire pour votre groupe');

        // Le tableau de bord réclame un véhicule, puis place le groupe avec les mêmes QR codes.
        $numeros = $r->billets()->pluck('numero')->all();
        $petit = Vehicule::create(['nom' => 'Mini', 'capacite' => 5, 'actif' => true]);
        $grand = Vehicule::create(['nom' => 'Car renfort', 'capacite' => 20, 'actif' => true]);
        $page = Livewire::actingAs($this->admin)->test(VehiculesAPrevoir::class)
            ->assertSee('URGENT : il manque un véhicule pour Adjamé')->assertSee('10 personnes sans véhicule')
            ->callAction('ajouter', ['vehicule_id' => $petit->id], ['depart' => $this->depart->id]);
        $this->assertSame(1, Depart::count());
        $page->callAction('ajouter', ['vehicule_id' => $grand->id], ['depart' => $this->depart->id]);

        $r->refresh();
        $nouveau = Depart::where('renfort_de_id', $this->depart->id)->sole();
        $this->assertSame([$nouveau->id, null, 10], [$r->depart_id, $r->renfort_at, $nouveau->places_reservees]);
        $this->assertSame($numeros, $r->billets()->pluck('numero')->all());
        $this->assertSame(range(1, 10), $r->billets()->orderBy('id')->pluck('siege')->all());
        $this->assertSame([$nouveau->id], $r->billets()->distinct()->pluck('depart_id')->all());
        $this->assertSame('ignore', app(EvaluerSeuil::class)->handle($nouveau));   // jamais annulé par la règle des 50 %
        $this->assertTrue(\App\Support\Renfort::aPrevoir()->isEmpty());

        // La commande suivante trop grande pour le premier véhicule va directement dans le deuxième.
        $suivante = $this->reserver(4, false);
        $this->assertSame([$nouveau->id, null], [$suivante->depart_id, $suivante->renfort_at]);
    }

    public function test_sans_vehicule_les_groupes_en_attente_sont_rembourses(): void
    {
        $place = $this->reserver(27);
        $r = $this->reserver(10);
        $this->travelTo($this->depart->depart_at->copy()->subHours(3));
        $agent = User::factory()->create(['role' => 'controleur', 'actif' => true]);
        $this->assertSame('mauvais_depart', app(ScanBillet::class)->handle($r->billets()->first()->numero, $agent, 'aller', $this->depart->id)['statut']);

        Livewire::actingAs($this->admin)->test(VehiculesAPrevoir::class)->callAction('rembourser', arguments: ['depart' => $this->depart->id]);
        $r->refresh();
        $this->assertSame([ReservationStatus::Annulee, true], [$r->statut, $r->remboursement_a_faire]);
        $this->assertSame(ReservationStatus::Payee, $place->fresh()->statut);
        $this->assertSame(27, $this->depart->fresh()->places_reservees);
        Mail::assertSent(DepartAnnule::class, fn ($m) => str_contains($m->render(), 'pas trouvé de véhicule supplémentaire'));
        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee('À rembourser maintenant (10 personnes)')->assertSee('50 000 FCFA');
    }

    public function test_une_place_liberee_ou_un_vehicule_plus_grand_accueille_le_groupe(): void
    {
        $gros = $this->reserver(20);
        $a = $this->reserver(12);
        $b = $this->reserver(20);
        $this->assertNotNull($a->renfort_at);
        app(CancelReservation::class)->handle($gros, $this->admin);
        $this->artisan('reservations:expirer');
        $this->assertNull($a->fresh()->renfort_at);
        $this->assertSame(range(1, 12), $a->billets()->orderBy('id')->pluck('siege')->all());
        $this->assertNotNull($b->fresh()->renfort_at);
        $this->depart->fresh()->update(['places_total' => 40]);
        $this->assertNull($b->fresh()->renfort_at);
        $this->assertSame(32, $this->depart->fresh()->places_reservees);
    }

    public function test_vehicule_complet_signale_sans_urgence(): void
    {
        $this->reserver(28);
        Livewire::actingAs($this->admin)->test(VehiculesAPrevoir::class)->assertSee('Véhicule complet : prévoyez-en un autre pour Adjamé')->assertDontSee('URGENT');
        Livewire::actingAs($this->admin)->test(\App\Filament\Widgets\AFaire::class)->assertDontSee('Tout est à jour');
        $this->actingAs($this->admin)->get('/admin')->assertOk()->assertSee('Remboursements');
    }

    public function test_option_coupee_ou_trop_tard_la_commande_est_refusee(): void
    {
        $this->reserver(27);
        Setting::set('renfort_actif', '0');
        try {
            $this->reserver(10, false);
            $this->fail('Aurait dû être refusée.');
        } catch (ValidationException) {
        }
        Setting::set('renfort_actif', '1');
        $this->travelTo($this->depart->depart_at->copy()->subHours(5));
        $this->expectException(ValidationException::class);
        $this->reserver(10, false);
    }

    public function test_remboursements_imminents(): void
    {
        $this->reserver(9);
        Livewire::actingAs($this->admin)->test(Remboursements::class)
            ->assertSee('Remboursements imminents (1)')->assertSee('il en manque 5 pour partir')->assertSee('9 personnes, 45 000 FCFA');
        $this->reserver(5);
        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertSee('Remboursements imminents (0)');
    }
}
