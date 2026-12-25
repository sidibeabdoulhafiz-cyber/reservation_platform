<?php

namespace Tests\Feature;

use App\Mail\ReponseMessage;
use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ReponseContactTest extends TestCase
{
    use RefreshDatabase;

    public function test_la_reponse_du_client_revient_dans_le_back_office(): void
    {
        $m = Message::create(['type' => 'contact', 'nom' => 'Awa Koné', 'email' => 'awa@exemple.ci', 'tel' => '0700000001', 'sujet' => 'Mon départ', 'message' => 'À quelle heure part le car ?']);
        $html = (new ReponseMessage($m, 'Re : Mon départ', 'À 16h.'))->render();
        $this->assertStringNotContainsString('il suffit de répondre', $html);
        $this->assertSame(1, preg_match('#href="([^"]*/contact\?[^"]+)"#', $html, $t));
        $lien = html_entity_decode($t[1]);
        $this->get($lien)->assertOk()->assertSee('awa@exemple.ci');
        $this->get(str_replace('suite='.$m->id, 'suite=999', $lien))->assertOk()->assertDontSee('awa@exemple.ci');
        $this->get('/contact?suite='.$m->id)->assertOk()->assertDontSee('awa@exemple.ci');

        Mail::fake();
        // Comme un navigateur : la page ouverte par le lien, puis l'envoi du formulaire.
        $page = $this->get($lien)->getContent();
        $this->assertSame(1, preg_match('/wire:snapshot="([^"]*pages\.contact[^"]*)"/', $page, $etat), 'formulaire introuvable');
        $this->withHeaders(['X-Livewire' => '1'])->postJson(app('livewire')->getUpdateUri(), ['components' => [[
            'snapshot' => html_entity_decode($etat[1], ENT_QUOTES), 'updates' => ['message' => 'Merci'], 'calls' => [['path' => '', 'method' => 'envoyer', 'params' => []]],
        ]]])->assertOk();
        $this->assertDatabaseHas('messages', ['sujet' => 'Re : Mon départ', 'message' => 'Merci', 'email' => 'awa@exemple.ci']);
    }
}
