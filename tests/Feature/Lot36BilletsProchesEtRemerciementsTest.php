<?php

use App\Actions\Reservations\ValidatePayment;
use App\Filament\Resources\Remerciements\Pages\CreateRemerciement;
use App\Filament\Resources\Remerciements\Pages\EditRemerciement;
use App\Filament\Resources\Remerciements\Pages\ListRemerciements;
use App\Filament\Resources\Remerciements\RelationManagers\EnvoisRelationManager;
use App\Filament\Widgets\QuotaDesEmails;
use App\Livewire\Reservations\Create;
use App\Livewire\Reservations\MyReservations;
use App\Livewire\Reservations\Suivi;
use App\Mail\BilletsConfirmes;
use App\Mail\RemerciementEvenement;
use App\Models\Campagne;
use App\Models\CampagneEnvoi;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\JournalEmail;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Zone;
use App\Support\Noms;
use App\Support\PdfBillet;
use App\Support\QuotaEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function concert36(): Evenement
{
    $e = Evenement::create(['titre' => 'Concert Tiakola', 'slug' => 'c'.uniqid(), 'lieu' => 'Palais', 'ville' => 'Abidjan', 'debut_at' => now()->addDays(3)->setTime(20, 0), 'statut' => 'publie']);
    $d = Depart::create(['evenement_id' => $e->id, 'commune_depart' => 'Cocody', 'depart_at' => now()->addDays(3)->setTime(17, 0), 'retour_apres_min' => 30, 'places_total' => 20, 'places_reservees' => 0, 'max_par_commande' => 6, 'statut' => 'ouvert']);
    $z = Zone::firstOrCreate(['nom' => 'Angré'], ['actif' => true]);
    $d->tarifs()->create(['zone_id' => $z->id, 'prix' => 3000, 'ordre' => 1, 'heure_ramassage' => '17:00', 'point_rdv' => 'Pharmacie', 'actif' => true]);

    return $e;
}

function client36(string $nom = 'Awa Koné'): User
{
    return User::factory()->create(['name' => $nom, 'role' => 'client', 'actif' => true]);
}

function payee36(User $u, Evenement $e, array $noms, bool $tiers = false, array $tels = []): Reservation
{
    $d = $e->departs()->first();
    $r = $u->reservations()->create(['ref' => 'RES-'.strtoupper(substr(uniqid(), -6)), 'type' => 'transport', 'depart_id' => $d->id, 'zone_id' => $d->tarifs()->first()->zone_id, 'quantite' => count($noms), 'passagers' => $noms, 'passagers_tel' => $tels ?: null, 'pour_tiers' => $tiers, 'prix_unitaire' => 3000, 'montant' => 3000 * count($noms), 'statut' => 'payee']);
    app(ValidatePayment::class)->emettreBillets($r);

    return $r->fresh(['billets']);
}

it('reconnaît le même nom écrit autrement', function () {
    expect(Noms::cle('Awa  KONÉ'))->toBe(Noms::cle('koné awa'))->and(Noms::cle('Awa Marie Koné'))->not->toBe(Noms::cle('Awa Koné'));
});

it('réserve pour quelqu’un d’autre avec un nom obligatoire', function () {
    Mail::fake();
    $e = concert36();
    $this->actingAs($awa = client36());
    $page = Livewire::test(Create::class, ['evenement' => $e])->assertSee('Pour quelqu’un d’autre')->set('pourMoi', false);
    $page->call('reserve')->assertHasErrors('passagers.0');
    expect($awa->reservations()->count())->toBe(0);
    $page->set('passagers', ['Yao Kouassi'])->set('telephones', ['12'])->call('reserve')->assertHasErrors('telephones.0');
    $page->set('telephones', ['07 00 00 00 01'])->call('reserve')->assertHasNoErrors();

    $r = $awa->reservations()->sole();
    expect($r->pour_tiers)->toBeTrue()->and($r->passagers)->toBe(['Yao Kouassi'])->and($r->passagers_tel)->toBe(['0700000001']);
});

