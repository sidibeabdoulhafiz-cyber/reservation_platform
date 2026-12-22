<?php

use App\Actions\Departs\SuivreApproche;
use App\Filament\Resources\Remerciements\Pages\CreateRemerciement;
use App\Filament\Resources\Remerciements\Pages\EditRemerciement;
use App\Filament\Resources\Remerciements\Pages\ListRemerciements;
use App\Filament\Resources\Remerciements\RelationManagers\EnvoisRelationManager;
use App\Mail\RemerciementEvenement;
use App\Models\Alerte;
use App\Models\Campagne;
use App\Models\CampagneEnvoi;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\PushAbonnement;
use App\Models\User;
use App\Models\Zone;
use App\Support\EnvoiRemerciement;
use App\Support\RemerciementsAuto;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    $this->travelTo(now()->addDay()->setTime(11, 0));
    $cles = Minishlink\WebPush\VAPID::createVapidKeys();
    config(['cotatrans.vapid' => ['public' => $cles['publicKey'], 'private' => $cles['privateKey']], 'app.url' => 'https://cotatrans.test']);
});

/** Événement avec un client joignable par notification (Awa) et un autre non (Yao). */
function monde39(array $evenement = []): array
{
    $e = Evenement::create(['titre' => 'Concert Tiakola', 'slug' => 'c'.uniqid(), 'lieu' => 'Palais', 'ville' => 'Abidjan', 'debut_at' => now()->subDay(), 'statut' => 'publie', ...$evenement]);
    $d = Depart::create(['evenement_id' => $e->id, 'commune_depart' => 'Cocody', 'depart_at' => $e->debut_at->copy()->subHour(), 'retour_apres_min' => 30, 'places_total' => 20, 'places_reservees' => 0, 'max_par_commande' => 6, 'statut' => 'ouvert']);
    $z = Zone::firstOrCreate(['nom' => 'Angré'], ['actif' => true]);
    $users = [];
    foreach (['Awa Koné', 'Yao Kouassi'] as $i => $nom) {
        $u = $users[] = User::factory()->create(['name' => $nom, 'role' => 'client', 'actif' => true]);
        $u->reservations()->create(['ref' => 'R39'.uniqid(), 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $z->id, 'quantite' => 1, 'passagers' => [$nom], 'prix_unitaire' => 3000, 'montant' => 3000, 'statut' => 'payee']);
        if ($i === 0) {
            $url = 'https://fcm.googleapis.com/fcm/send/'.$u->id;
            PushAbonnement::create(['user_id' => $u->id, 'empreinte' => hash('sha256', $url), 'endpoint' => $url,
                'cle_p256dh' => Minishlink\WebPush\VAPID::createVapidKeys()['publicKey'], 'cle_auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')]);
        }
    }

    return [$e, ...$users];
}

function reseau39(int ...$codes): ArrayObject
{
    $vus = new ArrayObject;
    $pile = HandlerStack::create(new MockHandler(array_map(fn ($c) => new Response($c), $codes)));
    $pile->push(Middleware::history($vus));
    app()->instance('cotatrans.push.client', new Client(['handler' => $pile, 'http_errors' => false]));

    return $vus;
}

function campagne39(Evenement $e, string $canal): Campagne
{
    $c = Campagne::create(['evenement_id' => $e->id, 'canal' => $canal, 'sujet' => 'Merci', 'message' => 'Merci', 'services' => [], 'evenements_a_venir' => false]);
    $c->preparer();

    return $c;
}

it('envoie une notification à qui l’a activée, et un e-mail aux autres seulement', function () {
    [$e, $awa, $yao] = monde39();
    $vus = reseau39(201);
    $c = campagne39($e, 'relais');
    $this->artisan('clients:remercier');
    $this->artisan('clients:remercier');

    expect($vus)->toHaveCount(1)->and($c->etat())->toBe('termine');
    Mail::assertSent(RemerciementEvenement::class, 1);
    Mail::assertSent(RemerciementEvenement::class, fn ($m) => $m->hasTo($yao->email));
    $a = Alerte::where('user_id', $awa->id)->sole();
    expect($a->titre)->toBe('Merci, Awa ! ⭐')->and($a->texte)->toContain('Concert Tiakola')->and(strlen($a->url))->toBeLessThan(256);
    $this->get($a->url)->assertOk()->assertSee('Comment s’est passé votre voyage');
});

it('envoie les deux, ou la notification seulement', function () {
    [$e, $awa] = monde39();
    $vus = reseau39(201);
    campagne39($e, 'deux');
    $this->artisan('clients:remercier');
    $this->artisan('clients:remercier');
    expect($vus)->toHaveCount(1);
    Mail::assertSent(RemerciementEvenement::class, 2);

    [$e2, $awa2] = monde39();
    $vus = reseau39(201);
    $c = campagne39($e2, 'push');
    expect($c->envois()->pluck('user_id')->all())->toBe([$awa2->id]);   // Yao n'a pas activé les notifications
    $this->artisan('clients:remercier');
    expect($vus)->toHaveCount(1)->and($c->etat())->toBe('termine');
    Mail::assertSent(RemerciementEvenement::class, 2);
});

