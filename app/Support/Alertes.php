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

    /** @param  array{tag?: string, fixe?: bool, sonne?: bool, ttl?: int}  $options  voir pousser() */
    public static function envoyer(?User $user, string $titre, string $texte, ?string $url = null, array $options = []): void
    {
        if (! $user || ! ($user->alertes_actives ?? true) || ! self::actives()) {
            return;
        }

        try {
            Alerte::create(['user_id' => $user->id, 'titre' => $titre, 'texte' => $texte, 'url' => $url]);
        } catch (Throwable $e) {
            report($e);
        }
        self::pousser([['user' => $user, 'titre' => $titre, 'texte' => $texte, 'url' => $url, ...$options]]);
    }

    /**
     * Notifications sur les appareils, sans rien ajouter à la page « Alertes ». Une panne ne bloque jamais la suite.
     * tag : remplace la notification du même tag ; fixe : reste affichée ; sonne : false = mise à jour sans bruit ; ttl : secondes.
     *
     * image : grande image (Android, ordinateur) ; bouton : texte du bouton sous la notification.
     *
     * @param  list<array{user: User, titre: string, texte: string, url?: ?string, tag?: string, fixe?: bool, sonne?: bool, ttl?: int, image?: ?string, bouton?: string}>  $envois
     * @return list<int> comptes dont au moins un appareil a accepté la notification
     */
    public static function pousser(array $envois): array
    {
        $envois = array_filter($envois, fn (array $e) => $e['user']->alertes_actives ?? true);
        if (! $envois || ! self::actives() || ! self::pushDisponible()) {
            return [];
        }

        $touches = [];
        try {
            $abonnements = PushAbonnement::whereIn('user_id', array_map(fn (array $e) => $e['user']->id, $envois))->get()->groupBy('user_id');
            if ($abonnements->isEmpty()) {
                return [];
            }
            $client = app()->bound('cotatrans.push.client') ? app('cotatrans.push.client') : new \GuzzleHttp\Client(['timeout' => 5, 'connect_timeout' => 3, 'http_errors' => false]);
            $web = new \Minishlink\WebPush\WebPush(['VAPID' => [
                'subject' => config('app.url'),
                'publicKey' => config('cotatrans.vapid.public'),
                'privateKey' => config('cotatrans.vapid.private'),
            ]], [], $client);
            $web->setReuseVAPIDHeaders(true);

            foreach ($envois as $e) {
                $sonne = $e['sonne'] ?? true;
                $charge = json_encode(array_filter([
                    'titre' => $e['titre'], 'texte' => $e['texte'], 'url' => ($e['url'] ?? null) ?: url('/alertes'),
                    'tag' => $e['tag'] ?? null, 'fixe' => $e['fixe'] ?? false, 'sonne' => $sonne,
                    'image' => ! empty($e['image']) ? url($e['image']) : null, 'bouton' => $e['bouton'] ?? null,
                ], fn ($v) => $v !== null));
                // « topic » : un téléphone éteint ne reçoit que la dernière mise à jour, pas toutes les précédentes.
                $options = ['urgency' => 'high', 'TTL' => $e['ttl'] ?? 86400] + (isset($e['tag']) ? ['topic' => $e['tag']] : []);
                foreach ($abonnements->get($e['user']->id, []) as $a) {
                    // iPhone affiche une nouvelle bannière à chaque envoi : il ne reçoit que les étapes importantes.
                    if (! $sonne && str_contains($a->endpoint, 'push.apple.com')) {
                        continue;
                    }
                    try {
                        $web->queueNotification(\Minishlink\WebPush\Subscription::create([
                            'endpoint' => $a->endpoint, 'publicKey' => $a->cle_p256dh, 'authToken' => $a->cle_auth,
                        ]), $charge, $options);
                    } catch (Throwable $ex) {
                        report($ex);
                    }
                }
            }

            $proprietaires = $abonnements->flatten()->pluck('user_id', 'endpoint');
            foreach ($web->flush() as $rapport) {
                if ($rapport->isSuccess() && $proprietaires->has($rapport->getEndpoint())) {
                    $touches[] = (int) $proprietaires[$rapport->getEndpoint()];
                }
                // Abonnement expiré (404/410) : on le supprime, sans jamais afficher « envoyé » à tort.
                if ($rapport->isSubscriptionExpired()) {
                    PushAbonnement::where('empreinte', hash('sha256', $rapport->getEndpoint()))->delete();
                }
            }
        } catch (Throwable $e) {
            report($e);
        }

        return array_values(array_unique($touches));
    }
}
