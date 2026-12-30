<?php

namespace App\Support;

use App\Models\JournalAudit;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;

/** « Avez-vous été remboursé ? » : question posée une seule fois au client s'il attend depuis longtemps, puis une fois quand l'équipe a coché « Remboursé ». Sans tâche programmée. */
final class QuestionRemboursement
{
    public const JOURS = 15;

    public static function jours(): int
    {
        return max(0, (int) Setting::get('remboursement_question_jours', self::JOURS));
    }

    /** La plus ancienne réservation à demander à ce client maintenant. */
    public static function pour(User $client): ?Reservation
    {
        // Remboursement coché par l'équipe : on demande au client de confirmer, une fois, dès sa prochaine visite.
        $aConfirmer = Reservation::where('user_id', $client->getKey())->whereNotNull('rembourse_at')->whereNull('reclamation_close_at')
            ->where(fn ($q) => $q->whereNull('rembourse_client')->orWhere(fn ($w) => $w->where('rembourse_client', 'non')->whereColumn('rembourse_client_at', '<', 'rembourse_at')))
            ->where(fn ($q) => $q->whereNull('rembourse_question_at')->orWhereColumn('rembourse_question_at', '<', 'rembourse_at'))
            ->orderBy('rembourse_at')->orderBy('id')->first();

        return $aConfirmer ?? Reservation::where('user_id', $client->getKey())->where('remboursement_a_faire', true)->whereNull('rembourse_at')
            ->whereNull('rembourse_question_at')->whereNull('rembourse_client')
            ->where('a_rembourser_at', '<=', now()->subDays(self::jours()))
            ->orderBy('a_rembourser_at')->orderBy('id')->get()
            ->first(fn (Reservation $r) => ! $r->enReprise());   // on lui demande déjà s'il voyage
    }

    /**
     * Clients qui avaient dit « Je n'ai rien reçu », puis « Oui » sans la confirmation demandée aujourd'hui : l'ancienne page ne leur
     * laissait que ce bouton. Ils attendent peut-être encore leur argent.
     *
     * @return list<int>
     */
    public static function oubliesPossibles(): array
    {
        $ids = Reservation::where('rembourse_client', 'oui')->whereNotNull('rembourse_at')->whereNull('reclamation_close_at')->where('rembourse_client_at', '>=', now()->subDays(30))->pluck('id');

        return JournalAudit::where('action', 'reservation.remboursement_client')->where('cible_type', 'Reservation')->whereIn('cible_id', $ids)->orderBy('id')->get(['id', 'cible_id', 'resume', 'details'])
            ->groupBy('cible_id')->filter(function (Collection $l) {
                $dernier = $l->last();

                return str_starts_with($dernier->resume, 'Le client confirme') && ! ($dernier->details['confirme'] ?? false) && $l->contains(fn ($j) => ! str_starts_with($j->resume, 'Le client confirme'));
            })->keys()->map(fn ($id) => (int) $id)->values()->all();
    }

    /** À vérifier (30 derniers jours) : le client dit être remboursé avant que l'équipe le note, ou dit avoir voyagé alors qu'il est noté remboursé. */
    public static function confirmes(): Collection
    {
        return Reservation::with(['user', 'depart'])->whereNotNull('rembourse_at')
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('rembourse_client', 'oui')->whereColumn('rembourse_at', '>=', 'rembourse_client_at'))->orWhere('rembourse_client', Reservation::RESTE)->orWhereIn('id', self::oubliesPossibles()))
            ->where('rembourse_client_at', '>=', now()->subDays(30))->orderByDesc('rembourse_client_at')->get();
    }
}
