<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** « Ne plus recevoir ces e-mails » : lien signé, sans connexion. Un bouton confirme, car certaines messageries ouvrent les liens seules. */
class OffresController extends Controller
{
    public function page(Request $request, User $user): View
    {
        $this->verifier($request);

        return view('pages.offres', ['refuse' => (bool) $user->offres_refusees_at]);
    }

    public function changer(Request $request, User $user): RedirectResponse
    {
        $this->verifier($request);
        $user->forceFill(['offres_refusees_at' => $request->boolean('recevoir') ? null : now()])->save();

        return redirect()->to($request->fullUrl());
    }

    private function verifier(Request $request): void
    {
        abort_unless($request->hasValidSignatureWhileIgnoring(['fbclid', 'utm_source', 'utm_medium', 'utm_campaign', '_se', 'recevoir', '_token'], false), 403, 'Ce lien n’est pas valide.');
    }
}
