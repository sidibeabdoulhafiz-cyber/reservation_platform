<?php

use App\Filament\Resources\JournalEmails\Pages\ManageJournalEmails;
use App\Filament\Resources\JournalEmails\Widgets\BilanEmails;
use App\Mail\CodeVerification;
use App\Models\JournalEmail;
use App\Models\User;
use App\Support\CodeConnexion;
use App\Support\QuotaEmails;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

uses(RefreshDatabase::class);

function brevo37(): void
{
    config(['mail.default' => 'brevo', 'mail.mailers.brevo.key' => 'cle-essai']);
}

function ligne37(array $champs = []): JournalEmail
{
    $e = new JournalEmail;
    $e->forceFill([...['destinataire' => 'awa@essai.test', 'sujet' => 'Vos billets', 'type' => 'BilletsConfirmes', 'statut' => 'remis', 'service' => 'brevo', 'created_at' => now()->subHour()], ...$champs])->save();

    return $e;
}

function evenement37(string $type, array $champs = []): array
{
    return [...['event' => $type, 'email' => 'awa@essai.test', 'subject' => 'Vos billets', 'messageId' => '<inconnu@x>', 'date' => now()->subMinutes(50)->toIso8601String()], ...$champs];
}

it('note à qui part le code de vérification, par quel service, puis s’il est reçu', function () {
    brevo37();
    $user = User::factory()->create(['name' => 'Awa Koné', 'email' => 'awa@essai.test', 'role' => 'client']);
    Http::fake([
        'api.brevo.com/v3/smtp/email' => Http::response(['messageId' => '<abc.123@smtp-relay.mailin.fr>'], 201),
        'api.brevo.com/v3/smtp/statistics/events*' => fn () => Http::response(['events' => [evenement37('delivered', ['messageId' => '<abc.123@smtp-relay.mailin.fr>', 'date' => now()->toIso8601String()])]]),
    ]);
    CodeConnexion::envoyer($user);

    $e = JournalEmail::sole();
    expect($e->type)->toBe('CodeVerification')->and($e->service)->toBe('brevo')->and($e->nombre)->toBe(1)->and($e->resultat())->toBe('attente');
    $this->artisan('emails:suivre')->assertSuccessful();
    expect($e->fresh()->resultat())->toBe('recu');

    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    Livewire::test(ManageJournalEmails::class)->assertOk()->assertSee('Awa Koné')->assertSee('awa@essai.test')->assertSee('Code de vérification')->assertSee('Reçu')->assertSee('Brevo')
        ->searchTable('Koné')->assertCanSeeTableRecords([$e])->searchTable('Inconnu')->assertCanNotSeeTableRecords([$e]);
});

it('note un code jamais parti, sans le décompter', function () {
    brevo37();
    Http::fake(['api.brevo.com/v3/smtp/email' => Http::response(['message' => 'invalid email'], 400), '*' => Http::response([], 500)]);
    $user = User::factory()->create(['email' => 'faux@essai.test']);
    expect(fn () => CodeConnexion::envoyer($user))->toThrow(Exception::class);
    expect(JournalEmail::sole()->resultat())->toBe('echec')->and(QuotaEmails::etat()['partis'])->toBe(0);
});

it('garde le résultat le plus sûr et décompte quand même un e-mail refusé par l’adresse', function () {
    brevo37();
    $a = ligne37();
    $b = ligne37(['destinataire' => 'faux@essai.test']);
    $lws = ligne37(['service' => 'lws']);
    Http::fake([
        '*statistics/events*' => Http::response(['events' => [
            evenement37('delivered'), evenement37('softBounces'), evenement37('requests'),
            evenement37('hardBounces', ['email' => 'faux@essai.test']),
        ]]),
        '*' => Http::response([], 500),
    ]);
    $this->artisan('emails:suivre');
    expect($a->fresh()->suivi)->toBe('recu')->and($b->fresh()->suivi)->toBe('refuse')->and($b->fresh()->suivi_raison)->toContain('inexistante')->and($lws->fresh()->suivi)->toBeNull();
    // 2 par Brevo (dont le refusé), 1 par LWS qui ne touche pas au quota.
    $this->travelTo(now()->startOfDay()->addHours(12));
    JournalEmail::query()->update(['created_at' => now()]);
    expect(QuotaEmails::etat())->toBe(['partis' => 2, 'autres' => 1, 'restants' => 298, 'brevo' => false]);

    $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    Livewire::test(BilanEmails::class)->assertSee('Partis mais non reçus');
    Livewire::test(ManageJournalEmails::class)->filterTable('resultat', 'refuse')->assertCanSeeTableRecords([$b])->assertCanNotSeeTableRecords([$a, $lws]);
});

it('reconnaît la boîte LWS et Brevo en mode secours', function () {
    config(['mail.default' => 'failover', 'mail.mailers.failover.mailers' => ['array']]);
    $user = User::factory()->create();
    Mail::to($user->email)->send(new CodeVerification($user, '123456'));
    expect(JournalEmail::latest('id')->first()->service)->toBe('autre');

    config(['mail.mailers.failover.mailers' => ['lws', 'smtp']]);   // le transport déjà créé reste celui d'essai
    Mail::to($user->email)->send(new CodeVerification($user, '123456'));
    expect(JournalEmail::latest('id')->first()->service)->toBe('lws');
});

it('ne casse rien si Brevo ne répond pas ou si la clé manque', function () {
    ligne37();
    Http::fake(['*' => Http::response([], 429)]);
    $this->artisan('emails:suivre')->assertSuccessful();
    Http::assertNothingSent();
    brevo37();
    $this->artisan('emails:suivre')->assertSuccessful();
    expect(JournalEmail::sole()->suivi)->toBeNull();
});