it('passe à l’e-mail si le téléphone n’est plus abonné', function () {
    [$e, $awa] = monde39();
    reseau39(410);
    campagne39($e, 'relais');
    $this->artisan('clients:remercier');
    Mail::assertSent(RemerciementEvenement::class, fn ($m) => $m->hasTo($awa->email));
    expect(PushAbonnement::count())->toBe(0);
});

it('programme une notification seule depuis l’administration, sans objet d’e-mail à remplir', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    [$e, $awa] = monde39(['debut_at' => now()->addDays(2)]);
    Livewire::withQueryParams(['evenement' => $e->id])->test(CreateRemerciement::class)
        ->assertSee('Aperçu sur le téléphone')->assertSee('dont 1 avec les notifications')
        ->set('data.canal', 'push')->assertDontSee('Objet de l’e-mail')
        ->set('data.push_texte', 'Votre note pour le concert ?')->call('create')->assertHasNoFormErrors();
    $c = Campagne::sole();
    expect($c->canal)->toBe('push')->and($c->sujet)->not->toBeEmpty()->and($c->etat())->toBe('programme');

    $vus = reseau39(201);
    $this->artisan('clients:remercier');
    expect($vus)->toHaveCount(0);
    $this->travelTo($c->programmee_at->addMinute());
    $this->artisan('clients:remercier');
    expect($vus)->toHaveCount(1)->and(Alerte::where('user_id', $awa->id)->value('texte'))->toBe('Votre note pour le concert ?');
    Livewire::test(EnvoisRelationManager::class, ['ownerRecord' => $c->fresh(), 'pageClass' => EditRemerciement::class])->assertSee('Envoyée');
    Livewire::test(EditRemerciement::class, ['record' => $c->id])->assertOk();
});

it('remercie tout seul après chaque événement, le lendemain, sans toucher aux anciens', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    [$vieux] = monde39(['debut_at' => now()->subDays(5)]);
    $this->artisan('clients:remercier');
    expect(Campagne::count())->toBe(0);

    Livewire::test(ListRemerciements::class)->callAction('automatiser', ['actif' => true, 'canal' => 'deux', 'moment' => '1|10'])->assertHasNoActionErrors();
    expect(RemerciementsAuto::actif())->toBeTrue();
    [$e] = monde39(['debut_at' => now()->addHours(8), 'fin_at' => now()->addHours(12)]);   // fin à 23 h
    $this->artisan('clients:remercier');
    expect(Campagne::count())->toBe(0);

    $this->travel(13)->hours();
    $this->artisan('clients:remercier');
    $this->artisan('clients:remercier');
    $c = Campagne::sole();
    expect($c->evenement_id)->toBe($e->id)->and($c->automatique)->toBeTrue()->and($c->programmee_at->format('H:i'))->toBe('10:00');
    Mail::assertNothingSent();

    reseau39(201);
    $this->travelTo($c->programmee_at->addMinute());
    $this->artisan('clients:remercier');
    Mail::assertSent(RemerciementEvenement::class, 2);
    expect(Campagne::count())->toBe(1);

    Livewire::test(ListRemerciements::class)->callAction('automatiser', ['actif' => false, 'canal' => 'deux', 'moment' => '1|10']);
    expect(RemerciementsAuto::actif())->toBeFalse();
});

it('met tout en pause et respecte les désinscriptions', function () {
    [$e, $awa] = monde39();
    $vus = reseau39(201);
    $c = campagne39($e, 'push');
    App\Models\Setting::set('remerciements_pause', '1');
    $this->artisan('clients:remercier');
    expect($vus)->toHaveCount(0);
    App\Models\Setting::set('remerciements_pause', '0');
    $awa->forceFill(['offres_refusees_at' => now()])->save();
    $this->artisan('clients:remercier');
    expect($vus)->toHaveCount(0)->and(CampagneEnvoi::count())->toBe(0);
});

it('montre le car qui avance dans l’image de la notification', function () {
    $e = Evenement::create(['titre' => 'Concert', 'slug' => 'c'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addHours(5), 'statut' => 'publie']);
    $d = Depart::create(['evenement_id' => $e->id, 'depart_at' => now()->addHours(3), 'places_total' => 16, 'places_reservees' => 1, 'max_par_commande' => 8, 'statut' => 'ouvert', 'parti_at' => now()]);
    $z = Zone::create(['nom' => 'Yopougon', 'actif' => true]);
    $d->tarifs()->create(['zone_id' => $z->id, 'ordre' => 1, 'prix' => 2000, 'point_rdv' => 'Siporex', 'heure_ramassage' => '14:00', 'lat' => 5.34, 'lng' => -4.08, 'actif' => true]);
    User::factory()->create(['actif' => true])->reservations()->create(['ref' => 'S39', 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $z->id, 'quantite' => 1, 'prix_unitaire' => 2000, 'montant' => 2000, 'statut' => 'payee']);
    $images = [];
    foreach ([5.30, 5.32, 5.335, 5.3399] as $lat) {
        $d->forceFill(['pos_lat' => $lat, 'pos_lng' => -4.08, 'pos_at' => now()])->saveQuietly();
        $images[] = app(SuivreApproche::class)->handle($d->id)[0]['image'];
    }
    expect($images[0])->toBe('/images/suivi/1.png')->and(end($images))->toBe('/images/suivi/10.png')->and(array_unique($images))->toHaveCount(4);
    foreach ($images as $i) {
        expect(public_path($i))->toBeFile();
    }
});
