<?php

use App\Models\Setting;
use App\Models\User;
use App\Support\RemerciementsAuto;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(fn () => config(['cotatrans.vapid.public' => 'cle-publique', 'cotatrans.vapid.private' => 'cle-privee']));

it('active les notifications sur tout le site à chaque compte connecté', function () {
    $this->get('/')->assertOk()->assertDontSee('data-push-invite', false);   // visiteur : pas encore de billet à suivre

    $u = User::factory()->create(['role' => 'client', 'actif' => true]);
    expect((bool) $u->fresh()->alertes_actives)->toBeTrue();                 // actif dès la création du compte
    $page = $this->actingAs($u)->get('/')->assertOk()->assertSee('data-push-invite', false)->assertSee('data-compte="'.$u->id.'"', false);
    expect(substr_count($page->getContent(), 'js/cotatrans-push.js'))->toBe(1);
    // Page qui a déjà la carte : le script n'est chargé qu'une fois.
    expect(substr_count($this->get(route('alertes'))->assertOk()->getContent(), 'js/cotatrans-push.js'))->toBe(1);
});

it('respecte la personne ou l’administrateur qui a coupé les alertes', function () {
    $this->actingAs(User::factory()->create(['alertes_actives' => false]))->get('/')->assertDontSee('data-push-invite', false);
    Setting::set('alertes_actives', '0');
    $this->actingAs(User::factory()->create())->get('/')->assertDontSee('data-push-invite', false);
});

it('demande les avis par notification par défaut, sans reprendre les anciens événements', function () {
    expect(RemerciementsAuto::actif())->toBeTrue()->and(RemerciementsAuto::canal())->toBe('push');
    RemerciementsAuto::programmer();
    $depuis = Setting::get('remerciements_auto_depuis');
    expect($depuis)->not->toBeEmpty();
    $this->travel(2)->days();
    RemerciementsAuto::programmer();
    expect(Setting::get('remerciements_auto_depuis'))->toBe($depuis);

    RemerciementsAuto::regler(false, 'push', '1|10');
    expect(RemerciementsAuto::actif())->toBeFalse();
});
