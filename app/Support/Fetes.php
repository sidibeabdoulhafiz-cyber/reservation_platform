<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonImmutable;

/** Décors de fête de la page d'accueil : activés, désactivés ou automatiques selon la date. */
final class Fetes
{
    /**
     * Fêtes à bande animée, de la plus à la moins prioritaire quand deux dates se croisent.
     * Réglage : « decor_ » + clé (tirets remplacés par _). gauche / droite : dessins de partials/fete-motifs.
     */
    public const BANDES = [
        'korite' => ['nom' => 'Korité (Aïd el-Fitr)', 'titre' => 'Bonne fête de Korité', 'texte' => 'Paix, partage et joie en famille.', 'gauche' => ['mosquee', 'etoile', 'croissant'], 'droite' => ['lanterne', 'etoile', 'mosquee']],
        'tabaski' => ['nom' => 'Tabaski (Aïd el-Kébir)', 'titre' => 'Bonne fête de Tabaski', 'texte' => 'Paix, santé et partage en famille.', 'gauche' => ['etoile', 'croissant', 'mouton'], 'droite' => ['mouton', 'mosquee', 'etoile']],
        'maouloud' => ['nom' => 'Maouloud', 'titre' => 'Bonne fête du Maouloud', 'texte' => 'Une nuit de paix et de lumière.', 'gauche' => ['mosquee', 'etoile', 'lanterne'], 'droite' => ['croissant', 'etoile', 'mosquee']],
        'independance' => ['nom' => 'Fête de l’Indépendance', 'titre' => 'Bonne fête, Côte d’Ivoire !', 'texte' => 'Le 7 août, on célèbre l’Indépendance.', 'gauche' => ['feu', 'etoile', 'drapeau'], 'droite' => ['drapeau', 'feu', 'etoile']],
        'femmes' => ['nom' => 'Journée des femmes', 'titre' => 'Bonne fête à toutes les femmes', 'texte' => '8 mars, journée des droits des femmes.', 'gauche' => ['fleur', 'coeur', 'fleur'], 'droite' => ['fleur', 'etoile', 'fleur']],
        'travail' => ['nom' => 'Fête du Travail', 'titre' => 'Bonne fête du Travail', 'texte' => 'Merci à toutes celles et ceux qui font avancer le pays.', 'gauche' => ['etoile', 'fleur', 'engrenage'], 'droite' => ['engrenage', 'fleur', 'etoile']],
        'paques' => ['nom' => 'Pâques', 'titre' => 'Joyeuses Pâques', 'texte' => 'Un beau week-end en famille.', 'gauche' => ['fleur', 'colombe', 'oeuf'], 'droite' => ['oeuf', 'fleur', 'oeuf']],
        'meres' => ['nom' => 'Fête des mères', 'titre' => 'Bonne fête, maman !', 'texte' => 'Merci à toutes les mamans.', 'gauche' => ['coeur', 'etoile', 'fleur'], 'droite' => ['coeur', 'fleur', 'coeur']],
        'peres' => ['nom' => 'Fête des pères', 'titre' => 'Bonne fête, papa !', 'texte' => 'Merci à tous les papas.', 'gauche' => ['etoile', 'coeur', 'cravate'], 'droite' => ['cravate', 'coeur', 'etoile']],
        'paix' => ['nom' => 'Journée de la paix', 'titre' => 'Bonne journée de la paix', 'texte' => '15 novembre, ensemble pour la paix.', 'gauche' => ['etoile', 'coeur', 'colombe'], 'droite' => ['colombe', 'fleur', 'etoile']],
        'assomption' => ['nom' => 'Assomption', 'titre' => 'Bonne fête de l’Assomption', 'texte' => 'Un beau 15 août à tous.', 'gauche' => ['etoile', 'fleur', 'colombe'], 'droite' => ['fleur', 'colombe', 'etoile']],
        'ramadan' => ['nom' => 'Ramadan', 'titre' => 'Ramadan Moubarak', 'texte' => 'Bon mois de jeûne et de partage.', 'gauche' => ['lanterne', 'etoile', 'croissant'], 'droite' => ['lanterne', 'mosquee', 'lanterne']],
        'valentin' => ['nom' => 'Saint-Valentin', 'titre' => 'Joyeuse Saint-Valentin', 'texte' => 'Une sortie à deux, le car s’occupe du trajet.', 'gauche' => ['coeur', 'fleur', 'coeur'], 'droite' => ['coeur', 'etoile', 'coeur']],
    ];

