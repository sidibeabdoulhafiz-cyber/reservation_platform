<?php

use App\Filament\Resources\Evenements\Pages\EditEvenement;
use App\Filament\Resources\Evenements\Pages\ListEvenements;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

it('imprime les participants par commune, tous véhicules confondus', function () {
    $e = Evenement::create(['titre' => 'Concert', 'slug' => 'concert', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(3), 'statut' => 'publie']);
    $z = Zone::create(['nom' => 'Mairie', 'actif' => true]);
    $ajouter = function (string $commune, array $noms, array $plus = [], string $statut = 'ouvert') use ($e, $z) {
        $d = Depart::create(['evenement_id' => $e->id, 'commune_depart' => $commune, 'depart_at' => now()->addDays(3), 'places_total' => 20, 'places_reservees' => 0, 'max_par_commande' => 10, 'statut' => $statut]);
        $d->tarifs()->create(['zone_id' => $z->id, 'prix' => 2000, 'ordre' => 1, 'heure_ramassage' => '15:00', 'actif' => true]);
        $u = User::factory()->create(['tel' => '+2250700000001']);
        Reservation::create(['ref' => 'R'.uniqid(), 'user_id' => $u->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $z->id, 'quantite' => count($noms), 'passagers' => $noms, 'prix_unitaire' => 2000, 'montant' => 2000, 'statut' => 'payee', ...$plus]);
    };
    $ajouter('Adjamé', ['Awa Koné', 'Fatou Diallo']);
    $ajouter('Adjame', ['Yao Kouassi'], ['renfort_at' => now()]);   // deuxième véhicule, même commune
    $ajouter('Yopougon', ['Mariam Traoré']);
    $ajouter('Yopougon', ['Pas Payé'], ['statut' => 'a_payer']);
    $ajouter('Cocody', ['Départ Annulé'], [], 'annule');

    $url = fn (array $p = []) => route('evenements.participants', [$e->id, ...$p]);
    $this->get($url())->assertRedirect();
    $this->actingAs(User::factory()->create())->get($url())->assertForbidden();
    $this->actingAs(User::factory()->create(['role' => 'controleur', 'actif' => true]))->get($url())->assertForbidden();

    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    $this->get($url())->assertOk()->assertSee('Adjamé : 3 participants')->assertSee('Yopougon : 1 participant')
        ->assertSeeInOrder(['Awa Koné', 'Fatou Diallo', 'Mariam Traoré'])->assertSee('Attend un véhicule')->assertSee('+2250700000001')->assertSee('15h00')
        ->assertDontSee('Pas Payé')->assertDontSee('Départ Annulé');
    $this->get($url(['commune' => 'adjame']))->assertOk()->assertSee('Yao Kouassi')->assertDontSee('Mariam Traoré')->assertSee('Yopougon (1)');
    expect($this->get($url(['commune' => 'adjame', 'format' => 'excel']))->assertOk()->streamedContent())->toStartWith('PK');

    Livewire::test(ListEvenements::class)->assertTableActionHasUrl('participants', $url(), $e);
    Livewire::test(EditEvenement::class, ['record' => $e->getRouteKey()])->assertActionHasUrl('participants', $url());
});

function depart35(array $plus = []): Depart
{
    $e = Evenement::create(['titre' => 'Concert Ima', 'slug' => 'c'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(3), 'statut' => 'publie']);
    $d = Depart::create(['evenement_id' => $e->id, 'commune_depart' => 'Adjamé', 'depart_at' => now()->addDays(3)->setTime(16, 0), 'retour_at' => now()->addDays(3)->setTime(23, 0), 'places_total' => 20, 'places_reservees' => 0, 'max_par_commande' => 10, 'statut' => 'ouvert', ...$plus]);
    $z = Zone::firstOrCreate(['nom' => 'Mairie'], ['actif' => true]);
    $d->tarifs()->create(['zone_id' => $z->id, 'prix' => 2000, 'ordre' => 1, 'heure_ramassage' => '16:00', 'point_rdv' => 'Pharmacie', 'actif' => true]);

    return $d;
}

