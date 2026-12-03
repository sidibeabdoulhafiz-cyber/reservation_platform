<?php

use App\Livewire\Conducteur\Profil;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\JournalAudit;
use App\Models\User;
use App\Models\Vehicule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function chauffeur19(): array
{
    $c = User::factory()->create(['role' => 'conducteur', 'actif' => true, 'name' => 'Koffi', 'tel' => '0700000000']);
    $e = Evenement::create(['titre' => 'Concert', 'slug' => 'c'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(3), 'statut' => 'publie']);
    $d = Depart::create(['evenement_id' => $e->id, 'conducteur_id' => $c->id, 'commune_depart' => 'Abobo', 'depart_at' => now()->addDays(3)->subHours(2), 'places_total' => 20, 'max_par_commande' => 8, 'statut' => 'ouvert']);

    return [$c, $d];
}

it('réserve la page au chauffeur', function () {
    $this->actingAs(User::factory()->create(['role' => 'client']))->get(route('conducteur.profil'))->assertForbidden();
    [$c] = chauffeur19();
    $this->actingAs($c)->get(route('conducteur.profil'))->assertOk()->assertSee('Mon profil et mon véhicule');
});

it('crée son véhicule, l’attribue à ses trajets sans véhicule et journalise', function () {
    Storage::fake('public');
    [$c, $d] = chauffeur19();
    $this->actingAs($c);

    Livewire::test(Profil::class)
        ->set('nom', 'Koffi Yao')->set('tel', '07 11 22 33 44')
        ->set('photo', UploadedFile::fake()->image('moi.jpg', 300, 300))
        ->call('choisirCouleur', '#F4F4F4')
        ->set('vNom', 'Sprinter 1')->set('vMarque', 'Mercedes Sprinter')->set('vPlaque', '1234 ab 01')->set('vPlaces', 22)
        ->call('enregistrer')
        ->assertHasNoErrors()->assertSet('enregistre', true);

    $v = Vehicule::where('immatriculation', '1234 AB 01')->first();
    expect($v)->not->toBeNull()
        ->and($v->conducteur_id)->toBe($c->id)
        ->and($v->couleur)->toBe('#F4F4F4')
        ->and($d->fresh()->vehicule_id)->toBe($v->id)
        ->and($c->fresh()->name)->toBe('Koffi Yao')
        ->and($c->fresh()->photo_path)->not->toBeNull()
        ->and(JournalAudit::where('action', 'conducteur.profil_modifie')->count())->toBe(1);
    Storage::disk('public')->assertExists($c->fresh()->photo_path);
});

it('ne peut pas modifier le véhicule d’un autre chauffeur', function () {
    [$c] = chauffeur19();
    $autre = User::factory()->create(['role' => 'conducteur', 'actif' => true]);
    $vAutre = Vehicule::create(['nom' => 'Car autre', 'immatriculation' => '9999 ZZ 01', 'capacite' => 30, 'actif' => true, 'conducteur_id' => $autre->id]);
    $this->actingAs($c);

    Livewire::test(Profil::class)
        ->set('vehiculeId', $vAutre->id)
        ->set('vNom', 'Piraté')->set('vPlaque', '1111 AA 01')->set('vPlaces', 10)
        ->call('enregistrer')
        ->assertForbidden();
    expect($vAutre->fresh()->nom)->toBe('Car autre');
});

it('refuse une immatriculation déjà prise et une couleur invalide', function () {
    [$c] = chauffeur19();
    Vehicule::create(['nom' => 'X', 'immatriculation' => '5555 CC 01', 'capacite' => 30, 'actif' => true]);
    $this->actingAs($c);

    Livewire::test(Profil::class)
        ->set('vNom', 'Mon car')->set('vPlaque', '5555 cc 01')->set('vPlaces', 20)->set('vCouleur', 'red;x')
        ->call('enregistrer')
        ->assertHasErrors(['vPlaque', 'vCouleur']);
});

it('adapte la barre de navigation au rôle', function () {
    [$c] = chauffeur19();
    $this->actingAs($c)->get(route('conducteur.index'))->assertOk()
        ->assertSee('Mes trajets')->assertSee('Mon véhicule')->assertDontSee('>Réservations', false)->assertDontSee('Mon trajet</a>', false);

    $client = User::factory()->create(['role' => 'client', 'actif' => true]);
    $this->actingAs($client)->get(route('home'))->assertOk()->assertSee('Mon trajet')->assertDontSee('Mon véhicule');

    $ctrl = User::factory()->create(['role' => 'controleur', 'actif' => true]);
    $this->actingAs($ctrl)->get(route('alertes'))->assertOk()->assertSee('Contrôle')->assertDontSee('Mon trajet');
});
