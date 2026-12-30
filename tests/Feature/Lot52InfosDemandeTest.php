<?php

namespace Tests\Feature;

use App\Actions\Messages\RepondreMessage;
use App\Filament\Resources\Messages\Pages\ManageMessages;
use App\Livewire\Pages\CompleterDemande;
use App\Livewire\Pages\Organisateurs;
use App\Mail\NouveauMessage;
use App\Mail\ReponseMessage;
use App\Models\Message;
use App\Models\User;
use App\Support\DemandeTransport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** Demande de devis : horaires, ramassage, déroulement, et lien pour compléter une demande déjà reçue. */
class Lot52InfosDemandeTest extends TestCase
{
    use RefreshDatabase;

    private function ancienne(array $plus = []): Message
    {
        return Message::create([
            'type' => 'organisateur', 'nom' => 'Awa Koné', 'email' => 'awa@exemple.test', 'tel' => '0700000000', 'evenement' => 'Ensemble',
            'date_evenement' => today()->addDays(2), 'lieu' => 'Assinie', 'type_trajet' => 'aller_retour', 'participants' => 6, 'budget' => 50000,
            'message' => 'Un van pour 6 personnes', 'statut' => 'nouveau', ...$plus,
        ]);
    }

    /** Ouvre la page par son lien, comme le client. */
    private function ouvrir(Message $m)
    {
        $this->get(DemandeTransport::lien($m))->assertOk();

        return Livewire::test(CompleterDemande::class, ['message' => $m]);
    }

    public function test_le_formulaire_demande_horaires_et_ramassage(): void
    {
        Mail::fake();
        $f = Livewire::test(Organisateurs::class)->set('nom', 'Awa')->set('email', 'awa@exemple.test')->set('tel', '0700000000')->set('evenement', 'Sortie')
            ->call('envoyer')->assertHasErrors(['type_evenement', 'date_evenement', 'lieu', 'participants', 'heure_depart', 'heure_retour', 'arrets.0.lieu']);

        $jour = today()->addDays(5)->toDateString();
        $f->set('type_evenement', 'sortie')->set('date_evenement', $jour)->set('lieu', 'Assinie')->set('participants', '6')->set('arrets.0.lieu', 'Cocody')
            ->set('heure_depart', '20:00')->set('heure_retour', '03:00')->call('envoyer')->assertHasErrors('heure_retour');   // après minuit : il faut la date du lendemain
        $f->set('date_retour', today()->addDays(6)->toDateString())->set('deroulement', '<script>alert(1)</script>Journée à la plage')->call('envoyer')->assertHasNoErrors()->assertSet('envoye', true);

        $m = Message::sole();
        $this->assertSame(['sortie', '20:00', '03:00', 'Cocody'], [$m->type_evenement, $m->heure_depart, $m->heure_retour, $m->points_ramassage]);
        $this->assertStringNotContainsString('<script', $m->deroulement);
        $this->assertSame([], DemandeTransport::manquants($m));
    }

    public function test_l_equipe_demande_les_infos_et_le_client_complete(): void
    {
        Mail::fake();
        $m = $this->ancienne();
        $this->assertSame(['type_evenement', 'points_ramassage', 'heure_depart', 'heure_retour', 'deroulement'], array_keys(DemandeTransport::manquants($m)));

        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->actingAs($admin);
        Livewire::test(ManageMessages::class)->assertOk()->loadTable()->assertSee('Infos à demander')
            ->assertTableActionVisible('infosWhatsapp', $m)
            ->callTableAction('infos', $m)->assertHasNoTableActionErrors();
        Mail::assertSent(ReponseMessage::class, function ($mail) {
            $html = $mail->render();

            return $mail->hasTo('awa@exemple.test') && str_contains($html, 'points de ramassage') && str_contains($html, 'Compléter ma demande') && str_contains($html, '/completer?') && str_contains($html, 'dès aujourd');
        });
        $this->assertSame('en_cours', $m->fresh()->statut);
        auth()->logout();

        $this->get(DemandeTransport::lien($m))->assertOk()->assertSee('Complétez votre demande')->assertDontSee('awa@exemple.test')->assertDontSee('0700000000')->assertSee('noindex', false);
        $this->ouvrir($m)->assertSet('lieu', 'Assinie')->assertSet('participants', '6')
            ->set('type_evenement', 'anniversaire')->set('arrets.0.lieu', 'Cocody, Saint-Jean')->set('heure_depart', '08:00')->set('heure_retour', '18:00')
            ->set('participants', '8')->set('deroulement', 'Déjeuner puis plage')->call('enregistrer')->assertHasNoErrors()->assertSet('envoye', true);

        $m->refresh();
        $this->assertSame('nouveau', $m->statut);
        $this->assertNotNull($m->complete_at);
        $this->assertSame('Un van pour 6 personnes', $m->message);
        $this->assertStringContainsString('Personnes : 8 (avant : 6)', $m->reponses[1]['texte']);
        Mail::assertSent(NouveauMessage::class, fn ($mail) => $mail->complete && str_contains($mail->render(), 'Départ à 08h00'));

        $modele = RepondreMessage::modele($m);
        $this->assertStringContainsString('Cocody, Saint-Jean vers Assinie', $modele);
        $this->assertStringContainsString('Prix total', $modele);
        $this->actingAs($admin);
        Livewire::test(ManageMessages::class)->loadTable()->assertTableActionHidden('infos', $m)->assertSee('Complétée par le client')->mountTableAction('edit', $m)->assertMountedActionModalSee('Cocody, Saint-Jean');
    }

