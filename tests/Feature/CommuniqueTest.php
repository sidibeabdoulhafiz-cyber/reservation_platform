<?php

namespace Tests\Feature;

use App\Filament\Resources\Communiques\CommuniqueResource;
use App\Filament\Resources\Communiques\Pages\CreateCommunique;
use App\Filament\Resources\Communiques\Pages\ListCommuniques;
use App\Mail\CommuniqueClient;
use App\Models\Alerte;
use App\Models\Communique;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Zone;
use App\Support\EnvoiCommunique;
use App\Support\MessagesPrets;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

class CommuniqueTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Depart $a;

    private Depart $b;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $e = Evenement::create(['titre' => 'Concert', 'slug' => 'concert', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(2), 'statut' => 'publie']);
        $z = Zone::create(['nom' => 'Abobo', 'slug' => 'abobo', 'ville' => 'Abidjan', 'actif' => true]);
        foreach (['a', 'b'] as $x) {
            $this->$x = Depart::create(['evenement_id' => $e->id, 'commune_depart' => 'Abobo', 'depart_at' => now()->addDays(2), 'places_total' => 20, 'places_reservees' => 0, 'max_par_commande' => 10, 'statut' => 'ouvert']);
            $this->$x->tarifs()->create(['zone_id' => $z->id, 'prix' => 3500, 'ordre' => 1, 'actif' => true]);
        }
    }

    private function client(string $nom, ?Depart $d = null, array $resa = [], array $compte = []): User
    {
        $u = User::factory()->create(['name' => $nom, 'role' => 'client', 'actif' => true]);
        $u->forceFill($compte)->save();
        if ($d) {
            Reservation::create($resa + ['ref' => 'CT'.strtoupper(uniqid()), 'user_id' => $u->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => Zone::first()->id, 'quantite' => 1, 'prix_unitaire' => 3500, 'montant' => 3500, 'statut' => 'payee']);
        }

        return $u;
    }

    private function noms(array $d): array
    {
        return CommuniqueResource::brouillon($d)->destinataires()->orderBy('name')->pluck('name')->all();
    }

    public function test_chaque_choix_touche_les_bons_clients(): void
    {
        $this->client('Awa', $this->a);
        $this->client('Binta', $this->b, [], ['offres_refusees_at' => now()]);
        $this->client('Cheick', $this->a, ['statut' => 'annulee', 'remboursement_a_faire' => true]);
        $this->client('Dja', $this->a, ['statut' => 'annulee']);
        $this->client('Eli', $this->a, ['statut' => 'a_payer']);
        $fa = $this->client('Fatou');
        $this->client('Gaston', null, [], ['email_verified_at' => null]);
        $this->client('Hermann', $this->a, [], ['actif' => false]);
        $this->client('Ismael', null, [], ['role' => 'user']);
        $this->client('Agent', null, [], ['role' => 'controleur']);

        $e = $this->a->evenement_id;
        $this->assertSame(['Awa', 'Binta', 'Cheick'], $this->noms(['genre' => 'excuses', 'cible' => 'evenement', 'evenement_id' => $e]));
        $this->assertSame(['Awa', 'Cheick'], $this->noms(['genre' => 'info', 'cible' => 'depart', 'evenement_id' => $e, 'depart_id' => $this->a->id]));
        $this->assertSame(['Awa', 'Cheick'], $this->noms(['genre' => 'nouveaute', 'cible' => 'evenement', 'evenement_id' => $e]), 'désinscrit : pas de nouveauté');
        $this->assertSame(['Awa', 'Cheick', 'Dja', 'Eli', 'Fatou', 'Ismael'], $this->noms(['genre' => 'info', 'cible' => 'tous']));
        $this->assertSame(['Fatou'], $this->noms(['genre' => 'info', 'cible' => 'choix', 'clients' => [$fa->id]]));
        $this->assertSame([], $this->noms(['genre' => 'info', 'cible' => 'evenement']));
        $this->assertSame([], $this->noms(['genre' => 'info', 'cible' => 'depart', 'evenement_id' => $e]));
    }

    public function test_excuses_depuis_le_back_office_puis_envoi_une_seule_fois(): void
    {
        $awa = $this->client('Awa Koné', $this->a);
        $this->client('Yao', $this->b);
        $page = Livewire::actingAs($this->admin)->test(CreateCommunique::class)
            ->fillForm(['genre' => 'excuses', 'cible' => 'depart', 'evenement_id' => $this->a->evenement_id])
            ->fillForm(['depart_id' => $this->a->id, 'sujet' => 'Toutes nos excuses', 'message' => 'Désolés pour …']);
        $page->mountAction('envoyer')->assertHasErrors('data.message');
        $this->assertSame(0, Communique::count(), 'un modèle non rempli ne part pas');

        $page->fillForm(['message' => "Le car est arrivé en retard.\n\n<script>alert(1)</script>"])->callAction('essai');
        $apercu = $page->mountAction('apercu')->get('apercuHtml');
        $this->assertStringContainsString('Le car est arrivé en retard.', $apercu);
        $this->assertStringNotContainsString('[Nous contacter](', $apercu);
        $this->assertStringNotContainsString('[if BLOCK]', $apercu);
        $page->unmountAction();
        Mail::assertSent(CommuniqueClient::class, fn ($m) => $m->hasTo($this->admin->email));
        $page->mountAction('envoyer')->callMountedAction()->assertHasNoErrors();
        $c = Communique::sole();
        $this->assertSame([1, 'encours', $this->admin->id], [$c->envois()->count(), $c->etat(), (int) $c->cree_par]);

        EnvoiCommunique::lot();
        EnvoiCommunique::lot();
        Mail::assertSent(CommuniqueClient::class, 2);
        Mail::assertSent(CommuniqueClient::class, function ($m) use ($awa) {
            if (! $m->hasTo($awa->email)) {
                return false;
            }
            $html = $m->render();
            $this->assertStringContainsString('Bonjour Awa,', $html);
            $this->assertStringNotContainsString('<script>', $html);
            $this->assertStringNotContainsString('Ne plus recevoir', $html);

            return true;
        });
        $this->assertSame('termine', $c->etat());
        $this->assertSame(1, Alerte::where('user_id', $awa->id)->where('titre', 'Toutes nos excuses')->count());
        $this->actingAs($this->admin)->get('/admin/communiques')->assertOk()->assertSee('Toutes nos excuses')->assertSee('1 sur 1')->assertSee('Annoncer une nouveauté');
        $this->assertStringContainsString('Bonjour Awa,', Livewire::test(ListCommuniques::class)->mountTableAction('voir', $c)->get('apercuHtml'));
        $this->actingAs($awa)->get('/admin/communiques')->assertForbidden();
    }

    public function test_annoncer_une_nouveaute_a_tous_avec_desinscription(): void
    {
        $this->client('Awa');
        Livewire::actingAs($this->admin)->withQueryParams(['genre' => 'nouveaute'])->test(CreateCommunique::class)
            ->assertSee('Annoncer une nouveauté')->assertFormSet(['genre' => 'nouveaute', 'cible' => 'tous'])
            ->fillForm(['message' => 'Vous pouvez changer de point de ramassage.', 'bouton_texte' => 'Découvrir', 'bouton_url' => 'https://cotatrans.com/mon-trajet', 'notification' => false])
            ->mountAction('envoyer')->callMountedAction()->assertHasNoErrors();
        EnvoiCommunique::lot();
        Mail::assertSent(CommuniqueClient::class, fn ($m) => str_contains($m->render(), 'Ne plus recevoir') && str_contains($m->render(), 'https://cotatrans.com/mon-trajet'));
        $this->assertSame(0, Alerte::count());
    }

    public function test_annonce_de_la_chaine_prete_a_envoyer(): void
    {
        $awa = $this->client('Awa');
        Livewire::actingAs($this->admin)->withQueryParams(['genre' => 'chaine'])->test(CreateCommunique::class)
            ->assertFormSet(['genre' => 'nouveaute', 'cible' => 'tous', 'bouton_url' => \App\Support\Services::CHAINE])
            ->mountAction('envoyer')->callMountedAction()->assertHasNoErrors();
        EnvoiCommunique::lot();
        Mail::assertSent(CommuniqueClient::class, fn ($m) => $m->hasTo($awa->email) && substr_count($m->render(), \App\Support\Services::CHAINE) >= 2 && str_contains($m->render(), 'button-whatsapp'));
        $this->assertSame(1, Alerte::where('user_id', $awa->id)->where('url', \App\Support\Services::CHAINE)->count());
        $this->get('/admin/communiques')->assertSee('Messages prêts à envoyer')->assertSee('La chaîne WhatsApp')->assertSee('Départ reporté à une autre heure');
    }

    public function test_presentation_des_nouvelles_fonctionnalites_prete_a_envoyer(): void
    {
        $awa = $this->client('Awa');
        Livewire::actingAs($this->admin)->withQueryParams(['genre' => 'fonctionnalites'])->test(CreateCommunique::class)
            ->assertFormSet(['genre' => 'nouveaute', 'cible' => 'tous', 'bouton_url' => route('reservations.index')])
            ->mountAction('envoyer')->callMountedAction()->assertHasNoErrors();
        EnvoiCommunique::lot();
        Mail::assertSent(CommuniqueClient::class, function ($m) use ($awa) {
            $html = $m->render();

            return $m->hasTo($awa->email) && str_contains($html, '• Changer de point de ramassage<br') && str_contains($html, '• Suivre votre car en direct<br')
                && ! str_contains($html, '<ol') && str_contains($html, 'href="'.route('reservations.index').'"');
        });
    }

    public function test_depart_reporte_le_message_s_ecrit_tout_seul(): void
    {
        $awa = $this->client('Awa', $this->a);
        $heure = $this->a->depart_at->format('H:i');
        $page = Livewire::actingAs($this->admin)->withQueryParams(['genre' => 'depart_reporte'])->test(CreateCommunique::class)
            ->assertSee('Nouvelle heure')->assertDontSee('Nouvelle date');
        $page->mountAction('envoyer')->assertHasErrors(['data.message', 'data.sujet', 'data.nouvelle_heure']);
        $page->set('data.evenement_id', $this->a->evenement_id)->set('data.ancienne_heure', $heure)->set('data.nouvelle_heure', '12:00');
        $message = $page->get('data.message');
        $this->assertStringStartsWith('Le départ de '.str_replace(':', 'h', $heure).' pour « Concert », le ', $message);
        $this->assertStringContainsString('est reporté à 12h00 en raison de problèmes logistiques.', $message);

        // Texte corrigé à la main : il reste, même si les destinataires changent.
        $page->set('data.message', 'Mon texte.')->set('data.cible', 'depart')->assertSet('data.message', 'Mon texte.')
            ->set('data.cible', 'evenement')->set('data.nouvelle_heure', '12:30')
            ->mountAction('envoyer')->callMountedAction()->assertHasNoErrors();
        EnvoiCommunique::lot();
        Mail::assertSent(CommuniqueClient::class, fn ($m) => $m->hasTo($awa->email) && str_contains($m->envelope()->subject, 'reporté à 12h30') && str_contains($m->render(), 'reporté à 12h30'));
    }

    public function test_chaque_message_pret_est_complet(): void
    {
        $infos = ['evenement_id' => $this->a->evenement_id, 'ancienne_heure' => '10:00', 'nouvelle_heure' => '12:00:00', 'nouvelle_date' => '2027-03-05', 'duree' => '30 minutes', 'ancien_lieu' => 'Mairie', 'nouveau_lieu' => 'Gare', 'raison' => 'pour votre sécurité'];
        $this->assertGreaterThan(15, count(MessagesPrets::noms()));
        foreach (MessagesPrets::noms() as $cle => $nom) {
            $m = MessagesPrets::rediger($cle, $infos);
            $this->assertDoesNotMatchRegularExpression('/[{}…]/u', $m['sujet'].$m['message'], $nom);
            $this->assertStringStartsWith('http', $m['bouton_url'], $nom);
            $this->assertLessThanOrEqual(40, mb_strlen($m['bouton_texte']), $nom);
            $this->assertArrayHasKey(MessagesPrets::genre($cle), Communique::GENRES);
            Livewire::actingAs($this->admin)->withQueryParams(['genre' => $cle])->test(CreateCommunique::class)->assertOk()->assertFormSet(['circonstance' => $cle]);
        }
        $this->assertSame('« Concert » est reporté au vendredi 5 mars 2027', MessagesPrets::rediger('evenement_reporte', $infos)['sujet']);
    }

    public function test_les_emails_gardes_pour_les_billets_ne_sont_pas_utilises_et_l_arret_est_respecte(): void
    {
        foreach (range(1, 3) as $i) {
            $this->client('Client '.$i, $this->a);
        }
        $c = Communique::create(['genre' => 'info', 'cible' => 'evenement', 'evenement_id' => $this->a->evenement_id, 'sujet' => 'Info', 'message' => 'Texte', 'notification' => false]);
        $this->assertSame(3, $c->preparer());
        Setting::set('email_limite_jour', '102');
        $this->assertSame(2, EnvoiCommunique::lot());
        Setting::set('email_limite_jour', '100');
        $this->assertSame(0, EnvoiCommunique::lot());
        Setting::set('email_limite_jour', '300');
        Livewire::actingAs($this->admin)->test(ListCommuniques::class)->callTableAction('arreter', $c);
        $this->assertSame(0, EnvoiCommunique::lot());
        Mail::assertSent(CommuniqueClient::class, 2);
    }
}
