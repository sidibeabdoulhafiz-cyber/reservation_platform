<?php

use App\Actions\Departs\SuivreApproche;
use App\Filament\Widgets\Remboursements;
use App\Livewire\Conducteur\Trajet;
use App\Livewire\Trajet\MonTrajet;
use App\Mail\RappelDepart;
use App\Models\Alerte;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\PushAbonnement;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use App\Support\Alertes;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    Mail::fake();
    Http::fake();
    $this->travelTo(now()->addDay()->setTime(10, 0));
    $this->withoutDefer();
});

/** Un départ à deux arrêts : Siporex (5.34) puis Adjamé, 5,5 km plus au nord. */
function monde34(array $depart = []): array
{
    $conducteur = User::factory()->create(['role' => 'conducteur', 'actif' => true]);
    $v = Vehicule::create(['nom' => 'Sprinter', 'capacite' => 16, 'actif' => true, 'immatriculation' => '1234 AB 01', 'couleur' => '#FFFFFF']);
    $e = Evenement::create(['titre' => 'Concert', 'slug' => 'c'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDay()->addHours(3), 'statut' => 'publie']);
    $d = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'conducteur_id' => $conducteur->id, 'depart_at' => now()->addHours(3), 'places_total' => 16, 'places_reservees' => 2, 'max_par_commande' => 8, 'statut' => 'ouvert', ...$depart]);
    $resas = [];
    foreach ([['Yopougon', 'Siporex', 5.34], ['Adjamé', 'Liberté', 5.39]] as $i => [$nom, $rdv, $lat]) {
        $z = Zone::create(['nom' => $nom, 'actif' => true]);
        $d->tarifs()->create(['zone_id' => $z->id, 'ordre' => $i + 1, 'prix' => 2000, 'point_rdv' => $rdv, 'heure_ramassage' => $d->depart_at->copy()->addMinutes($i * 20)->format('H:i'), 'lat' => $lat, 'lng' => -4.08, 'actif' => true]);
        $u = User::factory()->create(['role' => 'client', 'actif' => true, 'name' => ['Awa Koné', 'Yao Kouassi'][$i], 'tel' => '+22507000000'.$i.'1']);
        $resas[] = Reservation::create(['ref' => 'CT34'.$i.uniqid(), 'user_id' => $u->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $z->id, 'quantite' => 2, 'prix_unitaire' => 2000, 'montant' => 4000, 'statut' => 'payee']);
    }

    return [$d->fresh(), $conducteur, ...$resas];
}

function car34(Depart $d, float $lat): array
{
    $d->forceFill(['pos_lat' => $lat, 'pos_lng' => -4.08, 'pos_at' => now()])->saveQuietly();

    return collect(app(SuivreApproche::class)->handle($d->id))->keyBy(fn ($e) => $e['user']->name)->all();
}

it('annonce le car minute par minute, dans une seule notification, puis son arrivée', function () {
    [$d] = monde34(['parti_at' => now()]);

    $n = car34($d, 5.30);   // 4,4 km : 17 min pour Siporex ; Adjamé passe après
    expect($n['Awa Koné'])->toMatchArray(['titre' => '🚌 Votre car arrive dans 17 min', 'tag' => 'car-'.$d->id.'-'.$d->tarifs[0]->zone_id, 'fixe' => true, 'sonne' => true])
        ->and($n['Awa Koné']['texte'])->toContain('4,5 km')->toContain('Siporex')->toContain('1234 AB 01')
        ->and($n['Yao Kouassi']['titre'])->toBe('🚌 Votre car arrive dans 40 min');

    $this->travel(15)->seconds();
    expect(car34($d, 5.30))->toBe([]);                                    // rien de neuf : aucun envoi
    $this->travel(15)->seconds();
    $n = car34($d, 5.31);                                                 // 13 min : mise à jour sans bruit
    expect($n['Awa Koné'])->toMatchArray(['titre' => '🚌 Votre car arrive dans 13 min', 'sonne' => false]);
    $n = car34($d, 5.329);                                                // sous 5 min : sonne
    expect($n['Awa Koné'])->toMatchArray(['titre' => '🚌 Votre car arrive dans 5 min', 'sonne' => true]);
    expect(car34($d, 5.3315)['Awa Koné'])->toMatchArray(['titre' => '🚌 Votre car arrive dans 4 min', 'sonne' => false]);

    $n = car34($d, 5.3399);
    expect($n['Awa Koné'])->toMatchArray(['titre' => '🚌 Votre car est là !', 'sonne' => true]);
    expect(car34($d, 5.3399))->not->toHaveKey('Awa Koné');

    $n = car34($d, 5.36);                                                 // reparti : la notification d'Awa se libère
    expect($n['Awa Koné'])->toMatchArray(['titre' => 'Votre car a quitté votre arrêt', 'fixe' => false, 'sonne' => false])
        ->and($n['Yao Kouassi']['titre'])->toBe('🚌 Votre car arrive dans 13 min');
    expect(Alerte::count())->toBe(0);                                     // la page « Alertes » n'est pas inondée
});

