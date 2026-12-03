<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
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
 *  3. PDF ou image lus par l'IA Claude (API Anthropic) si ANTHROPIC_API_KEY est dans le .env (payant à l'usage).
 */
final class ExtractionDeparts
{
    /** Communes et villes desservies autour d'Abidjan (reconnues comme « zone de ramassage »). */
    public const COMMUNES = [
        'Abobo', 'Adjamé', 'Anyama', 'Attécoubé', 'Bingerville', 'Cocody', 'Koumassi', 'Marcory', 'Plateau',
        'Port-Bouët', 'Songon', 'Treichville', 'Yopougon', 'Grand-Bassam', 'Bassam', 'Dabou', 'Jacqueville', 'Bonoua', 'Assinie',
    ];

    public static function iaDisponible(): bool
    {
        return filled(config('cotatrans.ia.cle'));
    }

    /** @return list<array{titre: ?string, date: ?string, lieu: ?string, zones: list<array{commune: string, arrets: list<string>}>}> */
    public static function depuisFichier(string $chemin, string $mime): array
    {
        if (self::iaDisponible()) {
            return self::parIa($chemin, $mime);
        }
        if ($mime === 'application/pdf') {
            $texte = self::textePdf($chemin);
            if ($texte !== null) {
                return self::depuisTexte($texte);
            }
            throw new RuntimeException('Ce serveur ne sait pas lire les PDF. Ouvrez le PDF, sélectionnez tout le texte (Ctrl+A), copiez-le et collez-le dans le champ « Texte ».');
        }
        throw new RuntimeException('Lire une image demande l’IA : ajoutez ANTHROPIC_API_KEY dans le fichier .env (voir le guide). Sinon, collez le texte.');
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
            // tolérance : une colonne peut commencer un ou deux caractères plus tôt
            $g = rtrim(mb_substr($l, 0, max(0, $posZone - 2)));
            $z = trim(mb_substr($l, max(0, $posZone - 2), $posArrets - $posZone));
            $a = trim(mb_substr($l, max(0, $posArrets - 2)));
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

    /** Lecture par l'IA Claude (https://docs.claude.com — API Messages). La clé ne quitte jamais le serveur. */
    private static function parIa(string $chemin, string $mime): array
    {
        $bloc = $mime === 'application/pdf'
            ? ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode((string) file_get_contents($chemin))]]
            : ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $mime, 'data' => base64_encode((string) file_get_contents($chemin))]];

        $consigne = 'Tu lis un document de transport événementiel à Abidjan (affiche ou tableau). Réponds UNIQUEMENT par du JSON valide, sans texte autour, au format : '
            .'{"evenements":[{"titre":string|null,"date":"AAAA-MM-JJ HH:MM"|null,"lieu":string|null,"description":string|null,'
            .'"zones":[{"commune":string,"arrets":[string]}]}]}. '
            .'« commune » = zone de ramassage (commune de départ du car). « arrets » = points de ramassage de cette commune, dans l’ordre. '
            .'N’invente rien : si une information n’est pas écrite, mets null ou une liste vide. Pour une affiche sans zones, renvoie zones: [].';

        $r = Http::withHeaders(['x-api-key' => (string) config('cotatrans.ia.cle'), 'anthropic-version' => '2023-06-01'])
            ->timeout(90)
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => config('cotatrans.ia.modele'),
                'max_tokens' => 8000,
                'messages' => [['role' => 'user', 'content' => [$bloc, ['type' => 'text', 'text' => $consigne]]]],
            ]);

        if (! $r->successful()) {
            Log::warning('Lecture IA impossible', ['statut' => $r->status(), 'type' => $r->json('error.type')]);
            throw new RuntimeException('La lecture automatique n’a pas répondu (code '.$r->status().'). Réessayez ou collez le texte.');
        }
        $texte = (string) collect($r->json('content', []))->firstWhere('type', 'text')['text'] ?? '';
        $json = json_decode(trim(preg_replace('/^```(json)?|```$/m', '', $texte)), true);
        if (! is_array($json['evenements'] ?? null)) {
            throw new RuntimeException('Le document n’a pas pu être compris. Collez le texte à la place.');
        }

        return collect($json['evenements'])->map(fn ($e) => [
            'titre' => is_string($e['titre'] ?? null) ? Str::limit($e['titre'], 150, '') : null,
            'date' => is_string($e['date'] ?? null) && strtotime($e['date']) ? date('Y-m-d H:i', strtotime($e['date'])) : null,
            'lieu' => is_string($e['lieu'] ?? null) ? Str::limit($e['lieu'], 150, '') : null,
            'description' => is_string($e['description'] ?? null) ? Str::limit($e['description'], 1000, '') : null,
            'zones' => collect($e['zones'] ?? [])->filter(fn ($z) => is_string($z['commune'] ?? null))
                ->map(fn ($z) => ['commune' => Str::limit($z['commune'], 80, ''), 'arrets' => collect($z['arrets'] ?? [])->filter('is_string')->map(fn ($a) => Str::limit(trim($a), 120, ''))->values()->all()])
                ->values()->all(),
        ])->values()->all();
    }
}