it('ne donne qu’un billet, à son nom, à qui réserve pour soi', function () {
    Mail::fake();
    $e = concert36();
    $this->actingAs($awa = client36());
    $page = Livewire::test(Create::class, ['evenement' => $e])->assertSee('1 billet pour vous, et vous seul')->assertDontSee('Passager 1');
    $page->call('increment')->assertSet('quantite', 1);
    // Même en forçant plusieurs places depuis le navigateur.
    $page->set('quantite', 3)->set('passagers', ['Autre Nom', 'Yao Kouassi', 'Koffi Yao'])->call('reserve')->assertHasNoErrors();
    $r = $awa->reservations()->sole();
    expect($r->quantite)->toBe(1)->and($r->passagers)->toBe([$awa->name])->and($r->pour_tiers)->toBeFalse();

    // De « quelqu'un d'autre » à « moi » : les places en plus disparaissent.
    Livewire::actingAs(client36('Yao Kouassi'))->test(Create::class, ['evenement' => $e])->set('pourMoi', false)->call('increment')->assertSet('quantite', 2)
        ->set('pourMoi', true)->assertSet('quantite', 1)->assertSet('passagers', ['']);
});

it('rappelle au client qu’il a déjà un billet à son nom et demande un autre nom', function () {
    Mail::fake();
    $e = concert36();
    $awa = client36();
    $r = payee36($awa, $e, ['Awa Koné']);
    $this->actingAs($awa);

    $page = Livewire::test(Create::class, ['evenement' => $e])->assertSet('pourMoi', false)->assertSet('dejaRef', $r->ref)->assertSee('Vous avez déjà un billet à votre nom');
    $page->set('passagers', ['KONE awa'])->call('reserve')->assertHasErrors('passagers.0')->assertSee('Écrivez son nom à la place du vôtre');
    // Même en forçant « pour moi » depuis le navigateur.
    $page->set('pourMoi', true)->set('passagers', [''])->call('reserve')->assertHasErrors('passagers.0');
    expect($awa->reservations()->count())->toBe(1);
    $page->set('pourMoi', false)->set('passagers', ['Yao Kouassi'])->call('reserve')->assertHasNoErrors();
    expect($awa->reservations()->count())->toBe(2);

    // Deux fois la même personne dans une commande : refusé.
    $moussa = client36('Moussa Traoré');
    $this->actingAs($moussa);
    Livewire::test(Create::class, ['evenement' => $e])->assertSet('dejaRef', '')->set('pourMoi', false)->set('quantite', 2)->set('passagers', ['Moussa Traoré', 'traore moussa'])->call('reserve')->assertHasErrors('passagers.1');

    // Un autre événement n'est pas concerné, une réservation annulée ne compte pas.
    $this->actingAs($awa);
    Livewire::test(Create::class, ['evenement' => concert36()])->assertSet('dejaRef', '')->assertSet('pourMoi', true);
    $r->update(['statut' => 'annulee']);
    Livewire::test(Create::class, ['evenement' => $e])->assertSet('dejaRef', '');
});

it('joint un PDF par passager, avec son nom et un QR code différent', function () {
    $r = payee36(client36(), concert36(), ['Awa Koné', 'Yao Kouassi', 'Yao Kouassi Jean'], false, [null, '0700000001', null]);
    expect($r->billets->pluck('numero')->unique()->count())->toBe(3)->and($r->billetsProches()->pluck('nom_passager')->all())->toBe(['Yao Kouassi', 'Yao Kouassi Jean']);

    $mail = new BilletsConfirmes($r);
    $noms = collect($mail->attachments())->map(fn ($p) => $p->as);
    expect($noms)->toHaveCount(3)->and($noms->unique())->toHaveCount(3)->and($noms[1])->toStartWith('Billet-Yao-Kouassi-TR-');
    $html = $mail->render();
    expect($html)->toContain('wa.me/2250700000001')->toContain('Yao Kouassi : envoyer sur WhatsApp')->not->toContain('Awa Koné : envoyer');

    $pdf = PdfBillet::pour($r->billets[1]);
    preg_match('/FlateDecode >>\nstream\n(.*?)\nendstream/s', $pdf, $m);
    $contenu = gzuncompress($m[1]);
    expect($pdf)->toStartWith('%PDF-1.4')->and($contenu)->toContain('(Yao Kouassi)')->toContain($r->billets[1]->numero)
        ->not->toContain($r->billets[0]->numero)->not->toContain($r->billets[2]->numero);
});

