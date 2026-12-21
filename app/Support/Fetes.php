<?php

namespace App\Support;

use App\Models\Setting;

/** Décors de fête de la page d'accueil : activés, désactivés ou automatiques selon la date. */
final class Fetes
{
    /** « auto », « oui » ou « non ». */
    public static function mode(string $cle): string
    {
        $v = (string) Setting::get($cle, 'auto');

        return in_array($v, ['oui', 'non'], true) ? $v : 'auto';
    }

    /** Décor à afficher maintenant : « nouvel-an », « noel » ou aucun. */
    public static function enCours(): ?string
    {
        $jour = (int) now()->format('md');

        return match (true) {
            self::affiche('decor_nouvel_an', $jour >= 101 && $jour <= 107) => 'nouvel-an',
            self::affiche('decor_noel', $jour >= 1215 && $jour <= 1231) => 'noel',
            default => null,
        };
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
        if (! $fete) {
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
