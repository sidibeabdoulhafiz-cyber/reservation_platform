<?php

namespace Tests\Feature;

use App\Actions\Reservations\ScanBillet;
use App\Enums\BilletStatus;
use App\Livewire\Reservations\Create;
use App\Models\Billet;
use App\Models\Evenement;
use App\Models\Reservation;
use App\Models\TypeBillet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

/** Lot 30 — Événements sur plusieurs jours : choix du jour à la réservation, billet valable seulement son jour. */
class Lot30EvenementsPlusieursJoursTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function concert(): array
    {
        $evt = Evenement::create([
            'titre' => 'Festival Noël', 'slug' => 'festival-noel', 'lieu' => 'Palais', 'ville' => 'Abidjan',
            'debut_at' => '2026-12-25 18:00', 'statut' => 'publie', 'jours' => ['2026-12-25', '2026-12-26'],
        ]);
        $j25 = TypeBillet::create(['evenement_id' => $evt->id, 'jour' => '2026-12-25', 'nom' => 'Soirée du 25', 'prix' => 5000, 'quota' => 100, 'max_par_commande' => 2, 'actif' => true]);
        $j26 = TypeBillet::create(['evenement_id' => $evt->id, 'jour' => '2026-12-26', 'nom' => 'Soirée du 26', 'prix' => 6000, 'quota' => 100, 'max_par_commande' => 2, 'actif' => true]);
        $pass = TypeBillet::create(['evenement_id' => $evt->id, 'nom' => 'Pass 2 jours', 'prix' => 9000, 'quota' => 100, 'max_par_commande' => 2, 'actif' => true]);

        return [$evt, $j25, $j26, $pass];
    }

    private function billet(TypeBillet $type): Billet
    {
        $client = User::factory()->create(['role' => 'client', 'actif' => true]);
        $r = Reservation::create([
            'user_id' => $client->id, 'ref' => 'R'.uniqid(), 'type' => 'billet', 'type_billet_id' => $type->id,
            'quantite' => 1, 'prix_unitaire' => $type->prix, 'montant' => $type->prix, 'statut' => 'payee',
        ]);

        return Billet::create(['reservation_id' => $r->id, 'numero' => 'EN-'.strtoupper(substr(uniqid(), -8)), 'type_billet_id' => $type->id, 'nom_passager' => 'Awa', 'statut' => BilletStatus::Valide]);
    }

    private function agent(): User
    {
        return User::factory()->create(['role' => 'controleur', 'actif' => true]);
    }

    public function test_le_client_choisit_son_jour_et_ne_voit_que_les_billets_de_ce_jour(): void
    {
        Carbon::setTestNow('2026-12-10 10:00');
        [$evt] = $this->concert();

        Livewire::test(Create::class, ['evenement' => $evt])
            ->assertSee('Quel jour venez-vous')
            ->assertSet('jour', '2026-12-25')
            ->assertSee('Soirée du 25')->assertDontSee('Soirée du 26')->assertSee('Pass 2 jours')
            ->call('choisirJour', '2026-12-26')
            ->assertSet('jour', '2026-12-26')
            ->assertSee('Soirée du 26')->assertDontSee('Soirée du 25')
            ->call('choisirJour', '2027-01-01')   // jour inventé : ignoré
            ->assertSet('jour', '2026-12-26');
    }

    public function test_copier_les_departs_du_25_vers_le_26_fait_apparaitre_le_26(): void
    {
        Carbon::setTestNow('2026-12-10 10:00');
        [$evt] = $this->concert();
        \App\Models\TypeBillet::query()->delete();   // transport seulement
        $zone = \App\Models\Zone::create(['nom' => 'Yopougon', 'prix_defaut' => 2500, 'ordre' => 1, 'actif' => true]);
        $v = \App\Models\Vehicule::create(['nom' => 'Car 1', 'capacite' => 30, 'actif' => true]);
        $d = \App\Models\Depart::create([
            'evenement_id' => $evt->id, 'vehicule_id' => $v->id, 'depart_at' => '2026-12-25 16:00', 'retour_at' => '2026-12-26 01:00',
            'places_total' => 30, 'places_reservees' => 12, 'max_par_commande' => 4, 'statut' => 'ouvert',
        ]);
        $d->tarifs()->create(['zone_id' => $zone->id, 'ordre' => 1, 'principal' => true, 'prix' => 2500, 'heure_ramassage' => '15:30', 'actif' => true]);

        // Avant : le 26 est affiché mais pas encore réservable.
        Livewire::test(Create::class, ['evenement' => $evt])->assertSee('Quel jour venez-vous')->assertSee('Bientôt')->assertSet('jour', '2026-12-25');

        $n = app(\App\Actions\Departs\CopierDepartsVersJour::class)->handle($evt, '2026-12-25', '2026-12-26');
        $this->assertSame(1, $n);
        $this->assertSame(0, app(\App\Actions\Departs\CopierDepartsVersJour::class)->handle($evt, '2026-12-25', '2026-12-26'));   // pas de doublon

        $copie = \App\Models\Depart::where('id', '!=', $d->id)->first();
        $this->assertSame('2026-12-26 16:00', $copie->depart_at->format('Y-m-d H:i'));
        $this->assertSame('2026-12-27 01:00', $copie->retour_at->format('Y-m-d H:i'));
        $this->assertSame(0, $copie->places_reservees);
        $this->assertSame(1, $copie->tarifs()->count());
        $this->assertSame(12, $d->fresh()->places_reservees);   // l'original ne bouge pas

        Livewire::test(Create::class, ['evenement' => $evt])
            ->assertDontSee('Bientôt')
            ->call('choisirJour', '2026-12-26')
            ->assertSet('jour', '2026-12-26')->assertSet('depart_id', $copie->id);
    }

    public function test_un_evenement_d_un_seul_jour_ne_change_pas(): void
    {
        Carbon::setTestNow('2026-12-10 10:00');
        $evt = Evenement::create(['titre' => 'Concert', 'slug' => 'concert-1j', 'lieu' => 'Palais', 'ville' => 'Abidjan', 'debut_at' => '2026-12-20 20:00', 'statut' => 'publie']);
        TypeBillet::create(['evenement_id' => $evt->id, 'nom' => 'Grand public', 'prix' => 5000, 'quota' => 10, 'max_par_commande' => 2, 'actif' => true]);

        Livewire::test(Create::class, ['evenement' => $evt])
            ->assertDontSee('Quel jour venez-vous')->assertSet('jour', '')->assertSee('Grand public');
        $this->assertFalse($evt->surPlusieursJours());
    }

    public function test_billet_du_25_refuse_le_26_et_avant(): void
    {
        [, $j25] = $this->concert();
        $billet = $this->billet($j25);
        $agent = $this->agent();

        Carbon::setTestNow('2026-12-24 21:00');
        $this->assertSame('hors_date', app(ScanBillet::class)->handle($billet->numero, $agent)['statut']);

        Carbon::setTestNow('2026-12-26 20:00');
        $res = app(ScanBillet::class)->handle($billet->numero, $agent);
        $this->assertSame('hors_date', $res['statut']);
        $this->assertStringContainsString('25 déc', $res['message']);
        $this->assertSame(BilletStatus::Valide, $billet->fresh()->statut);
    }

    public function test_billet_du_25_valable_une_seule_fois_le_25_meme_apres_minuit(): void
    {
        [, $j25] = $this->concert();
        $billet = $this->billet($j25);
        $agent = $this->agent();

        Carbon::setTestNow('2026-12-25 19:00');
        $this->assertSame('valide', app(ScanBillet::class)->handle($billet->numero, $agent)['statut']);
        $this->assertSame(BilletStatus::Utilise, $billet->fresh()->statut);

        Carbon::setTestNow('2026-12-26 01:30');   // la soirée du 25 continue : le QR déjà passé reste refusé
        $this->assertSame('utilise', app(ScanBillet::class)->handle($billet->numero, $agent)['statut']);
    }

    public function test_pass_deux_jours_une_entree_par_jour(): void
    {
        [, , , $pass] = $this->concert();
        $billet = $this->billet($pass);
        $agent = $this->agent();

        Carbon::setTestNow('2026-12-25 19:00');
        $res = app(ScanBillet::class)->handle($billet->numero, $agent);
        $this->assertSame('valide', $res['statut']);
        $this->assertStringContainsString('Encore valable', $res['message']);
        $this->assertSame(BilletStatus::Valide, $billet->fresh()->statut);
        $this->assertSame('utilise', app(ScanBillet::class)->handle($billet->numero, $agent)['statut']);   // même jour : refus

        Carbon::setTestNow('2026-12-26 19:00');
        $this->assertSame('valide', app(ScanBillet::class)->handle($billet->numero, $agent)['statut']);
        $this->assertSame(BilletStatus::Utilise, $billet->fresh()->statut);
        $this->assertSame('utilise', app(ScanBillet::class)->handle($billet->numero, $agent)['statut']);
        $this->assertCount(2, $billet->fresh()->entrees);
    }

    public function test_billet_annule_ou_inconnu_refuse(): void
    {
        [, $j25] = $this->concert();
        $billet = $this->billet($j25);
        $billet->update(['statut' => BilletStatus::Annule]);
        Carbon::setTestNow('2026-12-25 19:00');

        $this->assertSame('annule', app(ScanBillet::class)->handle($billet->numero, $this->agent())['statut']);
        $this->assertSame('inconnu', app(ScanBillet::class)->handle('EN-FAUX-0000', $this->agent())['statut']);
    }

    public function test_un_client_ne_peut_pas_valider_un_billet(): void
    {
        [, $j25] = $this->concert();
        $billet = $this->billet($j25);
        Carbon::setTestNow('2026-12-25 19:00');

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(ScanBillet::class)->handle($billet->numero, User::factory()->create(['role' => 'client', 'actif' => true]));
    }
}
