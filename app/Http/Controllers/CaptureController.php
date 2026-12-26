<?php

namespace App\Http\Controllers;

use App\Models\Paiement;
use App\Models\Reservation;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CaptureController extends Controller
{
    public function show(Paiement $paiement): StreamedResponse
    {
        abort_unless(auth()->user()?->estAdmin(), 403);
        abort_unless(
            $paiement->capture_path && Storage::disk('local')->exists($paiement->capture_path),
            404
        );

        return Storage::disk('local')->response($paiement->capture_path);
    }

    /** Capture du virement envoyé à un client remboursé : administrateurs seulement. */
    public function preuve(Reservation $reservation): StreamedResponse
    {
        abort_unless(auth()->user()?->estAdmin(), 403);
        abort_unless($reservation->rembourse_preuve && Storage::disk('local')->exists($reservation->rembourse_preuve), 404);

        return Storage::disk('local')->response($reservation->rembourse_preuve);
    }
}
