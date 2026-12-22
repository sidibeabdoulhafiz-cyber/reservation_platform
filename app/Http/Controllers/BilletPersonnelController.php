<?php

namespace App\Http\Controllers;

use App\Enums\BilletStatus;
use App\Models\Billet;
use App\Support\PdfBillet;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Billet d'UNE personne, ouvert avec un lien signé (sans compte). Le lien ne marche que pour ce billet :
 * changer le numéro dans l'adresse casse la signature.
 */
class BilletPersonnelController extends Controller
{
    /** Paramètres ajoutés par Facebook, Instagram ou les outils d'e-mail : ils ne doivent pas casser le lien. */
    private const IGNORES = ['fbclid', 'gclid', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', '_se'];

    public function page(Request $request, Billet $billet): Response
    {
        $this->autoriser($request, $billet);

        return response()->view('reservations.billet-personnel', [
            'billet' => $billet, 'reservation' => $billet->reservation,
            'valable' => $billet->reservation->billetsDisponibles() && $billet->statut !== BilletStatus::Annule,
        ])->withHeaders(['Referrer-Policy' => 'no-referrer', 'Cache-Control' => 'private, no-store']);
    }

    public function pdf(Request $request, Billet $billet): Response
    {
        $this->autoriser($request, $billet);
        abort_unless($billet->reservation->billetsDisponibles() && $billet->statut !== BilletStatus::Annule, 404);

        return response(PdfBillet::pour($billet), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($request->boolean('dl') ? 'attachment' : 'inline').'; filename="'.$billet->nomFichier().'"',
            'Cache-Control' => 'private, no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    private function autoriser(Request $request, Billet $billet): void
    {
        abort_unless($request->hasValidSignatureWhileIgnoring([...self::IGNORES, 'dl'], false), 403, 'Ce lien de billet n’est pas valide. Demandez à la personne qui a réservé de vous le renvoyer.');
        $billet->loadMissing(['reservation.zone', 'reservation.billets', 'depart.evenement', 'depart.tarifs', 'typeBillet.evenement']);
        abort_unless((bool) $billet->reservation, 404);
    }
}
