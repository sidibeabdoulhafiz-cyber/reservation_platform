<?php

namespace App\Support;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Support\Collection;

/** Liste prête à l'emploi pour rembourser : nom, numéro, montant, et le paiement d'origine pour vérifier. */
final class ListeRemboursements
{
    private const AVEC = ['user', 'depart.evenement', 'depart.tarifs.zone', 'typeBillet.evenement', 'reservationVip', 'voyageGroupe', 'paiements'];

    /** À rembourser maintenant. */
    public static function aFaire(): Collection
    {
        return Reservation::with(self::AVEC)->where('remboursement_a_faire', true)->whereNull('rembourse_at')
            ->orderBy('depart_id')->orderBy('id')->get()->map(fn (Reservation $r) => self::ligne($r));
    }

    /** Clients qui ont payé un départ menacé : à rembourser si ce départ est annulé. */
    public static function siAnnule(int $departId): Collection
    {
        return Reservation::with(self::AVEC)->where('depart_id', $departId)->where('statut', ReservationStatus::Payee->value)
            ->orderBy('id')->get()->map(fn (Reservation $r) => self::ligne($r));
    }

    /** @return array{id: int, ref: string, nom: string, tel: string, telLien: string, email: ?string, places: int, montant: int, groupe: string, paiement: string, consigne: string} */
    private static function ligne(Reservation $r): array
    {
        $dossier = $r->reservationVip ?? $r->voyageGroupe;
        $tel = trim((string) ($r->user?->tel ?: $dossier?->contact_tel));
        $p = $r->paiementPrincipal();
        $moyen = match (true) {
            ! $p => 'Paiement non trouvé : à vérifier',
            str_starts_with((string) $p->fournisseur, 'jour_j_') => 'Payé à la montée ('.mb_strtolower(\App\Actions\Reservations\EncaisserJourJ::MOYENS[substr($p->fournisseur, 7)] ?? '').')',
            $p->fournisseur === 'saspay' => ($p->moyen() ? $p->moyen().' par ' : '').'SasPay · '.$p->transaction_id,
            default => 'Wave · '.$p->transaction_id,
        };

        return [
            'id' => $r->id,
            'ref' => $r->ref,
            'nom' => $r->user?->name ?? $dossier?->contact_nom ?? 'Client supprimé',
            'tel' => $tel,
            'telLien' => preg_replace('/[^\d+]/', '', $tel) ?? '',
            'email' => $r->user?->email,
            'places' => (int) $r->quantite,
            'montant' => (int) $r->montant,
            'groupe' => $r->depart ? $r->depart->nom.' · '.$r->depart->evenement?->titre.' · '.$r->depart->depart_at->format('d/m/Y')
                : ($r->estPaiementDeDossier() ? $r->libelleOffre() : ($r->titreAvecDate() ?: 'Autre')),
            'paiement' => $moyen,
            'consigne' => $r->consigneRemboursement(),
            'clientNon' => $r->remboursement_a_faire && $r->rembourse_client === 'non' ? $r->rembourse_client_at?->format('d/m à H\hi') : null,
            'clientReste' => $r->remboursement_a_faire && $r->rembourse_client === Reservation::RESTE ? $r->rembourse_client_at?->format('d/m à H\hi') : null,
            'reprise' => match (true) {
                $r->enReprise() => 'attente',
                $r->reprise_reponse === 'non' && ! $r->rembourse_at => 'non',
                default => null,
            },
            'voyageFait' => \App\Actions\Reservations\LeverAnnulation::voyageFait($r),
            'whatsapp' => $r->enReprise() && $tel !== '' ? 'https://wa.me/'.\App\Models\Billet::numeroWhatsapp($tel).'?text='.rawurlencode('Bonjour, ici CotaTrans. L’annulation de votre voyage ('.$r->ref.') est levée : le voyage a bien lieu. Confirmez ici pour réactiver vos QR codes : '.$r->lienReprise()) : null,
        ];
    }
}