it('donne les mêmes minutes sur la page Mon trajet', function () {
    [$d, , , $yao] = monde34(['parti_at' => now()]);
    $d->forceFill(['pos_lat' => 5.30, 'pos_lng' => -4.08, 'pos_at' => now()])->saveQuietly();
    Livewire::actingAs($yao->user)->test(MonTrajet::class)->assertSee('Voir la distance entre le car et moi')
        ->assertDispatched('trajet-maj', fn ($n, $p) => $p['data']['approche']['minutes'] === 40 && $p['data']['approche']['avant'] === 1);
});

it('envoie vraiment les notifications, chiffrées, quand le conducteur avance', function () {
    $cles = Minishlink\WebPush\VAPID::createVapidKeys();
    config(['cotatrans.vapid' => ['public' => $cles['publicKey'], 'private' => $cles['privateKey']], 'app.url' => 'https://cotatrans.test']);
    expect(Alertes::pushDisponible())->toBeTrue();
    [$d, $conducteur, $awa, $yao] = monde34(['parti_at' => now()]);
    $abonner = fn (User $u, string $url) => PushAbonnement::create(['user_id' => $u->id, 'empreinte' => hash('sha256', $url), 'endpoint' => $url,
        'cle_p256dh' => Minishlink\WebPush\VAPID::createVapidKeys()['publicKey'], 'cle_auth' => rtrim(strtr(base64_encode(random_bytes(16)), '+/', '-_'), '=')]);
    $abonner($awa->user, 'https://fcm.googleapis.com/fcm/send/awa');
    $abonner($yao->user, 'https://web.push.apple.com/yao');

    $vus = [];
    $pile = HandlerStack::create(new MockHandler([new Response(201), new Response(201), new Response(410)]));
    $pile->push(Middleware::history($vus));
    app()->instance('cotatrans.push.client', new Client(['handler' => $pile, 'http_errors' => false]));

    $page = Livewire::actingAs($conducteur)->test(Trajet::class, ['depart' => $d])->call('position', 5.30, -4.08);
    expect($vus)->toHaveCount(2)
        ->and($vus[0]['request']->getHeaderLine('Topic'))->toBe('car-'.$d->id.'-'.$awa->zone_id)
        ->and($vus[0]['request']->getHeaderLine('Urgency'))->toBe('high')
        ->and($vus[0]['request']->getHeaderLine('TTL'))->toBe('180');

    // Mise à jour sans bruit : Android seulement (iPhone garde les étapes importantes). Appareil désabonné (410) : retiré.
    $page->call('position', 5.312, -4.08);
    expect($vus)->toHaveCount(3)->and((string) $vus[2]['request']->getUri())->toContain('/awa')
        ->and(PushAbonnement::pluck('user_id')->all())->toBe([$yao->user_id]);
});

it('envoie la veille le point de rencontre et la règle de ponctualité', function () {
    [$d, , $awa] = monde34(['depart_at' => now()->addDay()->setTime(20, 0)]);
    $this->artisan('reservations:rappels');
    Mail::assertNothingSent();   // plus de 24 h avant : le départ peut encore être annulé
    $d->update(['seuil_evalue_at' => now()]);
    $this->travelTo(now()->setTime(8, 0));
    $this->artisan('reservations:rappels');
    Mail::assertNothingSent();   // jamais la nuit
    $this->travelTo(now()->setTime(10, 0));
    $this->artisan('reservations:rappels');
    $this->artisan('reservations:rappels');
    Mail::assertSent(RappelDepart::class, 2);
    Mail::assertSent(RappelDepart::class, function ($m) use ($awa) {
        $h = $m->render();

        return $m->hasTo($awa->user->email) && str_contains($h, 'Siporex') && str_contains($h, 'Soyez là à 19h50') && str_contains($h, '20h00')
            && str_contains($h, 'Le car n’attend pas') && str_contains($h, 'est perdue') && str_contains($h, 'query=5.34');
    });
    expect(Alerte::where('user_id', $awa->user_id)->sole()->texte)->toContain('Siporex')->toContain('n’attend pas');
});