    /** Fêtes qui dépendent de la lune : dates calculées, à corriger dans les Réglages après l'annonce officielle. */
    public const LUNAIRES = ['ramadan' => 'Début du Ramadan', 'korite' => 'Korité', 'tabaski' => 'Tabaski', 'maouloud' => 'Maouloud'];

    private const CALCULEES = [
        'ramadan' => ['2027-02-08', '2028-01-28', '2029-01-16', '2030-01-05', '2030-12-26', '2031-12-16', '2032-12-04', '2033-11-23', '2034-11-12', '2035-11-01', '2036-10-21'],
        'korite' => ['2027-03-09', '2028-02-26', '2029-02-14', '2030-02-04', '2031-01-24', '2032-01-14', '2033-01-03', '2033-12-23', '2034-12-12', '2035-12-01', '2036-11-19'],
        'tabaski' => ['2027-05-16', '2028-05-05', '2029-04-24', '2030-04-13', '2031-04-02', '2032-03-22', '2033-03-12', '2034-03-01', '2035-02-19', '2036-02-08'],
        'maouloud' => ['2027-08-14', '2028-08-03', '2029-07-24', '2030-07-13', '2031-07-02', '2032-06-20', '2033-06-10', '2034-05-30', '2035-05-20', '2036-05-09'],
    ];

    public static function reglage(string $fete): string
    {
        return 'decor_'.str_replace('-', '_', $fete);
    }

    /** « auto », « oui » ou « non ». */
    public static function mode(string $cle): string
    {
        $v = (string) Setting::get($cle, 'auto');

        return in_array($v, ['oui', 'non'], true) ? $v : 'auto';
    }

    /** Décor à afficher maintenant : « nouvel-an », « noel », une clé de BANDES ou aucun. Un décor « Activé » passe avant les dates. */
    public static function enCours(): ?string
    {
        $jour = (int) now()->format('md');

        $active = self::mode('decor_nouvel_an') === 'oui' ? null : collect(self::BANDES)->keys()->first(fn ($cle) => self::mode(self::reglage($cle)) === 'oui');

        return match (true) {
            $active !== null => $active,
            self::affiche('decor_nouvel_an', $jour >= 101 && $jour <= 107) => 'nouvel-an',
            self::affiche('decor_noel', $jour >= 1215 && $jour <= 1231) => 'noel',
            default => self::bandeEnCours(),
        };
    }

    private static function bandeEnCours(): ?string
    {
        return collect(self::BANDES)->keys()->first(fn ($cle) => self::mode(self::reglage($cle)) === 'auto'
            && self::periodes($cle)->contains(fn ($p) => today()->betweenIncluded($p[0], $p[1])));
    }

    /**
     * Du premier au dernier jour d'affichage, pour l'année en cours et la suivante, dans l'ordre.
     *
     * @return \Illuminate\Support\Collection<int, array{0: CarbonImmutable, 1: CarbonImmutable}>
     */
    private static function periodes(string $cle): \Illuminate\Support\Collection
    {
        if (isset(self::LUNAIRES[$cle])) {
            return self::lunaires($cle)->map(fn (CarbonImmutable $j) => match ($cle) {
                // Jusqu'à la veille de la Korité.
                'ramadan' => [$j, (self::lunaires('korite')->first(fn ($k) => $k->gt($j)) ?? $j->addDays(30))->subDay()],
                'korite' => [$j, $j->addDays(2)],
                'tabaski' => [$j->subDays(4), $j->addDays(2)],
                default => [$j->subDay(), $j],
            });
        }

        return collect([today()->year, today()->year + 1])->map(function (int $a) use ($cle) {
            $le = fn (int $mois, int $jour) => CarbonImmutable::create($a, $mois, $jour);
            $paques = self::paques($a);
            $mamans = CarbonImmutable::parse("last sunday of may $a");
            $mamans = $mamans->isSameDay($paques->addDays(49)) ? $mamans->addWeek() : $mamans;   // jamais le jour de la Pentecôte
            $papas = CarbonImmutable::parse("third sunday of june $a");

            return match ($cle) {
                'valentin' => [$le(2, 10), $le(2, 14)],
                'femmes' => [$le(3, 7), $le(3, 8)],
                'paques' => [$paques->subDays(2), $paques->addDay()],
                'travail' => [$le(4, 29), $le(5, 1)],
                'meres' => [$mamans->subDays(4), $mamans],
                'peres' => [$papas->subDays(4), $papas],
                'independance' => [$le(8, 1), $le(8, 7)],
                'assomption' => [$le(8, 14), $le(8, 15)],
                'paix' => [$le(11, 14), $le(11, 15)],
            };
        });
    }

