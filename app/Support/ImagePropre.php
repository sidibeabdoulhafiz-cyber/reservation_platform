<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Ré-encode une image envoyée par un client : le fichier est redessiné pixel par pixel en JPEG,
 * ce qui supprime toutes les métadonnées (position GPS, appareil, date) et tout contenu caché.
 */
final class ImagePropre
{
    private const COTE_MAX = 1800;

    public static function stocker(UploadedFile $fichier, string $dossier, string $disque = 'local', string $champ = 'capture'): string
    {
        $source = @imagecreatefromstring((string) file_get_contents($fichier->getRealPath()));

        if (! $source) {
            throw ValidationException::withMessages([$champ => 'Image illisible. Envoyez une capture d’écran au format JPG ou PNG.']);
        }

        $l = imagesx($source);
        $h = imagesy($source);
        $echelle = min(1, self::COTE_MAX / max($l, $h));

        $sortie = imagecreatetruecolor(max(1, (int) round($l * $echelle)), max(1, (int) round($h * $echelle)));
        imagefill($sortie, 0, 0, imagecolorallocate($sortie, 255, 255, 255));
        imagecopyresampled($sortie, $source, 0, 0, 0, 0, imagesx($sortie), imagesy($sortie), $l, $h);

        ob_start();
        imagejpeg($sortie, null, 82);
        $jpeg = (string) ob_get_clean();

        $chemin = trim($dossier, '/').'/'.Str::uuid().'.jpg';
        Storage::disk($disque)->put($chemin, $jpeg);

        return $chemin;
    }
}
