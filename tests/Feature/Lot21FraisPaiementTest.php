<?php

namespace Tests\Feature;

use App\Support\FraisPaiement as F;
use Tests\TestCase;

/** Aide aux prix : frais Mobile Money estimés (3,4 % + 100 F encaissement, 3,2 % + 100 F au retrait groupé). */
class Lot21FraisPaiementTest extends TestCase
{
    public function test_frais_et_net_sur_1000_f(): void
    {
        $this->assertSame(134, F::encaissement(1000));
        $this->assertSame(32, F::retrait(1000));
        $this->assertSame(834, F::net(1000));
        $this->assertSame(100, F::retraitFixe());
    }

    public function test_encaissement_identique_au_simulateur_saspay(): void
    {
        $this->assertSame(185, F::encaissement(2500));   // simulateur SasPay, Wave CI : 185 F de frais, 2 315 F reçus
        $this->assertSame(0, F::encaissement(0));
    }

    public function test_prix_pour_net_est_le_plus_petit_suffisant(): void
    {
        foreach ([250, 500, 1000, 3000, 12500] as $net) {
            $p = F::prixPourNet($net);
            $this->assertGreaterThanOrEqual($net, F::net($p), "net $net");
            $this->assertLessThan($net, F::net($p - 1), "net $net");
        }
        $this->assertSame(0, F::prixPourNet(0));
    }

    public function test_suggestions_rondes_et_toujours_suffisantes(): void
    {
        $s = F::suggestions(1000);
        $this->assertSame(1200, $s[0]['prix']);
        $this->assertSame(1500, $s[1]['prix']);
        foreach ([250, 500, 1000, 4800, 7000] as $net) {
            foreach (F::suggestions($net) as $x) {
                $this->assertGreaterThanOrEqual($net, $x['net']);
                $this->assertSame(0, $x['prix'] % 100);
            }
        }
        // Pas de doublon quand l'arrondi à la centaine tombe déjà sur le palier
        foreach ([300, 1393, 9000] as $net) {
            $prix = array_column(F::suggestions($net), 'prix');
            $this->assertSame(array_values(array_unique($prix)), $prix);
        }
    }

    public function test_taux_reglables(): void
    {
        config(['cotatrans.frais.encaissement_taux' => 2.0, 'cotatrans.frais.encaissement_fixe' => 0, 'cotatrans.frais.retrait_taux' => 0.0]);
        $this->assertSame(20, F::encaissement(1000));
        $this->assertSame(980, F::net(1000));
    }

    public function test_panneau_affiche_net_alerte_et_conseil(): void
    {
        $html = view('filament.aide-frais', ['prix' => 1000, 'suggestions' => F::suggestions(1000)])->render();
        $this->assertStringContainsString('834 F', $html);
        $this->assertStringContainsString('Petit montant', $html);
        $this->assertStringContainsString('1 200 F', $html);
        $this->assertStringContainsString('une seule fois par retrait', $html);

        $grand = view('filament.aide-frais', ['prix' => 5000, 'suggestions' => F::suggestions(5000)])->render();
        $this->assertStringNotContainsString('Petit montant', $grand);
    }
}
