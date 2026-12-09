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

    public function test_bouton_copier_sur_chaque_depart_meme_pour_un_evenement_d_un_jour(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin', 'actif' => true]));
        $evt = Evenement::create(['titre' => 'Concert', 'slug' => 'concert-y', 'lieu' => 'Palais', 'ville' => 'Abidjan',
            'debut_at' => now()->addDays(15)->setTime(20, 0), 'statut' => 'publie']);
        $v = Vehicule::create(['nom' => 'Car 1', 'capacite' => 30, 'actif' => true]);
        $d = Depart::create(['evenement_id' => $evt->id, 'vehicule_id' => $v->id, 'depart_at' => now()->addDays(15)->setTime(16, 0),
            'places_total' => 30, 'places_reservees' => 5, 'max_par_commande' => 4, 'statut' => 'ouvert']);

        foreach ([[DepartsRelationManager::class, ['ownerRecord' => $evt, 'pageClass' => EditEvenement::class]], [\App\Filament\Resources\Departs\Pages\ManageDeparts::class, []]] as [$composant, $params]) {
            Livewire::test($composant, $params)->assertActionVisible(TestAction::make('copierUnJour')->table($d));
        }

        Livewire::test(DepartsRelationManager::class, ['ownerRecord' => $evt, 'pageClass' => EditEvenement::class])
            ->callAction(TestAction::make('copierUnJour')->table($d))   // par défaut : le lendemain
            ->assertHasNoActionErrors();

        $copie = $evt->departs()->whereKeyNot($d->id)->first();
        $this->assertSame(now()->addDays(16)->setTime(16, 0)->format('Y-m-d H:i'), $copie->depart_at->format('Y-m-d H:i'));
        $this->assertSame(0, $copie->places_reservees);
        $this->assertSame(5, $d->fresh()->places_reservees);
        $this->assertTrue($evt->fresh()->surPlusieursJours());   // le lendemain est ajouté à l'événement
    }

    public function test_ajouter_seulement_le_deuxieme_jour_suffit(): void
    {
        $evt = Evenement::create(['titre' => 'C', 'slug' => 'c-z', 'lieu' => 'P', 'ville' => 'A',
            'debut_at' => '2026-12-25 20:00', 'statut' => 'publie', 'jours' => ['2026-12-26']]);
        $this->assertSame(['2026-12-25', '2026-12-26'], $evt->joursListe()->map->toDateString()->all());
    }
}
