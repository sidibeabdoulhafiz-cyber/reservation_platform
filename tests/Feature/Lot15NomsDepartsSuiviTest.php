<?php

use App\Livewire\Conducteur\Trajet;
use App\Livewire\Reservations\SuiviCar;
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

it('réserve le suivi au passager payé de la réservation', function () {
    ['r' => $r, 'client' => $client, 'd' => $d] = monde15();
    $d->update(['parti_at' => now()]);
    $d->forceFill(['pos_lat' => 5.36, 'pos_lng' => -4.01, 'pos_at' => now()])->saveQuietly();

    $this->actingAs(User::factory()->create());
    Livewire::test(SuiviCar::class, ['reservationId' => $r->id])->assertForbidden();

    $this->actingAs($client);
    Livewire::test(SuiviCar::class, ['reservationId' => $r->id])
        ->assertSee('Où est mon car')
        ->assertDispatched('suivi-car-maj', fn ($nom, $p) => $p['data']['car']['lat'] === 5.36 && $p['data']['arret']['nom'] === 'Yopougon · Siporex');
});

it('affiche la vue 3D et le nom du départ sur la page du billet', function () {
    ['r' => $r, 'client' => $client] = monde15(['categorie' => 'vip', 'couleur' => '#112233']);
    $this->actingAs($client)->get(route('reservations.show', $r))->assertOk()
        ->assertSee('Voir le véhicule en 3D')->assertSee('data-categorie="vip"', false)->assertSee('Départ Yopougon');
});

it('n’accepte qu’une couleur valide dans la vue 3D', function () {
    $v = new Vehicule(['couleur' => 'red;background:url(x)']);
    expect($v->couleurSure())->toBe('#FB7212');
});
