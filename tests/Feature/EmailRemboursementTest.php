<?php

namespace Tests\Feature;

use App\Actions\Reservations\MarquerRembourse;
use App\Filament\Pages\Remboursements as PageRemboursements;
use App\Filament\Pages\Settings;
use App\Filament\Widgets\Remboursements;
use App\Mail\SuiviRemboursement;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use App\Support\EnvoiRemboursements;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EmailRemboursementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Storage::fake('local');
        $this->travelTo('2027-10-01 10:00');
        $this->admin = User::factory()->create(['role' => 'admin', 'actif' => true]);
    }

    private function resa(string $nom): Reservation
    {
        return Reservation::create(['ref' => 'CT'.strtoupper(uniqid()), 'user_id' => User::factory()->create(['name' => $nom, 'actif' => true])->id, 'type' => 'transport', 'quantite' => 1, 'prix_unitaire' => 3500, 'montant' => 3500, 'statut' => 'annulee', 'remboursement_a_faire' => true])->fresh();
    }

    public function test_rien_ne_part_sans_validation_puis_les_reponses_arrivent_par_lien(): void
    {
        [$oui, $non, $autre] = [$this->resa('Awa Oui'), $this->resa('Yao Non'), $this->resa('Mariam Autre')];
        app(MarquerRembourse::class)->handle($non, $this->admin);
        $this->assertSame(0, EnvoiRemboursements::lot());
        Mail::assertNothingSent();

        $page = Livewire::actingAs($this->admin)->test(PageRemboursements::class)->mountAction('demander')->assertActionDataSet(['texte' => EnvoiRemboursements::texte()])
            ->setActionData(['clients' => [$oui->id, $non->id], 'texte' => 'Bonjour, avez-vous reçu <b>votre argent</b> ?'])->callMountedAction()->assertHasNoErrors();
        Mail::assertNothingSent();
        $this->assertSame(2, EnvoiRemboursements::lot());
        $this->assertSame(0, EnvoiRemboursements::lot(), 'Jamais deux fois.');
        Mail::assertSent(SuiviRemboursement::class, 2);
        Mail::assertSent(SuiviRemboursement::class, fn ($m) => $m->hasTo($oui->user->email) && str_contains($h = $m->render(), '/remboursement/'.$oui->id) && str_contains($h, 'avez-vous reçu') && ! str_contains($h, '<b>votre argent</b>'));
        Mail::assertNotSent(SuiviRemboursement::class, fn ($m) => $m->hasTo($autre->user->email));
        $page->callAction('demander', ['clients' => [$oui->id], 'texte' => 'Encore']);
        $this->assertSame(0, EnvoiRemboursements::lot(), 'Pas de second e-mail dans l’heure.');

        auth()->logout();
        $this->travel(5)->minutes();
        $lien = $oui->fresh()->lienRemboursement();
        $this->get($lien)->assertOk()->assertSee('Avez-vous été remboursé ?')->assertDontSee('Awa Oui')->assertDontSee($oui->user->email);
        $this->assertNull($oui->fresh()->rembourse_client, 'Ouvrir le lien ne répond rien.');
        $this->post($lien, ['reponse' => 'oui'])->assertOk()->assertSee('Rien n’est encore enregistré')->assertSee('revenir aux choix');
        $this->assertNull($oui->fresh()->rembourse_client, 'Un seul appui ne ferme jamais le dossier.');
        $this->post($lien, ['reponse' => 'oui', 'confirme' => 1])->assertRedirect();
        $this->get($lien)->assertSee('Je me suis trompé');
        $this->assertSame(['oui', false], [$oui->fresh()->rembourse_client, (bool) $oui->fresh()->remboursement_a_faire]);

        $lien2 = $non->fresh()->lienRemboursement();
        $this->post($lien2, ['reponse' => 'non'])->assertRedirect();
        $this->get($lien2)->assertSee('notre équipe s’en occupe')->assertSee('Vous n’avez rien d’autre à faire')->assertSee('L’argent est arrivé depuis');
        $this->assertTrue($non->fresh()->reclame());

        // Les deux sortent tout seuls du tableau de bord ; il ne reste que celui qui attend vraiment.
        Livewire::actingAs($this->admin)->test(Remboursements::class)->assertDontSee('Awa Oui')->assertDontSee('Yao Non')->assertSee('Mariam Autre')
            ->callAction('rembourse', arguments: ['r' => $autre->id])->assertDispatched('remboursements-changes')->assertDontSee('Mariam Autre')->assertSee('Aucun remboursement en attente');
    }

    public function test_lien_protege(): void
    {
        [$a, $b] = [$this->resa('A'), $this->resa('B')];
        $lien = $a->lienRemboursement();
        $this->get('/remboursement/'.$a->id)->assertForbidden();
        $this->post('/remboursement/'.$a->id, ['reponse' => 'oui'])->assertForbidden();
        $this->post(str_replace('/remboursement/'.$a->id, '/remboursement/'.$b->id, $lien), ['reponse' => 'oui'])->assertForbidden();
        $this->post($lien, ['reponse' => '<script>'])->assertSessionHasErrors('reponse');
        $this->travel(61)->days();
        $this->post($lien, ['reponse' => 'oui'])->assertForbidden();
        $this->assertNull($a->fresh()->rembourse_client);
        // Une réservation sans remboursement ne peut pas être changée par ce lien.
        $a->update(['statut' => 'payee', 'remboursement_a_faire' => false]);
        $l = $a->fresh()->lienRemboursement();
        $this->get($l)->assertSee('Rien à confirmer');
        $this->post($l, ['reponse' => 'oui']);
        $this->assertSame(['payee', null], [$a->fresh()->statut->value, $a->fresh()->rembourse_at]);
        $this->actingAs($b->user);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        EnvoiRemboursements::demander([$b->id], 'x', $b->user);
    }

    public function test_la_preuve_part_apres_le_delai_choisi_sauf_si_le_client_a_confirme(): void
    {
        [$r, $regle] = [$this->resa('Awa'), $this->resa('Yao')];
        Storage::disk('local')->put('preuves/x.jpg', 'image');
        foreach ([$r, $regle] as $x) {
            app(MarquerRembourse::class)->handle($x, $this->admin);
            $this->travel(1)->minutes();
            app(MarquerRembourse::class)->reponseClient($x, $x->user, false);
            $x->refresh()->update(['rembourse_reference' => 'WAVE-1', 'rembourse_preuve' => 'preuves/x.jpg'] + EnvoiRemboursements::programmerPreuve($x));
        }
        app(MarquerRembourse::class)->reponseClient($regle, $regle->user, true);
        $this->assertSame(0, EnvoiRemboursements::lot());
        $this->travel(3)->minutes();
        $this->assertSame(1, EnvoiRemboursements::lot());
        $this->assertSame(0, EnvoiRemboursements::lot());
        Mail::assertSent(SuiviRemboursement::class, 1);
        Mail::assertSent(SuiviRemboursement::class, fn ($m) => $m->preuve && $m->hasTo($r->user->email) && count($m->attachments()) === 1 && str_contains($m->render(), 'WAVE-1'));
        $this->assertNotNull($r->fresh()->preuve_envoyee_at);
        $this->post($r->fresh()->lienRemboursement(), ['reponse' => 'oui', 'confirme' => 1]);
        $this->assertSame(0, Reservation::query()->reclamees()->count(), 'Confirmé : il quitte aussi les réclamations.');

        Setting::set('remboursement_preuve_minutes', '1440');
        $this->assertTrue(EnvoiRemboursements::programmerPreuve($r)['preuve_envoi_at']->equalTo(now()->addDay()));
        Setting::set('remboursement_preuve_minutes', '-1');
        $this->assertNull(EnvoiRemboursements::programmerPreuve($r)['preuve_envoi_at']);
        Livewire::actingAs($this->admin)->test(Settings::class)->assertSet('data.remboursement_preuve_minutes', -1);
    }

    /** Plainte d'un client : il n'avait que « J'ai reçu », et il était noté remboursé après un seul appui. */
    public function test_un_client_non_rembourse_peut_toujours_corriger(): void
    {
        [$seul, $note, $ancien] = [$this->resa('Awa Seule'), $this->resa('Yao Note'), $this->resa('Koffi Ancien')];
        app(MarquerRembourse::class)->handle($note, $this->admin);
        app(MarquerRembourse::class)->handle($ancien, $this->admin);
        auth()->logout();
        $this->travel(5)->minutes();
        foreach ([$seul, $note] as $r) {
            $this->post($r->fresh()->lienRemboursement(), ['reponse' => 'oui', 'confirme' => 1])->assertRedirect();
            $this->travel(2)->minutes();
            $this->post($r->fresh()->lienRemboursement(), ['reponse' => 'non'])->assertRedirect();
            $this->get($r->fresh()->lienRemboursement())->assertSee('Vous attendez toujours votre argent');
        }
        // Personne ne l'avait remboursé : il revient dans la liste. Noté par l'équipe : réclamation.
        $this->assertSame([null, true, 'non'], [$seul->fresh()->rembourse_at, (bool) $seul->fresh()->remboursement_a_faire, $seul->fresh()->rembourse_client]);
        $this->assertTrue($note->fresh()->reclame());
        $this->assertSame(2, \App\Models\Alerte::where('user_id', $this->admin->id)->where('titre', 'like', '%n’a pas été remboursé')->count());

        // Clients déjà touchés par l'ancienne page : signalés à l'équipe, qui les remet dans la liste.
        app(MarquerRembourse::class)->reponseClient($ancien->fresh(), $ancien->user, false);
        $this->travel(1)->minutes();
        app(MarquerRembourse::class)->reponseClient($ancien->fresh(), $ancien->user, true);
        Livewire::actingAs($this->admin)->test(Remboursements::class, ['surPage' => true])->assertSee('1 client à appeler')->assertSee('Koffi Ancien')
            ->callAction('remettre', arguments: ['r' => $ancien->id])->assertDontSee('client à appeler');
        $this->assertTrue((bool) $ancien->fresh()->remboursement_a_faire);
    }
}
