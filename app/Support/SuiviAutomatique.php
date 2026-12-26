<?php

namespace App\Support;

use App\Models\Depart;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Vérifications en arrière-plan, pour les événements (les transports de personnel ont leurs propres dossiers, sans QR code).
 * Notifications seulement : aucun e-mail, aucune réservation modifiée, aucun remboursement décidé ici.
 */
final class SuiviAutomatique
{
    private const LOT = 50;

    /** Un client reçoit au plus un message de suivi pendant ce temps. */
    private const REPOS_JOURS = 3;

    public static function actif(): bool
    {
        return (string) Setting::get('suivi_automatique', '1') === '1';
    }

    /** @return int messages envoyés */
    public static function passer(): int
    {
        if (! self::actif() || now()->hour < 9 || now()->hour >= 20) {
            return 0;
        }

        return self::departsSansScan() + self::relancer(self::remboursementsSansReponse(), fn (Reservation $r) => ['Avez-vous reçu votre remboursement ?',
            number_format((int) $r->montant, 0, ',', ' ').' FCFA pour '.$r->ref.'. Touchez pour répondre Oui ou Non.', $r->lienRemboursement()])
            + self::relancer(self::absencesSansReponse(), fn (Reservation $r) => ['Avez-vous voyagé avec nous ?',
                'Votre QR code n’a pas été scanné pour '.$r->titreAvecDate().'. Touchez pour nous le dire.', route('reservations.show', ['reservation' => $r, 'repondre' => 1])]);
    }

    /** Noté remboursé depuis 2 jours, le client n'a rien confirmé. */
    private static function remboursementsSansReponse(): Builder
    {
        return Reservation::query()->whereBetween('rembourse_at', [now()->subDays(30), now()->subDays(2)])->whereNull('rembourse_client')->whereNull('reclamation_close_at');
    }

    /** Jamais scanné, départ passé depuis 2 jours : il n'a pas répondu à la fenêtre, ou n'est pas revenu sur le site. */
    private static function absencesSansReponse(): Builder
    {
        return QuestionAbsence::absents()->whereHas('depart', fn ($d) => $d->where('depart_at', '<=', now()->subDays(2)));
    }

    /** @param callable(Reservation): array{0: string, 1: string, 2: string} $message */
    private static function relancer(Builder $requete, callable $message): int
    {
        return $requete->whereNull('suivi_rappel_at')->whereHas('user', fn ($u) => $u->where('actif', true))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('reservations as autres')->whereColumn('autres.user_id', 'reservations.user_id')->where('autres.suivi_rappel_at', '>', now()->subDays(self::REPOS_JOURS)))
            ->with(['user', 'depart.evenement'])->orderBy('id')->limit(self::LOT)->get()->unique('user_id')
            // Noté avant l'envoi : jamais deux fois, même si deux passages se croisent.
            ->filter(fn (Reservation $r) => Reservation::whereKey($r->id)->whereNull('suivi_rappel_at')->toBase()->update(['suivi_rappel_at' => now()]) === 1)
            ->each(fn (Reservation $r) => Alertes::envoyer($r->user, ...[...$message($r), ['tag' => 'suivi-'.$r->id]]))->count();
    }

    /** Un départ entier sans aucun scan : le contrôle n'a sans doute pas été fait. L'équipe le sait avant de croire à des absents. */
    private static function departsSansScan(): int
    {
        $scanne = fn ($q) => $q->where(fn ($w) => $w->whereNotNull('aller_scanne_at')->orWhereNotNull('retour_scanne_at'));

        return Depart::query()->where('statut', '!=', 'annule')->whereNull('scan_signale_at')->whereBetween('depart_at', [now()->subDays(7), now()->subDay()])
            ->withCount(['reservations as payees' => fn ($q) => $q->where('statut', 'payee')])
            ->whereHas('reservations', fn ($q) => $q->where('statut', 'payee'))->whereDoesntHave('reservations.billets', $scanne)->with('evenement')->get()
            ->filter(fn (Depart $d) => Depart::whereKey($d->id)->whereNull('scan_signale_at')->toBase()->update(['scan_signale_at' => now()]) === 1)
            ->each(fn (Depart $d) => User::where('role', 'admin')->where('actif', true)->get()->each(fn ($u) => Alertes::envoyer($u, 'Aucun QR code scanné',
                $d->nom.' du '.$d->depart_at->format('d/m').' : '.$d->payees.' réservation'.($d->payees > 1 ? 's payées' : ' payée').', aucun billet scanné. Le contrôle a peut-être été oublié : ces clients ne sont pas forcément absents.',
                url('/admin/absents-payes'), ['tag' => 'scan-'.$d->id])))->count();
    }
}
