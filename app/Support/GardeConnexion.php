<?php

namespace App\Support;

use App\Mail\AlerteSecurite;
use App\Models\User;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Essais de mot de passe comptés PAR COMPTE, quelle que soit l'adresse IP : un robot qui change d'IP reste bloqué.
 * Vaut pour toutes les portes (page client, administration, réservation), car elles déclenchent les mêmes événements.
 *
 * Un appareil déjà vérifié (cookie signé de CodeConnexion) a son propre compteur : un inconnu qui bloque le compte
 * n'empêche donc pas le vrai propriétaire d'entrer. Même message que le compte existe ou non.
 */
final class GardeConnexion
{
    /** Session : l'administrateur a passé la connexion du back-office (code de l'application compris). */
    public const SESSION_ADMIN = 'admin_double';

    private const ESSAIS = 6;

    /** Blocages de plus en plus longs : 15 minutes, 1 heure, puis 24 heures. */
    private const DUREES = [900, 3600, 86400];

    public static function tentative(Attempting $e): void
    {
        $email = self::email($e->credentials['email'] ?? '');
        if ($email === '') {
            return;
        }
        $cle = self::cle($email);
        self::refuserSiBloque($cle);

        // Compté AVANT de vérifier le mot de passe : des essais envoyés tous en même temps ne passent pas au travers.
        $n = RateLimiter::hit($cle, 86400);
        if ($n > 1 && ($n - 1) % self::ESSAIS === 0) {
            $duree = self::DUREES[min(intdiv($n - 1, self::ESSAIS), count(self::DUREES)) - 1];
            Cache::put($cle.':bloque', now()->timestamp + $duree, $duree);
            self::signaler($email, $duree);
            self::refuserSiBloque($cle);
        }
    }

    public static function reussie(Login $e): void
    {
        if ($e->user instanceof User) {
            self::liberer(self::cle(self::email($e->user->email)));
            if ($e->user->estAdmin()) {
                Audit::noter('securite.connexion', 'Connexion d’un administrateur : '.$e->user->email, $e->user, [], null, $e->user);
            }
        }
    }

    /** Mot de passe changé par le lien reçu par e-mail : le propriétaire peut entrer tout de suite. */
    public static function motDePasseRefait(PasswordReset $e): void
    {
        self::liberer('connexion-compte:'.sha1(self::email($e->user->email ?? '')));
    }

    /** Prévient l'administrateur concerné (e-mail et notification). Jamais bloquant, envoyé après la réponse. */
    public static function alerter(User $admin, string $titre, array $lignes): void
    {
        if (! $admin->estAdmin() || ! $admin->actif) {
            return;
        }
        $fait = false;
        app()->terminating(function () use ($admin, $titre, $lignes, &$fait) {
            if ($fait) {
                return;
            }
            $fait = true;
            rescue(fn () => Alertes::envoyer($admin, $titre, implode(' ', $lignes), url('/admin')));
            try {
                Mail::to($admin->email)->send(new AlerteSecurite($titre, $lignes));
            } catch (\Throwable $e) {
                report($e);
                JournalEmails::echec((string) $admin->email, 'AlerteSecurite', $e);
            }
        });
    }

    /** « le 25 décembre à 14h05, depuis l'adresse 1.2.3.4 » */
    public static function origine(): string
    {
        return 'Le '.now()->locale('fr')->translatedFormat('j F à H\hi').', depuis l’adresse IP '.(request()->ip() ?? 'inconnue').'.';
    }

    private static function signaler(string $email, int $duree): void
    {
        $user = User::where('email', $email)->first();
        if (! $user?->estAdmin()) {
            return;
        }
        $temps = $duree < 3600 ? ($duree / 60).' minutes' : ($duree / 3600).' h';
        Audit::noter('securite.connexion_bloquee', 'Trop d’essais de mot de passe sur '.$email.' : nouveaux appareils bloqués '.$temps, $user);
        self::alerter($user, 'Quelqu’un essaie d’entrer dans votre compte', [
            'Plusieurs mots de passe faux ont été essayés sur votre compte administrateur. Les essais sont bloqués pendant '.$temps.'.',
            self::origine(),
            'Si c’est vous, attendez ou utilisez « Mot de passe oublié ». Sinon, vous n’avez rien à faire : personne n’est entré.',
        ]);
    }

    private static function refuserSiBloque(string $cle): void
    {
        $reste = (int) Cache::get($cle.':bloque', 0) - now()->timestamp;
        if ($reste > 0) {
            $m = 'Trop d’essais sur ce compte. Réessayez dans '.($reste > 5400 ? ceil($reste / 3600).' heures' : max(1, ceil($reste / 60)).' minute(s)').', ou utilisez « Mot de passe oublié ».';
            throw ValidationException::withMessages(['email' => $m, 'data.email' => $m]);   // page client, administration
        }
    }

    private static function liberer(string $cle): void
    {
        RateLimiter::clear($cle);
        Cache::forget($cle.':bloque');
    }

    private static function cle(string $email): string
    {
        $connu = CodeConnexion::proprietaireAppareil(request());

        return 'connexion-compte:'.sha1($email).($connu && self::email($connu->email) === $email ? ':connu' : '');
    }

    private static function email(mixed $v): string
    {
        return is_string($v) ? mb_strtolower(trim($v)) : '';
    }
}
