<?php

use App\Filament\Resources\AvisClients\Pages\ManageAvis;
use App\Mail\RemerciementEvenement;
use App\Models\Avis;
use App\Models\Campagne;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\User;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function voyage38(string $nom = 'Karim Bamba', ?Evenement $e = null): array
{
    $e ??= Evenement::create(['titre' => 'Concert Tiakola', 'slug' => 'c'.uniqid(), 'lieu' => 'Palais', 'ville' => 'Abidjan', 'debut_at' => now()->subDays(3), 'statut' => 'termine']);
    $d = $e->departs()->first() ?? Depart::create(['evenement_id' => $e->id, 'commune_depart' => 'Cocody', 'depart_at' => now()->subDays(3), 'retour_apres_min' => 30, 'places_total' => 20, 'places_reservees' => 0, 'max_par_commande' => 6, 'statut' => 'ouvert']);
    $z = Zone::firstOrCreate(['nom' => 'Angré'], ['actif' => true]);
    $u = User::factory()->create(['name' => $nom, 'role' => 'client', 'actif' => true]);
    $u->reservations()->create(['ref' => 'RES-'.strtoupper(substr(uniqid(), -6)), 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $z->id, 'quantite' => 1, 'passagers' => [$nom], 'prix_unitaire' => 3000, 'montant' => 3000, 'statut' => 'payee']);

    return [$u, $e];
}

function avis38(User $u, Evenement $e, array $champs = []): Avis
{
    return Avis::create([...['user_id' => $u->id, 'evenement_id' => $e->id, 'note' => 5, 'texte' => 'Très bon trajet', 'accord_public' => true], ...$champs]);
}

it('met des étoiles cliquables et un lien d’avis dans l’e-mail', function () {
    [$u, $e] = voyage38();
    $html = (new RemerciementEvenement(new Campagne(['evenement_id' => $e->id, 'sujet' => 'x', 'message' => 'Merci', 'services' => ['personnel'], 'evenements_a_venir' => false]), $u))->render();
    expect($html)->toContain('/avis/'.$u->id.'/'.$e->id)->toContain('note=5')->toContain('Donner mon avis')->not->toContain('&lt;p')->not->toContain('##');
    preg_match('/href="([^"]*note=4)"/', $html, $m);
    $this->get(html_entity_decode($m[1]))->assertOk()->assertSee('Comment s’est passé votre voyage')->assertSee('note: 4', false);
    $this->get(html_entity_decode($m[1]))->assertSee('avis-etoiles arrive', false)->assertSee('avis-teinte', false);   // animées aussi depuis l'e-mail, et en « animations réduites »
});

it('enregistre une note, un avis et une photo, une seule fois par événement', function () {
    Storage::fake('public');
    [$u, $e] = voyage38();
    $lien = Avis::lien($u, $e);
    $this->post($lien, ['texte' => 'Super'])->assertRedirect($lien)->assertSessionHasErrors('note');
    $this->post($lien, ['note' => 9])->assertSessionHasErrors('note');
    $this->post($lien, ['note' => 5, 'texte' => 'Chauffeur <b>ponctuel</b>', 'photo' => UploadedFile::fake()->image('moi.jpg', 900, 900)])->assertRedirect($lien)->assertSessionHas('avis_ok');

    $a = Avis::sole();
    expect($a->note)->toBe(5)->and($a->texte)->toBe('Chauffeur ponctuel')->and($a->accord_public)->toBeNull()->and($a->publie_at)->toBeNull();
    Storage::disk('public')->assertExists($a->photo_path);
    expect(getimagesizefromstring(Storage::disk('public')->get($a->photo_path))[0])->toBe(256);

    // Modifié après publication : l'administrateur doit le revoir.
    $a->update(['accord_public' => true]);
    $a->decider(true);
    $this->post($lien, ['note' => 2, 'texte' => 'Finalement déçu']);
    expect(Avis::count())->toBe(1)->and($a->fresh()->note)->toBe(2)->and($a->fresh()->publie_at)->toBeNull()->and($a->fresh()->vu_at)->toBeNull()->and($a->fresh()->accord_public)->toBeNull();
});

it('demande l’accord après l’envoi, avec Oui ou Non', function () {
    [$u, $e] = voyage38();
    $lien = Avis::lien($u, $e);
    $accord = Avis::lien($u, $e, 'avis.accord');
    $this->get($lien)->assertDontSee('J’accepte')->assertSee('avis-doigt', false);
    $this->post($accord, ['accord' => 1])->assertNotFound();
    $this->followingRedirects()->post($lien, ['note' => 5])->assertSee('Afficher votre avis sur notre site')->assertSee('Oui, l’afficher')->assertSee('Non merci')->assertSee('Karim B.');

    $a = Avis::sole();
    $a->decider(true);
    expect($a->fresh()->publie_at)->toBeNull();   // sans réponse, il reste privé
    $this->postJson($accord, ['accord' => 1])->assertNoContent();
    $a->fresh()->decider(true);
    expect($a->fresh()->accord_public)->toBeTrue()->and(Avis::publics()->count())->toBe(1);
    $this->withoutExceptionHandling()->followingRedirects()->post($accord, ['accord' => 0])->assertOk()->assertDontSee('Oui, l’afficher');
    expect($a->fresh()->accord_public)->toBeFalse()->and(Avis::publics()->count())->toBe(0);
    // Lien rouvert plus tard : on ne redemande pas un avis, sauf si le client veut le modifier.
    $this->get($lien)->assertOk()->assertSee('Vous avez déjà donné votre avis')->assertDontSee('Envoyer mon avis');
    $this->get($lien.'&modifier=1')->assertOk()->assertSee('Envoyer mon avis');
    $this->withExceptionHandling()->post('/avis/'.$u->id.'/'.$e->id.'/accord', ['accord' => 1])->assertForbidden();
});

