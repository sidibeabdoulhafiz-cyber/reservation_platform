<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Qui a CotaTrans ouvert sous les yeux en ce moment. Chaque écran donne un signe de vie ; sans signe pendant une minute
 * (téléphone éteint, sans Internet, application fermée), la personne n'est plus « en ligne ».
 */
final class Presence
{
    /** Secondes sans signe de vie avant « Pas en ligne ». Le signe de vie arrive toutes les 10 à 25 secondes. */
    public const LIMITE = 60;

    /** Après la fermeture d'un écran : le temps d'ouvrir la page suivante, sans clignoter « Pas en ligne ». */
    public const PASSAGE = 10;

    /** @param string $ecran numéro de l'écran : un ancien écran qui se ferme ne coupe pas le nouveau */
    public static function ici(User $u, string $ecran): void
    {
        Cache::put(self::cle($u->id), ['t' => now()->timestamp, 'e' => self::numero($ecran), 'la' => true], now()->addDays(30));
    }

    public static function partir(User $u, string $ecran): void
    {
        $v = Cache::get(self::cle($u->id));
        if (is_array($v) && $v['e'] === self::numero($ecran)) {
            Cache::put(self::cle($u->id), ['t' => now()->timestamp, 'la' => false] + $v, now()->addDays(30));
        }
    }

    /** @param list<int> $ids @return list<int> celles qui sont en ligne */
    public static function enLigne(array $ids): array
    {
        $v = self::valeurs($ids);

        return array_values(array_filter($ids, fn ($id) => self::estLa($v[self::cle($id)] ?? null)));
    }

    /** Dernier passage parmi ces personnes. @param list<int> $ids @return array{la: bool, vu: ?string} */
    public static function etat(array $ids): array
    {
        $v = collect(self::valeurs($ids))->filter(fn ($x) => is_array($x));
        if ($v->contains(fn ($x) => self::estLa($x))) {
            return ['la' => true, 'vu' => null];
        }

        return ['la' => false, 'vu' => $v->isEmpty() ? null : self::quand(Carbon::createFromTimestamp($v->max('t'), config('app.timezone')))];
    }

    private static function valeurs(array $ids): array
    {
        return $ids === [] ? [] : Cache::many(array_map(self::cle(...), $ids));
    }

    private static function estLa(mixed $v): bool
    {
        return is_array($v) && now()->timestamp - $v['t'] < ($v['la'] ? self::LIMITE : self::PASSAGE);
    }

    private static function quand(Carbon $t): string
    {
        return ($t->isToday() ? '' : ($t->isYesterday() ? 'hier ' : 'le '.$t->format('d/m').' ')).'à '.$t->format('H\hi');
    }

    private static function cle(int|string $id): string
    {
        return 'en-ligne:'.$id;
    }

    private static function numero(string $e): string
    {
        return Str::limit((string) preg_replace('/[^a-z0-9]/', '', $e), 40, '');
    }
}
