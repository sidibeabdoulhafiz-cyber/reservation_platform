<?php

namespace Tests\Feature;

use App\Filament\Resources\Diapositives\Pages\ManageDiapositives;
use App\Filament\Resources\Evenements\Pages\ListEvenements;
use App\Models\Diapositive;
use App\Models\Evenement;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Carrousel de l'accueil, événements « À la une », ordre du site, bouton d'installation. */
class Lot27CarrouselUneTest extends TestCase
{
    use RefreshDatabase;

    private function evt(string $titre, string $debut, string $creeLe, array $plus = []): Evenement
    {
        $e = Evenement::create($plus + ['titre' => $titre, 'slug' => \Illuminate\Support\Str::slug($titre), 'lieu' => 'Stade', 'ville' => 'Abidjan', 'debut_at' => $debut, 'statut' => 'publie']);
        $e->forceFill(['created_at' => Carbon::parse($creeLe)])->save();

        return $e;
    }

    public function test_ordre_a_la_une_puis_date_de_creation(): void
    {
        $vieux = $this->evt('Ancien', now()->addDays(2), '2026-11-01');
        $recent = $this->evt('Recent', now()->addDays(30), '2026-12-04');
        $une2 = $this->evt('Une deux', now()->addDays(20), '2026-10-01', ['a_la_une' => true, 'position_une' => 2]);
        $une1 = $this->evt('Une un', now()->addDays(25), '2026-10-02', ['a_la_une' => true, 'position_une' => 1]);
        $uneSans = $this->evt('Une sans position', now()->addDays(5), '2026-10-03', ['a_la_une' => true]);

        $this->assertSame(['Une un', 'Une deux', 'Une sans position', 'Recent', 'Ancien'], Evenement::ordreSite()->pluck('titre')->all());

        Setting::set('tri_evenements', 'date');
        $this->assertSame(['Une un', 'Une deux', 'Une sans position', 'Ancien', 'Recent'], Evenement::ordreSite()->pluck('titre')->all());

        $this->get('/')->assertOk()->assertSeeInOrder(['Une un', 'Une deux', 'Ancien'])->assertSee('À la une');
    }

    public function test_sans_diapositive_la_banniere_de_presentation_reste(): void
    {
        $this->get('/')->assertOk()->assertSeeText('Zéro stress, zéro retard.')->assertDontSee('class="hc-piste"', false);
    }

    public function test_carrousel_evenement_et_libre_et_masquages_automatiques(): void
    {
        $e = $this->evt('Himra en concert', now()->addDays(10)->setTime(20, 0), '2026-12-01', ['accroche' => 'La soirée de l’année']);
        $passe = $this->evt('Concert passe', now()->subDays(3), '2026-11-01');
        $brouillon = $this->evt('Brouillon secret', now()->addDays(4), '2026-11-01', ['statut' => 'brouillon']);
        Diapositive::create(['type' => 'evenement', 'evenement_id' => $e->id, 'ordre' => 1]);
        Diapositive::create(['type' => 'evenement', 'evenement_id' => $passe->id, 'ordre' => 2]);
        Diapositive::create(['type' => 'evenement', 'evenement_id' => $brouillon->id, 'ordre' => 3]);
        Diapositive::create(['type' => 'libre', 'titre' => 'Promo Saint-Valentin', 'sous_titre' => '-10 %', 'bouton_texte' => 'J’en profite', 'bouton_lien' => '/organisateurs', 'ordre' => 4]);
        Diapositive::create(['type' => 'libre', 'titre' => 'Pas encore', 'debut_at' => now()->addDay(), 'ordre' => 5]);
        Diapositive::create(['type' => 'libre', 'titre' => 'Désactivée', 'actif' => false, 'ordre' => 6]);

        $html = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('class="hc-piste"', $html);
        $this->assertStringContainsString('Zéro stress, zéro retard.', strip_tags($html));   // présentation gardée en 1re diapositive
        $this->assertStringContainsString('La soirée de l’année', $html);
        $this->assertStringContainsString('Réserver mon transport', $html);
        $this->assertStringContainsString(route('evenements.show', $e), $html);
        $this->assertStringContainsString('Promo Saint-Valentin', $html);
        $this->assertStringContainsString('J’en profite', $html);
        $this->assertStringContainsString('ctCarrousel(3, 6)', $html);           // présentation + 2 diapositives visibles
        foreach (['Concert passe', 'Brouillon secret', 'Pas encore', 'Désactivée'] as $cache) {
            $this->assertStringNotContainsString('hc-titre">'.$cache, $html);
        }

        Setting::set('carrousel_presentation', '0');
        Setting::set('carrousel_delai', '9');
        $html = $this->get('/')->getContent();
        $this->assertStringContainsString('ctCarrousel(2, 9)', $html);
        $this->assertStringNotContainsString('Zéro stress, zéro retard.', $html);
        $this->assertStringContainsString('<h1 class="sr">', $html);            // un titre principal reste pour Google
    }

    public function test_lien_du_bouton_jamais_dangereux(): void
    {
        $d = new Diapositive(['type' => 'libre', 'titre' => 'X', 'bouton_lien' => 'javascript:alert(1)']);
        $this->assertNull($d->lien());
        $d->bouton_lien = '//evil.example';
        $this->assertNull($d->lien());
        $d->bouton_lien = '/evenements/himra';
        $this->assertSame('/evenements/himra', $d->lien());
    }

    public function test_administration_carrousel_et_mise_a_la_une(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        $a = $this->evt('Concert A', now()->addDays(5), '2026-12-01');
        $b = $this->evt('Concert B', now()->addDays(6), '2026-12-02');
        $br = $this->evt('Brouillon', now()->addDays(6), '2026-12-02', ['statut' => 'brouillon']);

        Livewire::test(ManageDiapositives::class)->callAction('ajouterEvenements', ['evenements' => [$a->id, $b->id]])->assertHasNoActionErrors();
        Livewire::test(ManageDiapositives::class)->callAction('create', ['type' => 'libre', 'titre' => '', 'actif' => true])->assertHasFormErrors(['titre' => 'required']);
        Livewire::test(ManageDiapositives::class)->callAction('create', ['type' => 'libre', 'titre' => 'Promo', 'bouton_lien' => 'javascript:x', 'actif' => true])->assertHasFormErrors(['bouton_lien']);
        Livewire::test(ManageDiapositives::class)->callAction('create', ['type' => 'libre', 'titre' => 'Promo', 'bouton_lien' => '#evenements', 'actif' => true])->assertHasNoFormErrors();
        $this->assertSame(3, Diapositive::count());
        $this->assertSame([1, 2, 3], Diapositive::orderBy('ordre')->pluck('ordre')->all());

        Livewire::test(ListEvenements::class)
            ->callTableBulkAction('une', [$b])
            ->callTableBulkAction('carrousel', [$a, $br]);
        $this->assertTrue($b->fresh()->a_la_une);
        $this->assertSame(3, Diapositive::count());   // A déjà présent, brouillon refusé

        Livewire::test(ListEvenements::class)->callTableAction('carrouselRetirer', $a);
        $this->assertFalse($a->diapositives()->exists());
    }

    public function test_bouton_installer_l_application_dans_le_pied_de_page(): void
    {
        $this->get('/')->assertSee('Installer l’application')->assertSee('data-installer-app', false);
    }
}
