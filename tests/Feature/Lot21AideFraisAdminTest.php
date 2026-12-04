<?php

namespace Tests\Feature;

use App\Filament\Resources\Zones\Pages\ManageZones;
use App\Models\User;
use App\Models\Zone;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** Le panneau des frais s'affiche sous le prix pendant la saisie et le bouton « Utiliser » remplace le prix. */
class Lot21AideFraisAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_panneau_sous_le_prix_et_bouton_utiliser(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));

        $lw = Livewire::test(ManageZones::class)
            ->mountAction('create')
            ->fillForm(['nom' => 'Yopougon', 'prix_defaut' => 1000])
            ->assertActionVisible(TestAction::make('utiliser_prix_defaut_0')->schemaComponent('prix_defaut', schema: 'mountedActionSchema0'));

        $lw->callAction(TestAction::make('utiliser_prix_defaut_0')->schemaComponent('prix_defaut', schema: 'mountedActionSchema0'))
            ->assertSchemaStateSet(['prix_defaut' => 1100], 'mountedActionSchema0');

        $lw->callMountedAction()->assertHasNoFormErrors();
        $this->assertSame(1100, (int) Zone::where('nom', 'Yopougon')->value('prix_defaut'));
    }

    public function test_aucun_bouton_sans_prix(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        Livewire::test(ManageZones::class)->mountAction('create')->fillForm(['nom' => 'X', 'prix_defaut' => null])
            ->assertActionDoesNotExist(TestAction::make('utiliser_prix_defaut_0')->schemaComponent('prix_defaut', schema: 'mountedActionSchema0'));
    }
}
