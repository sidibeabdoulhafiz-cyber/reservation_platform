<?php

namespace Tests\Feature;

use App\Filament\Resources\Vehicules\Pages\ManageVehicules;
use App\Models\User;
use App\Models\Vehicule;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/** Lot 29 — Vraies photos des véhicules et chauffeur attitré assignable. */
class Lot29PhotosVehiculesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
    }

    public function test_assigner_un_chauffeur_attitre(): void
    {
        $chauffeur = User::factory()->create(['role' => 'conducteur', 'actif' => true, 'name' => 'Koffi Yao']);
        User::factory()->create(['role' => 'client', 'name' => 'Client Pas Chauffeur']);
        $v = Vehicule::create(['nom' => 'Car 2', 'capacite' => 28, 'actif' => true]);

        Livewire::test(ManageVehicules::class)
            ->mountAction(TestAction::make('edit')->table($v))
            ->setActionData(['conducteur_id' => $chauffeur->id])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame($chauffeur->id, $v->fresh()->conducteur_id);

    }

    public function test_photos_reelles_enregistrees_en_jpeg_et_montrees_aux_passagers(): void
    {
        $v = Vehicule::create(['nom' => 'Car 3', 'capacite' => 28, 'actif' => true]);

        Livewire::test(ManageVehicules::class)
            ->mountAction(TestAction::make('edit')->table($v))
            ->setActionData(['photos' => [UploadedFile::fake()->image('avant.png', 2400, 1600), UploadedFile::fake()->image('cote.webp', 800, 600)]])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $photos = $v->fresh()->photos;
        $this->assertCount(2, $photos);
        foreach ($photos as $p) {
            $this->assertStringStartsWith('vehicules/', $p);
            $this->assertStringEndsWith('.jpg', $p);       // ré-encodée, métadonnées effacées
            Storage::disk('public')->assertExists($p);
        }
        [$l] = getimagesizefromstring(Storage::disk('public')->get($photos[0]));
        $this->assertLessThanOrEqual(1800, $l);                // réduite

        $this->assertStringContainsString($photos[0], $v->fresh()->photoUrl());
        $html = view('components.vehicule-3d', ['vehicule' => $v->fresh()])->render();
        $this->assertStringContainsString('class="veh-photo"', $html);
        $this->assertStringNotContainsString('data-vehicule-img', $html);
    }

    public function test_un_fichier_qui_n_est_pas_une_image_est_refuse(): void
    {
        $v = Vehicule::create(['nom' => 'Car 4', 'capacite' => 28, 'actif' => true]);

        Livewire::test(ManageVehicules::class)
            ->mountAction(TestAction::make('edit')->table($v))
            ->setActionData(['photos' => [UploadedFile::fake()->create('modele.glb', 200, 'model/gltf-binary')]])
            ->callMountedAction()
            ->assertHasActionErrors();

        $this->assertEmpty($v->fresh()->photos);
    }

    public function test_sans_photo_le_dessin_3d_reste(): void
    {
        $v = Vehicule::create(['nom' => 'Car 5', 'capacite' => 28, 'actif' => true]);
        $this->assertNull($v->photoUrl());
        $this->assertStringContainsString('data-vehicule-img', view('components.vehicule-3d', ['vehicule' => $v])->render());
    }
}
