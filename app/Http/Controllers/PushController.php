<?php

namespace App\Http\Controllers;

use App\Models\PushAbonnement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PushController extends Controller
{
    public function abonner(Request $request): JsonResponse
    {
        $data = $request->validate([
            'endpoint' => ['required', 'url:https', 'max:1000'],
            'keys.p256dh' => ['required', 'string', 'max:255'],
            'keys.auth' => ['required', 'string', 'max:255'],
        ]);

        PushAbonnement::updateOrCreate(['empreinte' => hash('sha256', $data['endpoint'])], [
            'user_id' => $request->user()->id,
            'endpoint' => $data['endpoint'],
            'cle_p256dh' => $data['keys']['p256dh'],
            'cle_auth' => $data['keys']['auth'],
        ]);

        return response()->json(['ok' => true]);
    }

    public function desabonner(Request $request): JsonResponse
    {
        $endpoint = (string) $request->input('endpoint');
        PushAbonnement::where('user_id', $request->user()->id)->where('empreinte', hash('sha256', $endpoint))->delete();

        return response()->json(['ok' => true]);
    }
}
