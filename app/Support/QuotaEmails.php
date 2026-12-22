<?php

namespace App\Support;

use App\Models\CampagneEnvoi;
use App\Models\JournalEmail;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * E-mails partis et restants aujourd'hui, comptés comme Brevo : un e-mail accepté compte dès la première tentative,
 * même si l'adresse se révèle fausse ; un e-mail refusé d'entrée n'est pas parti et ne compte pas ; chaque destinataire
 * compte pour un. Ceux partis par la boîte LWS ne touchent pas au quota Brevo.
 * Si la clé API Brevo est là, on lit aussi ses chiffres. En cas d'écart, on garde toujours le plus prudent.
 */
final class QuotaEmails
{
    /** Nombre d'e-mails par jour (offre gratuite Brevo : 300). */
    public static function limite(): int
    {
        return max(1, (int) Setting::get('email_limite_jour', 300));
    }

    /** E-mails gardés chaque jour pour les billets, codes et rappels : les remerciements n'y touchent pas. */
    public static function reserve(): int
    {
        return max(0, (int) Setting::get('email_reserve', 100));
    }

    /** @return array{partis: int, autres: int, restants: int, brevo: bool} partis : par Brevo ; autres : par un autre service */
    public static function etat(): array
    {
        $jour = fn () => JournalEmail::where('statut', 'remis')->where('created_at', '>=', now()->startOfDay());
        // Service inconnu (e-mails d'avant cette version) : compté comme Brevo, par prudence.
        $partis = (int) $jour()->where(fn ($q) => $q->where('service', 'brevo')->orWhereNull('service'))->sum('nombre');
        $autres = (int) $jour()->where('service', '!=', 'brevo')->sum('nombre');
        $brevo = self::brevo();
        if ($brevo) {
            $partis = max($partis, (int) $brevo['envoyes']);
        }
        $restants = max(0, self::limite() - $partis);
        if ($brevo && $brevo['credits'] !== null) {
            $restants = min($restants, max(0, (int) $brevo['credits']));
        }

        return ['partis' => $partis, 'autres' => $autres, 'restants' => $restants, 'brevo' => (bool) $brevo];
    }

    /** Combien de remerciements peuvent encore partir aujourd'hui sans toucher à la réserve. */
    public static function pourRemerciements(): int
    {
        return max(0, self::etat()['restants'] - self::reserve());
    }

    public static function enPause(): bool
    {
        return (string) Setting::get('remerciements_pause', '0') === '1';
    }

    /** @return array{envoyes: int, attente: int} */
    public static function remerciements(): array
    {
        return [
            'envoyes' => CampagneEnvoi::where('envoye_at', '>=', now()->startOfDay())->count(),
            'attente' => CampagneEnvoi::enAttente()->count(),
        ];
    }

    /** E-mails partis chacun des 7 derniers jours, aujourd'hui en dernier. @return list<int> */
    public static function semaine(): array
    {
        $parJour = JournalEmail::where('statut', 'remis')->where('created_at', '>=', now()->subDays(6)->startOfDay())
            ->selectRaw('DATE(created_at) as jour, SUM(nombre) as n')->groupBy('jour')->pluck('n', 'jour');

        return collect(range(6, 0))->map(fn ($i) => (int) ($parJour[now()->subDays($i)->toDateString()] ?? 0))->all();
    }

    /** Clé API Brevo, si le site envoie (ou peut envoyer) par Brevo ; sinon chaîne vide. */
    public static function cleBrevo(): string
    {
        return in_array(config('mail.default'), ['brevo', 'smtp', 'failover'], true) ? (string) config('mail.mailers.brevo.key') : '';
    }

    /** Chiffres lus chez Brevo, gardés 2 minutes. null : clé absente, autre service d'envoi, ou Brevo injoignable. */
    private static function brevo(): ?array
    {
        $cle = self::cleBrevo();
        if ($cle === '') {
            return null;
        }

        $lu = Cache::remember('brevo.quota.'.now()->toDateString(), 120, function () use ($cle) {
            try {
                $http = fn () => Http::withHeaders(['api-key' => $cle, 'accept' => 'application/json'])->timeout(5);
                $jour = $http()->get('https://api.brevo.com/v3/smtp/statistics/aggregatedReport', ['days' => 1]);
                $compte = $http()->get('https://api.brevo.com/v3/account');
                if (! $jour->successful() || ! $compte->successful()) {
                    return ['ok' => false];
                }
                $offre = collect((array) $compte->json('plan'))->first(fn ($p) => ($p['type'] ?? '') !== 'sms' && isset($p['credits']));

                return ['ok' => true, 'envoyes' => (int) $jour->json('requests'), 'credits' => $offre ? (int) $offre['credits'] : null];
            } catch (Throwable) {
                return ['ok' => false];
            }
        });

        return $lu['ok'] ? $lu : null;
    }
}
