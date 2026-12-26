<?php

namespace App\Support;

use App\Enums\ReservationStatus;
use App\Enums\ReservationType;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Payé, voyage passé depuis un jour, QR code scanné ni à l'aller ni au retour : on demande une fois au client s'il a voyagé,
 * ou s'il a été remboursé. Sa réponse ne change RIEN à sa réservation : l'équipe décide.
 */
final class QuestionAbsence
{
    /** On ne remonte pas plus loin : les clients ne se souviennent plus. */
    private const JOURS_MAX = 30;

    public static function absents(): Builder
    {
        return Reservation::query()->where('type', ReservationType::Transport->value)->where('statut', ReservationStatus::Payee->value)->where('montant', '>', 0)
            ->where('remboursement_a_faire', false)->whereNull('rembourse_at')->whereNull('renfort_at')->whereNull('absence_client')
            ->whereHas('billets')->whereDoesntHave('billets', fn ($q) => $q->where(fn ($w) => $w->whereNotNull('aller_scanne_at')->orWhereNotNull('retour_scanne_at')))
            ->whereHas('depart', fn ($q) => $q->where('statut', '!=', 'annule')->whereBetween('depart_at', [now()->subDays(self::JOURS_MAX), now()->subDay()])
                ->where(fn ($w) => $w->whereNull('retour_at')->orWhere('retour_at', '<=', now()->subDay())));
    }

    public static function pour(User $client): ?Reservation
    {
        return self::absents()->where('user_id', $client->getKey())->whereNull('absence_question_at')->orderBy('id')->first();
    }

    public static function concerne(Reservation $r): bool
    {
        return $r->statut === ReservationStatus::Payee && $r->depart?->depart_at?->isPast() && self::absents()->whereKey($r->getKey())->exists();
    }

    /** @param 'voyage'|'oui'|'non' $reponse */
    public static function repondre(Reservation $r, User $client, string $reponse): bool
    {
        abort_unless((int) $r->user_id === (int) $client->getKey(), 403);
        if (! self::concerne($r) || ! Reservation::whereKey($r->getKey())->whereNull('absence_client')->update(['absence_client' => $reponse, 'absence_client_at' => now(), 'absence_question_at' => now()])) {
            return false;
        }
        Audit::noter('reservation.absence_client', ['voyage' => 'QR jamais scanné, le client dit avoir voyagé : ', 'oui' => 'QR jamais scanné, le client dit être remboursé : ', 'non' => 'QR jamais scanné, le client dit ne pas être remboursé : '][$reponse].$r->ref,
            $r, ['montant' => (int) $r->montant], null, $client);
        if ($reponse === 'non') {
            $texte = $r->ref.', '.number_format((int) $r->montant, 0, ',', ' ').' FCFA, départ '.$r->depart?->nom.' du '.$r->depart?->depart_at->format('d/m').'. Son QR code n’a pas été scanné. À vérifier avant de rembourser.';
            User::where('role', 'admin')->where('actif', true)->get()
                ->each(fn ($u) => Alertes::envoyer($u, ($r->user?->name ?? 'Un client').' dit ne pas être remboursé', $texte, url('/admin/absents-payes'), ['tag' => 'absence-'.$r->id]));
        }

        return true;
    }

    /** « Pas remboursé » et pas encore traité : signalé sur le tableau de bord. */
    public static function aTraiter(): Builder
    {
        return Reservation::query()->where('absence_client', 'non')->whereNull('absence_reglee_at');
    }
}
