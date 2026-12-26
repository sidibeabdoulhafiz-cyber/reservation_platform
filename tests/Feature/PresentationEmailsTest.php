<?php

use App\Mail\CommuniqueClient;
use App\Models\Communique;
use App\Models\Setting;
use App\Models\User;
use App\Support\Services;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function communiquePresentation(): CommuniqueClient
{
    return new CommuniqueClient(
        new Communique(['genre' => 'info', 'cible' => 'evenement', 'sujet' => 'Horaire', 'message' => 'Le car part à midi.']),
        new User(['name' => 'Awa Koné', 'email' => 'awa@example.test']),
    );
}

it('met la chaîne, la description, la mission et les services en bas des e-mails', function () {
    $mail = communiquePresentation();
    $mail->assertSeeInHtml('href="'.Services::CHAINE.'"', false);
    $mail->assertSeeInHtml(Services::DESCRIPTION, false);
    $mail->assertSeeInHtml(Services::MISSION, false);
    $mail->assertDontSeeInHtml('Transport aller-retour pour vos événements');
    $mail->assertDontSeeInHtml('](http', false);
    foreach (Services::liens() as $nom => $lien) {
        $mail->assertSeeInHtml($nom, false);
        $mail->assertSeeInHtml('href="'.e($lien).'"', false);
    }
    $mail->assertSeeInText(Services::CHAINE);
    $mail->assertSeeInText(Services::MISSION);
});

it('se lit bien sur iPhone', function () {
    $html = communiquePresentation()->render();
    // Heures et codes non transformés en liens, texte de 16 px, liens du bas assez grands.
    expect($html)->toContain('name="format-detection"')->toContain('x-apple-data-detectors')
        ->toContain('class="lien"')->not->toContain('word-break: break-all')
        ->toMatch('/<p style="[^"]*font-size: 16px/');
});

it('utilise le modèle commun dans chaque e-mail du site', function () {
    foreach (glob(resource_path('views/mail/*.blade.php')) as $vue) {
        expect(file_get_contents($vue))->toContain('<x-mail::message');
    }
});

it('suit la chaîne réglée, mais ignore un groupe ou un numéro', function (string $regle, string $attendu) {
    Setting::set('reseau_whatsapp', $regle);
    expect(Services::chaine())->toBe($attendu);
})->with([
    ['https://whatsapp.com/channel/0029AutreChaine', 'https://whatsapp.com/channel/0029AutreChaine'],
    ['https://chat.whatsapp.com/groupe', Services::CHAINE],
    ['https://wa.me/2250700000000', Services::CHAINE],
    ['', Services::CHAINE],
]);