it('ouvre un seul billet par lien personnel, sans compte', function () {
    $r = payee36(client36(), concert36(), ['Awa Koné', 'Yao Kouassi']);
    [$a, $b] = $r->billets->all();
    $this->get($b->lienPublic())->assertOk()->assertSee('Yao Kouassi')->assertSee($b->numero)->assertDontSee($a->numero)->assertSee('noindex');
    $this->get($b->lienPublic().'&fbclid=abc')->assertOk();
    $this->get($b->lienPublic('billet.pdf').'&dl=1')->assertOk()->assertHeader('Content-Type', 'application/pdf')->assertDownload($b->nomFichier());
    $this->get(str_replace('/billet/'.$b->id, '/billet/'.$a->id, $b->lienPublic()))->assertForbidden();
    $this->get('/billet/'.$b->id)->assertForbidden();

    $r->update(['statut' => 'annulee']);
    $this->get($b->lienPublic())->assertOk()->assertSee('plus valable')->assertDontSee($b->numero);
    $this->get($b->lienPublic('billet.pdf'))->assertNotFound();
});

it('range et masque les billets des proches sans les supprimer', function () {
    $e = concert36();
    $this->actingAs($awa = client36());
    $moi = payee36($awa, $e, ['Awa Koné', 'Fatou Diallo']);
    $eux = payee36($awa, $e, ['Yao Kouassi'], true);

    Livewire::test(Suivi::class, ['reservation' => $moi])->assertSee('Billet de votre proche')->assertSee('Envoyer le PDF')
        ->call('basculerProches')->assertDontSee('Envoyer le PDF')->assertSee('Afficher')->assertSee($moi->billets[0]->numero)
        ->call('basculerProches')->assertSee('Envoyer le PDF');

    $liste = Livewire::test(MyReservations::class)->assertSee('Billets pour mes proches')->assertDontSee('Billets masqués');
    expect($liste->instance()->mesVoyages->pluck('id')->all())->toBe([$moi->id]);
    $liste->call('basculer', $eux->id)->assertSee('Billets masqués')->assertDontSee('Billets pour mes proches');
    expect($eux->fresh()->billets)->toHaveCount(1);

    $this->actingAs(client36('Autre Client'));
    Livewire::test(MyReservations::class)->call('basculer', $eux->id)->assertNotFound();
    expect($eux->fresh()->proches_masques_at)->not->toBeNull();
});

function admin36(): User
{
    return User::factory()->create(['role' => 'admin', 'actif' => true]);
}

function nouveau36(Evenement $e, array $choix = [])
{
    $page = Livewire::withQueryParams(['evenement' => $e->id])->test(CreateRemerciement::class);

    return ($choix ? $page->fillForm($choix) : $page)->call('create');
}

it('remercie une seule fois chaque client, par lots, sauf ceux qui ont refusé', function () {
    Mail::fake();
    $e = concert36();
    $clients = collect(range(1, 9))->map(function ($i) use ($e) {
        payee36($u = client36('Client Numero'.$i), $e, ['Client Numero'.$i]);

        return $u;
    });
    payee36($clients[0], $e, ['Un Ami'], true);   // deux réservations : un seul e-mail
    payee36($rembourse = client36('Rembourse Client'), $e, ['Rembourse Client'])->update(['remboursement_a_faire' => true]);
    $clients[8]->forceFill(['offres_refusees_at' => now()])->save();
    $this->actingAs(admin36());
    $this->travel(5)->days();
    $e->update(['statut' => 'termine']);

    Livewire::withQueryParams(['evenement' => $e->id])->test(CreateRemerciement::class)->assertSee('8 clients à remercier')->callAction('essai');
    Mail::assertSent(RemerciementEvenement::class, 1);
    expect(Campagne::count())->toBe(0);

    nouveau36($e, ['services' => ['personnel', 'scolaire']])->assertHasNoFormErrors();
    expect(CampagneEnvoi::count())->toBe(8);
    nouveau36($e);
    expect(Campagne::count())->toBe(1);

    $this->artisan('clients:remercier')->assertSuccessful();
    Mail::assertSent(RemerciementEvenement::class, 8);   // l'essai + un lot de 7
    $this->artisan('clients:remercier')->assertSuccessful();
    $this->artisan('clients:remercier')->assertSuccessful();
    Mail::assertSent(RemerciementEvenement::class, 9);
    Mail::assertNotSent(RemerciementEvenement::class, fn ($m) => $m->hasTo($rembourse->email) || $m->hasTo($clients[8]->email));
    expect(Campagne::first()->etat())->toBe('termine');

    $html = (new RemerciementEvenement(Campagne::first(), $clients[1]))->render();
    expect($html)->toContain('Merci, Client')->toContain('/transport-du-personnel#demande')->toContain('Transport des élèves')->not->toContain('Transport des étudiants')->toContain('Ne plus recevoir');
});

