<?php

namespace App\Http\Controllers;

use App\Actions\Departs\FusionnerDeparts;
use App\Actions\Reservations\LeverAnnulation;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Lien signé reçu par e-mail ou WhatsApp, sans connexion. Ouvrir la page ne confirme RIEN (les messageries
 * ouvrent les liens toutes seules) : il faut toucher un bouton.
 */
class RepriseController extends Controller
{
    public function page(Request $request, Reservation $reservation): Response
    {
        $this->verifier($request);
        $r = $reservation->load(['depart.evenement', 'depart.vehicule', 'depart.tarifs.zone', 'billets']);
        $etat = match (true) {
            $r->statut === ReservationStatus::Payee => 'confirme',
            (bool) $r->rembourse_at => 'rembourse',
            ! $r->depart || $r->depart->parti_at || $r->depart->depart_at->isPast() => 'passe',
            $r->enReprise() => 'question',
            $r->reprise_reponse === 'non' => 'refuse',
            default => 'indisponible',
        };

        return response()->view('pages.reprise', [
            'r' => $r, 'etat' => $etat, 'lien' => $r->lienReprise(),
            'rendezVous' => $r->depart ? app(FusionnerDeparts::class)->rendezVous($r->depart, (int) $r->zone_id) : null,
        ])->withHeaders(['Referrer-Policy' => 'same-origin', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    public function repondre(Request $request, Reservation $reservation, LeverAnnulation $action): RedirectResponse
    {
        $this->verifier($request);
        $request->validate(['reponse' => ['required', 'in:oui,non']]);
        if ($request->input('reponse') === 'non') {
            $action->decliner($reservation);
        } elseif ($action->confirmer($reservation) === 'indisponible') {
            return redirect()->to($reservation->lienReprise())->with('reprise_erreur', 'Nous n’avons pas pu réactiver vos billets automatiquement. Contactez-nous : nous trouvons une solution.');
        }

        return redirect()->to($reservation->lienReprise());
    }

    private function verifier(Request $request): void
    {
        abort_unless($request->hasValidSignatureWhileIgnoring(['fbclid', 'gclid', 'utm_source', 'utm_medium', 'utm_campaign', '_se'], false), 403, 'Ce lien n’est pas valide. Ouvrez celui reçu par e-mail.');
    }
}
