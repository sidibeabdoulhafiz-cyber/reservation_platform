<?php

namespace App\Support;

use App\Models\Message;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * « M'envoyer un exemple » : l'administrateur reçoit l'e-mail exactement comme le client, à sa propre adresse seulement.
 * Les boutons personnels du client (répondre, payer, confirmer…) mènent à une page d'explication : tester un bouton ne répond jamais à sa place.
 */
final class ExempleEmail
{
    public const PREFIXE = '[Exemple] ';

    private const PAR_HEURE = 40;

    private static bool $enCours = false;

    public static function envoyer(Mailable|ResetPassword $email, User $moi): bool
    {
        abort_unless($moi->estAdmin(), 403);
        $cle = 'exemple-email:'.$moi->getKey();
        if (RateLimiter::tooManyAttempts($cle, self::PAR_HEURE)) {
            Notification::make()->warning()->title('Beaucoup d’exemples en une heure')->body('Attendez un peu : les e-mails du jour servent d’abord aux clients.')->send();

            return false;
        }
        RateLimiter::hit($cle, 3600);

        self::$enCours = true;
        try {
            $email instanceof ResetPassword ? $moi->notifyNow($email) : Mail::to($moi->email, $moi->name)->sendNow($email);
            Notification::make()->success()->title('Exemple envoyé à '.$moi->email)->body('Rien n’est parti chez le client. S’il n’arrive pas, regardez aussi les indésirables.')->send();

            return true;
        } catch (\Throwable $e) {
            report($e);
            JournalEmails::echec((string) $moi->email, class_basename($email), $e);
            Notification::make()->danger()->title('L’exemple n’est pas parti')->body('La cause est dans le Suivi des e-mails.')->send();

            return false;
        } finally {
            self::$enCours = false;
        }
    }

    /** L'e-mail tel qu'il s'affiche, pour le voir à l'écran. */
    public static function html(Mailable|ResetPassword $email, User $moi): string
    {
        return self::sansLiensPersonnels((string) ($email instanceof ResetPassword ? $email->toMail($moi) : $email)->render());
    }

    /** Bouton « M'envoyer un exemple » d'une fenêtre d'envoi. À utiliser avec ou() dans l'action. */
    public static function bouton(): \Closure
    {
        return fn (Action $action): array => [
            $action->makeModalSubmitAction('exemple', ['exemple' => true])->label('M’envoyer un exemple')->icon('heroicon-o-envelope'),
        ];
    }

    /**
     * Exemple demandé : il part à l'administrateur et la fenêtre reste ouverte, avec son texte. Sinon, le vrai envoi.
     *
     * @param  \Closure(): Mailable  $email
     */
    public static function ou(Action $action, array $arguments, \Closure $email, \Closure $vraiEnvoi): mixed
    {
        if (! ($arguments['exemple'] ?? false)) {
            return $vraiEnvoi();
        }
        self::envoyer($email(), auth()->user());
        $action->halt();
    }

    /** Juste avant le départ d'un exemple : objet marqué, liens personnels neutralisés. Les vrais e-mails ne sont jamais touchés. */
    public static function preparer(MessageSending $event): void
    {
        if (! self::$enCours) {
            return;
        }
        $m = $event->message;
        $m->subject(self::PREFIXE.$m->getSubject());
        if (is_string($html = $m->getHtmlBody())) {
            $m->html(self::sansLiensPersonnels($html));
        }
        if (is_string($texte = $m->getTextBody())) {
            $m->text((string) preg_replace_callback('#https?://[^\s<>")\]]+#', fn ($x) => self::lien($x[0]), $texte));
        }
    }

    private static function sansLiensPersonnels(string $html): string
    {
        // Le lien peut aussi être écrit en toutes lettres (« si le bouton ne marche pas… »).
        return (string) preg_replace_callback('#https?://[^\s<>"\']+#', function ($x) {
            $url = html_entity_decode($x[0], ENT_QUOTES);
            $neuf = self::lien($url);

            return $neuf === $url ? $x[0] : e($neuf);
        }, $html);
    }

    private static function lien(string $url): string
    {
        $chemin = (string) parse_url($url, PHP_URL_PATH);
        // Page « Compléter ma demande » : on montre la vraie page, en mode exemple.
        if (preg_match('#/demande/(\d+)/completer$#', $chemin, $x) && ($m = Message::find((int) $x[1]))) {
            return DemandeTransport::lien($m, true);
        }
        $personnel = preg_match('/signature(=|%3D)/i', $url)
            || preg_match('#/(reservations|billet|reprise|remboursement|avis|offres|demande|reset-password|transport-prive)/[^/]|/(voyage-de-groupe|transport-regulier)/suivi/|/mon-trajet#', $chemin);

        return $personnel ? route('email.exemple') : $url;
    }
}
