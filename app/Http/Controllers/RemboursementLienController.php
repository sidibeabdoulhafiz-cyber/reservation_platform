<?php

namespace App\Http\Controllers;

use App\Actions\Reservations\ContinuerVoyage;
use App\Actions\Reservations\MarquerRembourse;
use App\Models\Reservation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * « Avez-vous été remboursé ? » par lien signé, sans connexion. Ouvrir la page ne répond RIEN (les messageries ouvrent les
 * liens toutes seules). La page ne montre ni nom, ni numéro, ni e-mail.
 */
class RemboursementLienController extends Controller
{
    public function page(Request $request, Reservation $reservation): Response
    {
        $this->verifier($request);
        $r = $reservation->load(['depart.evenement', 'typeBillet.evenement']);

        return response()->view('pages.remboursement', ['r' => $r, 'lien' => $request->getRequestUri(), 'etat' => match (true) {
            $r->rembourse_client === 'oui', (bool) $r->reclamation_close_at => 'recu',
            $r->rembourse_client === Reservation::RESTE => 'reste',
            ! $r->remboursementAConfirmer() => 'rien',
            $r->reclame(), ! $r->rembourse_at && $r->rembourse_client === 'non' => 'non',
            default => 'question',
        }])->withHeaders(['Referrer-Policy' => 'same-origin', 'Cache-Control' => 'private, no-store', 'X-Robots-Tag' => 'noindex']);
    }

    public function repondre(Request $request, Reservation $reservation, MarquerRembourse $action, ContinuerVoyage $continuer): RedirectResponse
    {
        $this->verifier($request);
        $reponse = $request->validate(['reponse' => ['required', 'in:oui,non,reste']])['reponse'];
        if ($reservation->user && $reservation->remboursementAConfirmer()) {
            $reponse === 'reste' ? $continuer->clientDit($reservation, $reservation->user) : $action->reponseClient($reservation, $reservation->user, $reponse === 'oui');
        }

        return redirect()->to($request->getRequestUri());
    }

    private function verifier(Request $request): void
    {
        abort_unless($request->hasValidSignatureWhileIgnoring(['fbclid', 'gclid', 'utm_source', 'utm_medium', 'utm_campaign', '_se'], false), 403, 'Ce lien n’est pas valide ou a expiré. Ouvrez celui reçu par e-mail, ou répondez depuis votre réservation.');
    }
}
