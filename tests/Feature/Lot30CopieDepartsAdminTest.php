<?php

namespace Tests\Feature;

use App\Filament\Resources\Evenements\Pages\EditEvenement;
use App\Filament\Resources\Evenements\RelationManagers\DepartsRelationManager;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\User;
use App\Models\Vehicule;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Lot30CopieDepartsAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_bouton_copier_les_departs_sur_le_26(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        $evt = Evenement::create(['titre' => 'Festival', 'slug' => 'festival-x', 'lieu' => 'Palais', 'ville' => 'Abidjan',
            'debut_at' => now()->addDays(15)->setTime(18, 0), 'statut' => 'publie',
            'jours' => [now()->addDays(15)->toDateString(), now()->addDays(16)->toDateString()]]);
        $v = Vehicule::create(['nom' => 'Car 1', 'capacite' => 30, 'actif' => true]);
        Depart::create(['evenement_id' => $evt->id, 'vehicule_id' => $v->id, 'depart_at' => now()->addDays(15)->setTime(16, 0),
            'places_total' => 30, 'places_reservees' => 0, 'max_par_commande' => 4, 'statut' => 'ouvert']);

        Livewire::test(DepartsRelationManager::class, ['ownerRecord' => $evt, 'pageClass' => EditEvenement::class])
            ->assertActionVisible(TestAction::make('copierJour')->table())
            ->callAction(TestAction::make('copierJour')->table())
            ->assertHasNoActionErrors();

        $this->assertSame(2, $evt->departs()->count());
        $this->assertTrue($evt->departs()->whereDate('depart_at', now()->addDays(16)->toDateString())->exists());
    }
}
