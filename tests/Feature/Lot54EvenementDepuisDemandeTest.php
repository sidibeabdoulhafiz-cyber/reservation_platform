<?php

namespace Tests\Feature;

use App\Actions\Messages\CreerEvenementBrouillon;
use App\Actions\Messages\RemplirTrajet;
use App\Actions\Messages\RepondreMessage;
use App\Filament\Resources\Messages\Pages\ManageMessages;
use App\Livewire\Pages\CompleterDemande;
use App\Livewire\Pages\Organisateurs;
use App\Mail\NouveauMessage;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Message;
use App\Models\User;
use App\Models\Vehicule;
use App\Models\Zone;
use App\Support\DemandeTransport;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Tests\TestCase;

/** Une demande bien remplie remplit l'événement (départ, arrêts, heures, retour) ; sinon le client laisse CotaTrans gérer. */
class Lot54EvenementDepuisDemandeTest extends TestCase
{
    use RefreshDatabase;

    private function jour(): string
    {
        return today()->addDays(10)->toDateString();
    }

    private function formulaire(array $valeurs = [])
    {
        Mail::fake();
        $f = Livewire::test(Organisateurs::class)->set('nom', 'Awa Koné')->set('email', 'awa@exemple.com')->set('tel', '0700000000')
            ->set('type_evenement', 'concert')->set('evenement', 'Concert Live')->set('date_evenement', $this->jour())
            ->set('lieu', 'Stade FHB')->set('participants', '40');
        foreach ($valeurs as $k => $v) {
            $f->set($k, $v);
        }

        return $f;
    }

    public function test_le_trajet_du_client_remplit_l_evenement(): void
    {
        $cocody = Zone::create(['nom' => 'Cocody', 'prix_defaut' => 3000, 'ordre' => 1, 'actif' => true]);
        Vehicule::create(['nom' => 'Car', 'capacite' => 30, 'actif' => true]);
        $this->formulaire(['heure_arrivee' => '18:00', 'heure_depart' => '15:00', 'heure_retour' => '02:00', 'date_retour' => today()->addDays(11)->toDateString(),
            'arrets' => [
                ['lieu' => 'Cocody, pharmacie Saint-Jean', 'heure' => '', 'nb' => '20'],
                ['lieu' => 'Marcory grand marché', 'heure' => '16:10', 'nb' => '10'],
                ['lieu' => 'cocody, Angré terminus 81', 'heure' => '15:30', 'nb' => '10'],
            ]])->assertSet('ouverture', 'public')->call('envoyer')->assertHasNoErrors()->assertSet('envoye', true);

        $m = Message::firstOrFail();
        $this->assertSame(0, Evenement::count());   // rien n'est créé sans l'équipe
        $evt = app(CreerEvenementBrouillon::class)->handle($m);

        $this->assertSame('brouillon', $evt->statut);
        $this->assertSame('public', $evt->visibilite);
        $this->assertSame($this->jour().' 18:00', $evt->debut_at->format('Y-m-d H:i'));
        $d = $evt->departs()->sole();
        $this->assertSame('ferme', $d->statut);
        $this->assertSame('Cocody', $d->commune_depart);
        $this->assertSame($this->jour().' 15:00', $d->depart_at->format('Y-m-d H:i'));
        $this->assertSame(today()->addDays(11)->toDateString().' 02:00', $d->retour_at->format('Y-m-d H:i'));
        $this->assertSame(30, $d->places_total);
        $lignes = $d->tarifs()->with('zone')->orderBy('ordre')->get()->map(fn ($t) => [$t->zone->nom, $t->point_rdv, $t->heure(), $t->prix])->all();
        $this->assertSame([
            ['Cocody', 'pharmacie Saint-Jean', '15h00', 3000],
            ['cocody, Angré terminus 81', null, '15h30', 0],
            ['Marcory', 'grand marché', '16h10', 0],
        ], $lignes);
        $this->assertSame(3, Zone::count());

        // Deuxième clic : ni événement ni départ en double.
        app(CreerEvenementBrouillon::class)->handle($m->fresh());
        $this->assertSame([1, 1], [Evenement::count(), Depart::count()]);
        $this->get('/evenements/'.$evt->slug)->assertNotFound();

        // Publié sans ouvrir le départ : personne ne peut réserver à 0 F.
        $evt->update(['statut' => 'publie']);
        $this->assertSame(0, $evt->departs()->ouverts()->count());
    }

