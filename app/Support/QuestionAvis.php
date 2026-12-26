<?php

namespace App\Support;

use App\Enums\ReservationStatus;
use App\Enums\ReservationType;
use App\Models\Avis;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Fenêtre « Comment s'est passé votre voyage ? » : une fois par événement, à ceux qui ont vraiment voyagé et n'ont pas encore donné d'avis. */
final class QuestionAvis
{
    private const JOURS_MAX = 14;

    public static function active(): bool
    {
        return (string) Setting::get('avis_fenetre', '1') === '1';
    }

    /** QR scanné, ou le client a confirmé avoir voyagé. */
    private static function voyages(): Builder
    {
        return Reservation::query()->where('type', ReservationType::Transport->value)->where('statut', ReservationStatus::Payee->value)
            ->where(fn ($q) => $q->where('absence_client', 'voyage')
                ->orWhereHas('billets', fn ($b) => $b->where(fn ($w) => $w->whereNotNull('aller_scanne_at')->orWhereNotNull('retour_scanne_at'))))
            ->whereHas('depart', fn ($d) => $d->where('statut', '!=', 'annule')->where('depart_at', '>=', now()->subDays(self::JOURS_MAX)));
    }

    public static function pour(User $client): ?Reservation
    {
        if (! self::active() || $client->offres_refusees_at) {
            return null;
        }

        return self::voyages()->where('user_id', $client->getKey())->whereNull('avis_question_at')->with('depart.evenement')->latest('id')->get()
            ->first(fn (Reservation $r) => ($e = $r->depart->evenement) && ($e->fin_at ?? $e->debut_at->copy()->addHours(4))->isBefore(today())
                && ! Avis::where('user_id', $client->getKey())->where('evenement_id', $e->id)->exists());
    }

    /** Vue une fois : on ne la remontre pour aucune réservation du même événement. */
    public static function vue(Reservation $r): void
    {
        Reservation::where('user_id', $r->user_id)->whereNull('avis_question_at')->whereHas('depart', fn ($d) => $d->where('evenement_id', $r->depart?->evenement_id))
            ->toBase()->update(['avis_question_at' => now()]);
    }

    public static function repondre(Reservation $r, User $client, int $note, ?string $texte, bool $accord): Avis
    {
        abort_unless((int) $r->user_id === (int) $client->getKey(), 403);
        $evenement = $r->depart?->evenement;
        abort_unless($evenement?->estTermine() && self::voyages()->whereKey($r->getKey())->exists(), 422);
        self::vue($r);

        // Un avis déjà donné (page d'avis, autre appareil) n'est jamais remplacé.
        return Avis::firstOrCreate(['user_id' => $client->getKey(), 'evenement_id' => $evenement->id],
            ['note' => $note, 'texte' => trim(strip_tags((string) $texte)) ?: null, 'accord_public' => $accord ?: null]);
    }
}
