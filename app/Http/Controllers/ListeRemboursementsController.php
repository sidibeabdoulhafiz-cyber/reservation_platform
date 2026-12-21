<?php

namespace App\Http\Controllers;

use App\Models\Depart;
use App\Support\Audit;
use App\Support\ExportXlsx;
use App\Support\ListeRemboursements;
use Illuminate\Http\Request;

/** Liste des clients à rembourser (à imprimer ou en Excel). Administrateurs seulement : noms, numéros et montants. */
class ListeRemboursementsController extends Controller
{
    public function __invoke(Request $request, ?Depart $depart = null)
    {
        abort_unless($request->user()?->actif && $request->user()->estAdmin(), 403);

        $lignes = $depart?->exists ? ListeRemboursements::siAnnule($depart->id) : ListeRemboursements::aFaire();
        if ($request->query('format') === 'excel') {
            return ExportXlsx::telecharger('remboursements-'.now()->format('Y-m-d').'.xlsx',
                ['Nom', 'Numéro', 'Montant (FCFA)', 'Places', 'Départ', 'Référence', 'Paiement d’origine', 'E-mail'],
                // « 00225… » au lieu de « +225… » : Excel n'ajoute rien devant, le numéro se copie tel quel.
                $lignes->map(fn (array $l) => [$l['nom'], preg_replace('/^\+/', '00', $l['tel']), $l['montant'], $l['places'], $l['groupe'], $l['ref'], $l['paiement'], $l['email']]),
                'remboursements', $lignes->count());
        }
        Audit::noter('remboursements.liste_consultee', 'Liste des remboursements consultée', $depart?->exists ? $depart : null, ['lignes' => $lignes->count()]);

        return view('remboursements.liste', ['lignes' => $lignes, 'depart' => $depart?->exists ? $depart->load('evenement') : null]);
    }
}
