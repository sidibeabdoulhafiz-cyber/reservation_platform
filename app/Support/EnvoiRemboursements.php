<?php

namespace App\Support;

use App\Mail\SuiviRemboursement;
use App\Models\Reservation;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * E-mails de suivi des remboursements : « Avez-vous été remboursé ? » (toujours validé par un administrateur), et la preuve
 * du virement, après le délai choisi dans Réglages. Envoyés par petits groupes, sans toucher aux e-mails gardés pour les billets.
 */
final class EnvoiRemboursements
{
    private const LOT = 20;

    public const DELAIS = [0 => 'Tout de suite', 2 => 'Après 2 minutes', 60 => 'Après 1 heure', 1440 => 'Après 1 jour', -1 => 'Ne pas envoyer'];

    private const TEXTE = 'Nous faisons le point avec chaque client. Avez-vous été remboursé, ou avez-vous finalement continué votre voyage avec CotaTrans ? Dites-le-nous en quelques secondes : nous mettrons votre dossier à jour, et si vous attendez encore votre argent, nous nous en occupons.';

    /** Premier texte proposé : remplacé s'il a été enregistré sans être modifié. */
    private const ANCIEN = 'Nous vérifions que chaque client a bien reçu son argent. Avez-vous été remboursé ? Votre réponse prend quelques secondes et nous aide à régler votre dossier plus vite.';

    public static function texte(): string
    {
        $texte = trim((string) Setting::get('remboursement_mail_texte', ''));

        return in_array($texte, ['', self::ANCIEN], true) ? self::TEXTE : $texte;
    }

    public static function delaiPreuve(): int
    {
        $d = (int) Setting::get('remboursement_preuve_minutes', 2);

        return isset(self::DELAIS[$d]) ? $d : 2;
    }

    /** À rembourser, ou noté remboursé sans réponse du client. */
    public static function demandables(): Builder
    {
        return Reservation::query()->whereHas('user', fn ($q) => $q->where('actif', true)->whereNotNull('email'))
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('remboursement_a_faire', true)->whereNull('rembourse_at')
                    ->where(fn ($x) => $x->whereNull('reprise_proposee_at')->orWhereNotNull('reprise_reponse')))   // sinon on lui demande déjà s'il voyage
                ->orWhere(fn ($w) => $w->whereNotNull('rembourse_at')->whereNull('reclamation_close_at')
                    ->where(fn ($x) => $x->whereNull('rembourse_client')->orWhere(fn ($y) => $y->where('rembourse_client', 'non')->whereColumn('rembourse_client_at', '<', 'rembourse_at')))));
    }

    /** L'administrateur valide : les e-mails partent dans les minutes qui suivent. */
    public static function demander(array $ids, string $texte, User $admin): int
    {
        abort_unless($admin->estAdmin(), 403);
        Setting::set('remboursement_mail_texte', trim($texte));
        $choisis = self::demandables()->whereIn('id', array_map('intval', $ids))
            ->where(fn ($q) => $q->whereNull('rembourse_mail_demande_at')->orWhere('rembourse_mail_demande_at', '<', now()->subHour()))->pluck('id');
        $n = Reservation::whereIn('id', $choisis)->toBase()->update(['rembourse_mail_demande_at' => now(), 'rembourse_mail_at' => null]);
        if ($n) {
            Audit::noter('remboursements.question_envoyee', 'E-mail « Avez-vous été remboursé ? » validé pour '.$n.' client(s)', null, ['reservations' => $choisis->all()], null, $admin);
        }

        return $n;
    }

    /** @return array{preuve_envoi_at: ?\Illuminate\Support\Carbon} */
    public static function programmerPreuve(Reservation $r): array
    {
        $delai = self::delaiPreuve();

        return ['preuve_envoi_at' => $delai < 0 || $r->reclamation_close_at ? null : now()->addMinutes($delai)];
    }

    /** @return int e-mails partis */
    public static function lot(): int
    {
        // Réclamation réglée ou confirmée entre-temps : la preuve n'a plus à partir.
        $attente = Reservation::whereNotNull('preuve_envoi_at')->where('preuve_envoi_at', '<=', now())->with('user')->orderBy('preuve_envoi_at')->limit(self::LOT)->get();
        $questions = self::demandables()->whereNotNull('rembourse_mail_demande_at')->whereNull('rembourse_mail_at')
            ->where('rembourse_mail_demande_at', '>', now()->subDays(3))->with('user')->orderBy('rembourse_mail_demande_at')->limit(self::LOT)->get();
        if ($attente->isEmpty() && $questions->isEmpty()) {
            return 0;
        }
        $reste = min(self::LOT, QuotaEmails::pourRemerciements());
        $partis = 0;
        foreach ($attente as $r) {
            if (! $r->reclame() || ! $r->user?->email) {
                Reservation::whereKey($r->id)->toBase()->update(['preuve_envoi_at' => null]);
            } elseif ($reste > 0 && Reservation::whereKey($r->id)->whereNotNull('preuve_envoi_at')->toBase()->update(['preuve_envoi_at' => null, 'preuve_envoyee_at' => now()])) {
                $reste--;
                if (self::envoyer($r, true)) {
                    $partis++;
                } else {
                    Reservation::whereKey($r->id)->toBase()->update(['preuve_envoyee_at' => null]);
                }
                Alertes::envoyer($r->user, 'Preuve de votre remboursement', 'Nous vous avons envoyé la preuve par e-mail. Dites-nous si l’argent est bien arrivé.', route('reservations.show', $r), ['tag' => 'remb-'.$r->id]);
            }
        }
        foreach ($questions as $r) {
            // Noté avant l'envoi : une panne ne peut pas provoquer d'envois en boucle. L'administrateur peut renvoyer.
            if ($reste > 0 && Reservation::whereKey($r->id)->whereNull('rembourse_mail_at')->toBase()->update(['rembourse_mail_at' => now()])) {
                $reste--;
                $partis += self::envoyer($r, false) ? 1 : 0;
            }
        }

        return $partis;
    }

    private static function envoyer(Reservation $r, bool $preuve): bool
    {
        try {
            Mail::to($r->user->email, $r->user->name)->send(new SuiviRemboursement($r, $preuve));

            return true;
        } catch (Throwable $e) {
            report($e);
            JournalEmails::echec((string) $r->user->email, 'SuiviRemboursement', $e, $r->id);

            return false;
        }
    }
}