it('envoie client par client, sans vague', function () {
    Mail::fake();
    $e = concert36();
    payee36($a = client36('Awa Un'), $e, ['Awa Un']);
    payee36($b = client36('Yao Deux'), $e, ['Yao Deux']);
    payee36(client36('Fatou Trois'), $e, ['Fatou Trois']);
    $this->actingAs(admin36());
    $this->travel(5)->days();

    nouveau36($e, ['cible' => 'choix', 'clients' => [$a->id, $b->id], 'quand' => 'manuel'])->assertHasNoFormErrors();
    $c = Campagne::sole();
    expect($c->envois()->pluck('user_id')->all())->toBe([$a->id, $b->id])->and($c->etat())->toBe('pause');
    $this->artisan('clients:remercier');
    Mail::assertNothingSent();

    $liste = Livewire::test(EnvoisRelationManager::class, ['ownerRecord' => $c, 'pageClass' => EditRemerciement::class])->assertCanSeeTableRecords($c->envois);
    $liste->callTableAction('envoyer', $c->envois[0])->assertTableActionHidden('envoyer', $c->envois[0]->fresh());
    Mail::assertSent(RemerciementEvenement::class, 1);
    Mail::assertSent(RemerciementEvenement::class, fn ($m) => $m->hasTo($a->email));

    // On peut ensuite laisser partir le reste tout seul.
    Livewire::test(EditRemerciement::class, ['record' => $c->id])->assertOk()->callAction('reprendre');
    $this->artisan('clients:remercier');
    Mail::assertSent(RemerciementEvenement::class, 2);
    expect(Campagne::destinataires($e)->count())->toBe(1);
});

it('programme un remerciement avant la fin et prend les clients du dernier moment', function () {
    Mail::fake();
    $e = concert36();
    payee36(client36('Awa Un'), $e, ['Awa Un']);
    $this->actingAs(admin36());

    nouveau36($e, ['quand' => 'maintenant']);
    expect(Campagne::count())->toBe(0);
    nouveau36($e, ['programmee_at_jour' => now()->addDay()->format('Y-m-d'), 'programmee_at_heure' => '10:00', 'quand' => 'programmer']);
    expect(Campagne::count())->toBe(0);   // avant la fin de l'événement

    Livewire::withQueryParams(['evenement' => $e->id])->test(CreateRemerciement::class)->assertFormSet(['quand' => 'programmer'])->call('create')->assertHasNoFormErrors();
    $c = Campagne::sole();
    expect($c->programmee_at->format('Y-m-d H:i'))->toBe($e->debut_at->copy()->addHours(4)->addDay()->format('Y-m-d').' 10:00')->and($c->etat())->toBe('programme');
    Livewire::test(EditRemerciement::class, ['record' => $c->id])->assertOk()->fillForm(['sujet' => 'Merci à tous'])->call('save')->assertHasNoFormErrors();
    expect($c->fresh()->sujet)->toBe('Merci à tous')->and($c->fresh()->programmee_at->equalTo($c->programmee_at))->toBeTrue();

    payee36(client36('Client Tardif'), $e, ['Client Tardif']);
    $this->artisan('clients:remercier');
    Mail::assertNothingSent();

    // Événement repoussé : l'envoi attend la nouvelle fin.
    $this->travelTo($c->programmee_at->copy()->addMinutes(5));
    $e->update(['debut_at' => now()->addDay()]);
    $this->artisan('clients:remercier');
    Mail::assertNothingSent();
    $this->travel(2)->days();
    $this->artisan('clients:remercier');
    Mail::assertSent(RemerciementEvenement::class, 2);
});

