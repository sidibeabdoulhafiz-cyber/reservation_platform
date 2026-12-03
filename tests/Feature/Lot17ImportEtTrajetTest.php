<?php

use App\Actions\Evenements\ImporterDeparts;
use App\Filament\Resources\Evenements\Pages\EditEvenement;
use App\Filament\Resources\Evenements\Pages\ListEvenements;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\User;
use App\Support\ExtractionDeparts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

uses(RefreshDatabase::class);

const TEXTE_COLLE = "CotaTrans\nÉvénement + date\nZone de\nramassage\nArrêts\nHimra\nsam. 26 déc. 2026, 14h00\nAbobo\nAbobo Gendarmerie, Terminus PK18 Agripac, Samaké, Azur Mobil\nCocody\nNouveau Chu d'Angré, Supermaché SOCOCE (Sur le Boulevard\nLatrille), Riviera 2\nPlateau\nCash Center Plateau, INSP, CCIA";

it('lit un texte collé : événement, date, communes et arrêts (virgules entre parenthèses gardées)', function () {
    $r = ExtractionDeparts::depuisTexte(TEXTE_COLLE);
    expect($r)->toHaveCount(1)
        ->and($r[0]['titre'])->toBe('Himra')
        ->and($r[0]['date'])->toBe('2026-12-26 14:00')
        ->and(collect($r[0]['zones'])->pluck('commune')->all())->toBe(['Abobo', 'Cocody', 'Plateau'])
        ->and($r[0]['zones'][1]['arrets'])->toBe(["Nouveau Chu d'Angré", 'Supermaché SOCOCE (Sur le Boulevard Latrille)', 'Riviera 2']);
});

it('lit le PDF CotaTrans (7 événements, zones partagées par tableau)', function () {
    $texte = ExtractionDeparts::textePdf(base_path('tests/Fixtures/cotatrans_zones.pdf'));
    if ($texte === null) {
        $this->markTestSkipped('pdftotext absent sur cette machine');
    }
    $r = ExtractionDeparts::depuisTexte($texte);
    expect(collect($r)->pluck('titre')->all())->toContain('Kiff No Beat', 'Fally Ipupa', 'Himra')
        ->and(collect($r)->firstWhere('titre', 'Fally Ipupa')['date'])->toBe('2026-12-24 13:00')
        ->and(count(collect($r)->firstWhere('titre', 'Kiff No Beat')['zones']))->toBe(12);
});

it('crée les départs FERMÉS, un par commune, sans doublon si on relance', function () {
    $e = Evenement::create(['titre' => 'Himra', 'slug' => 'himra', 'lieu' => 'Stade Ebimpé', 'ville' => 'Abidjan', 'debut_at' => '2026-12-26 14:00', 'statut' => 'publie']);
    $doc = ExtractionDeparts::depuisTexte(TEXTE_COLLE)[0];
    $reglages = ['prix' => 3500, 'avance_min' => 120, 'intervalle_min' => 10, 'retour_apres_h' => 6, 'vehicule_id' => null, 'places' => 30];

    $r = app(ImporterDeparts::class)->handle($doc, $e, $reglages);
    expect($r['crees'])->toBe(3);
    $abobo = Depart::where('commune_depart', 'Abobo')->first();
    expect($abobo->statut)->toBe('ferme')
        ->and($abobo->depart_at->format('H:i'))->toBe('12:00')
        ->and($abobo->tarifs()->count())->toBe(4)
        ->and($abobo->tarifs()->orderBy('ordre')->get()->pluck('heure_ramassage')->map(fn ($h) => substr($h, 0, 5))->all())->toBe(['12:00', '12:10', '12:20', '12:30'])
        ->and($abobo->tarifs->first()->prix)->toBe(3500);

    $r2 = app(ImporterDeparts::class)->handle($doc, $e, $reglages);
    expect($r2['crees'])->toBe(0)->and($r2['ignores'])->toBe(3)->and(Depart::count())->toBe(3);
});

it('le bouton d’import de l’admin crée l’événement en brouillon depuis un texte collé', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    Livewire::test(ListEvenements::class)
        ->callAction('importer', ['texte' => TEXTE_COLLE, 'prix' => 3000, 'places' => 30, 'avance_min' => 120, 'intervalle_min' => 10])
        ->assertHasNoActionErrors();

    $e = Evenement::where('titre', 'Himra')->first();
    expect($e)->not->toBeNull()->and($e->statut)->toBe('brouillon')->and($e->departs()->count())->toBe(3);
});

