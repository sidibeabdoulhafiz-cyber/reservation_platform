<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** 80 % des clients sont sur iPhone : ces règles évitent les pannes connues de Safari, pour le code d'aujourd'hui et de demain. */
class IosTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> nos pages, styles et scripts, sans les bibliothèques ni les e-mails */
    private function fichiers(): array
    {
        $liste = [...File::allFiles(resource_path('views')), ...File::files(public_path('css')), ...File::files(public_path('js')), new \SplFileInfo(public_path('sw.js'))];

        return collect($liste)->mapWithKeys(fn ($f) => [str_replace('\\', '/', substr($f->getPathname(), strlen(base_path()) + 1)) => (string) file_get_contents($f->getPathname())])
            ->reject(fn ($t, $nom) => str_contains($nom, '/vendor/') || str_contains($nom, '/mail/') || str_contains($nom, 'pdf'))->all();
    }

    private function refuser(string $motif, string $raison): void
    {
        foreach ($this->fichiers() as $nom => $texte) {
            $sansCommentaire = (string) preg_replace(['#/\*.*?\*/#s', '#\{\{--.*?--\}\}#s', '#(?<!:)//[^\n]*#'], '', $texte);
            $this->assertDoesNotMatchRegularExpression($motif, $sansCommentaire, $nom.' : '.$raison);
        }
    }

    public function test_aucun_champ_en_dessous_de_16_px(): void
    {
        foreach ($this->fichiers() as $nom => $texte) {
            // Sur ordinateur, la taille peut être plus petite si une règle remet 16 px sur téléphone.
            preg_match_all('/([^{}]*\b(?:input|select|textarea)\b(?![-\w])[^{},]*(?:,[^{}]*)?)\{[^{}]*?font(?:-size)?:[^;{}]*?(?<![\d.])((?:\d+)?\.?\d+)(px|rem)/', $texte, $m, PREG_SET_ORDER);
            foreach ($m as [$tout, $selecteur, $taille, $unite]) {
                $px = (float) $taille * ($unite === 'rem' ? 16 : 1);
                if ($px < 16 && ! str_contains($selecteur, 'placeholder')) {
                    $this->assertMatchesRegularExpression('/max-width: ?\d+px\)[^@]*(?:select|textarea|input)[^{}]*\{[^{}]*font-size: 16px/s', $texte, $nom.' : champ à '.$px.' px, l’iPhone zoome au toucher.');
                }
            }
        }
        $this->assertStringContainsString('font: 400 16px var(--body); background: #fff;', File::get(public_path('css/cotatrans.css')));
    }

    public function test_rien_que_safari_ne_comprend_pas(): void
    {
        $this->refuser('/\(\?<[=!]/', 'expression (?<=) refusée par Safari avant iOS 16.4, tout le script serait bloqué.');
        $this->refuser('/BarcodeDetector/', 'BarcodeDetector n’existe pas sur iPhone.');
        $this->refuser('/accept="image\/\*"/', 'une photo HEIC d’iPhone serait refusée : indiquez image/jpeg,image/png,image/webp.');
        foreach ($this->fichiers() as $nom => $texte) {
            $this->assertSame(preg_match_all('/(?<!-webkit-)(?<!\()backdrop-filter:/', $texte), preg_match_all('/(?<!\()-webkit-backdrop-filter:/', $texte), $nom.' : ajoutez -webkit-backdrop-filter (iOS avant 18).');
        }
    }

    public function test_scanner_et_application_iphone(): void
    {
        $scanner = File::get(resource_path('views/livewire/controle/scanner.blade.php'));
        $this->assertStringContainsString("facingMode: 'environment'", $scanner);
        $this->assertStringNotContainsString('cameras.at(-1)', $scanner);
        $this->assertStringContainsString('visibilitychange', $scanner);
        $this->get('/login')->assertOk()->assertSee('viewport-fit=cover', false)->assertSee('apple-touch-icon', false)->assertDontSee('user-scalable=no', false);
        $this->assertStringContainsString('pageshow', File::get(public_path('js/cotatrans-pwa.js')));
    }
}
