<?php

namespace Tests\Feature;

use App\Actions\Reservations\ScanBillet;
use App\Enums\BilletStatus;
use App\Livewire\Controle\Scanner;
use App\Models\Billet;
use App\Models\Depart;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\User;
use App\Models\Vehicule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class Lot4ControleDepartTest extends TestCase
{
    use RefreshDatabase;

    public function test_billet_du_bon_depart_est_accepte(): void
    {
        [$agent, $depart, $billet] = $this->situation(now()->addHour());

        $res = app(ScanBillet::class)->handle($billet->numero, $agent, 'aller', $depart->id);

        $this->assertSame('valide', $res['statut']);
    }

    public function test_billet_d_un_autre_vehicule_est_refuse(): void
    {
        [$agent, $depart, $billet] = $this->situation(now()->addHour());
        $autre = $this->depart(now()->addHours(2), 'Autre car');

        $res = app(ScanBillet::class)->handle($billet->numero, $agent, 'aller', $autre->id);

        $this->assertSame('mauvais_depart', $res['statut']);
        $this->assertNull($billet->fresh()->aller_scanne_at);
    }

    public function test_depart_hors_date_est_refuse(): void
    {
        [$agent, $depart, $billet] = $this->situation(now()->addDays(3));

        $res = app(ScanBillet::class)->handle($billet->numero, $agent, 'aller', $depart->id);

        $this->assertSame('hors_date', $res['statut']);
        $this->assertNull($billet->fresh()->aller_scanne_at);
    }

    public function test_sans_depart_controlable_un_billet_de_transport_est_refuse_dans_le_scanner(): void
    {
        [$agent, , $billet] = $this->situation(now()->addDays(3));

        Livewire::actingAs($agent)->test(Scanner::class)
            ->set('numero', $billet->numero)
            ->call('verifier')
            ->assertSet('statut', 'hors_date');

        $this->assertNull($billet->fresh()->aller_scanne_at);
    }

    public function test_le_scanner_choisit_seul_le_depart_unique_et_liste_les_passagers(): void
    {
        [$agent, $depart, $billet] = $this->situation(now()->addHour());

        Livewire::actingAs($agent)->test(Scanner::class)
            ->assertSet('departId', $depart->id)
            ->assertSee('Marie Test')
            ->assertSee('Attendu')
            ->set('numero', $billet->numero)
            ->call('verifier')
            ->assertSet('statut', 'valide')
            ->assertSee('À bord');
    }

    public function test_un_client_ne_peut_pas_ouvrir_le_scanner(): void
    {
        $client = User::factory()->create(['role' => 'client', 'actif' => true]);

        $this->actingAs($client)->get('/controle')->assertForbidden();
    }

    private function situation($departAt): array
    {
        $agent = User::factory()->create(['role' => 'controleur', 'actif' => true]);
        $depart = $this->depart($departAt, 'Sprinter');
        $client = User::factory()->create(['role' => 'client', 'actif' => true]);
        $reservation = Reservation::create([
            'user_id' => $client->id, 'ref' => 'R'.uniqid(), 'type' => 'transport', 'depart_id' => $depart->id,
            'quantite' => 1, 'prix_unitaire' => 2500, 'montant' => 2500, 'statut' => 'payee',
        ]);
        $billet = Billet::create([
            'reservation_id' => $reservation->id, 'numero' => 'TR-'.strtoupper(substr(uniqid(), -8)),
            'depart_id' => $depart->id, 'siege' => 1, 'nom_passager' => 'Marie Test', 'statut' => BilletStatus::Valide,
        ]);

        return [$agent, $depart, $billet];
    }

    private function depart($quand, string $vehicule): Depart
    {
        $evenement = Evenement::create([
            'titre' => 'Concert '.uniqid(), 'slug' => 'c-'.uniqid(), 'lieu' => 'Plateau', 'ville' => 'Abidjan',
            'debut_at' => $quand->copy()->addHours(2), 'statut' => 'publie',
        ]);
        $v = Vehicule::create(['nom' => $vehicule, 'immatriculation' => 'T-'.uniqid(), 'capacite' => 18, 'actif' => true]);

        return Depart::create([
            'evenement_id' => $evenement->id, 'vehicule_id' => $v->id, 'depart_at' => $quand,
            'places_total' => 18, 'places_reservees' => 1, 'max_par_commande' => 8, 'statut' => 'ouvert',
        ]);
    }
}
