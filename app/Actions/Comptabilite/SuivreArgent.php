<?php

namespace App\Actions\Comptabilite;

use App\Models\Setting;
use App\Models\SortieArgent;
use App\Models\User;
use App\Services\SasPay;
use App\Support\Audit;
use App\Support\FraisPaiement;
use App\Support\GardeConnexion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

/**
 * Surveille l'argent sur SasPay, en lecture seule. Une sortie est repérée de deux façons, car les messages de retrait de
 * SasPay ne sont pas encore fiables : la notification signée, et la baisse du solde entre deux lectures.
 */
class SuivreArgent
{
    private const CLE = 'saspay_solde';

    /** En dessous, une baisse vient des frais et arrondis de SasPay, pas d'un retrait. */
    private const BAISSE_MIN = 1000;

    /** La table existe (le code peut arriver sur le serveur quelques instants avant la migration). */
    public static function pret(): bool
    {
        return Cache::get('compta-prete') || (Schema::hasTable('sorties_argent') && Cache::put('compta-prete', true, 86400));
    }

    /** @return array{disponible: int, attente: int, bloque: bool, at: int, erreur: bool, test: bool}|null */
    public static function etat(): ?array
    {
        $e = json_decode((string) Setting::get(self::CLE, ''), true);

        return is_array($e) && isset($e['disponible'], $e['at']) ? $e : null;
    }

    /** Lit le solde et signale une baisse inexpliquée. */
    public function relever(): bool
    {
        if (! SasPay::estConfigure() || ! self::pret()) {
            return false;
        }

        return (bool) Cache::lock('saspay-solde', 40)->get(function () {
            $lu = app(SasPay::class)->soldes();
            $avant = self::etat();
            if (! $lu) {
                if ($avant && ! $avant['erreur']) {
                    Setting::set(self::CLE, json_encode(['erreur' => true] + $avant));
                }

                return false;
            }
            Setting::set(self::CLE, json_encode($lu + ['at' => now()->timestamp, 'erreur' => false, 'test' => SasPay::estTest()]));
            // Première lecture, ou passage de la clé d'essai à la vraie clé : rien à comparer.
            if ($avant && $avant['test'] === SasPay::estTest()) {
                $baisse = $avant['disponible'] + $avant['attente'] - $lu['disponible'] - $lu['attente'];
                if ($baisse >= self::BAISSE_MIN) {
                    $this->baisse($baisse);
                }
            }

            return true;
        });
    }

    /** Notification SasPay dont la signature a déjà été vérifiée. */
    public function notification(array $evenement): void
    {
        $nom = (string) ($evenement['event'] ?? '');
        $d = is_array($evenement['data'] ?? null) ? $evenement['data'] : [];
        $sortie = $nom === 'settlement.success'
            || ($nom === 'transaction.success' && (strtoupper((string) ($d['type'] ?? $d['transaction_type'] ?? '')) === 'RETRAIT' || strtoupper((string) ($d['flow_direction'] ?? '')) === 'OUTBOUND'));
        if (! $sortie || ! self::pret()) {
            return;
        }
        $ref = collect([$d['reference'] ?? null, $d['id'] ?? null])->first(fn ($v) => is_scalar($v) && $v !== '');
        $ref = mb_substr($ref ? (string) $ref : 'evt-'.sha1((string) json_encode($d)), 0, 100);
        $m = collect([$d['amount'] ?? null, $d['requested_amount'] ?? null, $d['net_amount'] ?? null])->first(fn ($v) => is_numeric($v) && $v > 0 && $v < 1_000_000_000);
        $montant = $m === null ? null : (int) round((float) $m);

        Cache::lock('sorties-argent', 20)->block(10, function () use ($ref, $montant) {
            if (SortieArgent::where('reference', $ref)->exists()) {
                return;
            }
            // Même retrait déjà vu par la baisse du solde, ou déjà noté à la main : on complète au lieu de doubler.
            if ($deja = $this->semblable($montant, fn ($q) => $q->whereNull('reference')->whereIn('source', ['solde', 'manuel']))) {
                $deja->update(['reference' => $ref] + ($deja->categorie === null && $montant ? ['montant' => $montant, 'source' => 'saspay'] : []));

                return;
            }
            $this->signaler(SortieArgent::create(['reference' => $ref, 'source' => 'saspay', 'montant' => $montant, 'fait_at' => now()]));
        });
    }

    private function baisse(int $montant): void
    {
        Cache::lock('sorties-argent', 20)->block(10, function () use ($montant) {
            if ($deja = $this->semblable($montant, fn ($q) => $q->whereNull('constate_at')->whereIn('source', ['saspay', 'manuel']))) {
                $deja->update(['constate_at' => now()] + ($deja->montant ? [] : ['montant' => $montant]));

                return;
            }
            $this->signaler(SortieArgent::create(['source' => 'solde', 'montant' => $montant, 'fait_at' => now(), 'constate_at' => now()]));
        });
    }

    /** Sortie des 7 derniers jours d'un montant proche (les frais de retrait expliquent l'écart). */
    private function semblable(?int $montant, callable $filtre): ?SortieArgent
    {
        return SortieArgent::where('fait_at', '>=', now()->subDays(7))->where($filtre)->orderByDesc('id')->get()
            ->filter(fn (SortieArgent $s) => ! $montant || ! $s->montant || abs($s->montant - $montant) <= 200 + 0.1 * max($montant, $s->montant))
            ->sortBy(fn (SortieArgent $s) => $montant && $s->montant ? abs($s->montant - $montant) : PHP_INT_MAX)->first();
    }

    private function signaler(SortieArgent $s): void
    {
        $combien = $s->montant ? ($s->source === 'solde' ? 'environ ' : '').FraisPaiement::f($s->montant) : 'montant non précisé';
        Audit::noter('argent.sortie', 'Sortie d’argent constatée sur SasPay : '.$combien, $s, ['montant' => $s->montant, 'source' => $s->source]);
        User::where('role', 'admin')->where('actif', true)->get()->each(fn (User $u) => GardeConnexion::alerter($u, 'Sortie d’argent sur SasPay : '.$combien, [
            'De l’argent est sorti de votre compte SasPay ('.$combien.'). Ouvrez le tableau de bord pour dire à quoi il a servi.',
            'Si ce n’est pas vous : changez tout de suite votre mot de passe SasPay, remplacez votre clé et contactez SasPay.',
        ]));
    }
}
