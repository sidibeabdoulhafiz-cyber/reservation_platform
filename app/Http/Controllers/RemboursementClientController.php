<?php

namespace App\Http\Controllers;

use App\Actions\Reservations\ContinuerVoyage;
use App\Actions\Reservations\MarquerRembourse;
use App\Models\Reservation;
use App\Support\QuestionAbsence;
use App\Support\QuestionAvis;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Réponse du client à « Avez-vous été remboursé ? ». Seulement pour ses propres réservations. */
class RemboursementClientController extends Controller
{
    /** Fenêtre affichée : elle ne reviendra plus d'elle-même. */
    public function vue(Request $request, Reservation $reservation): JsonResponse
    {
        $this->verifier($request, $reservation);
        Reservation::whereKey($reservation->getKey())->where(fn ($q) => $q->whereNull('rembourse_question_at')->orWhereColumn('rembourse_question_at', '<', 'rembourse_at'))->toBase()->update(['rembourse_question_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function repondre(Request $request, Reservation $reservation, MarquerRembourse $action, ContinuerVoyage $continuer): JsonResponse
    {
        $this->verifier($request, $reservation);
        $reponse = $request->validate(['reponse' => ['required', 'in:oui,non,reste']])['reponse'];
        $reponse === 'reste' ? $continuer->clientDit($reservation, $request->user()) : $action->reponseClient($reservation, $request->user(), $reponse === 'oui', $request->boolean('confirme'));
        $r = $reservation->fresh();
        if ($r->rembourse_client === Reservation::RESTE) {
            return response()->json(['rembourse' => false, 'message' => $r->remboursement_a_faire
                ? 'C’est noté : vous continuez avec nous. Notre équipe vérifie votre place et vous répond.' : 'Merci d’avoir continué avec CotaTrans ! Votre dossier est à jour.']);
        }
        $rembourse = $r->rembourse_at && $r->rembourse_client !== 'non';

        return response()->json(['rembourse' => $rembourse, 'message' => $rembourse
            ? 'Merci, c’est noté : vous avez été remboursé.'
            : ($r->rembourse_at
                ? 'C’est noté. Notre équipe vérifie le virement et vous contacte. Regardez aussi l’historique de votre compte mobile money.'
                : 'Merci, c’est noté. Notre équipe voit que vous attendez votre remboursement.')]);
    }

    public function absenceVue(Request $request, Reservation $reservation): JsonResponse
    {
        $this->verifier($request, $reservation);
        Reservation::whereKey($reservation->getKey())->whereNull('absence_question_at')->toBase()->update(['absence_question_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** Payé, QR code jamais scanné : a-t-il voyagé, a-t-il été remboursé ? */
    public function absence(Request $request, Reservation $reservation): JsonResponse
    {
        $this->verifier($request, $reservation);
        $reponse = $request->validate(['reponse' => ['required', 'in:voyage,oui,non']])['reponse'];
        QuestionAbsence::repondre($reservation, $request->user(), $reponse);

        return response()->json(['message' => match ($reservation->fresh()->absence_client) {
            'voyage' => 'Merci, c’est noté. À bientôt sur un prochain trajet.',
            'oui' => 'Merci, c’est noté : vous avez été remboursé.',
            'non' => 'C’est noté. Notre équipe vérifie votre dossier et vous contacte.',
            default => 'Cette question n’est plus d’actualité.',
        }]);
    }

    public function avisVue(Request $request, Reservation $reservation): JsonResponse
    {
        $this->verifier($request, $reservation);
        QuestionAvis::vue($reservation);

        return response()->json(['ok' => true]);
    }

    /** Note donnée dans la fenêtre : enregistrée dans « Avis des clients », comme les autres. */
    public function avis(Request $request, Reservation $reservation): JsonResponse
    {
        $this->verifier($request, $reservation);
        $data = $request->validate(['reponse' => ['required', 'integer', 'between:1,5'], 'texte' => ['nullable', 'string', 'max:500'], 'accord' => ['nullable', 'boolean']]);
        QuestionAvis::repondre($reservation, $request->user(), (int) $data['reponse'], $data['texte'] ?? null, (bool) ($data['accord'] ?? false));

        return response()->json(['message' => (int) $data['reponse'] <= 2 ? 'Merci de nous l’avoir dit. Notre équipe lit votre avis pour s’améliorer.' : 'Merci pour votre avis ! Il est bien enregistré.']);
    }

    private function verifier(Request $request, Reservation $r): void
    {
        abort_unless((int) $r->user_id === (int) $request->user()->getKey(), 404);
    }
}
