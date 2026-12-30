<?php

namespace Tests\Feature;

use App\Filament\Pages\TesterEmails;
use App\Filament\Resources\Messages\Pages\ManageMessages;
use App\Filament\Resources\VoyagesGroupe\Pages\ManageVoyagesGroupe;
use App\Livewire\Pages\CompleterDemande;
use App\Models\JournalEmail;
use App\Models\Message;
use App\Models\Reservation;
use App\Models\User;
use App\Models\VoyageGroupe;
use App\Support\ExempleEmail;
use App\Support\ExemplesEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** « M'envoyer un exemple » : à l'administrateur seulement, sans rien changer chez le client. */
class Lot53ExemplesEmailsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true, 'email' => 'patron@example.test']);
    }

    /** E-mails vraiment partis (transport « array »). */
    private function partis(): \Illuminate\Support\Collection
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage());
    }

    private function demande(): Message
    {
        return Message::create(['type' => 'organisateur', 'nom' => 'Awa Koné', 'email' => 'awa@exemple.test', 'evenement' => 'Ensemble', 'date_evenement' => today()->addDays(3),
            'lieu' => 'Assinie', 'type_trajet' => 'aller_retour', 'participants' => 6, 'message' => 'Un van', 'statut' => 'nouveau']);
    }

    public function test_chaque_email_automatique_s_affiche_et_part_a_l_administrateur(): void
    {
        $this->actingAs($this->admin);
        $cles = collect(ExemplesEmails::liste())->flatMap(fn ($g) => array_keys($g));
        foreach ($cles as $cle) {
            $this->assertStringContainsString('<html', ExempleEmail::html(ExemplesEmails::creer($cle), $this->admin), $cle);
            \Illuminate\Support\Facades\RateLimiter::clear('exemple-email:'.$this->admin->id);
            $this->assertTrue(ExempleEmail::envoyer(ExemplesEmails::creer($cle), $this->admin), $cle);
        }
        $this->assertCount($cles->count(), $this->partis());
        foreach ($this->partis() as $i => $m) {
            $this->assertSame(['patron@example.test'], array_map(fn ($a) => $a->getAddress(), [...$m->getTo(), ...$m->getCc(), ...$m->getBcc()]), $cles[$i]);
            $this->assertStringStartsWith('[Exemple] ', $m->getSubject());
            $corps = $m->getHtmlBody().$m->getTextBody();
            $this->assertDoesNotMatchRegularExpression('/signature(=|%3D)/i', $corps, $cles[$i]);
            $this->assertStringNotContainsString('CT-EXEMPLE/', $corps, $cles[$i]);
        }
        // Rien d'inventé n'entre dans la base ; seul le suivi des e-mails garde une trace.
        $this->assertSame([0, 0, 0, 1], [Reservation::count(), Message::count(), VoyageGroupe::count(), User::count()]);
        $this->assertSame($cles->count(), JournalEmail::count());
    }

    /** La fin du message ne reste pas décalée sous le dernier tiret. */
    public function test_la_liste_du_message_se_ferme(): void
    {
        $h = (new \App\Mail\ReponseMessage($this->demande(), 'Re', "Bonjour,\n- Un\n- Deux\nSuite <b>x</b>\n\n    Fin", true))->render();
        $this->assertMatchesRegularExpression('#<li[^>]*>Deux</li>\s*</ul>\s*<p[^>]*>Suite &lt;b&gt;x&lt;/b&gt;<br>\s*</p>\s*<p[^>]*>Fin#', $h);
    }

    public function test_la_page_montre_et_envoie(): void
    {
        $p = Livewire::actingAs($this->admin)->test(TesterEmails::class)->assertOk()->assertSee('patron@example.test');
        $p->mountAction('voir', ['cle' => 'infos'])->assertSet('apercuHtml', fn ($h) => str_contains($h, 'Compléter ma demande'));
        $p->unmountAction()->callAction('recevoir', arguments: ['cle' => 'billets'])->assertNotified();
        $this->assertCount(2, $this->partis()->sole()->getAttachments());

        $client = User::factory()->create();
        $this->actingAs($client)->get('/admin/tester-les-emails')->assertForbidden();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        ExempleEmail::envoyer(ExemplesEmails::creer('code'), $client);
    }

    public function test_demander_les_infos_exemple_puis_vrai_envoi(): void
    {
        $m = $this->demande();
        $p = Livewire::actingAs($this->admin)->test(ManageMessages::class);
        $p->mountTableAction('infos', $m)->setTableActionData(['sujet' => 'Votre sortie', 'texte' => 'Texte changé par moi'])
            ->callMountedTableAction(['exemple' => true])->assertSet('mountedActions', fn ($a) => count($a) === 1);

        $e = $this->partis()->sole();
        $this->assertSame('patron@example.test', $e->getTo()[0]->getAddress());
        $this->assertSame('[Exemple] Votre sortie', $e->getSubject());
        $this->assertStringContainsString('Texte changé par moi', $e->getHtmlBody());
        $this->assertSame('nouveau', $m->fresh()->statut);

        // Le bouton de l'exemple ouvre la vraie page, sans enregistrer.
        preg_match('#https?://[^"]+/completer\?[^"]+#', $e->getHtmlBody(), $lien);
        $lien = html_entity_decode($lien[0]);
        $this->assertStringContainsString('exemple=1', $lien);
        $this->get($lien)->assertOk()->assertSee('Rien n’est enregistré');
        $this->get(str_replace('exemple=1', 'exemple=0', $lien))->assertForbidden();
        Livewire::withQueryParams(['exemple' => 1])->test(CompleterDemande::class, ['message' => $m])->assertSet('exemple', true)
            ->set('type_evenement', 'sortie')->set('date_evenement', today()->addDays(3)->toDateString())->set('lieu', 'Assinie')->set('participants', '6')
            ->set('heure_depart', '08:00')->set('heure_retour', '18:00')->set('points_ramassage', 'Cocody')->call('enregistrer')->assertHasNoErrors()->assertSet('envoye', true);
        $this->assertNull($m->fresh()->complete_at);
        $this->assertNull($m->fresh()->heure_depart);

        // Le vrai envoi, depuis la même fenêtre, garde son lien et son objet.
        $p->callMountedTableAction()->assertHasNoTableActionErrors();
        $vrai = $this->partis()->last();
        $this->assertSame(['awa@exemple.test', 'Votre sortie'], [$vrai->getTo()[0]->getAddress(), $vrai->getSubject()]);
        $this->assertStringContainsString('signature=', $vrai->getHtmlBody());
        $this->assertStringNotContainsString('exemple=1', $vrai->getHtmlBody());
        $this->assertSame('en_cours', $m->fresh()->statut);
    }

    public function test_exemple_de_devis_sans_changer_le_dossier(): void
    {
        $g = VoyageGroupe::create(['ref' => 'GRP-1', 'jeton' => 'secret-du-client-123', 'ville_depart' => 'Abidjan', 'ville_arrivee' => 'Bouaké', 'aller_retour' => false, 'aller_at' => now()->addDays(9),
            'nb_personnes' => 40, 'contact_nom' => 'Awa', 'contact_tel' => '0700000000', 'contact_email' => 'awa@exemple.test', 'statut' => 'demande']);
        $p = Livewire::actingAs($this->admin)->test(ManageVoyagesGroupe::class);
        $p->mountTableAction('devis', $g)->setTableActionData(['prix' => 250000, 'nb_vehicules' => 1, 'message' => 'Péage compris'])->callMountedTableAction(['exemple' => true])->assertSet('mountedActions', fn ($a) => count($a) === 1);

        $e = $this->partis()->sole();
        $this->assertSame('patron@example.test', $e->getTo()[0]->getAddress());
        $this->assertStringContainsString('Péage compris', $e->getHtmlBody());
        $this->assertStringNotContainsString('secret-du-client-123', $e->getHtmlBody().$e->getTextBody());
        $this->assertSame(['demande', null], [$g->fresh()->statut->value, $g->fresh()->prix_final]);

        $p->callMountedTableAction()->assertHasNoTableActionErrors();
        $this->assertSame(['devis_envoye', 250000], [$g->fresh()->statut->value, $g->fresh()->prix_final]);
        $vrai = $this->partis()->last();
        $this->assertSame('awa@exemple.test', $vrai->getTo()[0]->getAddress());
        $this->assertStringContainsString('secret-du-client-123', $vrai->getHtmlBody());
    }

    /** Toutes les autres fenêtres d'envoi : exemple à l'administrateur, fenêtre ouverte, dossier intact. */
    public function test_chaque_fenetre_envoie_un_exemple(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $client = User::factory()->create(['email' => 'client@exemple.test', 'actif' => true]);
        $commun = ['contact_nom' => 'Awa', 'contact_tel' => '0700000000', 'contact_email' => 'client@exemple.test'];
        $cat = \App\Models\CategorieVip::first() ?? \App\Models\CategorieVip::create(['nom' => 'Berline', 'places_max' => 4, 'actif' => true]);
        $vip = \App\Models\ReservationVip::create([...$commun, 'ref' => 'VIP-1', 'user_id' => $client->id, 'categorie_vip_id' => $cat->id, 'commune_depart' => 'Cocody', 'destination' => 'Plateau', 'depart_at' => now()->addDays(9), 'aller_retour' => false, 'nb_personnes' => 2, 'statut' => 'demande'])->fresh();
        $reg = \App\Models\TransportRegulier::create([...$commun, 'ref' => 'TRP-1', 'jeton' => 'secret-regulier-123', 'type_client' => 'entreprise', 'etablissement' => 'Usine', 'commune_etablissement' => 'Yopougon', 'effectif' => 30, 'date_debut' => today()->addMonth(), 'statut' => 'demande'])->fresh();
        $grp = VoyageGroupe::create([...$commun, 'ref' => 'GRP-2', 'jeton' => 'secret-groupe-123', 'ville_depart' => 'Abidjan', 'ville_arrivee' => 'Bouaké', 'aller_retour' => false, 'aller_at' => now()->addDays(9), 'nb_personnes' => 40, 'statut' => 'demande'])->fresh();
        $r = Reservation::create(['ref' => 'CT-1', 'user_id' => $client->id, 'type' => 'transport', 'quantite' => 1, 'prix_unitaire' => 3500, 'montant' => 3500, 'statut' => 'annulee', 'remboursement_a_faire' => true])->fresh();
        $v = Reservation::create(['ref' => 'CT-2', 'user_id' => $client->id, 'type' => 'transport', 'quantite' => 1, 'prix_unitaire' => 3500, 'montant' => 3500, 'statut' => 'en_verification'])->fresh();
        $pay = $v->paiements()->create(['transaction_id' => 'T1', 'montant_declare' => 3500, 'montant_attendu' => 3500, 'quantite_deduite' => 1, 'controle' => 'conforme', 'capture_path' => 'x', 'capture_hash' => 'x', 'statut' => 'en_verification'])->fresh();
        $avant = fn () => collect([$vip, $reg, $grp, $r, $v, $pay])->map(fn ($m) => $m->fresh()->getAttributes())->all();
        $etat = $avant();

        $this->actingAs($this->admin);
        $vus = 0;
        $exemple = function (string $page, array|string $action, $dossier, array $donnees, string $attendu) use (&$vus, $avant, $etat) {
            $p = Livewire::test($page);
            $dossier ? $p->mountTableAction($action, $dossier) : $p->mountAction($action);
            $p->setActionData($donnees)->callMountedAction(['exemple' => true])->assertHasNoActionErrors();
            $this->assertNotEmpty($p->get('mountedActions'), $attendu.' : la fenêtre reste ouverte');
            $this->assertCount(++$vus, $this->partis(), $attendu);
            $m = $this->partis()->last();
            $this->assertSame('patron@example.test', $m->getTo()[0]->getAddress());
            $this->assertStringContainsString($attendu, $m->getHtmlBody());
            $this->assertDoesNotMatchRegularExpression('/signature=|secret-/', $m->getHtmlBody().$m->getTextBody());
            $this->assertEquals($etat, $avant(), $attendu.' : rien ne change');
        };
        $V = \App\Filament\Resources\ReservationsVip\Pages\ManageReservationsVip::class;
        $T = \App\Filament\Resources\TransportsReguliers\Pages\ManageTransportsReguliers::class;
        $exemple($V, 'accepter', $vip, ['prix' => 45000, 'message' => 'Note accepter'], 'Note accepter');
        $exemple($V, 'devis', $vip, ['prix' => 45000, 'message' => 'Note devis'], 'Note devis');
        $exemple($V, 'annuler', $vip, ['motif' => 'Motif prive'], 'Motif prive');
        $exemple($T, 'devis', $reg, ['prix' => 900000, 'nb_vehicules' => 2, 'date_debut' => today()->addMonth()->toDateString(), 'message' => 'Note regulier'], 'Note regulier');
        $exemple($T, 'annuler', $reg, ['motif' => 'Motif regulier'], 'Motif regulier');
        $exemple(ManageVoyagesGroupe::class, 'annuler', $grp, ['motif' => 'Motif groupe'], 'Motif groupe');
        $exemple(ManageMessages::class, 'repondre', $m = $this->demande(), ['sujet' => 'Re', 'texte' => 'Note reponse', 'statut' => 'traite'], 'Note reponse');
        $this->assertSame('nouveau', $m->fresh()->statut);
        $exemple(\App\Filament\Resources\Paiements\Pages\ManagePaiements::class, ['verifier', 'refuser'], $pay, ['motif' => 'Motif refus'], 'Motif refus');
        $exemple(\App\Filament\Pages\Remboursements::class, 'demander', null, ['clients' => [$r->id], 'texte' => 'Note remboursement'], 'Note remboursement');
        $this->assertNotSame('Note remboursement', \App\Support\EnvoiRemboursements::texte());
    }

    public function test_les_exemples_sont_limites_par_heure(): void
    {
        $this->actingAs($this->admin);
        for ($i = 0; $i < 40; $i++) {
            \Illuminate\Support\Facades\RateLimiter::hit('exemple-email:'.$this->admin->id, 3600);
        }
        $this->assertFalse(ExempleEmail::envoyer(ExemplesEmails::creer('code'), $this->admin));
        $this->assertCount(0, $this->partis());
        $this->get(route('email.exemple'))->assertOk()->assertSee('Rien n’a été enregistré');
    }
}
