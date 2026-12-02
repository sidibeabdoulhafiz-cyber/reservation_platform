<?php

namespace App\Support;

use App\Models\JournalAudit;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * Journal d'audit. On n'y met jamais de mot de passe, de clé, de capture ni de donnée personnelle inutile :
 * seulement des identifiants, des statuts et des montants.
 */
final class Audit
{
    private const INTERDITS = ['password', 'secret', 'token', 'cle', 'key', 'capture', 'code'];

    /**
     * @param  array<string, mixed>  $details
     */
    public static function noter(string $action, string $resume, ?Model $cible = null, array $details = [], ?string $motif = null, ?User $acteur = null): void
    {
        $acteur ??= auth()->user();

        try {
            JournalAudit::create([
                'acteur_id' => $acteur?->getKey(),
                'acteur_nom' => $acteur?->name,
                'action' => $action,
                'cible_type' => $cible ? class_basename($cible) : null,
                'cible_id' => $cible?->getKey(),
                'resume' => mb_substr($resume, 0, 500),
                'details' => self::nettoyer($details) ?: null,
                'motif' => $motif !== null ? mb_substr($motif, 0, 500) : null,
                'ip' => request()?->ip(),
            ]);
        } catch (Throwable $e) {
            // Le journal ne doit jamais bloquer l'action elle-même, mais l'échec est signalé.
            report($e);
        }
    }

    /** @param array<string, mixed> $details */
    private static function nettoyer(array $details): array
    {
        foreach ($details as $cle => $valeur) {
            foreach (self::INTERDITS as $mot) {
                if (str_contains(strtolower((string) $cle), $mot)) {
                    unset($details[$cle]);
                    continue 2;
                }
            }
            if (is_array($valeur)) {
                $details[$cle] = self::nettoyer($valeur);
            }
        }

        return $details;
    }
}
