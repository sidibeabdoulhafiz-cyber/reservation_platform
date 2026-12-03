<?php

use App\Livewire\Conducteur\Trajet;
use App\Livewire\Trajet\MonTrajet;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use App\Models\Depart;
use App\Models\DepartZone;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function monde15(array $vehicule = []): array
{
    $conducteur = User::factory()->create(['role' => 'conducteur', 'actif' => true]);
    $v = Vehicule::create(['nom' => 'Sprinter', 'capacite' => 16, 'actif' => true, ...$vehicule]);
    $e = Evenement::create(['titre' => 'Concert', 'slug' => 'c'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDay(), 'statut' => 'publie']);
    $d = Depart::create(['evenement_id' => $e->id, 'vehicule_id' => $v->id, 'conducteur_id' => $conducteur->id, 'depart_at' => now()->addHours(3), 'places_total' => 16, 'places_reservees' => 1, 'max_par_commande' => 8, 'statut' => 'ouvert']);
    $zone = Zone::create(['nom' => 'Yopougon', 'actif' => true]);
    DepartZone::create(['depart_id' => $d->id, 'zone_id' => $zone->id, 'prix' => 2000, 'point_rdv' => 'Siporex', 'lat' => 5.3400, 'lng' => -4.0800, 'actif' => true]);
    $client = User::factory()->create();
    $r = Reservation::create(['ref' => 'CT'.uniqid(), 'user_id' => $client->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $zone->id, 'quantite' => 1, 'prix_unitaire' => 2000, 'montant' => 2000, 'statut' => 'payee']);

    return compact('conducteur', 'v', 'd', 'client', 'r');
}

it('nomme un départ par sa commune, saisie ou déduite du premier arrêt', function () {
    ['d' => $d] = monde15();
    expect($d->fresh()->nom)->toBe('Yopougon');
    $d->update(['commune_depart' => 'Abobo']);
    expect($d->fresh()->nom)->toBe('Abobo');
});

it('n’expose la position du car qu’en route et quand elle est récente', function () {
    ['d' => $d, 'conducteur' => $c] = monde15();
    $this->actingAs($c);

    Livewire::test(Trajet::class, ['depart' => $d])->call('position', 5.35, -4.0);
    expect($d->fresh()->pos_lat)->toBeNull();          // pas encore parti : rien d'enregistré

    $d->update(['parti_at' => now()]);
    Livewire::test(Trajet::class, ['depart' => $d->fresh()])->call('position', 5.35, -4.0)->call('position', 999, 0);
    expect($d->fresh()->positionRecente())->toMatchArray(['lat' => 5.35, 'lng' => -4.0]);

    $d->forceFill(['pos_at' => now()->subMinutes(20)])->saveQuietly();
    expect($d->fresh()->positionRecente())->toBeNull();  // trop ancienne
});

it('efface la position à l’arrivée', function () {
    ['d' => $d, 'conducteur' => $c] = monde15();
    $d->update(['parti_at' => now()]);
    $this->actingAs($c);
    Livewire::test(Trajet::class, ['depart' => $d->fresh()])->call('position', 5.35, -4.0)->call('arrive');
    expect($d->fresh()->pos_lat)->toBeNull()->and($d->fresh()->arrive_at)->not->toBeNull();
});

it('affiche Mon trajet au passager payé seulement, avec véhicule, plaque et chauffeur', function () {
    Http::fake(['nominatim.openstreetmap.org/*' => Http::response(['name' => 'Carrefour Siporex', 'address' => ['suburb' => 'Yopougon']])]);
    ['r' => $r, 'client' => $client, 'd' => $d, 'v' => $v, 'conducteur' => $c] = monde15(['immatriculation' => '1234 AB 01', 'couleur' => '#FFFFFF', 'chauffeur_tel' => '0700000001']);
    $d->update(['parti_at' => now()]);
    $d->forceFill(['pos_lat' => 5.36, 'pos_lng' => -4.01, 'pos_at' => now()])->saveQuietly();

    // Un autre client ne voit pas ce trajet
    $this->actingAs(User::factory()->create())->get(route('trajet'))->assertOk()->assertSee('Aucun trajet à venir')->assertDontSee('1234 AB 01');

    $this->actingAs($client);
    Livewire::test(MonTrajet::class)
        ->assertSee('1234 AB 01')->assertSee($c->name)->assertSee('Blanc')->assertSee('Reconnaître mon car')->assertSee('Aller à mon arrêt')
        ->assertDispatched('trajet-maj', fn ($n, $p) => $p['data']['car']['lat'] === 5.36 && $p['data']['etat'] === 'en_route' && $p['data']['carPres'] === 'Carrefour Siporex, Yopougon');

        ;
    // Sans contrôleur : numéro du chauffeur, appel direct
    $c->update(['tel' => '0700000002']);
    Livewire::test(MonTrajet::class)->assertSee('tel:0700000002', false)->assertSee('Appeler le chauffeur', false);
    // Avec un contrôleur sur ce départ : c'est son numéro qui s'affiche
    $ctrl = User::factory()->create(['role' => 'controleur', 'actif' => true, 'tel' => '0500000009']);
    $d->update(['controleur_id' => $ctrl->id]);
    Livewire::test(MonTrajet::class)->assertSee('tel:0500000009', false)->assertSee('Appeler le contrôleur', false)->assertDontSee('tel:0700000002', false);
});

it('remplace Devis par Mon trajet dans la barre mobile du client', function () {
    ['client' => $client] = monde15();
    $this->actingAs($client)->get(route('home'))->assertOk()->assertSee('Mon trajet')->assertDontSee('>Devis</a>', false);
    auth()->logout();
    $this->get(route('home'))->assertOk()->assertSee('Devis');
});

it('affiche la carte véhicule fixe et le nom du départ sur la page du billet', function () {
    ['r' => $r, 'client' => $client] = monde15(['couleur' => '#112233']);
    $this->actingAs($client)->get(route('reservations.show', $r))->assertOk()
        ->assertSee('Suivre mon car en direct')->assertSee('Départ Yopougon');
});

it('n’accepte qu’une couleur valide', function () {
    $v = new Vehicule(['couleur' => 'red;background:url(x)']);
    expect($v->couleurSure())->toBe('#FB7212');
});
