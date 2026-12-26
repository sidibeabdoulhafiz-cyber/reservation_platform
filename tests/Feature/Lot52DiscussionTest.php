<?php

namespace Tests\Feature;

use App\Livewire\Controle\Discussions;
use App\Models\Alerte;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\MessageVoyage;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use App\Support\Discussion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Lot52DiscussionTest extends TestCase
{
    use RefreshDatabase;

    private Depart $d;

    private User $agent;

    private User $awa;

    private User $yao;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $this->travelTo('2027-10-01 10:00');
        $this->agent = User::factory()->create(['name' => 'Koffi Agent', 'role' => 'controleur', 'actif' => true, 'tel' => '0711111111']);
        $this->d = $this->depart($this->agent);
        $this->awa = $this->client('Awa Koné', $this->d);
        $this->yao = $this->client('Yao Kouassi', $this->d);
    }

    private function depart(?User $agent): Depart
    {
        $z = Zone::firstOrCreate(['nom' => 'Abobo'], ['slug' => 'abobo', 'ville' => 'Abidjan', 'actif' => true]);
        $v = Vehicule::create(['nom' => 'Car '.uniqid(), 'capacite' => 20, 'actif' => true]);
        $e = Evenement::firstOrCreate(['slug' => 'concert'], ['titre' => 'Concert', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => '2027-10-02 20:00', 'statut' => 'publie']);
        $d = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'commune_depart' => 'Abobo', 'depart_at' => '2027-10-02 18:00', 'places_total' => 20, 'places_reservees' => 2, 'max_par_commande' => 10, 'statut' => 'ouvert', 'controleur_id' => $agent?->id]);
        $d->tarifs()->create(['zone_id' => $z->id, 'prix' => 3500, 'ordre' => 1, 'actif' => true, 'heure_ramassage' => '18:00', 'point_rdv' => 'Mairie']);

        return $d;
    }

    private function client(string $nom, Depart $d, string $statut = 'payee'): User
    {
        $u = User::factory()->create(['name' => $nom, 'role' => 'client', 'actif' => true, 'tel' => '0700000001']);
        Reservation::create(['ref' => 'CT'.strtoupper(uniqid()), 'user_id' => $u->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => Zone::first()->id, 'quantite' => 1, 'prix_unitaire' => 3500, 'montant' => 3500, 'statut' => $statut]);

        return $u;
    }

    private function ecrire(User $qui, User $client, string $texte, ?string $uuid = null, ?Depart $d = null): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($qui)->postJson(route('discussion.messages', [$d ?? $this->d, $client]), ['texte' => $texte, 'uuid' => $uuid ?? bin2hex(random_bytes(16))]);
    }

    private function lire(User $qui, User $client, int $apres = 0, array $plus = []): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($qui)->getJson(route('discussion.messages', [$this->d, $client, 'apres' => $apres] + $plus));
    }

    public function test_echange_avec_double_coche_et_compteurs(): void
    {
        $this->actingAs($this->awa)->get(route('trajet'))->assertOk()->assertSee('Écrire à l’agent de bord');
        $id = $this->ecrire($this->awa, $this->awa, 'Je suis à la mairie')->assertOk()->assertJsonPath('message.cote', 'moi')->json('message.id');
        $this->assertSame(0, $this->lire($this->awa, $this->awa)->json('lu'));
        $this->assertSame(1, Discussion::nonLusAgent($this->agent));
        $this->assertDatabaseHas('alertes', ['user_id' => $this->agent->id, 'titre' => 'Awa Koné', 'texte' => 'Je suis à la mairie']);

        Livewire::actingAs($this->agent)->test(Discussions::class)->assertSeeInOrder(['Awa Koné', 'Je suis à la mairie', 'Yao Kouassi']);
        $this->actingAs($this->agent)->get(route('controle.discussion', [$this->d, $this->awa]))->assertOk()->assertSee('Awa Koné');
        $this->assertSame(0, Discussion::nonLusAgent($this->agent));
        $this->assertSame(0, Alerte::where('user_id', $this->agent->id)->whereNull('lu_at')->count());
        $this->assertSame($id, $this->lire($this->awa, $this->awa)->json('lu'), 'double coche');

        $this->ecrire($this->agent, $this->awa, 'Nous arrivons')->assertOk();
        $this->assertSame(1, Discussion::nonLusClient($this->awa));
        $this->lire($this->awa, $this->awa, $id)->assertOk()->assertJsonFragment(['texte' => 'Nous arrivons', 'cote' => 'autre', 'auteur' => 'Agent de bord']);
        $this->assertSame(0, Discussion::nonLusClient($this->awa));
    }

    public function test_chaque_discussion_est_privee(): void
    {
        $this->ecrire($this->awa, $this->awa, 'Secret')->assertOk();
        $this->lire($this->yao, $this->awa)->assertNotFound();
        $this->ecrire($this->yao, $this->awa, 'x')->assertNotFound();
        $this->actingAs($this->yao)->get(route('controle.discussion', [$this->d, $this->awa]))->assertNotFound();
        $this->actingAs($this->yao)->get(route('controle.discussions'))->assertForbidden();
        $this->actingAs($this->yao)->get(route('discussion', $this->d))->assertOk()->assertDontSee('Secret');

        $autreAgent = User::factory()->create(['role' => 'controleur', 'actif' => true]);
        $this->lire($autreAgent, $this->awa)->assertNotFound();
        $impaye = $this->client('Non payé', $this->d, 'a_payer');
        $this->ecrire($impaye, $impaye, 'x')->assertNotFound();
        $etranger = User::factory()->create(['role' => 'client', 'actif' => true]);
        $this->lire($this->agent, $etranger)->assertNotFound();
        $this->app['auth']->forgetGuards();
        $this->getJson(route('discussion.messages', [$this->d, $this->awa]))->assertUnauthorized();
    }

    public function test_un_message_renvoye_n_est_pas_double_et_un_numero_vole_ne_revele_rien(): void
    {
        $uuid = bin2hex(random_bytes(16));
        $this->ecrire($this->awa, $this->awa, 'Une fois', $uuid)->assertOk();
        $this->ecrire($this->awa, $this->awa, 'Une fois', $uuid)->assertOk();
        $this->assertSame(1, MessageVoyage::count());
        $this->ecrire($this->yao, $this->yao, 'Autre', $uuid)->assertOk()->assertJsonPath('message.texte', 'Autre');
        $this->ecrire($this->agent, $this->awa, 'A', $uuid)->assertOk();
        $this->ecrire($this->agent, $this->yao, 'B', $uuid)->assertConflict();
        $this->ecrire($this->awa, $this->awa, '   ')->assertUnprocessable();
        $this->ecrire($this->awa, $this->awa, str_repeat('a', 1001))->assertUnprocessable();
    }

    public function test_message_a_tous_dans_chaque_discussion_privee(): void
    {
        $c = Livewire::actingAs($this->agent)->test(Discussions::class)->set('texte', 'Le car est là')->call('envoyerATous')->assertHasNoErrors()->assertSee('Message envoyé à 2 clients.');
        $this->assertSame(2, MessageVoyage::where('a_tous', true)->count());
        $this->assertSame(2, Alerte::where('texte', 'Le car est là')->count());
        $this->actingAs($this->yao)->get(route('discussion', $this->d))->assertOk()->assertSee('Le car est l');
        Livewire::actingAs($this->agent)->test(Discussions::class)->set('texte', ' ')->call('envoyerATous')->assertHasErrors('texte');
    }

    public function test_messages_prets_de_l_agent_jamais_montres_au_client(): void
    {
        $this->actingAs($this->agent)->get(route('controle.discussion', [$this->d, $this->awa]))->assertOk()
            ->assertSee('data-prets', false)->assertSee('Bonjour, votre rendez-vous : Abobo · Mairie · 18h00.')->assertSee('je suis Koffi, votre agent de bord pour « Concert »')
            ->assertDontSee('Heure du retour');
        Livewire::actingAs($this->agent)->test(Discussions::class)->assertSee('Messages prêts')->assertSee('Le car est là')->assertDontSee('Dernier appel');
        $this->actingAs($this->awa)->get(route('discussion', $this->d))->assertOk()->assertDontSee('data-prets', false);

        $this->d->update(['retour_at' => '2027-10-03 01:30']);
        foreach ([true, false] as $aTous) {
            $listes = \App\Support\MessagesAgent::pour($this->d->fresh(), $this->agent, null, $aTous);
            $this->assertSame('Le car du retour part dimanche 3 octobre à 01h30 (lieu : Stade). Soyez là 10 minutes avant, avec votre billet.', $listes['Pour le retour']['Heure du retour']);
            foreach (array_merge(...array_values($listes)) as $nom => $texte) {
                $this->assertLessThanOrEqual(300, mb_strlen($texte), $nom);
                $this->assertStringNotContainsString('…', $texte);
            }
        }
    }

    public function test_sans_agent_les_administrateurs_recoivent_et_l_admin_ne_marque_pas_lu_a_la_place_de_l_agent(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->ecrire($this->awa, $this->awa, 'Bonjour')->assertOk();
        $this->assertSame(0, Alerte::where('user_id', $admin->id)->count());
        $this->lire($admin, $this->awa)->assertOk();
        $this->assertSame(1, Discussion::nonLusAgent($this->agent));

        $seul = $this->depart(null);
        $mia = $this->client('Mia', $seul);
        $this->ecrire($mia, $mia, 'Qui est là ?', null, $seul)->assertOk();
        $this->assertSame(1, Alerte::where('user_id', $admin->id)->count());
        $this->assertSame(1, Discussion::nonLusAgent($admin));
        $this->ecrire($admin, $mia, 'Nous', null, $seul)->assertOk();
        $this->actingAs($mia)->getJson(route('discussion.messages', [$seul, $mia]))->assertJsonFragment(['auteur' => 'Équipe CotaTrans']);
    }

    public function test_ecran_ouvert_pas_de_notification_et_ecriture_visible(): void
    {
        $this->lire($this->agent, $this->awa, 0, ['p' => 1, 'ecrit' => 1])->assertOk();
        $this->assertTrue($this->lire($this->awa, $this->awa)->json('ecrit'));
        $this->ecrire($this->awa, $this->awa, 'Vu en direct')->assertOk();
        $this->assertSame(0, Alerte::where('user_id', $this->agent->id)->count());
    }

    public function test_fin_du_voyage_reglage_et_changement_de_car(): void
    {
        $this->ecrire($this->awa, $this->awa, 'Avant')->assertOk();
        $cible = $this->depart($this->agent);
        Reservation::where('user_id', $this->awa->id)->first()->update(['depart_id' => $cible->id]);
        $this->assertSame($cible->id, MessageVoyage::first()->depart_id);
        $this->actingAs($this->awa)->get(route('discussion', $cible))->assertOk()->assertSee('Avant');

        $this->travelTo('2027-10-04 18:00');
        $this->ecrire($this->yao, $this->yao, 'Trop tard')->assertForbidden();
        $this->travelTo('2027-10-01 12:00');
        Setting::set('discussion_active', '0');
        $this->ecrire($this->yao, $this->yao, 'x')->assertNotFound();
        $this->actingAs($this->yao)->get(route('trajet'))->assertOk()->assertDontSee('Écrire à l’agent de bord');
    }

    public function test_les_anciens_messages_se_chargent_par_page(): void
    {
        foreach (range(1, 45) as $i) {
            MessageVoyage::create(['depart_id' => $this->d->id, 'client_id' => $this->awa->id, 'auteur_id' => $this->awa->id, 'de_client' => true, 'texte' => 'm'.$i, 'uuid' => 'uuid-numero-'.$i]);
        }
        $r = $this->actingAs($this->awa)->getJson(route('discussion.messages', [$this->d, $this->awa, 'avant' => 6]))->assertOk();
        $this->assertCount(5, $r->json('messages'));
        $this->assertFalse($r->json('plus'));
    }

    public function test_les_notifications_sont_proposees_au_client_et_a_l_agent(): void
    {
        config(['cotatrans.vapid.public' => 'cle', 'cotatrans.vapid.private' => 'cle']);
        $this->actingAs($this->awa)->get(route('discussion', $this->d))->assertOk()->assertSee('Soyez prévenu à chaque message')->assertSee('data-discret="0"', false);
        foreach (['controle.passagers', 'controle.discussions'] as $page) {
            $this->actingAs($this->agent)->get(route($page))->assertOk()->assertSee('Soyez prévenu à chaque message')->assertSee('data-discret="0"', false);
        }
        $this->get(route('controle.scanner'))->assertOk()->assertSee('data-discret="1"', false);
    }

    public function test_chaque_message_part_en_notification_sur_l_appareil(): void
    {
        $cles = \Minishlink\WebPush\VAPID::createVapidKeys();
        config(['cotatrans.vapid.public' => $cles['publicKey'], 'cotatrans.vapid.private' => $cles['privateKey']]);
        $envois = [];
        $pile = \GuzzleHttp\HandlerStack::create(new \GuzzleHttp\Handler\MockHandler(array_fill(0, 5, new \GuzzleHttp\Psr7\Response(201))));
        $pile->push(\GuzzleHttp\Middleware::history($envois));
        $this->app->instance('cotatrans.push.client', new \GuzzleHttp\Client(['handler' => $pile]));
        $url = 'https://web.push.apple.com/agent';
        \App\Models\PushAbonnement::create(['user_id' => $this->agent->id, 'endpoint' => $url, 'empreinte' => hash('sha256', $url), 'cle_p256dh' => \Minishlink\WebPush\VAPID::createVapidKeys()['publicKey'], 'cle_auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')]);

        $this->ecrire($this->awa, $this->awa, 'Un')->assertOk();
        $this->ecrire($this->awa, $this->awa, 'Deux')->assertOk();
        $this->assertCount(2, $envois, 'une notification par message, y compris sur iPhone');
        $this->assertSame('chat-'.$this->d->id.'-'.$this->awa->id, $envois[0]['request']->getHeaderLine('Topic'));
    }

    public function test_en_ligne_ou_pas_des_deux_cotes(): void
    {
        $etat = fn (User $qui, array $plus = []) => $this->lire($qui, $this->awa, 0, $plus)->assertOk()->json('autre');
        $this->assertSame(['la' => false, 'vu' => null, 'alerte' => false], $etat($this->awa), 'agent jamais venu');

        // L'agent ouvre la discussion : le client le voit en ligne, et l'inverse.
        $this->assertFalse($etat($this->agent, ['p' => 1, 'e' => 'ecranagent1'])['la']);
        $this->assertTrue($etat($this->awa, ['p' => 1, 'e' => 'ecranawa'])['la']);
        $this->assertTrue($etat($this->agent)['la']);

        // Il change de page : la fermeture tardive de l'ancien écran ne le fait pas passer hors ligne.
        $this->actingAs($this->agent)->get(route('presence', ['e' => 'ecranagent2']))->assertNoContent();
        $etat($this->agent, ['quitte' => 1, 'e' => 'ecranagent1']);
        $this->assertTrue($etat($this->awa)['la']);

        // Il ferme CotaTrans : hors ligne après quelques secondes, avec l'heure (pas de clignotement entre deux pages).
        $this->actingAs($this->agent)->get(route('presence', ['e' => 'ecranagent2', 'fin' => 1]))->assertNoContent();
        $this->travel(9)->seconds();
        $this->assertTrue($etat($this->awa)['la']);
        $this->travel(2)->seconds();
        $this->assertSame(['la' => false, 'vu' => 'à 10h00', 'alerte' => false], $etat($this->awa));

        // Coupure Internet : aucun signe de vie pendant une minute.
        $this->actingAs($this->agent)->get(route('presence', ['e' => 'ecranagent3']));
        $this->travel(59)->seconds();
        $this->assertTrue($etat($this->awa)['la']);
        $this->travel(2)->seconds();
        $this->assertFalse($etat($this->awa)['la']);
        $this->travelTo('2027-10-02 09:00');
        $this->assertSame('hier à 10h00', $etat($this->awa)['vu']);
    }

    public function test_la_notification_n_est_annoncee_que_si_elle_part_vraiment(): void
    {
        config(['cotatrans.vapid.public' => 'cle', 'cotatrans.vapid.private' => 'cle']);
        $alerte = fn () => $this->lire($this->awa, $this->awa)->json('autre.alerte');
        $this->assertFalse($alerte(), 'aucun appareil inscrit');
        \App\Models\PushAbonnement::create(['user_id' => $this->agent->id, 'endpoint' => 'https://x.test/1', 'empreinte' => 'e1', 'cle_p256dh' => 'a', 'cle_auth' => 'b']);
        $this->assertTrue($alerte());
        $this->agent->forceFill(['alertes_actives' => false])->save();
        $this->assertFalse($alerte(), 'alertes coupées');
    }

    public function test_sans_agent_c_est_l_equipe_qui_est_en_ligne(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $d = $this->depart(null);
        $eva = $this->client('Eva Bamba', $d);
        $this->actingAs($eva)->get(route('trajet'))->assertOk()->assertSee('Écrire à l’équipe CotaTrans')->assertDontSee('Écrire à l’agent de bord');
        $this->get(route('discussion', $d))->assertOk()->assertSee('Équipe CotaTrans')->assertSee('L’équipe CotaTrans');
        $this->assertFalse($this->getJson(route('discussion.messages', [$d, $eva]))->json('autre.la'));
        $this->actingAs($admin)->get(route('presence', ['e' => 'admin1']));
        $this->assertTrue($this->actingAs($eva)->getJson(route('discussion.messages', [$d, $eva]))->json('autre.la'));
        $this->actingAs($admin)->get('/admin')->assertOk()->assertSee('cotatrans-presence.js', false);
    }

    public function test_plus_de_bouton_d_appel_et_presence_dans_la_liste(): void
    {
        $this->actingAs($this->awa)->get(route('discussion', $this->d))->assertOk()->assertDontSee('href="tel:0711111111"', false)->assertDontSee('Appeler');
        $this->actingAs($this->agent)->get(route('controle.discussion', [$this->d, $this->awa]))->assertOk()->assertDontSee('Appeler');
        Livewire::actingAs($this->agent)->test(Discussions::class)->assertDontSee('En ligne');
        $this->actingAs($this->awa)->get(route('presence', ['e' => 'awa1']));
        $liste = Livewire::actingAs($this->agent)->test(Discussions::class)->assertSee('En ligne')->instance()->conversations;
        $this->assertSame([$this->awa->id], $liste->where('enLigne', true)->pluck('id')->all(), 'seulement le client connecté');
        $this->actingAs($this->agent)->get(route('controle.passagers'))->assertSee('cotatrans-presence.js', false);
        $this->actingAs($this->awa)->get(route('trajet'))->assertSee('cotatrans-presence.js', false);
    }

    public function test_deux_controleurs_a_bord_ont_les_memes_droits(): void
    {
        $paul = User::factory()->create(['name' => 'Paul Agent', 'role' => 'controleur', 'actif' => true, 'tel' => '0722222222']);
        $intrus = User::factory()->create(['role' => 'controleur', 'actif' => true]);
        $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->actingAs($paul)->get(route('controle.discussion', [$this->d, $this->awa]))->assertNotFound();
        $this->d->update(['controleur2_id' => $paul->id]);

        // Le message du client arrive aux deux, avec une alerte chacun ; pas aux autres.
        $this->ecrire($this->awa, $this->awa, 'Où êtes-vous ?')->assertOk();
        foreach ([$this->agent, $paul] as $u) {
            $this->assertSame(1, Discussion::nonLusAgent($u));
            $this->assertSame(1, Alerte::where('user_id', $u->id)->count());
            $this->actingAs($u)->get(route('controle.passagers'))->assertOk()->assertSee('Points de ramassage')->assertDontSee('Aucun véhicule ne vous est confié');
            Livewire::actingAs($u)->test(Discussions::class)->assertSee('Awa Koné');
        }
        $this->assertSame([0, 0], [Discussion::nonLusAgent($intrus), Discussion::nonLusAgent($admin)]);
        $this->actingAs($intrus)->get(route('controle.discussion', [$this->d, $this->awa]))->assertNotFound();

        // Le deuxième lit et répond : lu pour les deux, et chacun sait qui a écrit.
        $this->lire($paul, $this->awa)->assertOk();
        $this->assertSame(0, Discussion::nonLusAgent($this->agent));
        $this->ecrire($paul, $this->awa, 'Devant la mairie')->assertOk();
        $this->assertSame('Paul Agent', $this->lire($this->awa, $this->awa)->json('messages.1.auteur'));
        $collegue = $this->lire($this->agent, $this->awa)->json('messages.1');
        $this->assertSame(['Paul Agent', 'moi'], [$collegue['auteur'], $collegue['cote']]);
        $this->actingAs($this->awa)->get(route('discussion', $this->d))->assertOk()->assertSee('Koffi Agent et Paul Agent')->assertSee('Vos agents de bord ne sont');

        // Un seul des deux ouvert suffit pour « En ligne ».
        $this->actingAs($paul)->get(route('presence', ['e' => 'paul1']));
        $this->assertTrue($this->lire($this->awa, $this->awa)->json('autre.la'));
    }

    public function test_le_deuxieme_controleur_seul_et_jamais_deux_fois_le_meme(): void
    {
        $paul = User::factory()->create(['role' => 'controleur', 'actif' => true, 'tel' => '0722222222']);
        $this->d->update(['controleur2_id' => $this->agent->id]);
        $this->assertSame([$this->agent->id], $this->d->fresh()->idsControleurs());
        $this->assertNull($this->d->fresh()->controleur2_id);

        $this->d->update(['controleur_id' => null, 'controleur2_id' => $paul->id]);
        $this->assertSame($paul->id, (int) $this->d->fresh()->controleur_id);

        // Compte supprimé directement en base : l'autre garde son accès.
        \Illuminate\Support\Facades\DB::table('departs')->where('id', $this->d->id)->update(['controleur_id' => null, 'controleur2_id' => $paul->id]);
        $this->assertTrue(Discussion::estAgent($paul, $this->d->fresh()));
        $this->actingAs($this->awa)->get(route('trajet'))->assertOk()->assertSee('tel:0722222222', false);
    }

    public function test_le_controleur_voit_ou_monte_chaque_client(): void
    {
        $z2 = Zone::create(['nom' => 'Cocody', 'slug' => 'cocody', 'ville' => 'Abidjan', 'actif' => true]);
        $this->d->tarifs()->create(['zone_id' => $z2->id, 'prix' => 3000, 'ordre' => 2, 'actif' => true, 'heure_ramassage' => '18:30', 'point_rdv' => 'Pharmacie Saint-Jean', 'lat' => 5.35, 'lng' => -3.99]);
        Reservation::where('user_id', $this->yao->id)->update(['zone_id' => $z2->id]);
        foreach (Reservation::all() as $k => $r) {
            $r->billets()->create(['numero' => 'TR-RAM-'.$k, 'depart_id' => $this->d->id, 'siege' => $k + 1, 'statut' => 'valide', 'nom_passager' => $r->user->name]);
        }
        $this->travelTo('2027-10-02 17:00');
        $a = 'Monte à Abobo · Mairie · 18h00';
        $c = 'Monte à Cocody · Pharmacie Saint-Jean · 18h30';
        $this->actingAs($this->agent);
        $this->get(route('controle.passagers'))->assertOk()->assertSeeInOrder(['Points de ramassage', '18h00', 'Abobo', 'Mairie', '18h30', 'Cocody', 'Pharmacie Saint-Jean'])
            ->assertSeeInOrder(['Awa Koné', $a, 'Yao Kouassi', $c])->assertSee('destination=5.35,-3.99', false);
        $this->get(route('controle.discussions'))->assertOk()->assertSee($a)->assertSee($c);
        $this->get(route('controle.scanner', ['depart' => $this->d->id]))->assertOk()->assertSee($a)->assertSee($c);
        $this->get(route('departs.liste', $this->d))->assertOk()->assertSee('Cocody · Pharmacie Saint-Jean · 18h30');
        $this->get(route('controle.discussion', [$this->d, $this->yao]))->assertOk()->assertSee('Cocody · Pharmacie Saint-Jean · 18h30')->assertDontSee('Mairie');
        $this->actingAs($this->yao)->get(route('discussion', $this->d))->assertOk()->assertDontSee('Monte à');
        Livewire::actingAs($this->agent)->test(\App\Livewire\Controle\Scanner::class)->set('departId', $this->d->id)->set('numero', 'TR-RAM-1')->call('verifier')->assertSet('detail.arret', 'Cocody · Pharmacie Saint-Jean · 18h30');
    }

    public function test_le_formulaire_du_depart_accepte_deux_controleurs(): void
    {
        $paul = User::factory()->create(['role' => 'controleur', 'actif' => true]);
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('admin'));
        $page = fn () => Livewire::test(\App\Filament\Resources\Evenements\RelationManagers\DepartsRelationManager::class, ['ownerRecord' => $this->d->evenement, 'pageClass' => \App\Filament\Resources\Evenements\Pages\EditEvenement::class]);
        $page()->callTableAction('edit', $this->d, ['controleur_id' => $this->agent->id, 'controleur2_id' => $this->agent->id])->assertHasTableActionErrors(['controleur2_id']);
        $page()->callTableAction('edit', $this->d, ['controleur_id' => $this->agent->id, 'controleur2_id' => $paul->id])->assertHasNoTableActionErrors();
        $this->assertSame([$this->agent->id, $paul->id], $this->d->fresh()->idsControleurs());
        $page()->callTableAction('edit', $this->d, ['controleur2_id' => null])->assertHasNoTableActionErrors();
        $this->assertSame([$this->agent->id], $this->d->fresh()->idsControleurs());
    }
}
