<?php

namespace App\Http\Controllers;

use App\Models\Avis;
use App\Models\Evenement;
use App\Models\User;
use App\Support\ImagePropre;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/** Page d'avis ouverte depuis l'e-mail de remerciement : lien signé, sans connexion. */
class AvisController extends Controller
{
    public function page(Request $request, User $user, Evenement $evenement): Response
    {
        $this->verifier($request);
        $avis = Avis::where('user_id', $user->id)->where('evenement_id', $evenement->id)->first();
        $note = (int) $request->query('note');
        $refus = $this->refus($user, $evenement);
        $essai = $refus && $this->estEssai($user);
        // Essai envoyé par un administrateur : son avis n'est qu'affiché, jamais enregistré.
        if ($essai && ($saisi = $request->session()->get('avis_essai'))) {
            $avis = (new Avis($saisi))->setRelation('user', $user);
        }
        $fini = $avis && ! $request->boolean('modifier') && ! $request->session()->has('errors') && ! $request->session()->has('avis_refus');

        return response()->view('pages.avis', [
            'client' => $user, 'evenement' => $evenement, 'avis' => $avis,
            'note' => $note >= 1 && $note <= 5 ? $note : ($avis?->note ?? 0),
            // Déjà donné : on remercie, sans redemander (sauf s'il choisit de le modifier, ou après une erreur de saisie).
            'fini' => $fini,
            // Pas de formulaire si l'avis serait refusé à l'envoi : on le dit tout de suite.
            'refus' => $fini || $essai ? null : $refus, 'essai' => $essai,
            'lien' => Avis::lien($user, $evenement),
        ])->withHeaders(['Referrer-Policy' => 'same-origin', 'Cache-Control' => 'private, no-store']);
    }

    public function enregistrer(Request $request, User $user, Evenement $evenement): RedirectResponse
    {
        $this->verifier($request);
        $lien = Avis::lien($user, $evenement);

        $refus = $this->refus($user, $evenement);
        if ($refus && ! $this->estEssai($user)) {
            return redirect()->to($lien)->with('avis_refus', $refus);
        }

        // Une erreur de saisie doit ramener au formulaire, avec ce qui a déjà été écrit.
        $data = validator($request->all(), [
            'note' => ['required', 'integer', 'between:1,5'],
            'texte' => ['nullable', 'string', 'max:500'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:6144', 'dimensions:max_width=8000,max_height=8000'],
        ], [
            'note.*' => 'Touchez une étoile pour donner votre note.',
            'texte.max' => 'Votre avis est trop long (500 caractères au maximum).',
            'photo.*' => 'Choisissez une photo JPG, PNG ou WebP de moins de 6 Mo.',
        ]);
        if ($data->fails()) {
            return redirect()->to($lien)->withErrors($data)->withInput($request->except('photo'));
        }

        if ($refus) {
            return redirect()->to($lien)->with('avis_ok', true)->with('avis_essai', ['note' => (int) $request->input('note'), 'texte' => trim(strip_tags((string) $request->input('texte'))) ?: null]);
        }

        $avis = Avis::firstOrNew(['user_id' => $user->id, 'evenement_id' => $evenement->id]);
        if ($request->hasFile('photo')) {
            $ancienne = $avis->photo_path;
            $avis->photo_path = ImagePropre::stocker($request->file('photo'), 'avis', 'public', 'photo', 256);
            $ancienne && Storage::disk('public')->delete($ancienne);
        }
        // Un avis modifié : on redemande l'accord du client, puis l'administrateur choisit de nouveau.
        $avis->fill([
            'note' => (int) $request->input('note'), 'texte' => trim(strip_tags((string) $request->input('texte'))) ?: null,
            'accord_public' => null, 'publie_at' => null, 'vu_at' => null,
        ])->save();

        return redirect()->to($lien)->with('avis_ok', true);
    }

    /** Réponse « Oui » ou « Non » à la fenêtre qui suit l'envoi : afficher ou non l'avis sur le site. */
    public function accord(Request $request, User $user, Evenement $evenement): RedirectResponse|Response
    {
        $this->verifier($request);
        if ($this->refus($user, $evenement) && $this->estEssai($user)) {
            return $request->expectsJson() ? response()->noContent() : redirect()->route('home');
        }
        $avis = Avis::where('user_id', $user->id)->where('evenement_id', $evenement->id)->firstOrFail();
        $oui = $request->boolean('accord');
        $avis->update(['accord_public' => $oui, ...($oui ? [] : ['publie_at' => null])]);

        return $request->expectsJson() ? response()->noContent() : redirect()->route('home');
    }

    /** Pourquoi cette personne ne peut pas donner d'avis sur cet événement, ou null si elle le peut. */
    private function refus(User $user, Evenement $evenement): ?string
    {
        return match (true) {
            ! $evenement->estTermine() => 'Vous pourrez donner votre avis après l’événement.',
            ! $user->actif || ! Avis::aVoyage($user, $evenement) => 'Seuls les clients qui ont voyagé avec nous pour cet événement peuvent donner un avis.',
            default => null,
        };
    }

    /** Lien reçu par « M'envoyer un essai » : l'administrateur parcourt toutes les étapes, sans compter dans les avis. */
    private function estEssai(User $user): bool
    {
        return $user->actif && $user->role === 'admin';
    }

    private function verifier(Request $request): void
    {
        abort_unless($request->hasValidSignatureWhileIgnoring(['note', 'modifier', 'fbclid', 'utm_source', 'utm_medium', 'utm_campaign', '_se'], false), 403, 'Ce lien d’avis n’est pas valide.');
    }
}
