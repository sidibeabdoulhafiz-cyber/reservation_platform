<?php

namespace Tests\Feature;

use App\Actions\Groupes\GererTransportRegulier;
use App\Actions\Groupes\GererVoyageGroupe;
use App\Actions\Reservations\SubmitPaymentProof;
use App\Actions\Reservations\ValidatePayment;
use App\Actions\Vip\GererReservationVip;
use App\Enums\ReservationStatus;
use App\Enums\ReservationType;
use App\Enums\StatutTransportRegulier;
use App\Enums\StatutVoyageGroupe;
use App\Filament\Resources\TransportsReguliers\Pages\ManageTransportsReguliers;
use App\Filament\Resources\VoyagesGroupe\Pages\ManageVoyagesGroupe;
use App\Filament\Resources\VoyagesGroupe\VoyageGroupeResource;
use App\Livewire\Groupes\Demande as DemandeGroupe;
use App\Livewire\Groupes\Suivi as SuiviGroupe;
use App\Livewire\Regulier\Demande as DemandeRegulier;
use App\Livewire\Regulier\Suivi as SuiviRegulier;
use App\Mail\InfoDossierTransport;
use App\Models\CategorieVip;
use App\Models\ReservationVip;
use App\Models\Setting;
use App\Models\TransportRegulier;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\VoyageGroupe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Lot 31 — Voyages de groupe de ville en ville, transport régulier (scolaire, personnel) et leurs pages de référencement. */
class Lot31GroupesEtTransportRegulierTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $admin;

    private User $chauffeur;

    private Vehicule $car;

    private Vehicule $minicar;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        RateLimiter::clear('demande-groupe:127.0.0.1');
        Setting::set('mode_paiement', 'wave');
        Setting::set('email_reception', 'equipe@cotatrans.test');
        $this->client = User::factory()->create(['role' => 'client', 'actif' => true, 'tel' => '0700000000']);
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->chauffeur = User::factory()->create(['role' => 'conducteur', 'actif' => true, 'name' => 'Koffi Chauffeur', 'tel' => '0101010101']);
        $this->car = Vehicule::create(['nom' => 'Car 70', 'capacite' => 70, 'actif' => true]);
        $this->minicar = Vehicule::create(['nom' => 'Minicar 30', 'capacite' => 30, 'actif' => true]);
    }

    private function donneesGroupe(array $plus = []): array
    {
        return $plus + [
            'ville_depart' => 'Abidjan', 'lieu_depart' => 'Église Riviera 2', 'ville_arrivee' => 'Bouaké', 'lieu_arrivee' => null,
            'aller_at' => now()->addDays(10)->setTime(6, 0)->toDateTimeString(), 'aller_retour' => true,
            'retour_at' => now()->addDays(12)->setTime(15, 0)->toDateTimeString(), 'nb_personnes' => 60, 'motif' => 'funerailles',
            'besoins' => 'Bagages', 'organisation' => 'Famille Koné', 'contact_nom' => 'Awa Koné', 'contact_tel' => '0700000000', 'contact_email' => 'awa@example.com',
        ];
    }

    private function donneesRegulier(array $plus = []): array
    {
        return $plus + [
            'type_client' => 'ecole', 'etablissement' => 'Groupe scolaire Les Lauriers', 'commune_etablissement' => 'Cocody', 'adresse_etablissement' => null,
            'zones' => ['Yopougon', 'Abobo'], 'effectif' => 120, 'jours' => ['lun', 'mar', 'mer', 'jeu', 'ven'], 'service' => 'matin_soir',
            'heure_arrivee' => '07:30', 'heure_depart' => '17:00', 'date_debut' => now()->addMonth()->toDateString(), 'date_fin' => null,
            'besoins' => null, 'contact_nom' => 'M. Traoré', 'contact_fonction' => 'Directeur', 'contact_tel' => '0707070707', 'contact_email' => 'direction@lauriers.test',
        ];
    }

    // ---------- Référencement ----------

    public function test_pages_publiques_indexables_avec_donnees_structurees(): void
    {
        foreach (['/voyage-de-groupe', '/voyage-de-groupe/abidjan-bouake', '/transport-equipes-sportives', '/transport-scolaire', '/transport-du-personnel'] as $url) {
            $r = $this->get($url)->assertOk();
            $html = $r->getContent();
            $this->assertStringContainsString('<meta name="robots" content="index, follow', $html, $url);
            $this->assertStringContainsString('<link rel="canonical" href="'.url($url).'">', $html, $url);
            $this->assertStringContainsString('"@type":"Service"', $html, $url);
            $this->assertStringContainsString('"@type":"FAQPage"', $html, $url);
            $this->assertStringContainsString('"@type":"BreadcrumbList"', $html, $url);
            $this->assertStringContainsString('"addressCountry":"CI"', $html, $url);
            $this->assertStringContainsString('og:title', $html, $url);
        }

        $this->get('/voyage-de-groupe/abidjan-bouake')->assertSee('Location de car Abidjan – Bouaké', false)->assertSee('350 km');
        $this->get('/transport-scolaire')->assertSee('Transport scolaire et universitaire à Abidjan');
        $this->get('/transport-du-personnel')->assertSee('Transport du personnel à Abidjan');
        $this->get('/transport-equipes-sportives')->assertSee('Le transport des équipes et des clubs')->assertSee('Transport des équipes sportives et des clubs à Abidjan');
        $this->get('/')->assertSee(route('groupe.equipes'))->assertSee('OfferCatalog', false)->assertSee(\App\Support\Seo::DESCRIPTION)->assertSee('id="comment-ca-marche"', false)->assertDontSee('Rechercher un artiste');
        $this->assertLessThanOrEqual(160, mb_strlen(\App\Support\Seo::DESCRIPTION));
        $this->get('/voyage-de-groupe/abidjan-inconnue')->assertNotFound();
    }

    public function test_sitemap_robots_et_liens_du_site(): void
    {
        $this->get('/sitemap.xml')->assertOk()->assertSee(route('groupe.equipes'))
            ->assertSee(route('groupe.demande'))->assertSee(route('regulier.scolaire'))->assertSee(route('regulier.personnel'))
            ->assertSee(route('groupe.destination', 'abidjan-yamoussoukro'));
        $this->get('/robots.txt')->assertSee('Disallow: /voyage-de-groupe/suivi/')->assertSee('Disallow: /transport-regulier/suivi/');

        $accueil = $this->get('/')->assertOk();
        $accueil->assertSee(route('groupe.demande'))->assertSee(route('regulier.scolaire'))->assertSee(route('regulier.personnel'))->assertSee('Nos services');
    }

    public function test_un_club_demande_un_car_pour_un_stade_de_sa_ville(): void
    {
        \Illuminate\Support\Facades\Mail::fake();
        $this->get('/transport-equipes-sportives')->assertOk();
        $page = \Livewire\Livewire::test(\App\Livewire\Groupes\Demande::class)->set('motif', 'sport')->set('ville_arrivee', 'Abidjan')->set('jour', now()->addDays(5)->toDateString())->set('retour_jour', now()->addDays(5)->toDateString())->set('retour_heure', '20:00')
            ->set('nb_personnes', 25)->set('contact_nom', 'Club Test')->set('contact_tel', '0700000000')->call('envoyer')->assertHasErrors('ville_arrivee');
        $page->set('lieu_depart', 'Siège, Cocody')->set('lieu_arrivee', 'Stade')->call('envoyer')->assertHasNoErrors();
        $this->assertSame('sport', \App\Models\VoyageGroupe::sole()->motif);
    }

    // ---------- Voyage de groupe ----------

    public function test_demande_publique_sans_compte_puis_suivi_par_lien_secret(): void
    {
        $jour = now()->addDays(10)->format('Y-m-d');
        Livewire::test(DemandeGroupe::class, ['destination' => 'abidjan-bouake'])
            ->assertSet('ville_arrivee', 'Bouaké')
            ->set('jour', $jour)->set('heure', '06:00')
            ->set('retour_jour', now()->addDays(11)->format('Y-m-d'))->set('retour_heure', '15:00')
            ->set('nb_personnes', 45)->set('contact_nom', 'Awa Koné')->set('contact_tel', '07 00 00 00 00')->set('contact_email', 'awa@example.com')
            ->call('envoyer')->assertHasNoErrors()->assertRedirect();

        $g = VoyageGroupe::sole();
        $this->assertSame(StatutVoyageGroupe::Demande, $g->statut);
        $this->assertNull($g->user_id);
        $this->assertSame(['Abidjan', 'Bouaké', 45], [$g->ville_depart, $g->ville_arrivee, $g->nb_personnes]);
        $this->assertSame(40, strlen($g->jeton));
        Mail::assertSent(InfoDossierTransport::class, fn ($m) => $m->hasTo('awa@example.com') && ! $m->pourEquipe);
        Mail::assertSent(InfoDossierTransport::class, fn ($m) => $m->hasTo('equipe@cotatrans.test') && $m->pourEquipe);

        $this->get($g->urlSuivi())->assertOk()->assertSee($g->ref)->assertSee('Bouaké')->assertSee('noindex, nofollow', false);
        $this->get('/voyage-de-groupe/suivi/mauvais-jeton')->assertNotFound();
    }

    public function test_regles_de_la_demande_de_groupe(): void
    {
        $g = app(GererVoyageGroupe::class);
        $essayer = function (array $d, string $champ) use ($g) {
            try {
                $g->demander(null, $this->donneesGroupe($d), '10.0.0.'.random_int(1, 250));
                $this->fail('Une erreur était attendue sur '.$champ);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey($champ, $e->errors());
            }
        };
        $essayer(['nb_personnes' => 3], 'nb_personnes');
        $essayer(['ville_arrivee' => 'abidjan'], 'ville_arrivee');
        $essayer(['aller_at' => now()->addHours(5)->toDateTimeString()], 'aller_at');
        $essayer(['retour_at' => now()->addDays(9)->toDateTimeString()], 'retour_at');

        Livewire::test(DemandeGroupe::class)->call('envoyer')
            ->assertHasErrors(['ville_arrivee', 'jour', 'nb_personnes', 'contact_nom', 'contact_tel']);
        // Robot (champ piège rempli) : rien n'est enregistré.
        Livewire::test(DemandeGroupe::class)->set('site_web', 'spam')->call('envoyer');
        $this->assertSame(0, VoyageGroupe::count());
    }

    public function test_devis_acceptation_paiement_wave_puis_confirmation_sans_billet(): void
    {
        $gerer = app(GererVoyageGroupe::class);
        $g = $gerer->demander(null, $this->donneesGroupe(), '10.0.0.1');

        Livewire::actingAs($this->admin)->test(ManageVoyagesGroupe::class)
            ->assertCanSeeTableRecords([$g])
            ->callTableAction('devis', $g, ['prix' => 450000, 'nb_vehicules' => 1, 'message' => 'Car 70 places, carburant compris'])
            ->assertHasNoTableActionErrors();
        $g->refresh();
        $this->assertSame([StatutVoyageGroupe::DevisEnvoye, 450000], [$g->statut, $g->prix_final]);

        // Le client accepte depuis son lien, sans être connecté.
        auth()->logout();
        Livewire::test(SuiviGroupe::class, ['voyageGroupe' => $g])->assertSee('450 000')->call('accepterDevis');
        $this->assertSame(StatutVoyageGroupe::AttentePaiement, $g->fresh()->statut);

        // Payer demande une connexion : retour sur le lien de suivi ensuite.
        Livewire::test(SuiviGroupe::class, ['voyageGroupe' => $g])->call('payer')->assertRedirect(route('login'));
        $this->assertSame($g->urlSuivi(), session('url.intended'));

        $this->actingAs($this->client);
        Livewire::test(SuiviGroupe::class, ['voyageGroupe' => $g])->call('payer')->assertRedirect();
        $paiement = $g->paiements()->sole();
        $this->assertSame([ReservationType::Groupe, 450000, 'total'], [$paiement->type, $paiement->montant, $paiement->nature_paiement]);
        $this->assertSame($this->client->id, $g->fresh()->user_id);   // rattaché au compte qui paie
        $this->get(route('reservations.show', $paiement))->assertOk()->assertSee('Payez votre voyage de groupe');

        $p = app(SubmitPaymentProof::class)->handle($paiement, 450000, 'T_GROUPE001', UploadedFile::fake()->image('recu.jpg'));
        app(ValidatePayment::class)->handle($p, $this->admin);

        $this->assertSame(ReservationStatus::Payee, $paiement->fresh()->statut);
        $this->assertSame(0, $paiement->billets()->count());
        $this->assertSame(StatutVoyageGroupe::Confirme, $g->fresh()->statut);
        $this->assertSame(0, $g->fresh()->resteAPayer());

        // Visible dans « Mes réservations », mais pas parmi les billets de car.
        $this->get(route('reservations.index'))->assertOk()->assertSee('Voyage de groupe · Abidjan → Bouaké');
    }

    public function test_acompte_puis_solde_et_compte_different_refuse(): void
    {
        Setting::set('vip_acompte_pct', '30');
        $gerer = app(GererVoyageGroupe::class);
        $g = $gerer->demander($this->client, $this->donneesGroupe(), null);
        $gerer->envoyerDevis($g, 300000, 1, null, $this->admin);
        $gerer->accepterDevis($g->fresh());

        $intrus = User::factory()->create(['role' => 'client', 'actif' => true]);
        try {
            $gerer->creerPaiement($g->fresh(), $intrus);
            $this->fail('Un autre compte ne doit pas payer ce voyage.');
        } catch (ValidationException) {
        }

        $acompte = $gerer->creerPaiement($g->fresh(), $this->client, 'acompte');
        $this->assertSame([90000, 'acompte'], [$acompte->montant, $acompte->nature_paiement]);
        app(ValidatePayment::class)->handle(app(SubmitPaymentProof::class)->handle($acompte, 90000, 'T_ACOMPTEG1', UploadedFile::fake()->image('a.jpg')), $this->admin);

        $g->refresh();
        $this->assertSame(StatutVoyageGroupe::Confirme, $g->statut);
        $this->assertSame(210000, $g->resteAPayer());
        $solde = $gerer->creerPaiement($g, $this->client);
        $this->assertSame([210000, 'solde'], [$solde->montant, $solde->nature_paiement]);

        // Le client ne peut plus annuler seul ; l'équipe peut, et l'argent reçu est à rembourser.
        try {
            $gerer->annuler($g, null, null, parClient: true);
            $this->fail('Annulation par le client acceptée après paiement.');
        } catch (ValidationException) {
        }
        $gerer->annuler($g->fresh(), $this->admin, 'Route coupée');
        $this->assertSame(StatutVoyageGroupe::Annule, $g->fresh()->statut);
        $this->assertTrue($acompte->fresh()->remboursement_a_faire);
        $this->assertSame(ReservationStatus::Annulee, $solde->fresh()->statut);
    }

    public function test_affectation_refuse_les_conflits_avec_le_transport_prive_et_entre_groupes(): void
    {
        $gerer = app(GererVoyageGroupe::class);
        $g = $gerer->demander(null, $this->donneesGroupe(['nb_personnes' => 90]), '10.0.0.2');

        // Capacité insuffisante, puis doublon.
        foreach ([[['vehicule_id' => $this->car->id]], [['vehicule_id' => $this->car->id], ['vehicule_id' => $this->car->id]]] as $lignes) {
            try {
                $gerer->affecter($g, $lignes, $this->admin);
                $this->fail('Affectation incorrecte acceptée.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('affectations', $e->errors());
            }
        }

        $gerer->affecter($g, [
            ['vehicule_id' => $this->car->id, 'conducteur_id' => $this->chauffeur->id, 'note' => 'Car n°1'],
            ['vehicule_id' => $this->minicar->id, 'conducteur_id' => null, 'note' => null],
        ], $this->admin);
        $this->assertSame(2, $g->affectations()->count());
        $this->assertSame(2, $g->fresh()->nb_vehicules);

        // Un autre groupe aux mêmes dates ne peut pas prendre le même car ni le même chauffeur.
        $autre = $gerer->demander(null, $this->donneesGroupe(['nb_personnes' => 20, 'aller_at' => now()->addDays(11)->setTime(8, 0)->toDateTimeString(), 'aller_retour' => false, 'retour_at' => null]), '10.0.0.3');
        try {
            $gerer->affecter($autre, [['vehicule_id' => $this->car->id, 'conducteur_id' => $this->chauffeur->id]], $this->admin);
            $this->fail('Conflit non détecté.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString($g->ref, $e->errors()['affectations'][0]);
        }

        // Le transport privé voit aussi le car pris par le groupe.
        $berline = CategorieVip::create(['nom' => 'Car VIP', 'places_max' => 70, 'mode_tarif' => 'devis', 'actif' => true]);
        $vip = ReservationVip::create(['ref' => 'VIP-TEST01', 'user_id' => $this->client->id, 'categorie_vip_id' => $berline->id, 'commune_depart' => 'Cocody',
            'destination' => 'Plateau', 'depart_at' => now()->addDays(10)->setTime(12, 0), 'aller_retour' => false, 'nb_personnes' => 10,
            'contact_nom' => 'X', 'contact_tel' => '0700000000', 'statut' => 'attente_confirmation']);
        $this->expectException(ValidationException::class);
        app(GererReservationVip::class)->affecter($vip, $this->car->id, null, $this->admin);
    }

    public function test_back_office_affecter_confirmer_hors_ligne_et_terminer(): void
    {
        $gerer = app(GererVoyageGroupe::class);
        $g = $gerer->demander(null, $this->donneesGroupe(['nb_personnes' => 50]), '10.0.0.4');
        $gerer->envoyerDevis($g, 380000, 1, null, $this->admin);

        $this->actingAs($this->admin);
        $this->get(VoyageGroupeResource::getUrl())->assertOk()->assertSee($g->ref);

        Livewire::test(ManageVoyagesGroupe::class)
            ->callTableAction('affecter', $g, ['affectations' => [['vehicule_id' => $this->car->id, 'conducteur_id' => $this->chauffeur->id, 'note' => 'Car n°1']]])
            ->assertHasNoTableActionErrors()
            ->callTableAction('confirmer', $g->fresh(), ['note' => 'Virement reçu'])
            ->assertHasNoTableActionErrors();
        $this->assertSame(StatutVoyageGroupe::Confirme, $g->fresh()->statut);

        Livewire::test(ManageVoyagesGroupe::class)->callTableAction('terminer', $g->fresh())->assertHasNoTableActionErrors();
        $this->assertSame(StatutVoyageGroupe::Termine, $g->fresh()->statut);

        auth()->logout();
        $this->get($g->urlSuivi())->assertOk()->assertSee('Koffi Chauffeur')->assertSee('Car 70');
    }

    // ---------- Transport régulier ----------

    public function test_demande_transport_scolaire_puis_devis_acceptation_et_contrat(): void
    {
        Livewire::test(DemandeRegulier::class)
            ->assertSet('offre', 'scolaire')->assertSet('type_client', 'ecole')
            ->set('etablissement', 'Groupe scolaire Les Lauriers')->set('commune_etablissement', 'Cocody')
            ->set('zones', ['Yopougon'])->set('autres_zones', 'Riviera, Angré')
            ->set('effectif', 120)->set('date_debut', now()->addMonth()->toDateString())
            ->set('contact_nom', 'M. Traoré')->set('contact_tel', '0707070707')->set('contact_email', 'direction@lauriers.test')
            ->call('envoyer')->assertHasNoErrors()->assertRedirect();

        $t = TransportRegulier::sole();
        $this->assertSame(StatutTransportRegulier::Demande, $t->statut);
        $this->assertSame(['Yopougon', 'Riviera', 'Angré'], $t->zones);
        $this->assertSame(['lun', 'mar', 'mer', 'jeu', 'ven'], $t->jours);
        $this->assertSame('du lundi au vendredi', $t->libelleJours());
        Mail::assertSent(InfoDossierTransport::class, fn ($m) => $m->hasTo('direction@lauriers.test'));

        Livewire::actingAs($this->admin)->test(ManageTransportsReguliers::class)
            ->assertCanSeeTableRecords([$t])
            ->callTableAction('devis', $t, ['prix' => 2500000, 'nb_vehicules' => 3, 'date_debut' => now()->addMonth()->toDateString(), 'date_fin' => now()->addMonths(10)->toDateString(), 'message' => '3 circuits'])
            ->assertHasNoTableActionErrors();
        $this->assertSame([StatutTransportRegulier::DevisEnvoye, 2500000, 3], [$t->fresh()->statut, $t->fresh()->prix_mensuel, $t->fresh()->nb_vehicules]);

        auth()->logout();
        Livewire::test(SuiviRegulier::class, ['transportRegulier' => $t->fresh()])->assertSee('2 500 000')->call('accepterDevis');
        $this->assertSame(StatutTransportRegulier::Accepte, $t->fresh()->statut);

        Livewire::actingAs($this->admin)->test(ManageTransportsReguliers::class)
            ->callTableAction('demarrer', $t->fresh(), ['date_debut' => now()->addMonth()->toDateString()])
            ->assertHasNoTableActionErrors()
            ->callTableAction('affecter', $t->fresh(), ['affectations' => [
                ['vehicule_id' => $this->car->id, 'conducteur_id' => $this->chauffeur->id, 'note' => 'Circuit Yopougon'],
                ['vehicule_id' => $this->minicar->id, 'conducteur_id' => null, 'note' => 'Circuit Riviera'],
            ]])
            ->assertHasNoTableActionErrors();
        $t->refresh();
        $this->assertSame(StatutTransportRegulier::EnCours, $t->statut);
        $this->assertSame(2, $t->affectations()->count());

        // Le client ne peut plus annuler seul un contrat en cours.
        try {
            app(GererTransportRegulier::class)->annuler($t, null, null, parClient: true);
            $this->fail('Annulation client d’un contrat en cours acceptée.');
        } catch (ValidationException) {
        }

        auth()->logout();
        $this->get($t->urlSuivi())->assertOk()->assertSee('Circuit Yopougon')->assertSee('Koffi Chauffeur')->assertSee('noindex, nofollow', false);
        $this->get('/transport-regulier/suivi/inconnu')->assertNotFound();
    }

    public function test_page_personnel_et_regles_du_formulaire(): void
    {
        $this->get('/transport-du-personnel')->assertOk();
        Livewire::test(DemandeRegulier::class)->call('envoyer')
            ->assertHasErrors(['etablissement', 'commune_etablissement', 'effectif', 'date_debut', 'contact_nom', 'contact_tel', 'contact_email']);

        Livewire::test(DemandeRegulier::class)
            ->set('etablissement', 'Société ABC')->set('commune_etablissement', 'Plateau')->set('zones', [])->set('effectif', 40)
            ->set('date_debut', now()->addWeek()->toDateString())->set('contact_nom', 'RH')->set('contact_tel', '0707070707')->set('contact_email', 'rh@abc.test')
            ->call('envoyer')->assertHasErrors(['zones']);
        $this->assertSame(0, TransportRegulier::count());

        $t = app(GererTransportRegulier::class)->demander($this->client, $this->donneesRegulier(['type_client' => 'entreprise']), null);
        $this->actingAs($this->client)->get(route('reservations.index'))->assertSee('Transport régulier · Groupe scolaire Les Lauriers');
        Livewire::test(SuiviRegulier::class, ['transportRegulier' => $t])->call('annuler');
        $this->assertSame(StatutTransportRegulier::Annule, $t->fresh()->statut);
    }
}