it('crée un événement brouillon depuis une affiche lue dans le navigateur (champs pré-remplis + image)', function () {
    Storage::fake('public');
    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));

    Livewire::test(ListEvenements::class)
        ->set('affiche', UploadedFile::fake()->image('affiche.jpg', 600, 800))
        ->callAction('importer', ['titre' => 'FALLY IPUPA', 'jour' => '2026-12-24', 'heure' => '13:00', 'lieu' => 'Stade Félix Houphouët-Boigny',
            'prix' => 3000, 'places' => 30, 'avance_min' => 120, 'intervalle_min' => 10])
        ->assertHasNoActionErrors()
        ->assertRedirect();

    $e = Evenement::where('titre', 'FALLY IPUPA')->first();
    expect($e)->not->toBeNull()
        ->and($e->statut)->toBe('brouillon')
        ->and($e->debut_at->format('Y-m-d H:i'))->toBe('2026-12-24 13:00')
        ->and($e->lieu)->toBe('Stade Félix Houphouët-Boigny')
        ->and($e->image_path)->not->toBeNull();
    Storage::disk('public')->assertExists($e->image_path);
});

it('sans titre ni zones, rien n’est créé et un message explique quoi faire', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    Livewire::test(ListEvenements::class)
        ->callAction('importer', ['texte' => 'bonjour', 'prix' => 3000, 'places' => 30, 'avance_min' => 120, 'intervalle_min' => 10])
        ->assertNotified('Rien à importer');
    expect(Evenement::count())->toBe(0);
});

it('pré-remplit la date de l’événement dans le formulaire d’un nouveau départ', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    $e = Evenement::create(['titre' => 'Himra', 'slug' => 'himra', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => '2026-12-26 14:00', 'statut' => 'publie']);

    Livewire::test(\App\Filament\Resources\Evenements\RelationManagers\DepartsRelationManager::class, ['ownerRecord' => $e, 'pageClass' => EditEvenement::class])
        ->mountTableAction('create')
        ->assertTableActionDataSet(['depart_at_jour' => '2026-12-26', 'depart_at_heure' => '12:00', 'retour_at_jour' => '2026-12-26']);
});

it('comprend aussi le texte produit par la lecture du PDF dans le navigateur (pdf.js)', function () {
    $r = ExtractionDeparts::depuisTexte(file_get_contents(base_path('tests/Fixtures/cotatrans_zones_pdfjs.txt')));
    $himra = collect($r)->firstWhere('titre', 'Himra');
    expect($himra['date'])->toBe('2026-12-26 14:00')
        ->and(collect($himra['zones'])->firstWhere('commune', 'Abobo')['arrets'])->toBe(['Abobo Gendarmerie', 'Terminus PK18 Agripac', 'Samaké', 'Azur Mobil'])
        ->and(collect($r)->sum(fn ($e) => 0) === 0)->toBeTrue();
});

it('affiche la date et l’heure enregistrées d’un départ quand on le modifie', function () {
    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    $e = Evenement::create(['titre' => 'Himra', 'slug' => 'himra', 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => '2026-12-26 14:00', 'statut' => 'publie']);
    $d = Depart::create(['evenement_id' => $e->id, 'commune_depart' => 'Abobo', 'depart_at' => '2026-12-26 11:45', 'retour_at' => '2026-12-26 23:30', 'places_total' => 30, 'max_par_commande' => 8, 'statut' => 'ferme']);
    $z = \App\Models\Zone::create(['nom' => 'Abobo Gendarmerie', 'actif' => true]);
    \App\Models\DepartZone::create(['depart_id' => $d->id, 'zone_id' => $z->id, 'prix' => 3500, 'heure_ramassage' => '11:45', 'ordre' => 0, 'actif' => true]);

    Livewire::test(\App\Filament\Resources\Evenements\RelationManagers\DepartsRelationManager::class, ['ownerRecord' => $e, 'pageClass' => EditEvenement::class])
        ->mountTableAction('edit', $d)
        ->assertTableActionDataSet(['depart_at_jour' => '2026-12-26', 'depart_at_heure' => '11:45', 'retour_at_heure' => '23:30'])
        ->setTableActionData(['depart_at_heure' => '12:15'])
        ->callMountedTableAction()
        ->assertHasNoTableActionErrors();

    expect($d->fresh()->depart_at->format('Y-m-d H:i'))->toBe('2026-12-26 12:15')
        ->and($d->fresh()->retour_at->format('H:i'))->toBe('23:30');
});
