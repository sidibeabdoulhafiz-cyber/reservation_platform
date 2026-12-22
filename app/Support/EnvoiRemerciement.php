<?php

namespace App\Support;

use App\Mail\RemerciementEvenement;
use App\Models\Alerte;
use App\Models\Avis;
use App\Models\Campagne;
use App\Models\CampagneEnvoi;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Envoie les remerciements : notification sur le téléphone, e-mail, ou les deux. Tâche automatique et bouton « Envoyer ». */
final class EnvoiRemerciement
{
    /** Un client, tout de suite. @return bool true si quelque chose est parti */
    public static function envoyer(CampagneEnvoi $envoi): bool
    {
        $envoi = CampagneEnvoi::with('campagne')->find($envoi->id);
        if (! $envoi || $envoi->envoye_at) {
            return false;
        }
        $canal = $envoi->campagne->canal;
        if ($canal === 'push' && $envoi->push_at && ! $envoi->push_ok) {
            $envoi->update(['push_at' => null]);   // nouvel essai demandé par l'administrateur
        }
        $pousse = $canal !== 'email' && self::pousser(collect([$envoi])) > 0;
        if ($canal === 'push' || ($canal === 'relais' && ($pousse || QuotaEmails::etat()['restants'] === 0))) {
            return $pousse;
        }

        return self::email($envoi) || $pousse;
    }

    /** Notifications d'un lot. Sans limite par jour, donc sans attendre les e-mails. @return int clients touchés */
    public static function pousser(Collection $envois): int
    {
        $aFaire = $envois->filter(fn (CampagneEnvoi $e) => CampagneEnvoi::whereKey($e->id)->whereNull('push_at')->whereNull('envoye_at')->update(['push_at' => now()]) === 1)
            ->map(fn (CampagneEnvoi $e) => CampagneEnvoi::with(['campagne.evenement', 'user'])->find($e->id))
            ->filter(function (?CampagneEnvoi $e) {
                if ($e && self::refuse($e->user)) {
                    $e->delete();

                    return false;
                }

                return (bool) $e;
            });
        $messages = $aFaire->map(fn (CampagneEnvoi $e) => self::notification($e->campagne, $e->user))->values()->all();

        foreach ($messages as $m) {
            if (Alertes::actives() && ($m['user']->alertes_actives ?? true)) {
                try {
                    Alerte::create(['user_id' => $m['user']->id, 'titre' => $m['titre'], 'texte' => $m['texte'], 'url' => $m['url']]);
                } catch (Throwable $e) {
                    report($e);
                }
            }
        }
        $touches = Alertes::pousser($messages);

        return $aFaire->filter(function (CampagneEnvoi $e) use ($touches) {
            $ok = in_array($e->user_id, $touches, true);
            $e->update([
                'push_ok' => $ok,
                ...($ok && $e->campagne->canal !== 'deux' ? ['envoye_at' => now()] : []),
                ...(! $ok && $e->campagne->canal === 'push' ? ['tentatives' => Campagne::MAX_TENTATIVES] : []),
            ]);

            return $ok;
        })->count();
    }

    /** @return bool true si l'e-mail est parti */
    public static function email(CampagneEnvoi $envoi): bool
    {
        // La tâche automatique et un clic au même moment : un seul des deux envoie.
        return (bool) Cache::lock('remerciement.'.$envoi->id, 90)->get(function () use ($envoi) {
            $envoi = CampagneEnvoi::with(['campagne', 'user'])->find($envoi->id);
            if (! $envoi || $envoi->envoye_at) {
                return false;
            }
            $user = $envoi->user;
            // Désinscrit ou compte supprimé depuis la préparation : on ne lui écrit pas.
            if (self::refuse($user)) {
                $envoi->delete();

                return false;
            }
            // Compté avant l'envoi : une panne en plein milieu ne peut pas provoquer d'envois en boucle.
            $envoi->increment('tentatives');
            try {
                Mail::to($user->email, $user->name)->send(new RemerciementEvenement($envoi->campagne, $user));
                $envoi->update(['envoye_at' => now()]);

                return true;
            } catch (Throwable $e) {
                report($e);
                JournalEmails::echec((string) $user->email, 'RemerciementEvenement', $e);

                return false;
            }
        });
    }

    /** Notification telle que le client la verra : affiche de l'événement et bouton vers sa page d'avis. */
    public static function notification(Campagne $c, User $user): array
    {
        return [
            'user' => $user, 'titre' => 'Merci, '.Str::before(trim((string) $user->name), ' ').' ! ⭐',
            'texte' => $c->push_texte ?: self::texteParDefaut($c->evenement?->titre),
            'url' => $c->evenement ? Avis::lien($user, $c->evenement) : url('/'),
            'image' => $c->evenement?->imageUrl(), 'bouton' => 'Donner ma note',
            'tag' => 'avis-'.$c->evenement_id, 'ttl' => 2 * 86400,
        ];
    }

    public static function texteParDefaut(?string $titre): string
    {
        return 'Comment s’est passé votre trajet pour '.Str::limit((string) $titre, 60).' ? Touchez pour donner votre note, cela prend 30 secondes.';
    }

    private static function refuse(?User $user): bool
    {
        return ! $user || ! $user->actif || $user->offres_refusees_at;
    }
}