    public function test_sortie_privee_sans_evenement_et_evenement_sur_invitation(): void
    {
        $base = ['type_evenement' => 'anniversaire', 'arrets.0.lieu' => 'Yopougon, Siporex', 'horaires_inconnus' => true];
        $this->formulaire($base)->assertSet('ouverture', 'groupe')->call('envoyer')->assertHasNoErrors();
        $this->formulaire([...$base, 'ouverture' => 'prive'])->call('envoyer')->assertHasNoErrors();
        $this->formulaire(['ouverture' => 'vip'])->call('envoyer')->assertHasErrors('ouverture');
        [$groupe, $prive] = Message::orderBy('id')->get()->all();

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'actif' => true]));
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        Livewire::test(ManageMessages::class)->assertTableActionHidden('brouillon', $groupe)->assertTableActionVisible('brouillon', $prive)
            ->callTableAction('brouillon', $prive);

        $evt = $prive->fresh()->evenementCree;
        $this->assertTrue($evt->estPrive());
        $this->assertNotEmpty($evt->jeton_acces);
        $this->assertSame(20, $evt->debut_at->hour);
        $t = $evt->departs()->sole()->tarifs()->sole();
        $this->assertSame(['Yopougon', 'Siporex', null], [$t->zone->nom, $t->point_rdv, $t->heure_ramassage]);

        // L'équipe peut changer d'avis pour la demande de groupe.
        $groupe->update(['ouverture' => 'prive']);
        Livewire::test(ManageMessages::class)->assertTableActionVisible('brouillon', $groupe);
    }

    public function test_le_client_laisse_cotatrans_gerer(): void
    {
        Zone::create(['nom' => 'Cocody Angré', 'prix_defaut' => 2000, 'ordre' => 1, 'actif' => true]);
        $f = $this->formulaire(['heure_depart' => '23:00', 'heure_retour' => '22:00', 'cotatrans_gere' => true])
            ->assertSee('Dans quels quartiers habitent')->assertDontSee('Ajouter un arrêt en route')
            ->call('envoyer')->assertHasErrors('quartiers')->assertHasNoErrors(['arrets.0.lieu', 'heure_depart'])
            ->set('quartiers', '<b></b>')->call('envoyer')->assertHasErrors('quartiers')
            ->set('quartiers', 'Surtout Yopougon, un peu cocody angre et Port Bouet <script>x</script>')->set('heure_arrivee', '18:00')->call('envoyer')->assertHasNoErrors();
        $f->assertSet('envoye', true);

        $m = Message::firstOrFail();
        $this->assertTrue($m->cotatrans_gere);
        $this->assertNull($m->points_ramassage);
        $this->assertNull($m->heure_depart);
        $this->assertStringNotContainsString('<', $m->quartiers);
        $this->assertSame(['deroulement'], array_keys(DemandeTransport::manquants($m)));
        $this->assertStringContainsString('que nous vous proposons', RepondreMessage::modele($m));
        Mail::assertSent(NouveauMessage::class, fn ($mail) => str_contains($mail->render(), 'laisse CotaTrans gérer'));

        // Première proposition d'après les quartiers reconnus, à vérifier par l'équipe.
        $d = app(CreerEvenementBrouillon::class)->handle($m)->departs()->sole();
        $this->assertSame(['ferme', '16:00'], [$d->statut, $d->depart_at->format('H:i')]);
        $this->assertSame([['Yopougon', '16h00'], ['Cocody Angré', '16h10'], ['Port-Bouët', '16h20']],
            $d->tarifs()->with('zone')->orderBy('ordre')->get()->map(fn ($t) => [$t->zone->nom, $t->heure()])->all());
        $this->assertSame([], RemplirTrajet::quartiersReconnus('un peu partout dans la ville'));
    }

    public function test_un_brouillon_vide_se_remplit_quand_le_client_complete(): void
    {
        Mail::fake();
        $m = Message::create(['type' => 'organisateur', 'nom' => 'Noura', 'email' => 'n@exemple.com', 'tel' => '0700000000', 'evenement' => 'Gala', 'date_evenement' => today()->addDays(5), 'lieu' => 'Plateau', 'participants' => 200, 'statut' => 'nouveau']);
        $evt = app(CreerEvenementBrouillon::class)->handle($m);
        $this->assertSame(0, $evt->departs()->count());
        $this->assertStringContainsString('Je laisse CotaTrans gérer', DemandeTransport::texteInfos($m));

        $f = fn () => Livewire::test(CompleterDemande::class, ['message' => $m->fresh()]);
        $f()->set('type_evenement', 'soiree')->set('arrets.0.lieu', 'Abobo, mairie')->set('heure_depart', '18:00')->set('heure_retour', '23:30')->call('enregistrer')->assertHasNoErrors();
        $this->assertSame('Abobo', $evt->departs()->sole()->commune_depart);

        // Ensuite le travail de l'équipe n'est plus touché, et l'heure d'arrivée est vérifiée.
        $f()->set('heure_arrivee', '17:30')->call('enregistrer')->assertHasErrors('heure_arrivee')
            ->set('heure_arrivee', '19:00')->set('arrets.0.lieu', 'Koumassi')->call('ajouterArret')->set('arrets.1.lieu', 'Marcory')->set('arrets.1.heure', '19:30')->call('enregistrer')->assertHasErrors('arrets.1.heure')
            ->set('arrets.1.heure', '18:30')->call('enregistrer')->assertHasNoErrors();
        $this->assertSame('Abobo', $evt->departs()->sole()->commune_depart);
    }
}