it('garde la réserve d’e-mails pour les billets et permet de tout mettre en pause', function () {
    Mail::fake();
    $e = concert36();
    payee36(client36('Awa Un'), $e, ['Awa Un']);
    $this->actingAs(admin36());
    $this->travel(5)->days();
    nouveau36($e);

    JournalEmail::insert(array_fill(0, 200, ['destinataire' => 'x@essai.test', 'statut' => 'remis', 'created_at' => now()]));
    JournalEmail::insert(['destinataire' => 'x@essai.test', 'statut' => 'echec', 'created_at' => now()]);
    expect(QuotaEmails::etat())->toBe(['partis' => 200, 'autres' => 0, 'restants' => 100, 'brevo' => false]);
    Livewire::test(QuotaDesEmails::class)->assertSee('E-mails Brevo restants aujourd’hui')->assertSee('Reprise automatique demain');
    $this->artisan('clients:remercier');
    Mail::assertNothingSent();

    $this->travel(1)->days();
    expect(QuotaEmails::etat()['restants'])->toBe(300);
    $page = Livewire::test(ListRemerciements::class)->assertOk()->callAction('pauseGenerale');
    $this->artisan('clients:remercier');
    Mail::assertNothingSent();
    $page->callAction('pauseGenerale');
    $this->artisan('clients:remercier');
    Mail::assertSent(RemerciementEvenement::class, 1);
});

it('lit les chiffres de Brevo et garde le plus prudent', function () {
    config(['mail.default' => 'brevo', 'mail.mailers.brevo.key' => 'cle-essai']);
    Http::fake([
        'api.brevo.com/v3/smtp/statistics/*' => Http::response(['requests' => 45]),
        'api.brevo.com/v3/account' => Http::response(['plan' => [['type' => 'free', 'credits' => 240, 'creditsType' => 'sendLimit'], ['type' => 'sms', 'credits' => 3]]]),
    ]);
    expect(QuotaEmails::etat())->toBe(['partis' => 45, 'autres' => 0, 'restants' => 240, 'brevo' => true]);
    QuotaEmails::etat();
    Http::assertSentCount(2);   // réponse gardée 2 minutes

    cache()->flush();
    Http::swap(new Illuminate\Http\Client\Factory);
    Http::fake(['*' => Http::response(['message' => 'refus'], 401)]);
    expect(QuotaEmails::etat())->toBe(['partis' => 0, 'autres' => 0, 'restants' => 300, 'brevo' => false]);
});

it('arrête les envois restants et permet de refuser les offres par un lien', function () {
    Mail::fake();
    $e = concert36();
    payee36($u = client36(), $e, ['Awa Koné']);
    $this->actingAs(admin36());
    $this->travel(5)->days();
    nouveau36($e);
    Livewire::test(EditRemerciement::class, ['record' => Campagne::sole()->id])->callAction('arreter');
    $this->artisan('clients:remercier');
    Mail::assertNothingSent();
    expect(Campagne::destinataires($e)->count())->toBe(1)->and(Campagne::sole()->etat())->toBe('arrete');

    auth()->logout();
    $lien = url(Illuminate\Support\Facades\URL::signedRoute('offres.refuser', ['user' => $u->id], absolute: false));
    $this->get($lien)->assertOk()->assertSee('Ne plus recevoir');
    expect($u->fresh()->offres_refusees_at)->toBeNull();
    $this->post($lien, ['recevoir' => 0])->assertRedirect();
    expect($u->fresh()->offres_refusees_at)->not->toBeNull()->and(Campagne::destinataires($e)->count())->toBe(0);
    $this->post('/offres/'.$u->id)->assertForbidden();
});

it('présente tous les services et préremplit la demande des universités', function () {
    $this->get('/nos-services')->assertOk()->assertSee('Transport du personnel')->assertSee('Transport des élèves')->assertSee('Transport des étudiants')->assertSee('Voyage de groupe');
    $this->get(route('home'))->assertOk()->assertSee('Transport des étudiants');
    Livewire::withQueryParams(['pour' => 'universite'])->test(App\Livewire\Regulier\Demande::class)->assertSet('type_client', 'universite');
});