it('refuse un lien modifié et une personne qui n’a pas voyagé', function () {
    [$u, $e] = voyage38();
    $autre = User::factory()->create(['actif' => true]);
    $this->get(str_replace('/avis/'.$u->id.'/', '/avis/'.$autre->id.'/', Avis::lien($u, $e)))->assertForbidden();
    $this->post('/avis/'.$u->id.'/'.$e->id, ['note' => 5])->assertForbidden();
    $this->post(Avis::lien($autre, $e), ['note' => 5])->assertSessionHas('avis_refus');
    // Dit tout de suite, sans formulaire à remplir pour rien.
    $this->get(Avis::lien($autre, $e))->assertOk()->assertSee('Seuls les clients qui ont voyagé')->assertDontSee('Envoyer mon avis');
    expect(Avis::count())->toBe(0);
});

it('fait suivre à l’essai de l’administrateur le même chemin qu’un avis de client, sans le montrer au public', function () {
    [$u, $e] = voyage38();
    $admin = User::factory()->create(['name' => 'Aya Essai', 'role' => 'admin', 'actif' => true]);
    $lien = Avis::lien($admin, $e);
    $this->get($lien)->assertOk()->assertSee('la mention « Essai »')->assertSee('Envoyer mon avis');
    $this->followingRedirects()->post($lien, ['note' => 1, 'texte' => 'Mon essai'])->assertSee('Merci pour votre avis, Aya')->assertSee('Afficher votre avis sur notre site')->assertSee('Mon essai');
    $this->postJson(Avis::lien($admin, $e, 'avis.accord'), ['accord' => 1])->assertNoContent();
    $essai = Avis::sole();
    $client = avis38($u, $e, ['texte' => 'Avis du client']);
    expect($essai->estEssai())->toBeTrue()->and($client->estEssai())->toBeFalse()
        ->and(Avis::essais()->pluck('id')->all())->toBe([$essai->id])->and(Avis::clients()->pluck('id')->all())->toBe([$client->id]);

    // Dans l'administration : visible, marqué, publiable, mais hors du total et de la moyenne.
    $this->actingAs($admin);
    Livewire::test(ManageAvis::class)->assertCanSeeTableRecords([$essai, $client])->assertSee('Mon essai')->assertSee('Essai')
        ->callTableAction('publier', $essai)->callTableAction('publier', $client)
        ->filterTable('etat', 'essai')->assertCanSeeTableRecords([$essai])->assertCanNotSeeTableRecords([$client]);
    Livewire::test(\App\Filament\Resources\AvisClients\Widgets\BilanAvis::class)->assertSee('1 essai en plus')->assertSee('5,0 sur 5');

    // Sur l'accueil : l'administrateur voit les deux, le public et les clients seulement le vrai.
    $this->get(route('home'))->assertSee('Mon essai')->assertSee('Essai, visible par vous seul')->assertSee('Avis du client');
    $this->actingAs($u)->get(route('home'))->assertDontSee('Mon essai')->assertSee('Avis du client');
    auth()->logout();
    $this->get(route('home'))->assertDontSee('Mon essai')->assertDontSee('visible par vous seul')->assertSee('Avis du client');

    // Un administrateur qui a vraiment voyagé donne un vrai avis.
    $u->update(['role' => 'admin']);
    expect($client->fresh()->estEssai())->toBeFalse()->and(Avis::clients()->count())->toBe(1);
    // Avant la fin de l'événement, un client attend, l'administrateur peut essayer.
    $u->update(['role' => 'client']);
    $client->delete();
    $e->update(['statut' => 'publie', 'debut_at' => now()->addDay()]);
    $this->get(Avis::lien($u, $e))->assertOk()->assertSee('après l’événement')->assertDontSee('Envoyer mon avis');
    $this->get($lien.'&modifier=1')->assertOk()->assertSee('Envoyer mon avis');
});

it('n’affiche sur l’accueil que les avis choisis par l’administrateur', function () {
    $this->get(route('home'))->assertOk()->assertDontSee('Ils ont voyagé avec nous');
    [$karim, $e] = voyage38();
    $a = avis38($karim, $e, ['texte' => 'Avis de Karim']);
    $b = avis38(voyage38('Awa Koné', $e)[0], $e, ['texte' => 'Avis de Awa']);
    $c = avis38(voyage38('Yao Kouassi', $e)[0], $e, ['texte' => 'Avis sans accord', 'accord_public' => false]);
    expect($a->initiales())->toBe('KB')->and($a->nomPublic())->toBe('Karim B.')->and($b->initiales())->toBe('AK');

    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    Livewire::test(ManageAvis::class)->assertOk()->assertSee('Karim Bamba')
        ->callTableAction('publier', $a)->callTableAction('garder', $b)->assertTableActionHidden('publier', $c)
        ->callTableBulkAction('publierPlusieurs', [$c]);
    auth()->logout();

    $this->get(route('home'))->assertSee('Ils ont voyagé avec nous')->assertSee('Avis de Karim')->assertSee('Karim B.')->assertDontSee('Karim Bamba')
        ->assertDontSee('Avis de Awa')->assertDontSee('Avis sans accord')->assertDontSee('Mettre en pause');

    $b->decider(true);
    avis38(voyage38('Fatou Diallo', $e)[0], $e)->decider(true);
    $this->get(route('home'))->assertSee('Mettre en pause')->assertSee('avis-roule', false);
    $a->fresh()->decider(false);
    $this->get(route('home'))->assertDontSee('Avis de Karim');
});