    public function test_plusieurs_points_de_ramassage_avec_le_nombre_de_personnes(): void
    {
        Mail::fake();
        // Ancienne demande : deux quartiers en texte libre, sans nombre. On demande seulement la répartition.
        $m = $this->ancienne(['participants' => 3, 'type_evenement' => 'sortie', 'heure_depart' => '08:00', 'heure_retour' => '18:00', 'deroulement' => 'Plage', 'points_ramassage' => "Cocody\r\nBingerville, mairie"]);
        $this->assertSame(['points_ramassage' => 'Combien de personnes montent à chaque point de ramassage ?'], DemandeTransport::manquants($m));

        $f = $this->ouvrir($m)->assertSet('arrets', [['lieu' => 'Cocody', 'nb' => ''], ['lieu' => 'Bingerville, mairie', 'nb' => '']])
            ->set('arrets.0.nb', '1')->set('arrets.1.nb', '1')
            ->call('ajouterArret')->call('enregistrer')->assertHasErrors('arrets.2.lieu')
            ->set('arrets.2.lieu', 'Marcory <script>alert(1)</script>')->set('arrets.2.nb', '5')->call('enregistrer')->assertHasErrors('arrets')
            ->set('arrets.2.nb', '-1')->call('enregistrer')->assertHasErrors('arrets.2.nb');
        $this->assertNull($m->fresh()->complete_at);
        $f->set('arrets.2.nb', '1')->call('enregistrer')->assertHasNoErrors()->assertSet('envoye', true);

        $m->refresh();
        $this->assertSame("Cocody : 1 personne\nBingerville, mairie : 1 personne\nMarcory alert(1) : 1 personne", $m->points_ramassage);
        $this->assertSame([], DemandeTransport::manquants($m));
        $modele = RepondreMessage::modele($m);
        $this->assertStringContainsString('3 points de ramassage vers Assinie', $modele);
        $this->assertStringContainsString('- Ramassage : Cocody : 1 personne ; Bingerville, mairie : 1 personne', $modele);
        Mail::assertSent(NouveauMessage::class, fn ($mail) => str_contains($mail->render(), 'Cocody : 1 personne ; Bingerville'));

        // La page rouverte retrouve chaque ligne ; en retirer une garde les autres.
        $this->ouvrir($m)->assertSet('arrets.2.nb', '1')->call('retirerArret', 0)->assertSet('arrets.0', ['lieu' => 'Bingerville, mairie', 'nb' => '1'])
            ->call('retirerArret', 0)->call('retirerArret', 0)->assertCount('arrets', 1);
    }

    public function test_le_lien_est_protege_et_ferme_quand_la_demande_est_finie(): void
    {
        $m = $this->ancienne();
        $autre = $this->ancienne(['nom' => 'Yao']);
        $this->get('/demande/'.$m->id.'/completer')->assertForbidden()->assertSee('Ce lien n’est plus valide');
        $this->get(str_replace('/demande/'.$m->id.'/', '/demande/'.$autre->id.'/', DemandeTransport::lien($m)))->assertForbidden();
        $lien = DemandeTransport::lien($m);
        $this->travel(DemandeTransport::JOURS_LIEN + 1)->days();
        $this->get($lien)->assertForbidden();
        $this->travelBack();

        $page = $this->ouvrir($m);
        $m->update(['statut' => 'traite']);
        $page->set('lieu', 'Bassam')->call('enregistrer')->assertSee('Cette demande est fermée');
        $this->assertSame('Assinie', $m->fresh()->lieu);
    }
}
