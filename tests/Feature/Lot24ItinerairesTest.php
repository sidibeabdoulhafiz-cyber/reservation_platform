<?php

namespace Tests\Feature;

use App\Actions\Itineraires\CreerDepartDepuisItineraire;
use App\Actions\Itineraires\MemoriserItineraire;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Itineraire;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Bibliothèque d'itinéraires : mémorisation sans doublon, variante si modifié, réutilisation sur un autre événement. */
class Lot24ItinerairesTest extends TestCase
{
    use RefreshDatabase;

    private function evenement(string $titre = 'Concert', string $debut = '2026-12-20 18:00'): Evenement
    {
        return Evenement::create(['titre' => $titre, 'slug' => 'e'.uniqid(), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => $debut, 'statut' => 'publie']);
    }

    /** Départ « Abobo » : Zoo 16:00 (2 000 F, devant le zoo), Carrefour Azur 16:10, Mairie 16:20, Agripac 16:35. */
    private function departAbobo(Evenement $e, array $prix = [2000, 2000, 1500, 1500]): Depart
    {
        $d = Depart::create(['evenement_id' => $e->id, 'commune_depart' => 'Abobo', 'depart_at' => $e->debut_at->copy()->setTime(16, 0), 'places_total' => 30, 'places_reservees' => 0, 'max_par_commande' => 8, 'statut' => 'ouvert']);
        foreach ([['Zoo d’Abobo', '16:00', 'devant le zoo'], ['Carrefour Azur', '16:10', null], ['Mairie d’Abobo', '16:20', null], ['Agripac', '16:35', null]] as $i => [$nom, $h, $rdv]) {
            $z = Zone::firstOrCreate(['nom' => $nom], ['prix_defaut' => 0, 'actif' => true]);
            $d->tarifs()->create(['zone_id' => $z->id, 'ordre' => $i, 'principal' => $i === 0, 'prix' => $prix[$i], 'point_rdv' => $rdv, 'heure_ramassage' => $h, 'actif' => true]);
        }

        return $d;
    }

    public function test_un_depart_enregistre_devient_un_itineraire(): void
    {
        $d = $this->departAbobo($this->evenement());
        $i = app(MemoriserItineraire::class)->depuisDepart($d);

        $this->assertSame('Abobo : Zoo d’Abobo → Agripac', $i->nom);
        $this->assertSame($i->id, $d->fresh()->itineraire_id);
        $this->assertSame([0, 10, 20, 35], $i->arrets->pluck('decalage_min')->all());
        $this->assertSame('devant le zoo', $i->arrets->first()->point_rdv);
        $this->assertSame('1 500 – 2 000 F', $i->fourchettePrix());
    }

