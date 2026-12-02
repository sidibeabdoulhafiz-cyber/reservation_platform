<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class Lot5PwaTest extends TestCase
{
    use RefreshDatabase;

    public function test_le_service_worker_ne_met_jamais_de_page_en_cache(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        $this->assertStringContainsString("req.mode === 'navigate'", $sw);
        $this->assertStringContainsString('caches.match(HORS_LIGNE)', $sw);
        // Les pages navigables ne sont jamais écrites dans le cache : seul le chemin images/logos écrit dans le cache.
        $this->assertSame(1, substr_count($sw, 'c.put('));
        $this->assertStringContainsString("req.method !== 'GET'", $sw);
    }

    public function test_les_zones_sensibles_ne_sont_jamais_interceptees(): void
    {
        $sw = file_get_contents(public_path('sw.js'));

        foreach (['/admin', '/livewire', '/reservations', '/mes-reservations', '/controle', '/captures', '/profile', '/login', '/storage'] as $chemin) {
            $this->assertStringContainsString("'$chemin'", $sw, "$chemin doit être exclu du cache");
        }
    }

    public function test_la_page_hors_connexion_existe_et_n_a_aucune_dependance_externe(): void
    {
        $page = file_get_contents(public_path('hors-ligne.html'));

        $this->assertStringContainsString('Pas de connexion', $page);
        $this->assertStringNotContainsString('http', str_replace('http-equiv', '', $page));
        $this->assertFileExists(public_path('images/logo-horizontal-blanc.svg'));
    }

    public function test_le_manifeste_est_installable(): void
    {
        $m = json_decode(file_get_contents(public_path('manifest.webmanifest')), true);

        $this->assertSame('standalone', $m['display']);
        $this->assertSame('CotaTrans', $m['short_name']);
        $tailles = collect($m['icons'])->pluck('sizes')->all();
        $this->assertContains('192x192', $tailles);
        $this->assertContains('512x512', $tailles);
        foreach ($m['icons'] as $icone) {
            $this->assertFileExists(public_path(ltrim($icone['src'], '/')));
        }
    }

    public function test_les_pages_chargent_le_script_pwa_et_le_bouton_installer_est_cache_par_defaut(): void
    {
        $page = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('js/cotatrans-pwa.js', $page);
        $this->assertMatchesRegularExpression('/<button[^>]*data-installer-app[^>]*hidden/', $page);
        $this->assertStringContainsString('Sur l’écran d’accueil', $page);
        $this->assertStringContainsString('rel="manifest"', $page);
    }
}
