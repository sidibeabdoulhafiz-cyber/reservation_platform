<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Lecture STRICTE de ce que le lecteur du navigateur envoie (public/js/cotatrans-departs.js), après correction
 * par l'administrateur dans l'aperçu. Rien n'est cru sur parole : chaque valeur est bornée, nettoyée ou ignorée.
 *
 * Format reçu : {"blocs":[{"titre":?, "date":"AAAA-MM-JJ HH:MM"?, "lieu":?, "departs":[{"nom":…, "arrets":[{"nom", "prix", "heure", "rdv"}]}]}]}
 * Format rendu : celui d'ExtractionDeparts (titre, date, lieu, zones[{commune, arrets[{nom, prix, heure, rdv}]}]).
 */
final class StructureImport
{
    public const MAX_BLOCS = 20;

    public const MAX_DEPARTS = 60;

    public const MAX_ARRETS = 60;

    public static function lire(?string $json): array
    {
        $d = json_decode((string) $json, true);
        if (! is_array($d) || ! is_array($d['blocs'] ?? null)) {
            return [];
        }

        $docs = [];
        foreach (array_slice($d['blocs'], 0, self::MAX_BLOCS) as $b) {
            if (! is_array($b)) {
                continue;
            }
            $zones = [];
            foreach (array_slice(is_array($b['departs'] ?? null) ? $b['departs'] : [], 0, self::MAX_DEPARTS) as $dep) {
                $arrets = [];
                foreach (array_slice(is_array($dep['arrets'] ?? null) ? $dep['arrets'] : [], 0, self::MAX_ARRETS) as $a) {
                    $nom = self::texte($a['nom'] ?? null, 80);
                    if ($nom === null) {
                        continue;
                    }
                    $arrets[] = [
                        'nom' => $nom,
                        'prix' => self::prix($a['prix'] ?? null),
                        'heure' => self::heure($a['heure'] ?? null),
                        'rdv' => self::texte($a['rdv'] ?? null, 120),
                    ];
                }
                $commune = self::texte($dep['nom'] ?? null, 80) ?? ($arrets[0]['nom'] ?? null);
                if ($commune && $arrets) {
                    $zones[] = ['commune' => $commune, 'arrets' => $arrets];
                }
            }
            $docs[] = [
                'titre' => self::texte($b['titre'] ?? null, 150),
                'date' => self::date($b['date'] ?? null),
                'lieu' => self::texte($b['lieu'] ?? null, 150),
                'description' => null,
                'zones' => $zones,
            ];
        }

        return array_values(array_filter($docs, fn ($doc) => $doc['zones'] || $doc['titre']));
    }

    private static function texte($v, int $max): ?string
    {
        if (! is_string($v) && ! is_numeric($v)) {
            return null;
        }
        $t = Str::squish(strip_tags((string) $v));
        $t = preg_replace('/[\x00-\x1F\x7F]/u', '', $t) ?? '';

        return $t === '' ? null : Str::limit($t, $max, '');
    }

    private static function prix($v): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        $n = (int) preg_replace('/\D/', '', (string) $v);

        return $n >= 0 && $n <= 1000000 ? $n : null;
    }

    private static function heure($v): ?string
    {
        return is_string($v) && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($v), $m) ? str_pad($m[1], 2, '0', STR_PAD_LEFT).':'.$m[2] : null;
    }

    private static function date($v): ?string
    {
        if (! is_string($v) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T]([01]\d|2[0-3]):([0-5]\d))?$/', trim($v), $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return $m[1].'-'.$m[2].'-'.$m[3].' '.(isset($m[4]) && $m[4] !== '' ? $m[4].':'.$m[5] : '20:00');
    }
}