    /** Dates calculées ; celle saisie dans les Réglages remplace la date calculée la plus proche (à 10 jours près), pour cette année seulement. */
    private static function lunaires(string $cle): \Illuminate\Support\Collection
    {
        $saisie = rescue(fn () => ($v = Setting::get('date_'.$cle)) ? CarbonImmutable::parse($v)->startOfDay() : null, null, false);

        return collect(self::CALCULEES[$cle])->map(fn ($d) => CarbonImmutable::parse($d))
            ->map(fn (CarbonImmutable $d) => $saisie && abs($d->diffInDays($saisie)) <= 10 ? $saisie : $d);
    }

    /** Prochain affichage automatique, pour les Réglages : « du 8 février au 8 mars 2027 ». */
    public static function prochaine(string $cle): string
    {
        $p = self::periodes($cle)->first(fn ($p) => $p[1]->gte(today()));

        return $p ? 'du '.$p[0]->locale('fr')->translatedFormat($p[0]->year === $p[1]->year ? 'j F' : 'j F Y').' au '.$p[1]->locale('fr')->translatedFormat('j F Y') : 'date à saisir';
    }

    /** Dimanche de Pâques (calendrier grégorien). */
    private static function paques(int $a): CarbonImmutable
    {
        [$g, $s] = [$a % 19, intdiv($a, 100)];
        $h = ($s - intdiv($s, 4) - intdiv(8 * $s + 13, 25) + 19 * $g + 15) % 30;
        $i = $h - intdiv($h, 28) * (1 - intdiv(29, $h + 1) * intdiv(21 - $g, 11));
        $l = $i - ($a + intdiv($a, 4) + $i + 2 - $s + intdiv($s, 4)) % 7;
        $mois = 3 + intdiv($l + 40, 44);

        return CarbonImmutable::create($a, $mois, $l + 28 - 31 * intdiv($mois, 4));
    }

    /** Année à souhaiter : l'année suivante si le décor est activé en fin d'année. */
    public static function annee(): int
    {
        return now()->year + (now()->month >= 7 ? 1 : 0);
    }

    /**
     * Bannière animée des e-mails positifs (réservation, billets, rappels), aux mêmes dates que le décor du site.
     *
     * @return array{url: string, texte: string}|null
     */
    public static function banniereMail(): ?array
    {
        $fete = (string) Setting::get('decor_mails', '1') === '1' ? self::enCours() : null;
        if (! in_array($fete, ['noel', 'nouvel-an'], true)) {   // seules ces deux fêtes ont une image pour les e-mails
            return null;
        }

        // Le GIF du Nouvel An porte l'année si le fichier existe (mail-nouvel-an-2027.gif), sinon la version sans année sert.
        $fichier = 'images/fetes/mail-'.$fete.'.gif';
        if ($fete === 'nouvel-an' && is_file(public_path($f = 'images/fetes/mail-nouvel-an-'.self::annee().'.gif'))) {
            $fichier = $f;
        }

        return [
            'url' => asset($fichier),
            'texte' => $fete === 'noel' ? 'Joyeuses fêtes avec CotaTrans' : 'Bonne année '.self::annee().' avec CotaTrans',
        ];
    }

    private static function affiche(string $cle, bool $dansLesDates): bool
    {
        return match (self::mode($cle)) {
            'oui' => true,
            'non' => false,
            default => $dansLesDates,
        };
    }
}
