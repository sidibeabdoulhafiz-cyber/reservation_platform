<?php

namespace App\Support;

use App\Models\JournalEmail;
use Illuminate\Mail\Events\MessageSent;
use Throwable;

/**
 * Journal des e-mails. « remis » veut dire : accepté par Brevo (ou le serveur d'envoi). Cela ne prouve pas
 * que le message est arrivé dans la boîte du client (spam, boîte pleine…) : Brevo ne l'affirme pas non plus à l'envoi.
 * Les clés et le contenu des messages ne sont jamais écrits ici.
 */
final class JournalEmails
{
    public static function remis(MessageSent $event): void
    {
        try {
            $email = $event->message;
            $dest = collect($email->getTo())->map(fn ($a) => $a->getAddress())->implode(', ');

            JournalEmail::create([
                'destinataire' => mb_substr($dest, 0, 250),
                'sujet' => mb_substr((string) $email->getSubject(), 0, 250),
                'type' => $event->data['__type'] ?? null,
                'statut' => 'remis',
                'message_id' => $event->sent?->getMessageId() ? mb_substr((string) $event->sent->getMessageId(), 0, 250) : null,
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function echec(string $destinataire, string $type, Throwable $e, ?int $reservationId = null): void
    {
        try {
            JournalEmail::create([
                'destinataire' => mb_substr($destinataire, 0, 250),
                'type' => $type,
                'statut' => 'echec',
                'erreur' => mb_substr(self::sansSecret($e->getMessage()), 0, 500),
                'reservation_id' => $reservationId,
            ]);
        } catch (Throwable $autre) {
            report($autre);
        }
    }

    private static function sansSecret(string $texte): string
    {
        return preg_replace('/(xkeysib-|xsmtpsib-|api-key[:= ]*)[\w-]+/i', '$1***', $texte) ?? '';
    }
}
