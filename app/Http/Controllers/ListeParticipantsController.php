<?php

namespace App\Http\Controllers;

use App\Models\Evenement;
use App\Models\Reservation;
use App\Support\Audit;
use App\Support\ExportXlsx;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Participants d'un événement, classés par commune de départ (tous véhicules confondus). Administrateurs seulement : numéros visibles. */
class ListeParticipantsController extends Controller
{
    public function __invoke(Request $request, Evenement $evenement)
    {
        abort_unless($request->user()?->actif && $request->user()->estAdmin(), 403);

        $departs = $evenement->departs()->where('statut', '!=', 'annule')->with(['tarifs.zone', 'vehicule'])->orderBy('depart_at')->get()->keyBy('id');
        $reservations = Reservation::with(['user', 'zone'])->whereIn('depart_id', $departs->keys())->attendues()->orderBy('id')->get();

        $lignes = $reservations->flatMap(function (Reservation $r) use ($departs) {
            $d = $departs[$r->depart_id];
            $arret = $d->tarifs->firstWhere('zone_id', $r->zone_id);

            return array_map(fn (string $nom) => [
                'commune' => $d->nom,
                'cle' => Str::slug($d->nom),   // « Adjamé » et « adjame » = même commune
                'nom' => $nom,
                'tel' => (string) $r->user?->tel,
                'arret' => implode(' · ', array_filter([$r->zone?->nom, $arret?->point_rdv])),
                'heure' => $arret?->heure() ?? $d->depart_at->format('H\hi'),
                'jour' => $d->depart_at->format('d/m/Y'),
                'vehicule' => $r->renfort_at ? 'Attend un véhicule' : ($d->vehicule?->nom ?? 'À préciser'),
                'ref' => $r->ref,
                'a_payer' => $r->aEncaisser(),
            ], $r->nomsPassagers());
        })->sortBy(fn (array $l) => $l['cle'].'|'.substr($l['jour'], 6).substr($l['jour'], 3, 2).substr($l['jour'], 0, 2).'|'.$l['heure'].'|'.$l['arret'].'|'.Str::ascii(mb_strtolower($l['nom'])))->values();

        $communes = $lignes->groupBy('cle')->map(fn ($g) => ['nom' => $g->first()['commune'], 'n' => $g->count()]);
        $choix = (string) $request->query('commune');
        if ($choix !== '') {
            $lignes = $lignes->where('cle', $choix)->values();
        }

        if ($request->query('format') === 'excel') {
            return ExportXlsx::telecharger('participants-'.$evenement->slug.($choix !== '' ? '-'.Str::slug($choix) : '').'.xlsx',
                ['Commune', 'Participant', 'Numéro', 'Arrêt', 'Date', 'Heure', 'Véhicule', 'Référence', 'À payer à la montée'],
                $lignes->map(fn (array $l) => [$l['commune'], $l['nom'], preg_replace('/^\+/', '00', $l['tel']), $l['arret'], $l['jour'], $l['heure'], $l['vehicule'], $l['ref'], $l['a_payer'] ? 'oui' : 'non']),
                'participants', $lignes->count());
        }
        Audit::noter('evenement.participants_consultes', 'Liste des participants par commune : '.$evenement->titre, $evenement, ['participants' => $lignes->count()]);

        return view('evenements.participants', ['evenement' => $evenement, 'groupes' => $lignes->groupBy('cle'), 'communes' => $communes, 'choix' => $choix, 'total' => $lignes->count()]);
    }
}
