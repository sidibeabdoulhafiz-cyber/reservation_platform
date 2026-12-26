<?php

namespace App\Support;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Support\Collection;

/** Qui a répondu après une annulation levée : confirmé, pas encore répondu, ou préfère être remboursé. */
final class SuiviReprises
{
    /** @return Collection<int, array{id: int, etat: 'attente'|'non'|'oui', nom: string, ref: string, places: int, depart: string, tel: string, telLien: string, quand: string}> */
    public static function lignes(bool $toutes = false): Collection
    {
        $ordre = ['attente' => 0, 'non' => 1, 'oui' => 2];

        return Reservation::with(['user', 'depart'])->whereNotNull('reprise_proposee_at')
            ->unless($toutes, fn ($q) => $q->whereNull('reprise_classee_at'))   // « Voyage maintenu » : sorties de la page
            ->whereHas('depart', fn ($q) => $q->where('depart_at', '>=', now()->subDay()))->orderBy('id')->get()
            ->map(function (Reservation $r) {
                $etat = match (true) {
                    $r->enReprise() => 'attente',
                    $r->statut === ReservationStatus::Payee && in_array($r->reprise_reponse, ['oui', 'admin'], true) => 'oui',
                    $r->statut === ReservationStatus::Annulee && $r->reprise_reponse === 'non' => 'non',
                    default => null,   // annulée de nouveau depuis : elle est dans « À rembourser »
                };
                $le = fn ($d) => $d?->format('d/m à H\hi');
                $tel = trim((string) $r->user?->tel);

                return $etat ? [
                    'id' => $r->id, 'etat' => $etat, 'nom' => $r->user?->name ?? 'Client supprimé', 'ref' => $r->ref, 'places' => (int) $r->quantite,
                    'depart' => $r->depart->nom.', '.$le($r->depart->depart_at), 'tel' => $tel, 'telLien' => preg_replace('/[^\d+]/', '', $tel) ?? '',
                    'quand' => match (true) {
                        $etat === 'attente' => 'Prévenu le '.$le($r->reprise_proposee_at).', pas encore de réponse',
                        $r->reprise_reponse === 'admin' => 'Réactivé par vous le '.$le($r->reprise_reponse_at),
                        $etat === 'oui' => 'A confirmé le '.$le($r->reprise_reponse_at),
                        (bool) $r->rembourse_at => 'Remboursé le '.$le($r->rembourse_at),
                        default => 'Préfère être remboursé, réponse du '.$le($r->reprise_reponse_at),
                    },
                ] : null;
            })->filter()->sortBy(fn (array $l) => $ordre[$l['etat']])->values();
    }

    /** @return array{oui: int, attente: int, non: int} nombre de personnes */
    public static function bilan(?Collection $lignes = null): array
    {
        $lignes ??= self::lignes(true);

        return ['oui' => (int) $lignes->where('etat', 'oui')->sum('places'), 'attente' => (int) $lignes->where('etat', 'attente')->sum('places'), 'non' => (int) $lignes->where('etat', 'non')->sum('places')];
    }
}
