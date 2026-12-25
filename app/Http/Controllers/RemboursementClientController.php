<?php

namespace App\Http\Controllers;

use App\Actions\Reservations\MarquerRembourse;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Réponse du client à « Avez-vous été remboursé ? ». Seulement pour ses propres réservations. */
class RemboursementClientController extends Controller
{
    /** Fenêtre affichée : elle ne reviendra plus d'elle-même. */
    public function vue(Request $request, Reservation $reservation): JsonResponse
    {
        $this->verifier($request, $reservation);
        Reservation::whereKey($reservation->getKey())->whereNull('rembourse_question_at')->toBase()->update(['rembourse_question_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function repondre(Request $request, Reservation $reservation, MarquerRembourse $action): JsonResponse
    {
        $this->verifier($request, $reservation);
        $reponse = $request->validate(['reponse' => ['required', 'in:oui,non']])['reponse'];
        $action->reponseClient($reservation, $request->user(), $reponse === 'oui');
        $rembourse = (bool) $reservation->fresh()->rembourse_at;

        return response()->json(['rembourse' => $rembourse, 'message' => $rembourse
            ? 'Merci, c’est noté : vous avez été remboursé.'
            : 'Merci, c’est noté. Notre équipe voit que vous attendez votre remboursement.']);
    }

    private function verifier(Request $request, Reservation $r): void
    {
        abort_unless((int) $r->user_id === (int) $request->user()->getKey(), 404);
    }
}
