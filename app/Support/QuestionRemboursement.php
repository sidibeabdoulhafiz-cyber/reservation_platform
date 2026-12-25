<?php

namespace App\Support;

use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Collection;

/** « Avez-vous été remboursé ? » : question posée une seule fois au client, tant que l'équipe n'a pas noté le remboursement. Sans tâche programmée. */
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
        return Reservation::where('user_id', $client->getKey())->where('remboursement_a_faire', true)->whereNull('rembourse_at')
            ->whereNull('rembourse_question_at')->whereNull('rembourse_client')
            ->where('a_rembourser_at', '<=', now()->subDays(self::jours()))
            ->orderBy('a_rembourser_at')->orderBy('id')->get()
            ->first(fn (Reservation $r) => ! $r->enReprise());   // on lui demande déjà s'il voyage
    }

    /** Remboursements confirmés par les clients ces 30 derniers jours, à vérifier par l'équipe. */
    public static function confirmes(): Collection
    {
        return Reservation::with(['user', 'depart'])->where('rembourse_client', 'oui')->whereNotNull('rembourse_at')
            ->where('rembourse_client_at', '>=', now()->subDays(30))->orderByDesc('rembourse_client_at')->get();
    }
}
