<?php

namespace App\Support;

use App\Mail\CommuniqueClient;
use App\Models\Communique;
use App\Models\CommuniqueEnvoi;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Envoie les communiqués par petits groupes, sans toucher aux e-mails gardés pour les billets et les codes. */
final class EnvoiCommunique
{
    public const LOT = 20;

    private const LOT_NOTIFICATIONS = 200;

    /** @return int e-mails partis */
    public static function lot(): int
    {
        self::notifier();
        $n = min(self::LOT, QuotaEmails::pourRemerciements());
        // Les messages sur un voyage précis passent avant les messages à tout le monde.
        return $n === 0 ? 0 : CommuniqueEnvoi::enAttente()->select('communique_envois.*')
            ->join('communiques', 'communiques.id', '=', 'communique_envois.communique_id')
            ->orderByRaw("case when communiques.cible = 'tous' then 1 else 0 end")->orderBy('communique_envois.tentatives')->orderBy('communique_envois.id')
            ->limit($n)->get()->filter(fn (CommuniqueEnvoi $e) => self::email($e))->count();
    }

    public static function email(CommuniqueEnvoi $envoi): bool
    {
        return (bool) Cache::lock('communique.'.$envoi->id, 90)->get(function () use ($envoi) {
            $envoi = CommuniqueEnvoi::with(['communique', 'user'])->find($envoi->id);
            if (! $envoi || $envoi->envoye_at || $envoi->communique->arrete_at) {
                return false;
            }
            if (self::refuse($envoi)) {
                $envoi->delete();

                return false;
            }
            // Compté avant l'envoi : une panne en plein milieu ne peut pas provoquer d'envois en boucle.
            $envoi->increment('tentatives');
            try {
                Mail::to($envoi->user->email, $envoi->user->name)->send(new CommuniqueClient($envoi->communique, $envoi->user));
                $envoi->update(['envoye_at' => now()]);

                return true;
            } catch (Throwable $e) {
                report($e);
                JournalEmails::echec((string) $envoi->user->email, 'CommuniqueClient', $e);

                return false;
            }
        });
    }

    /** Notifications : sans limite par jour, elles partent avant les e-mails. */
    private static function notifier(): void
    {
        $messages = CommuniqueEnvoi::with(['communique', 'user'])->whereNull('notifie_at')->whereHas('communique', fn ($c) => $c->where('notification', true)->whereNull('arrete_at'))
            ->orderBy('id')->limit(self::LOT_NOTIFICATIONS)->get()
            ->reject(fn (CommuniqueEnvoi $e) => self::refuse($e) && $e->delete())
            ->filter(fn (CommuniqueEnvoi $e) => CommuniqueEnvoi::whereKey($e->id)->whereNull('notifie_at')->update(['notifie_at' => now()]) === 1);
        // Page « Alertes » et téléphone de chaque client.
        $messages->each(function (CommuniqueEnvoi $e) {
            if (Alertes::actives() && ($e->user->alertes_actives ?? true)) {
                rescue(fn () => \App\Models\Alerte::create(collect(self::notification($e->communique, $e->user))->only(['titre', 'texte', 'url'])->all() + ['user_id' => $e->user_id]));
            }
        });
        Alertes::pousser($messages->map(fn (CommuniqueEnvoi $e) => self::notification($e->communique, $e->user))->values()->all());
    }

    /** @return array{user: User, titre: string, texte: string, url: string, tag: string} */
    public static function notification(Communique $c, User $user): array
    {
        return ['user' => $user, 'titre' => Str::limit($c->sujet, 70), 'texte' => Str::limit(Str::squish((string) $c->message), 170),
            'url' => $c->bouton_url ?: url('/alertes'), 'tag' => 'communique-'.$c->id];
    }

    private static function refuse(CommuniqueEnvoi $e): bool
    {
        return ! $e->user || ! $e->user->actif || ($e->communique->general() && $e->user->offres_refusees_at);
    }
}
