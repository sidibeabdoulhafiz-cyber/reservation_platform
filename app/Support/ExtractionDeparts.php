<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Lit un document (PDF, image d'affiche ou texte collé) et en tire les événements, leurs zones de ramassage
 * (commune = départ) et les arrêts de chaque zone. Rien n'est enregistré ici : le résultat sert à PRÉREMPLIR.
 *
 * Trois moyens, du plus simple au plus complet :
 *  1. texte collé par l'administrateur (toujours disponible) ;
 *  2. PDF lu par l'outil « pdftotext » s'il existe sur le serveur ;
 *  Les images (affiches) sont lues dans le navigateur avec l'OCR Tesseract.js (public/js/cotatrans-ocr.js).
 */
final class ExtractionDeparts
{
    /** Communes et villes desservies autour d'Abidjan (reconnues comme « zone de ramassage »). */
    public const COMMUNES = [
        'Abobo', 'Adjamé', 'Anyama', 'Attécoubé', 'Bingerville', 'Cocody', 'Koumassi', 'Marcory', 'Plateau',
        'Port-Bouët', 'Songon', 'Treichville', 'Yopougon', 'Grand-Bassam', 'Bassam', 'Dabou', 'Jacqueville', 'Bonoua', 'Assinie',
    ];

    /** PDF lu sur le serveur (secours si le navigateur n'a pas pu le lire). */
    public static function depuisPdf(string $chemin): array
    {
        $texte = self::textePdf($chemin);
        if ($texte === null) {
            throw new RuntimeException('Ce serveur ne sait pas lire les PDF : utilisez le bouton de lecture (dans le navigateur) ou collez le texte.');
        }

        return self::depuisTexte($texte);
    }

    public static function textePdf(string $chemin): ?string
    {
        try {
            $p = new Process(['pdftotext', '-layout', '-enc', 'UTF-8', $chemin, '-']);
            $p->setTimeout(20)->run();

            return $p->isSuccessful() && trim($p->getOutput()) !== '' ? $p->getOutput() : null;
        } catch (\Throwable) {
            return null;   // outil absent ou exécution interdite par l'hébergeur
        }
    }

    /**
     * Lecture « intelligente » du texte.
     * - Tableau (PDF lu avec sa mise en page) : colonnes « Événement + date | Zone de ramassage | Arrêts ».
     *   Chaque tableau peut regrouper plusieurs événements qui partagent les mêmes zones.
     * - Texte collé : une ligne qui commence par une commune ouvre une zone, la suite liste les arrêts
     *   (séparés par des virgules), une ligne avec une date complète l'événement.
     */
    public static function depuisTexte(string $texte): array
    {
        $lignes = preg_split('/\R/u', str_replace("\f", "\n", $texte));
        $blocs = [];
        $cur = null;
        foreach ($lignes as $l) {
            if (preg_match('/Événement\s*\+\s*date/iu', $l)) {
                if ($cur) {
                    $blocs[] = $cur;
                }
                $cur = ['entete' => $l, 'lignes' => []];
            } elseif ($cur) {
                $cur['lignes'][] = $l;
            }
        }
        if ($cur) {
            $blocs[] = $cur;
        }

        $evts = [];
        if ($blocs) {
            foreach ($blocs as $b) {
                $evts = array_merge($evts, self::bloc($b['entete'], $b['lignes']));
            }
        } else {
            $evts = self::libre($lignes);
        }

        return array_values(array_filter($evts, fn ($e) => $e['zones'] || $e['titre']));
    }

    /** Un tableau : positions des colonnes lues sur la ligne d'en-tête. */
    private static function bloc(string $entete, array $lignes): array
    {
        $posZone = mb_strpos($entete, 'Zone');
        $posArrets = mb_strpos($entete, 'Arrêts');
        if ($posZone === false || $posArrets === false) {
            return self::libre($lignes);
        }
        // Sans vraie mise en page en colonnes (texte collé), on lit en mode libre.
        if (! collect($lignes)->contains(fn ($l) => preg_match('/\S\s{3,}\S/u', $l))) {
            return self::libre($lignes);
        }

        $gauches = [];
        $zones = [];
        $iz = -1;
        foreach ($lignes as $l) {
            if (trim($l) === '' || preg_match('/^\s*ramassage\s*$/iu', $l) || trim($l) === 'CotaTrans') {
                continue;
            }
            // Coupure au dernier espace avant chaque colonne (une colonne peut commencer un ou deux caractères plus tôt,
            // et un texte de la colonne de gauche peut déborder légèrement : il reste entier).
            $coupe = function (string $l, int $pos): int {
                $pos = min($pos, mb_strlen($l));
                for ($i = $pos; $i >= max(0, $pos - 3); $i--) {
                    if ($i === 0 || mb_substr($l, $i - 1, 1) === ' ') {
                        return $i;
                    }
                }
                // pas d'espace juste avant : le mot déborde, on coupe après lui
                $esp = mb_strpos($l, ' ', $pos);

                return $esp === false ? mb_strlen($l) : $esp;
            };
            $cz = $coupe($l, $posZone);
            $ca = max($cz, $coupe($l, $posArrets));
            $g = rtrim(mb_substr($l, 0, $cz));
            $z = trim(mb_substr($l, $cz, $ca - $cz));
            $a = trim(mb_substr($l, $ca));
            if (trim($g) !== '') {
                $gauches[] = trim($g);
            }
            $commune = self::commune($z);
            if ($commune) {
                $zones[] = ['commune' => $commune, 'brut' => $a];
                $iz = count($zones) - 1;
            } elseif ($iz >= 0 && ($z !== '' || $a !== '')) {
                $zones[$iz]['brut'] .= ' '.trim($z.' '.$a);
            }
        }

        $zones = array_values(array_filter(array_map(fn ($z) => ['commune' => $z['commune'], 'arrets' => self::arrets($z['brut'])], $zones), fn ($z) => $z['arrets']));

        return array_map(fn ($e) => [...$e, 'zones' => $zones], self::evenements($gauches));
    }

    /** Titres et dates de la colonne de gauche (une date peut tenir sur deux lignes). */
    private static function evenements(array $gauches): array
    {
        $evts = [];
        foreach ($gauches as $g) {
            $estDate = (bool) preg_match('/\b(lun|mar|mer|jeu|ven|sam|dim)\.|\b\d{4}\b|\d{1,2}\s*h\s*\d{2}|\b('.self::MOIS.')\w*\.?/iu', $g);
            if (! $estDate || ! $evts) {
                $evts[] = ['titre' => $g, 'texteDate' => ''];
            } else {
                $evts[count($evts) - 1]['texteDate'] .= ' '.$g;
            }
        }

        return array_map(fn ($e) => ['titre' => $e['titre'], 'date' => self::date($e['texteDate']), 'lieu' => null, 'description' => null], $evts);
    }

    /**
     * Texte sans tableau (copié-collé) : un titre suivi d'une ligne de date = événement ; une ligne « Commune »
     * (seule, ou suivie de « : ») = zone ; les autres lignes complètent la liste d'arrêts. Dans un même tableau collé,
     * tous les événements partagent les mêmes zones (comme dans le document).
     */
    private static function libre(array $lignes): array
    {
        $L = array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/\s+/u', ' ', $l)), $lignes),
            fn ($l) => $l !== '' && ! preg_match('/^(Événement \+ date|Événement|Zone de|ramassage|Arrêts|CotaTrans)$/iu', $l)));
        $evts = [];
        $zones = [];
        $iz = -1;
        $n = count($L);
        for ($i = 0; $i < $n; $i++) {
            $l = $L[$i];
            $commune = self::commune($l);
            $ligneZone = $commune && preg_match('/^'.preg_quote($commune, '/').'\s*([:\-–]|$)/iu', $l);
            $suivantDate = $i + 1 < $n && self::estDate($L[$i + 1]);
            if (! $ligneZone && self::estDate($l)) {
                if ($evts && $evts[count($evts) - 1]['date'] === null) {
                    $e = &$evts[count($evts) - 1];
                    $e['_d'] .= ' '.$l;
                    $e['date'] = self::date($e['_d']);
                    unset($e);
                }
                continue;
            }
            if (! $ligneZone && $suivantDate && ! str_contains($l, ',')) {
                $evts[] = ['titre' => $l, 'date' => null, '_d' => '', 'lieu' => null, 'description' => null];
                continue;
            }
            if ($ligneZone) {
                $zones[] = ['commune' => $commune, 'brut' => trim(mb_substr($l, mb_strlen($commune)), " :-–")];
                $iz = count($zones) - 1;
            } elseif ($iz >= 0) {
                $zones[$iz]['brut'] .= ' '.$l;
            } elseif (! $evts) {
                $evts[] = ['titre' => $l, 'date' => null, '_d' => '', 'lieu' => null, 'description' => null];
            }
        }
        $zones = array_values(array_filter(array_map(fn ($z) => ['commune' => $z['commune'], 'arrets' => self::arrets($z['brut'])], $zones), fn ($z) => $z['arrets']));
        if (! $evts && $zones) {
            $evts[] = ['titre' => null, 'date' => null, '_d' => '', 'lieu' => null, 'description' => null];
        }

        return array_map(function ($e) use ($zones) {
            unset($e['_d']);

            return [...$e, 'zones' => $zones];
        }, $evts);
    }

    private static function estDate(string $l): bool
    {
        return (bool) preg_match('/^((lun|mar|mer|jeu|ven|sam|dim)\.|\d{1,2}\s+('.self::MOIS.')|\d{4},?\s*\d{1,2}\s*h)/iu', trim($l));
    }

    private static function commune(string $texte): ?string
    {
        $t = Str::lower(Str::ascii(trim($texte)));
        if ($t === '') {
            return null;
        }
        foreach (collect(self::COMMUNES)->sortByDesc(fn ($c) => mb_strlen($c)) as $c) {
            if (preg_match('/^'.preg_quote(Str::lower(Str::ascii($c)), '/').'(\b|$)/u', $t)) {
                return $c;
            }
        }

        return null;
    }

    /** « A, B (C, D), E » → [A, B (C, D), E] */
    public static function arrets(string $brut): array
    {
        $out = [];
        $prof = 0;
        $cur = '';
        foreach (mb_str_split($brut) as $ch) {
            $prof += $ch === '(' ? 1 : ($ch === ')' ? -1 : 0);
            if ($ch === ',' && $prof <= 0) {
                $out[] = $cur;
                $cur = '';
            } else {
                $cur .= $ch;
            }
        }
        $out[] = $cur;

        return array_values(array_unique(array_filter(array_map(fn ($a) => Str::limit(trim(preg_replace('/\s+/u', ' ', $a)), 120, ''), $out))));
    }

    private const MOIS = 'janv|févr|fevr|mars|avr|mai|juin|juil|août|aout|sept|oct|nov|déc|dec';

    private static function date(string $texte): ?string
    {
        if (! preg_match('/(\d{1,2})(?:\s*(?:et|&)\s*\w+\.?\s*\d{1,2})?\s+('.self::MOIS.')\w*\.?\s+(\d{4})(?:,?\s*(?:à\s*)?(\d{1,2})\s*h\s*(\d{2})?)?/iu', $texte, $m)) {
            return null;
        }
        $mois = ['janv' => 1, 'févr' => 2, 'fevr' => 2, 'mars' => 3, 'avr' => 4, 'mai' => 5, 'juin' => 6, 'juil' => 7, 'août' => 8, 'aout' => 8, 'sept' => 9, 'oct' => 10, 'nov' => 11, 'déc' => 12, 'dec' => 12];
        $n = $mois[mb_strtolower($m[2])] ?? null;
        if (! $n) {
            return null;
        }
        try {
            return Carbon::create((int) $m[3], $n, (int) $m[1], (int) ($m[4] ?? 0), (int) ($m[5] ?? 0))->format('Y-m-d H:i');
        } catch (\Throwable) {
            return null;
        }
    }
}
