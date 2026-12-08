<?php

namespace Tests\Feature;

use App\Actions\Reservations\SubmitPaymentProof;
use App\Actions\Reservations\ValidatePayment;
use App\Actions\Vip\GererReservationVip;
use App\Enums\ReservationStatus;
use App\Enums\StatutVip;
use App\Filament\Resources\ReservationsVip\Pages\ManageReservationsVip;
use App\Livewire\Vip\Demande;
use App\Models\CategorieVip;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\ReservationVip;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicule;
use App\Support\TransportVip;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** Lot 28 — Transport privé : tarifs, disponibilité, paiement par le circuit existant, aucune incidence sur le car. */
class Lot28TransportVipTest extends TestCase
{
    use RefreshDatabase;

    private CategorieVip $berline;

    private CategorieVip $minibus;

    private Evenement $e;

    private User $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Setting::set('mode_paiement', 'wave');
        $this->client = User::factory()->create(['role' => 'client', 'actif' => true, 'tel' => '0700000000']);
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->e = Evenement::create(['titre' => 'Concert Himra', 'slug' => 'himra', 'lieu' => 'Palais de la Culture', 'ville' => 'Abidjan',
            'debut_at' => now()->addDays(10)->setTime(20, 0), 'statut' => 'publie']);
        $this->berline = CategorieVip::create(['nom' => 'Berline', 'places_max' => 4, 'mode_tarif' => 'fixe', 'tarif_aller_simple' => 25000, 'tarif_aller_retour' => 45000, 'tarif_heure' => 5000, 'actif' => true]);
        $this->minibus = CategorieVip::create(['nom' => 'Minibus', 'places_max' => 15, 'mode_tarif' => 'devis', 'actif' => true]);
        $this->berline->tarifs()->create(['commune' => 'Abobo', 'aller_simple' => 30000, 'aller_retour' => 55000]);
        $this->berline->tarifs()->create(['commune' => 'Abobo', 'evenement_id' => $this->e->id, 'aller_retour' => 50000]);
        Vehicule::create(['nom' => 'Berline noire', 'capacite' => 4, 'actif' => true, 'categorie_vip_id' => $this->berline->id]);
    }

    private function donnees(array $plus = []): array
    {
        return $plus + [
            'categorie_vip_id' => $this->berline->id, 'evenement_id' => $this->e->id, 'commune_depart' => 'Cocody', 'adresse_depart' => 'Riviera 3',
            'destination' => 'Palais de la Culture', 'depart_at' => now()->addDays(10)->setTime(18, 0)->toDateTimeString(), 'aller_retour' => true,
            'retour_at' => now()->addDays(10)->setTime(23, 30)->toDateTimeString(), 'heures_dispo' => null, 'nb_personnes' => 4, 'besoins' => 'Siège enfant',
            'contact_nom' => 'Awa Koné', 'contact_tel' => '0700000000', 'contact_email' => 'awa@example.com',
        ];
    }

    public function test_tarif_le_plus_precis_l_emporte(): void
    {
        $t = fn (?string $commune, ?Evenement $e, bool $ar, ?int $h = null) => TransportVip::tarif($this->berline, $commune, $e, $ar, $h);

        $this->assertSame(45000, $t('Cocody', null, true));             // base
        $this->assertSame(25000, $t('Cocody', null, false));
        $this->assertSame(55000, $t('abobo', null, true));              // commune
        $this->assertSame(50000, $t('Abobo', $this->e, true));          // commune + événement
        $this->assertSame(30000, $t('Abobo', $this->e, false));         // le tarif événement n'a pas d'aller simple : commune
        $this->assertSame(45000 + 3 * 5000, $t('Cocody', null, true, 3)); // mise à disposition
        $this->assertNull(TransportVip::tarif($this->minibus, 'Cocody', null, true));   // sur devis
    }

    public function test_demande_avec_validation_puis_paiement_wave_confirme_sans_billet_ni_place_de_car(): void
    {
        $depart = Depart::create(['evenement_id' => $this->e->id, 'commune_depart' => 'Cocody', 'depart_at' => now()->addDays(10)->setTime(17, 0), 'places_total' => 30, 'places_reservees' => 0, 'max_par_commande' => 8, 'statut' => 'ouvert']);
        $g = app(GererReservationVip::class);

        $vip = $g->demander($this->client, $this->donnees());
        $this->assertSame(StatutVip::AttenteConfirmation, $vip->statut);   // validation requise par défaut
        $this->assertSame(45000, $vip->prix_estime);
        $this->assertFalse($vip->peutPayer());

        $g->confirmer($vip, 48000, 'Chauffeur bilingue', $this->admin);
        $this->assertSame(StatutVip::AttentePaiement, $vip->fresh()->statut);

        $paiement = $g->creerPaiement($vip->fresh(), $this->client, 'total');
        $this->assertSame(48000, $paiement->montant);
        $this->assertSame('vip', $paiement->type->value);
        $this->assertSame($paiement->id, $g->creerPaiement($vip->fresh(), $this->client, 'total')->id);   // pas de doublon

        // Reçu Wave puis validation par l'équipe : le circuit habituel.
        $p = app(SubmitPaymentProof::class)->handle($paiement, 48000, 'T_VIP12345', UploadedFile::fake()->image('recu.jpg'));
        app(ValidatePayment::class)->handle($p, $this->admin);

        $this->assertSame(ReservationStatus::Payee, $paiement->fresh()->statut);
        $this->assertSame(0, $paiement->billets()->count());                // aucun billet QR
        $this->assertSame(0, $depart->fresh()->places_reservees);           // aucune place de car
        $this->assertSame(StatutVip::Confirmee, $vip->fresh()->statut);
        $this->assertSame(0, $vip->fresh()->resteAPayer());
    }

    public function test_paiement_direct_sans_validation_et_acompte_puis_solde(): void
    {
        Setting::set('vip_validation_requise', '0');
        Setting::set('vip_acompte_pct', '30');
        $g = app(GererReservationVip::class);

        $vip = $g->demander($this->client, $this->donnees());
        $this->assertSame(StatutVip::AttentePaiement, $vip->statut);
        $this->assertSame(45000, $vip->prix_final);
        $this->assertSame(13500, $vip->montantAcompte());

        $acompte = $g->creerPaiement($vip, $this->client, 'acompte');
        $this->assertSame([13500, 'acompte'], [$acompte->montant, $acompte->nature_paiement]);
        $p = app(SubmitPaymentProof::class)->handle($acompte, 13500, 'T_ACOMPTE01', UploadedFile::fake()->image('a.jpg'));
        app(ValidatePayment::class)->handle($p, $this->admin);

        $vip->refresh();
        $this->assertSame(StatutVip::Confirmee, $vip->statut);
        $this->assertSame(31500, $vip->resteAPayer());
        $this->assertTrue($vip->peutPayer());
        $this->assertNull($vip->montantAcompte());        // plus d'acompte après un premier versement

        $solde = $g->creerPaiement($vip, $this->client, 'acompte');
        $this->assertSame([31500, 'solde'], [$solde->montant, $solde->nature_paiement]);
    }

    public function test_sur_devis_puis_acceptation_du_client(): void
    {
        $g = app(GererReservationVip::class);
        $vip = $g->demander($this->client, $this->donnees(['categorie_vip_id' => $this->minibus->id, 'nb_personnes' => 12]));
        $this->assertSame(StatutVip::Demande, $vip->statut);
        $this->assertNull($vip->prix_estime);

        $g->envoyerDevis($vip, 120000, 'Minibus climatisé 15 places', $this->admin);
        $this->assertSame(StatutVip::DevisEnvoye, $vip->fresh()->statut);

        $this->actingAs($this->client);
        Livewire::test(\App\Livewire\Vip\Suivi::class, ['reservationVip' => $vip->fresh()])
            ->assertSee('120 000')->call('accepterDevis');
        $this->assertSame(StatutVip::AttentePaiement, $vip->fresh()->statut);
    }

    public function test_capacite_et_regles_de_saisie(): void
    {
        $g = app(GererReservationVip::class);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $g->demander($this->client, $this->donnees(['nb_personnes' => 5]));   // berline : 4 places
    }

    public function test_un_vehicule_ou_un_chauffeur_ne_peut_pas_etre_pris_deux_fois(): void
    {
        $g = app(GererReservationVip::class);
        $voiture = Vehicule::first();
        $chauffeur = User::factory()->create(['role' => 'conducteur', 'actif' => true]);

        $a = $g->demander($this->client, $this->donnees());
        $g->confirmer($a, 45000, null, $this->admin);
        $g->affecter($a->fresh(), $voiture->id, $chauffeur->id, $this->admin);

        $b = $g->demander($this->client, $this->donnees(['depart_at' => now()->addDays(10)->setTime(19, 0)->toDateTimeString()]));
        try {
            $g->affecter($b, $voiture->id, null, $this->admin);
            $this->fail('Le véhicule est déjà pris.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertStringContainsString($a->ref, $e->errors()['vehicule_id'][0]);
        }
        try {
            $g->affecter($b, null, $chauffeur->id, $this->admin);
            $this->fail('Le chauffeur est déjà pris.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('conducteur_id', $e->errors());
        }

        // Un départ en car qui utilise le véhicule bloque aussi le créneau.
        $autre = Vehicule::create(['nom' => 'Van', 'capacite' => 7, 'actif' => true, 'categorie_vip_id' => $this->berline->id]);
        Depart::create(['evenement_id' => $this->e->id, 'vehicule_id' => $autre->id, 'depart_at' => now()->addDays(10)->setTime(17, 30), 'retour_at' => now()->addDays(11)->setTime(0, 30), 'places_total' => 7, 'places_reservees' => 0, 'max_par_commande' => 7, 'statut' => 'ouvert']);
        $this->assertNotEmpty(TransportVip::conflitsVehicule($autre, $b->debutOccupation(), $b->finOccupation()));

        // Le lendemain, tout est libre.
        $c = $g->demander($this->client, $this->donnees(['depart_at' => now()->addDays(12)->setTime(18, 0)->toDateTimeString(), 'retour_at' => now()->addDays(12)->setTime(23, 0)->toDateTimeString()]));
        $g->affecter($c, $voiture->id, $chauffeur->id, $this->admin);
        $this->assertSame($voiture->id, $c->fresh()->vehicule_id);
    }

    public function test_affectation_apres_paiement_passe_en_vehicule_affecte_et_annulation_signale_le_remboursement(): void
    {
        Setting::set('vip_validation_requise', '0');
        $g = app(GererReservationVip::class);
        $vip = $g->demander($this->client, $this->donnees());
        $paiement = $g->creerPaiement($vip, $this->client);
        $p = app(SubmitPaymentProof::class)->handle($paiement, 45000, 'T_ANNUL0001', UploadedFile::fake()->image('r.jpg'));
        app(ValidatePayment::class)->handle($p, $this->admin);

        $g->affecter($vip->fresh(), Vehicule::first()->id, null, $this->admin);
        $this->assertSame(StatutVip::VehiculeAffecte, $vip->fresh()->statut);

        // Le client ne peut plus annuler seul après paiement ; l'équipe oui, et le remboursement est signalé.
        try {
            $g->annuler($vip->fresh(), $this->client);
            $this->fail('Le client ne doit pas annuler une réservation payée.');
        } catch (\Illuminate\Validation\ValidationException) {
        }
        $g->annuler($vip->fresh(), $this->admin, 'Événement reporté');
        $this->assertSame(StatutVip::Annulee, $vip->fresh()->statut);
        $this->assertTrue($paiement->fresh()->remboursement_a_faire);
    }

    public function test_seul_le_proprietaire_voit_et_paie(): void
    {
        $vip = app(GererReservationVip::class)->demander($this->client, $this->donnees());
        $intrus = User::factory()->create(['role' => 'client', 'actif' => true]);

        $this->actingAs($intrus)->get(route('vip.suivi', $vip))->assertNotFound();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(GererReservationVip::class)->creerPaiement($vip, $intrus);
    }

    public function test_page_client_tarif_en_direct_et_demande_envoyee(): void
    {
        $this->get('/evenements/himra')->assertOk()->assertSee('Besoin de plus de confort ?');

        $this->actingAs($this->client);
        Livewire::withQueryParams(['evenement' => 'himra'])->test(Demande::class)
            ->assertSet('destination', 'Palais de la Culture, Abidjan')
            ->set('commune_depart', 'Abobo')->assertSee('50 000 FCFA')
            ->set('aller_retour', false)->assertSee('30 000 FCFA')
            ->set('aller_retour', true)->set('nb_personnes', 3)
            ->call('envoyer')->assertHasNoErrors()->assertRedirect();

        $vip = ReservationVip::first();
        $this->assertSame([$this->e->id, 'Abobo', 3, 50000], [$vip->evenement_id, $vip->commune_depart, $vip->nb_personnes, $vip->prix_estime]);
        $this->get(route('reservations.index'))->assertSee('Transport privé')->assertSee($vip->statut->getLabel());
    }

    public function test_invite_garde_sa_demande_jusqu_a_l_inscription(): void
    {
        Livewire::withQueryParams(['evenement' => 'himra'])->test(Demande::class)
            ->set('commune_depart', 'Cocody')->set('contact_nom', 'Awa')->set('contact_tel', '0700000000')
            ->call('envoyer')->assertRedirect(route('register'));
        $this->assertSame('Cocody', session('vip_draft')['commune_depart']);
        $this->assertSame(0, ReservationVip::count());
    }

    public function test_desactive_ou_sans_categorie_l_offre_disparait(): void
    {
        Setting::set('vip_actif', '0');
        $this->get('/evenements/himra')->assertOk()->assertDontSee('Besoin de plus de confort ?');
        $this->get('/transport-prive')->assertNotFound();
    }

    public function test_administration_liste_et_actions(): void
    {
        $vip = app(GererReservationVip::class)->demander($this->client, $this->donnees());
        $this->actingAs($this->admin);

        Livewire::test(ManageReservationsVip::class)
            ->assertCanSeeTableRecords([$vip])
            ->callTableAction('accepter', $vip, ['prix' => 47000, 'message' => 'OK'])
            ->assertHasNoTableActionErrors();
        $this->assertSame([StatutVip::AttentePaiement, 47000], [$vip->fresh()->statut, $vip->fresh()->prix_final]);

        Livewire::test(ManageReservationsVip::class)
            ->callTableAction('affecter', $vip, ['vehicule_id' => Vehicule::first()->id, 'conducteur_id' => null]);
        $this->assertSame(Vehicule::first()->id, $vip->fresh()->vehicule_id);

        $this->get(\App\Filament\Pages\PlanningVip::getUrl(['semaine' => $vip->depart_at->format('Y-m-d')]))
            ->assertOk()->assertSee($vip->ref)->assertSee('Berline noire');
        $this->get(\App\Filament\Resources\CategoriesVip\CategorieVipResource::getUrl())->assertOk()->assertSee('Berline');
    }
}