it('donne la liste des clients à rembourser avec leur numéro', function () {
    [$d, , $awa, $yao] = monde34();
    $awa->forceFill(['statut' => 'annulee', 'remboursement_a_faire' => true])->save();
    $admin = User::factory()->create(['role' => 'admin', 'actif' => true]);

    $this->actingAs($yao->user)->get(route('remboursements.liste'))->assertForbidden();
    $this->actingAs($admin)->get(route('remboursements.liste'))->assertOk()->assertSee('Awa Koné')->assertSee('+2250700000001')->assertSee('4 000 FCFA')->assertDontSee('Yao');
    $this->get(route('remboursements.liste', $d))->assertOk()->assertSee('Yao Kouassi')->assertDontSee('Awa');
    expect($this->get(route('remboursements.liste', ['format' => 'excel']))->assertOk()->streamedContent())->toStartWith('PK');

    Livewire::actingAs($admin)->test(Remboursements::class)
        ->assertSee('Awa Koné')->assertSee('tel:+2250700000001', false)->assertSee('Yao Kouassi')   // Yao : départ menacé
        ->callAction('rembourse', arguments: ['r' => $awa->id]);
    expect($awa->fresh())->remboursement_a_faire->toBeFalse()->rembourse_at->not->toBeNull();
    $this->get(route('remboursements.liste'))->assertSee('Personne à rembourser');
});

it('crée les clés une seule fois', function () {
    $f = tempnam(sys_get_temp_dir(), 'env');
    file_put_contents($f, "APP_NAME=Test\nVAPID_PUBLIC_KEY=\n");
    app()->useEnvironmentPath(dirname($f))->loadEnvironmentFrom(basename($f));
    config(['cotatrans.vapid' => ['public' => null, 'private' => null]]);
    $this->artisan('notifications:activer')->assertSuccessful();
    $apres = file_get_contents($f);
    expect($apres)->toMatch('/^APP_NAME=Test$/m')->toMatch('/^VAPID_PUBLIC_KEY=\S{80,}$/m')->toMatch('/^VAPID_PRIVATE_KEY=\S{40,}$/m');
    $this->artisan('notifications:activer')->assertFailed();
    expect(file_get_contents($f))->toBe($apres);
    unlink($f);
});

it('propose un retour 30 minutes ou 1 heure après la fin du concert, sans heure précise', function () {
    [$d, , $awa] = monde34(['retour_at' => now()->addHours(9)]);
    expect($d->retourTexte('H\hi'))->toBe('19h00');                       // les départs existants gardent leur heure
    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));

    $page = Livewire::test(App\Filament\Resources\Departs\Pages\ManageDeparts::class)->mountTableAction('edit', $d)
        ->assertTableActionDataSet(['retour_apres_min' => 0, 'retour_at_heure' => '19:00']);
    $page->setTableActionData(['retour_apres_min' => 30])->callMountedTableAction()->assertHasNoTableActionErrors();
    $d->refresh();
    expect($d->retour_apres_min)->toBe(30)->and($d->retour_at)->toBeNull()
        ->and($d->retourTexte())->toBe('30 minutes après la fin du concert');

    $this->actingAs($awa->user)->get(route('reservations.show', $awa))->assertOk()->assertSee('30 minutes après la fin du concert');
    $this->get(route('reservations.index'))->assertOk()->assertSee('Retour 30 minutes après la fin du concert');
    $this->get(route('trajet'))->assertOk()->assertSee('retour 30 minutes après la fin du concert');
    expect((new RappelDepart($awa->fresh(), 'veille'))->render())->toContain('repart de Stade 30 minutes après la fin du concert');

    $d->update(['retour_apres_min' => 60]);
    $d->evenement->update(['titre' => 'Match']);
    expect($d->fresh()->retourTexte())->toBe('1 heure après la fin de l’événement');
    $d->update(['retour_apres_min' => 0, 'retour_at' => now()->addHours(9)]);
    expect($d->fresh())->retour_apres_min->toBeNull()->retourTexte('H\hi')->toBe('19h00');
});

it('laisse Awa revenir trois jours après prendre un billet pour une amie, même avec le même nom', function () {
    [$d, , $awa] = monde34(['depart_at' => now()->addDays(6), 'parti_at' => null]);
    $creer = fn (array $noms, int $arret) => app(App\Actions\Reservations\CreateReservation::class)->handle($awa->user,
        ['type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $d->tarifs[$arret]->zone_id, 'quantite' => 1, 'passagers' => $noms]);
    $this->travel(3)->days();
    $amie = $creer(['Fatou Diallo'], 1);
    $this->travel(1)->minutes();
    $meme = $creer(['Awa Koné'], 0);
    expect(collect([$awa->id, $amie->id, $meme->id])->unique())->toHaveCount(3)
        ->and($amie->passagers)->toBe(['Fatou Diallo'])->and($meme->passagers)->toBe(['Awa Koné'])
        ->and($amie->fresh()->nomsPassagers())->toBe(['Fatou Diallo']);

    // Deux arrêts, un seul téléphone : deux suivis séparés, aucun n'écrase l'autre.
    $amie->update(['statut' => 'payee']);
    $d->update(['parti_at' => now()]);
    $d->forceFill(['pos_lat' => 5.30, 'pos_lng' => -4.08, 'pos_at' => now()])->saveQuietly();
    $tags = collect(app(SuivreApproche::class)->handle($d->id))->where('user.id', $awa->user_id)->pluck('tag');
    expect($tags->unique())->toHaveCount(2);
});
