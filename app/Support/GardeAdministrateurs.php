<?php

namespace App\Support;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Règles côté serveur (un bouton masqué ne suffit jamais) :
 *  - on ne change pas son propre rôle, on ne se désactive pas soi-même ;
 *  - on ne retire jamais le dernier administrateur actif.
 */
final class GardeAdministrateurs
{
    private static bool $suppressionDeSoi = false;

    /** Le droit à l'effacement permet à une personne d'anonymiser son propre compte (jamais le dernier administrateur). */
    public static function pourSuppressionDeSoi(callable $action): mixed
    {
        self::$suppressionDeSoi = true;

        try {
            return $action();
        } finally {
            self::$suppressionDeSoi = false;
        }
    }

    public static function verifier(User $utilisateur): void
    {
        $roleChange = $utilisateur->isDirty('role');
        $actifChange = $utilisateur->isDirty('actif');

        if (! $roleChange && ! $actifChange) {
            return;
        }

        $acteur = auth()->user();

        if ($acteur && $acteur->is($utilisateur) && ! self::$suppressionDeSoi) {
            if ($roleChange) {
                throw ValidationException::withMessages(['role' => 'Vous ne pouvez pas modifier votre propre rôle.']);
            }
            if ($actifChange && ! $utilisateur->actif) {
                throw ValidationException::withMessages(['actif' => 'Vous ne pouvez pas désactiver votre propre compte.']);
            }
        }

        $etaitAdminActif = $utilisateur->getOriginal('role') === UserRole::Admin->value && (bool) $utilisateur->getOriginal('actif');
        $resteAdminActif = $utilisateur->role === UserRole::Admin->value && (bool) $utilisateur->actif;

        if ($etaitAdminActif && ! $resteAdminActif) {
            $autres = User::query()
                ->where('role', UserRole::Admin->value)
                ->where('actif', true)
                ->whereKeyNot($utilisateur->getKey())
                ->count();

            if ($autres === 0) {
                throw ValidationException::withMessages(['role' => 'Impossible : c’est le dernier administrateur actif.']);
            }
        }
    }
}
