<?php

namespace App\Support;

use App\Filament\Resources\Remerciements\RemerciementResource;
use App\Models\Campagne;
use App\Models\Evenement;
use App\Models\Setting;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/** Remerciements et demandes d'avis créés tout seuls à la fin de chaque événement. L'administrateur garde la main dans la liste. */
final class RemerciementsAuto
{
    /** « jours après la fin|heure » => texte. Jamais la nuit : beaucoup d'événements finissent tard. */
    public const MOMENTS = [
        '1|10' => 'Le lendemain à 10 h', '1|18' => 'Le lendemain à 18 h', '2|10' => 'Deux jours après, à 10 h', '3|10' => 'Trois jours après, à 10 h',
    ];

    /** Activé par défaut ; un arrêt choisi par l'administrateur est respecté. */
    public static function actif(): bool
    {
        return (string) Setting::get('remerciements_auto', '1') === '1';
    }

    public static function canal(): string
    {
        // Par défaut : notification seulement, sans utiliser le quota d'e-mails (réservé aux billets).
        $c = (string) Setting::get('remerciements_auto_canal', 'push');

        return isset(Campagne::CANAUX[$c]) ? $c : 'push';
    }

    public static function moment(): string
    {
        $m = (string) Setting::get('remerciements_auto_moment', '1|10');

        return isset(self::MOMENTS[$m]) ? $m : '1|10';
    }

    public static function regler(bool $actif, string $canal, string $moment): void
    {
        // Seuls les événements finis après l'activation sont concernés : on n'écrit pas aux clients d'il y a un mois.
        if ($actif && ! self::actif()) {
            Setting::set('remerciements_auto_depuis', now()->toDateTimeString());
        }
        Setting::set('remerciements_auto_canal', $canal);
        Setting::set('remerciements_auto_moment', $moment);
        Setting::set('remerciements_auto', $actif ? '1' : '0');
    }

    /** Programme un remerciement pour chaque événement qui vient de finir et n'en a pas encore. */
    public static function programmer(): int
    {
        if (! self::actif()) {
            return 0;
        }
        $depuis = (string) Setting::get('remerciements_auto_depuis', '');
        if ($depuis === '') {
            // Première fois : on part d'aujourd'hui, les anciens événements ne sont jamais concernés.
            Setting::set('remerciements_auto_depuis', $depuis = now()->toDateTimeString());
        }
        $depuis = Carbon::parse($depuis);
        [$jours, $heure] = array_map('intval', explode('|', self::moment()));

        return Evenement::whereIn('statut', ['publie', 'termine'])->where('debut_at', '<=', now())->where('debut_at', '>=', $depuis->copy()->subDays(30))
            ->whereNotIn('id', Campagne::query()->select('evenement_id'))->get()
            ->filter(fn (Evenement $e) => $e->estTermine() && self::fin($e)->gte($depuis) && Campagne::destinataires($e)->exists())
            ->each(function (Evenement $e) use ($jours, $heure) {
                Campagne::create([
                    ...Arr::except(RemerciementResource::defauts($e), ['quand']),
                    'canal' => self::canal(), 'automatique' => true,
                    'programmee_at' => self::fin($e)->addDays($jours)->setTime($heure, 0)->max(now()),
                ]);
            })->count();
    }

    private static function fin(Evenement $e): Carbon
    {
        return ($e->fin_at ?? $e->debut_at->copy()->addHours(4))->copy();
    }
}