function passager35(Depart $d, string $nom, array $plus = []): Reservation
{
    $r = Reservation::create(['ref' => 'R'.strtoupper(uniqid()), 'user_id' => User::factory()->create(['tel' => '+2250700000009'])->id, 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $d->tarifs()->first()->zone_id, 'quantite' => 1, 'prix_unitaire' => 2000, 'montant' => 2000, 'statut' => 'payee', ...$plus]);
    $r->billets()->create(['depart_id' => $d->id, 'numero' => 'TR-'.strtoupper(substr(uniqid(), -9)), 'nom_passager' => $nom, 'statut' => 'valide']);

    return $r;
}

it('montre à l’agent de bord les clients de son véhicule seulement, plusieurs jours avant', function () {
    $agent = User::factory()->create(['role' => 'controleur', 'actif' => true]);
    $page = App\Livewire\Controle\MesPassagers::class;
    $this->actingAs(User::factory()->create())->get(route('controle.passagers'))->assertForbidden();
    $this->actingAs($agent)->get(route('controle.passagers'))->assertOk()->assertSee('Aucun véhicule ne vous est confié');

    $sien = depart35(['controleur_id' => $agent->id]);
    $autre = depart35();
    $awa = passager35($sien, 'Awa Koné');
    passager35($sien, 'Sans Véhicule', ['renfort_at' => now()]);
    passager35($autre, 'Yao Kouassi');

    $this->get(route('controle.passagers'))->assertOk()->assertSee('Awa Koné')->assertSee('tel:+2250700000009', false)->assertSee('Pharmacie')->assertSee('Attendu')
        ->assertDontSee('Yao Kouassi')->assertDontSee('Sans Véhicule');
    $this->get(route('controle.passagers', ['depart' => $autre->id]))->assertOk()->assertSee('Awa Koné')->assertDontSee('Yao Kouassi');

    // Le jour J, avec plusieurs départs en même temps, le scanner s'ouvre directement sur son véhicule.
    $this->travelTo($sien->depart_at->copy()->subHour());
    Livewire::test(App\Livewire\Controle\Scanner::class)->assertSet('departId', $sien->id)
        ->set('numero', $awa->billets()->first()->numero)->call('verifier')->assertSet('statut', 'valide');
    Livewire::test($page)->assertSee('À bord');
});

it('règle le retour de tous les cars de l’événement en une fois', function () {
    Illuminate\Support\Facades\Mail::fake();
    $d = depart35();
    $e = $d->evenement;
    $deux = Depart::create([...$d->only(['evenement_id', 'depart_at', 'places_total', 'places_reservees', 'max_par_commande', 'statut']), 'commune_depart' => 'Yopougon']);
    passager35($d, 'Awa Koné');
    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    $page = fn () => Livewire::test(EditEvenement::class, ['record' => $e->getRouteKey()]);

    $page()->assertSee('Heure de retour')->callAction('reglerRetour', ['choix' => 60])->assertHasNoActionErrors();
    expect($d->fresh()->retourTexte())->toBe('1 heure après la fin du concert')->and($deux->fresh()->retour_apres_min)->toBe(60);
    Illuminate\Support\Facades\Mail::assertNothingSent();

    $page()->callAction('reglerRetour', ['choix' => 0, 'heure' => '01:30', 'prevenir' => true])->assertHasNoActionErrors();
    expect($d->fresh()->retour_at->format('Y-m-d H:i'))->toBe($d->depart_at->copy()->addDay()->format('Y-m-d').' 01:30')->and($d->fresh()->retour_apres_min)->toBeNull();
    Illuminate\Support\Facades\Mail::assertSent(App\Mail\InfoTrajet::class, 1);

    Livewire::test(App\Filament\Resources\Departs\Pages\ManageDeparts::class)->callTableBulkAction('reglerRetours', [$deux], ['choix' => 30]);
    expect($deux->fresh()->retour_apres_min)->toBe(30)->and($d->fresh()->retour_apres_min)->toBeNull();
});
