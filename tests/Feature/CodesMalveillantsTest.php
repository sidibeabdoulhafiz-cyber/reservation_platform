<?php

namespace Tests\Feature;

use App\Mail\AccuseReception;
use App\Mail\NouveauMessage;
use App\Mail\ReponseMessage;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Message;
use App\Models\MessageVoyage;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use App\Support\Discussion;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Tests\TestCase;

/** Un texte écrit par un client reste un texte : jamais exécuté, ni dans le back-office, ni sur le site, ni dans les e-mails. */
class CodesMalveillantsTest extends TestCase
{
    use RefreshDatabase;

    private const PIEGE = '"\'></script></textarea><script>alert(1)</script><img src=x onerror=alert(1)><svg onload=alert(1)>{{ 7*7 }}';

    private User $admin;

    private User $client;

    private User $agent;

    private Depart $d;

    private Message $m;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutDefer();
        $this->travelTo('2027-10-01 10:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->agent = User::factory()->create(['role' => 'controleur', 'actif' => true]);
        $this->client = User::factory()->create(['name' => self::PIEGE, 'role' => 'client', 'actif' => true, 'tel' => '0700000001']);
        $z = Zone::create(['nom' => 'Abobo', 'slug' => 'abobo', 'ville' => 'Abidjan', 'actif' => true]);
        $v = Vehicule::create(['nom' => 'Car', 'capacite' => 20, 'actif' => true]);
        $e = Evenement::create(['slug' => 'piege', 'titre' => 'Fête '.self::PIEGE, 'lieu' => self::PIEGE, 'ville' => 'Abidjan', 'description' => self::PIEGE, 'debut_at' => '2027-10-02 20:00', 'statut' => 'publie']);
        $this->d = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'commune_depart' => 'Abobo', 'depart_at' => '2027-10-02 18:00', 'places_total' => 20, 'places_reservees' => 1, 'max_par_commande' => 10, 'statut' => 'ouvert', 'controleur_id' => $this->agent->id]);
        $this->d->tarifs()->create(['zone_id' => $z->id, 'prix' => 3500, 'ordre' => 1, 'actif' => true, 'heure_ramassage' => '18:00', 'point_rdv' => 'Mairie']);
        Reservation::create(['ref' => 'CTPIEGE1', 'user_id' => $this->client->id, 'type' => 'transport', 'depart_id' => $this->d->id, 'zone_id' => $z->id, 'quantite' => 1, 'prix_unitaire' => 3500, 'montant' => 3500, 'statut' => 'payee']);
        $this->m = Message::create(['type' => 'contact', 'nom' => self::PIEGE, 'email' => 'a@exemple.ci', 'tel' => '<script>alert(1)</script>', 'sujet' => 'Sujet '.self::PIEGE, 'message' => self::PIEGE."\n[Cliquez ici](https://mal.test/a) ![x](https://mal.test/pix.png) [js](javascript:alert(1))"]);
        Message::create(['type' => 'organisateur', 'nom' => self::PIEGE, 'email' => 'b@exemple.ci', 'organisation' => self::PIEGE, 'evenement' => self::PIEGE, 'lieu' => self::PIEGE, 'message' => self::PIEGE]);
    }

    private function inoffensif(string $html, string $ou): void
    {
        foreach (['<script>alert(1)', '<img src=x', '<svg onload'] as $code) {
            $this->assertStringNotContainsString($code, $html, 'code exécutable : '.$ou);
        }
    }

    public function test_toutes_les_listes_du_back_office(): void
    {
        $this->actingAs($this->admin);
        $vues = 0;
        foreach ([...Filament::getPanel('admin')->getResources(), ...Filament::getPanel('admin')->getPages()] as $classe) {
            $r = $this->get($classe::getUrl(panel: 'admin'));
            if ($r->isOk()) {
                $this->inoffensif($r->getContent(), $classe);
                $vues++;
            }
        }
        $this->assertGreaterThan(15, $vues);
    }

    public function test_message_ouvert_et_fenetre_de_reponse(): void
    {
        $this->actingAs($this->admin);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        foreach (Message::all() as $m) {
            foreach (['edit', 'repondre', 'brouillon'] as $action) {
                $this->inoffensif(Livewire::test(\App\Filament\Resources\Messages\Pages\ManageMessages::class)->mountTableAction($action, $m)->html(), $action);
            }
        }
    }

    public function test_pages_publiques_et_pages_de_l_agent(): void
    {
        foreach ([route('home'), Evenement::first()->urlPublique()] as $url) {
            $this->inoffensif($this->get($url)->assertOk()->assertHeader('Content-Security-Policy')->getContent(), $url);
        }
        $this->actingAs($this->client)->postJson($url = route('discussion.messages', [$this->d, $this->client]), ['texte' => self::PIEGE, 'uuid' => str_repeat('a', 32)])->assertOk()->assertJsonPath('message.texte', self::PIEGE);
        foreach ([$this->agent, $this->admin] as $qui) {
            foreach ([route('controle.passagers'), route('controle.discussions'), route('controle.discussion', [$this->d, $this->client]), route('alertes')] as $page) {
                $this->inoffensif($this->actingAs($qui)->get($page)->assertOk()->getContent(), $page);
            }
        }
    }

    public function test_e_mails_sans_code_ni_faux_lien(): void
    {
        foreach ([new NouveauMessage($this->m), new AccuseReception($this->m), new ReponseMessage($this->m, 'Re', "Bonjour [Cliquez ici](https://mal.test/b)\nligne 2")] as $mail) {
            $html = $mail->render();
            $this->inoffensif($html, $mail::class);
            $this->assertDoesNotMatchRegularExpression('#(href|src)="[^"]*(mal\.test|javascript:)#i', $html, $mail::class);
            $this->assertStringNotContainsString('\[', $html);
        }
        $this->assertStringContainsString('ligne 2', $html);
        $r = Reservation::first();
        $this->assertMatchesRegularExpression('#<a [^>]*href="[^"]+"[^>]*>écrivez-nous ici</a>#', (new \App\Mail\DepartAnnule($r))->render(), 'nos propres liens marchent encore');
    }

    public function test_caracteres_invisibles_et_depart_de_l_ecran(): void
    {
        $url = route('discussion.messages', [$this->d, $this->client]);
        $this->actingAs($this->client)->postJson($url, ['texte' => "Bon\u{202E}jour\u{0000}\r\n👨‍👩‍👧 ça va", 'uuid' => str_repeat('b', 32)])->assertOk();
        $this->assertSame("Bonjour\n👨‍👩‍👧 ça va", MessageVoyage::latest('id')->first()->texte);
        $this->postJson($url, ['texte' => "\u{202E}\u{0007}", 'uuid' => str_repeat('c', 32)])->assertUnprocessable();
        $this->postJson($url, ['texte' => ['x'], 'uuid' => str_repeat('d', 32)])->assertUnprocessable();

        $cle = Discussion::present($this->d, $this->client->id, $this->client->id);
        $this->getJson($url.'?p=1')->assertOk();
        $this->assertTrue(Cache::has($cle));
        $this->getJson($url.'?quitte=1')->assertOk();
        $this->assertFalse(Cache::has($cle), 'écran quitté : la notification part de nouveau');
    }
}