    public function test_meme_trajet_memes_prix_pas_de_doublon_meme_a_une_autre_heure(): void
    {
        $m = app(MemoriserItineraire::class);
        $a = $m->depuisDepart($this->departAbobo($this->evenement('A')));
        $autre = $this->departAbobo($this->evenement('B', '2027-01-10 20:00'));
        $autre->tarifs()->update(['heure_ramassage' => '18:00']);   // les heures changent d'un événement à l'autre
        $b = $m->depuisDepart($autre);

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Itineraire::count());
        $this->assertSame(2, $b->fresh()->utilisations);
    }

    public function test_prix_modifies_nouvelle_variante_ancienne_intacte(): void
    {
        $m = app(MemoriserItineraire::class);
        $a = $m->depuisDepart($this->departAbobo($this->evenement('A')));
        $b = $m->depuisDepart($this->departAbobo($this->evenement('B'), [2500, 2500, 2000, 2000]));

        $this->assertNotSame($a->id, $b->id);
        $this->assertSame('Abobo : Zoo d’Abobo → Agripac · 2 000–2 500 F', $b->nom);
        $this->assertSame([2000, 2000, 1500, 1500], $a->fresh()->arrets->pluck('prix')->all());
    }

    public function test_reutilisation_sur_un_autre_evenement_avec_les_ecarts_horaires(): void
    {
        $i = app(MemoriserItineraire::class)->depuisDepart($this->departAbobo($this->evenement('A')));
        $e2 = $this->evenement('B', '2027-01-10 20:00');
        $v = Vehicule::create(['nom' => 'Car 50', 'capacite' => 50, 'actif' => true]);

        $d = app(CreerDepartDepuisItineraire::class)->handle($i, $e2, ['depart_at' => Carbon::parse('2027-01-10 18:00'), 'vehicule_id' => $v->id, 'statut' => 'ouvert']);

        $this->assertSame('Abobo', $d->commune_depart);
        $this->assertSame($i->id, $d->itineraire_id);
        $this->assertSame(50, $d->places_total);
        $t = $d->tarifs()->orderBy('ordre')->get();
        $this->assertSame(['18:00', '18:10', '18:20', '18:35'], $t->map(fn ($x) => substr($x->heure_ramassage, 0, 5))->all());
        $this->assertSame([2000, 2000, 1500, 1500], $t->pluck('prix')->all());
        $this->assertSame('devant le zoo', $t->first()->point_rdv);
    }

    public function test_bouton_bibliotheque_cree_plusieurs_departs_et_ignore_ceux_deja_presents(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        $m = app(MemoriserItineraire::class);
        $a = $m->depuisDepart($this->departAbobo($this->evenement('A')));
        $b = $m->depuisDepart($this->departAbobo($this->evenement('B'), [3000, 3000, 3000, 3000]));
        $e = $this->evenement('Nouveau', '2027-02-14 20:00');

        \Livewire\Livewire::test(\App\Filament\Resources\Evenements\RelationManagers\DepartsRelationManager::class, [
            'ownerRecord' => $e, 'pageClass' => \App\Filament\Resources\Evenements\Pages\EditEvenement::class,
        ])->callAction(\Filament\Actions\Testing\TestAction::make('depuisBibliotheque')->table(), [
            'itineraires' => [$a->id, $b->id], 'jour' => '2027-02-14', 'heure' => '18:00', 'retour_apres_min' => 0, 'retour' => '01:00', 'places' => 40, 'statut' => 'ouvert',
        ])->assertHasNoFormErrors();

        $this->assertSame(2, $e->departs()->count());
        $d = $e->departs()->where('itineraire_id', $b->id)->first();
        $this->assertSame('2027-02-15 01:00', $d->retour_at->format('Y-m-d H:i'));   // retour après minuit
        $this->assertSame([3000, 3000, 3000, 3000], $d->tarifs()->orderBy('ordre')->pluck('prix')->all());
    }

    private function admin(): User
    {
        $u = User::factory()->create(['role' => 'admin', 'actif' => true]);
        $this->actingAs($u);

        return $u;
    }

    private function onglet(Evenement $e)
    {
        return \Livewire\Livewire::test(\App\Filament\Resources\Evenements\RelationManagers\DepartsRelationManager::class, [
            'ownerRecord' => $e, 'pageClass' => \App\Filament\Resources\Evenements\Pages\EditEvenement::class,
        ]);
    }

    /** Ce que l'aperçu du navigateur envoie après correction (prix et heures par arrêt). */
    private function structure(): string
    {
        return json_encode(['blocs' => [['titre' => 'Concert', 'date' => '2026-12-20 18:00', 'departs' => [
            ['nom' => 'Abobo', 'arrets' => [
                ['nom' => 'Bobo', 'prix' => 2000, 'heure' => '16:30', 'rdv' => 'devant le zoo'],
                ['nom' => 'carrefour  AZUR', 'prix' => 2000, 'heure' => '16:40', 'rdv' => null],
                ['nom' => 'Agripac', 'prix' => '1 500', 'heure' => '17:00', 'rdv' => null],
            ]],
            ['nom' => 'Yopougon', 'arrets' => [['nom' => 'Siporex', 'prix' => 2500, 'heure' => null, 'rdv' => '<b>en face</b> de la pharmacie']]],
        ]]]]);
    }

    public function test_structure_du_navigateur_nettoyee_et_bornee(): void
    {
        $docs = \App\Support\StructureImport::lire(json_encode(['blocs' => [['titre' => '<script>x</script>Titre', 'date' => '2026-02-30 10:00', 'departs' => [
            ['nom' => '', 'arrets' => [['nom' => str_repeat('A', 200), 'prix' => '-5', 'heure' => '25:00'], ['nom' => '   ', 'prix' => 1]]],
            ['nom' => 'Vide', 'arrets' => []],
            'pas un tableau',
        ]]]]));

        $this->assertSame('xTitre', $docs[0]['titre']);
        $this->assertNull($docs[0]['date']);                       // 30 février : refusé
        $this->assertCount(1, $docs[0]['zones']);                  // départ sans arrêt ignoré
        $a = $docs[0]['zones'][0]['arrets'][0];
        $this->assertSame(80, mb_strlen($a['nom']));
        $this->assertSame(5, $a['prix']);                          // signe retiré, jamais négatif
        $this->assertNull($a['heure']);
        $this->assertSame([], \App\Support\StructureImport::lire('{"pas":"bon"}'));
    }

    public function test_import_dans_l_onglet_prix_et_heures_par_arret_arrets_connus_reconnus(): void
    {
        $this->admin();
        $azur = Zone::create(['nom' => 'Carrefour Azur', 'prix_defaut' => 1800, 'actif' => true]);
        $e = $this->evenement();

        $this->onglet($e)->callAction(\Filament\Actions\Testing\TestAction::make('importer')->table(), [
            'structure' => $this->structure(), 'avance_min' => 120, 'intervalle_min' => 10, 'places' => 30,
        ])->assertHasNoFormErrors();

        $abobo = $e->departs()->where('commune_depart', 'Abobo')->first();
        $this->assertSame('ferme', $abobo->statut);
        $this->assertSame('2026-12-20 16:30', $abobo->depart_at->format('Y-m-d H:i'));   // heure du 1er arrêt lue
        $t = $abobo->tarifs()->orderBy('ordre')->get();
        $this->assertSame([2000, 2000, 1500], $t->pluck('prix')->all());
        $this->assertSame(['16:30', '16:40', '17:00'], $t->map(fn ($x) => substr($x->heure_ramassage, 0, 5))->all());
        $this->assertSame($azur->id, $t[1]->zone_id);              // « carrefour  AZUR » = arrêt existant
        $this->assertSame('devant le zoo', $t[0]->point_rdv);
        $this->assertNotNull($abobo->itineraire_id);              // rejoint la bibliothèque
        $this->assertSame('en face de la pharmacie', $e->departs()->where('commune_depart', 'Yopougon')->first()->tarifs->first()->point_rdv);
        $this->assertSame(2, Itineraire::count());
    }

    public function test_import_refuse_les_arrets_sans_prix(): void
    {
        $this->admin();
        $e = $this->evenement();
        $s = json_encode(['blocs' => [['departs' => [['nom' => 'Abobo', 'arrets' => [['nom' => 'Inconnu', 'prix' => null]]]]]]]);

        $this->onglet($e)->callAction(\Filament\Actions\Testing\TestAction::make('importer')->table(), [
            'structure' => $s, 'avance_min' => 120, 'intervalle_min' => 10, 'places' => 30,
        ])->assertNotified('Prix manquants');
        $this->assertSame(0, $e->departs()->count());
    }

    public function test_import_dans_la_bibliotheque_sans_doublon(): void
    {
        $this->admin();
        $page = \Livewire\Livewire::test(\App\Filament\Resources\Itineraires\Pages\ManageItineraires::class);
        $page->callAction('importerBibliotheque', ['structure' => $this->structure(), 'intervalle_min' => 10])->assertHasNoFormErrors();
        $this->assertSame(2, Itineraire::count());
        $i = Itineraire::where('commune_depart', 'Abobo')->first();
        $this->assertSame([0, 10, 30], $i->arrets->pluck('decalage_min')->all());
        $this->assertSame(0, Depart::count());                    // aucun départ, aucun événement

        $page->callAction('importerBibliotheque', ['structure' => $this->structure(), 'intervalle_min' => 10]);
        $this->assertSame(2, Itineraire::count());
    }

    public function test_formulaire_partir_d_un_itineraire_puis_modifie_devient_une_variante(): void
    {
        $this->admin();
        $i = app(MemoriserItineraire::class)->depuisDepart($this->departAbobo($this->evenement('A')));
        $e = $this->evenement('B', '2027-03-01 20:00');
        $v = Vehicule::create(['nom' => 'Car', 'capacite' => 40, 'actif' => true]);

        $lw = $this->onglet($e)->mountAction(\Filament\Actions\Testing\TestAction::make('create')->table())
            ->fillForm(['depart_at_jour' => '2027-03-01', 'depart_at_heure' => '18:00'])
            ->fillForm(['itineraire_source' => $i->id]);
        $tarifs = $lw->instance()->mountedActions[0]['data']['tarifs'];
        $this->assertCount(4, $tarifs);
        $this->assertSame(['18:00', '18:10', '18:20', '18:35'], array_values(array_map(fn ($t) => $t['heure_ramassage'], $tarifs)));

        // On change un prix avant d'enregistrer : nouvelle variante, l'ancienne reste.
        $k = array_key_last($tarifs);
        $lw->fillForm(["tarifs.$k.prix" => 2500, 'vehicule_id' => $v->id, 'places_total' => 40, 'max_par_commande' => 8, 'statut' => 'ouvert'])
            ->callMountedAction()->assertHasNoFormErrors();

        $d = $e->departs()->first();
        $this->assertSame('Abobo', $d->commune_depart);
        $this->assertNotSame($i->id, $d->itineraire_id);
        $this->assertSame(2, Itineraire::count());
        $this->assertSame([2000, 2000, 1500, 2500], $d->itineraire->arrets->pluck('prix')->all());
    }

    public function test_position_gps_collee_depuis_google_maps(): void
    {
        $this->assertSame([5.3456789, -4.0123], \App\Filament\Resources\Departs\DepartResource::lireGps('5.3456789, -4.0123'));
        $this->assertSame([5.35, -4.01], \App\Filament\Resources\Departs\DepartResource::lireGps('https://www.google.com/maps/@5.35,-4.01,17z'));
        $this->assertNull(\App\Filament\Resources\Departs\DepartResource::lireGps('pas une position'));
        $this->assertNull(\App\Filament\Resources\Departs\DepartResource::lireGps('95, 10'));
    }

    public function test_page_itineraires_et_ajout_groupe_a_un_evenement(): void
    {
        $this->admin();
        $i = app(MemoriserItineraire::class)->depuisDepart($this->departAbobo($this->evenement('A')));
        $e = $this->evenement('Futur', now()->addMonth()->setTime(20, 0)->toDateTimeString());

        \Livewire\Livewire::test(\App\Filament\Resources\Itineraires\Pages\ManageItineraires::class)
            ->assertCanSeeTableRecords([$i])
            ->assertSee('Zoo d’Abobo → Carrefour Azur')
            ->callTableBulkAction('ajouterEvenement', [$i], ['evenement_id' => $e->id, 'heure' => '17:30'])
            ->assertHasNoFormErrors();

        $d = $e->departs()->first();
        $this->assertSame('17:30', $d->depart_at->format('H:i'));
        $this->assertSame('ferme', $d->statut);
    }

    public function test_commande_remplit_la_bibliotheque_avec_les_departs_existants(): void
    {
        $this->departAbobo($this->evenement('A'));
        $this->departAbobo($this->evenement('B'));
        $this->departAbobo($this->evenement('C'), [3000, 3000, 3000, 3000]);

        $this->artisan('itineraires:remplir')->expectsOutputToContain('2 itinéraire(s) ajouté(s)')->assertSuccessful();
        $this->assertSame(0, Depart::whereNull('itineraire_id')->count());
        $this->artisan('itineraires:remplir')->expectsOutputToContain('0 itinéraire(s) ajouté(s)');
    }
}
