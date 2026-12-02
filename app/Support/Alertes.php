<?php

namespace App\Support;

use App\Models\Alerte;
use App\Models\PushAbonnement;
use App\Models\Setting;
use App\Models\User;
use Throwable;

/**
 * Alertes dans le site (cloche + page « Alertes »), et notification Web Push en plus
 * quand la bibliothèque et les clés VAPID (dans .env uniquement) sont installées.
 * L'administrateur peut tout couper (Réglages), chaque utilisateur peut couper les siennes (Profil).
 */
final class Alertes
{
    public static function actives(): bool
    {
        return (string) Setting::get('alertes_actives', '1') === '1';
    }

    public static function pushDisponible(): bool
    {
        return class_exists(\Minishlink\WebPush\WebPush::class)
            && filled(config('cotatrans.vapid.public')) && filled(config('cotatrans.vapid.private'));
    }

    public static function envoyer(?User $user, string $titre, string $texte, ?string $url = null): void
    {
        if (! $user || ! ($user->alertes_actives ?? true) || ! self::actives()) {
            return;
        }

        try {
            Alerte::create(['user_id' => $user->id, 'titre' => $titre, 'texte' => $texte, 'url' => $url]);
            self::push($user, $titre, $texte, $url);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private static function push(User $user, string $titre, string $texte, ?string $url): void
    {
        if (! self::pushDisponible()) {
            return;
        }

        $abonnements = PushAbonnement::where('user_id', $user->id)->get();
        if ($abonnements->isEmpty()) {
            return;
        }

        $web = new \Minishlink\WebPush\WebPush(['VAPID' => [
            'subject' => config('app.url'),
            'publicKey' => config('cotatrans.vapid.public'),
            'privateKey' => config('cotatrans.vapid.private'),
        ]]);
        $charge = json_encode(['titre' => $titre, 'texte' => $texte, 'url' => $url ?: url('/alertes')]);

        foreach ($abonnements as $a) {
            $web->queueNotification(\Minishlink\WebPush\Subscription::create([
                'endpoint' => $a->endpoint,
                'publicKey' => $a->cle_p256dh,
                'authToken' => $a->cle_auth,
            ]), $charge);
        }

        foreach ($web->flush() as $rapport) {
            // Abonnement expiré (404/410) : on le supprime, sans jamais afficher « envoyé » à tort.
            if ($rapport->isSubscriptionExpired()) {
                PushAbonnement::where('empreinte', hash('sha256', $rapport->getEndpoint()))->delete();
            }
        }
    }
}
