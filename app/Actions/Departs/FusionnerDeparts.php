<?php

namespace App\Actions\Departs;

use App\Actions\Reservations\GererPlaces;
use App\Enums\BilletStatus;
use App\Enums\ReservationStatus;
use App\Models\Depart;
use App\Models\Reservation;
use App\Models\User;
use App\Support\Audit;
use App\Support\Notifier;
use App\Support\Renfort;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Regroupe plusieurs départs peu remplis du même événement dans un seul véhicule, qui passe par chaque commune.
 * Règle du propriétaire : l'application PROPOSE seulement. Rien ne change sans la validation de l'administrateur.
 * Les réservations, les montants payés et les QR codes restent les mêmes ; seuls le véhicule, le siège et l'heure de passage changent.
 */
class FusionnerDeparts
{
    /** Écart maximum entre deux heures de départ pour proposer de les regrouper. */
    private const ECART_HEURES = 3;

    /** Minutes proposées entre deux arrêts quand leurs heures se touchent. */
    private const MINUTES_ENTRE_ARRETS = 10;

    /**
     * Regroupements possibles parmi les départs peu remplis. Ne modifie rien.
     *
     * @param  Collection<int, Depart>  $peuRemplis
     * @return Collection<int, array{departs: Collection<int, Depart>, cible: Depart, places: int}>
     */
    public function propositions(Collection $peuRemplis): Collection
    {
        if ($peuRemplis->isEmpty()) {
            return collect();
        }
        $attente = Renfort::enAttente()->pluck('depart_id');
        $tous = Depart::with(['evenement', 'vehicule', 'tarifs.zone'])->whereIn('evenement_id', $peuRemplis->pluck('evenement_id'))
            ->where('statut', 'ouvert')->whereNull('parti_at')->where('depart_at', '>', now())->whereNotIn('id', $attente)
            ->where('places_reservees', '>', 0)->orderBy('id')->get();

        return $tous->groupBy(fn (Depart $d) => $d->evenement_id.'|'.$d->depart_at->toDateString())->map(function (Collection $groupe) use ($peuRemplis) {
            [$faibles, $autres] = $groupe->partition(fn (Depart $d) => $peuRemplis->contains('id', $d->id));

            return $this->regrouper($faibles) ?? $this->rattacher($faibles, $autres);
        })->filter()->values();
    }

    /** Le plus de départs peu remplis possible dans un seul de leurs véhicules. */
    private function regrouper(Collection $faibles): ?array
    {
        $grand = $faibles->sortByDesc('places_total')->first();
        if (! $grand) {
            return null;
        }
        $choix = collect([$grand]);
        foreach ($faibles->where('id', '!=', $grand->id)->sortBy('places_reservees') as $d) {
            if ($this->proches($grand, $d) && $choix->sum('places_reservees') + $d->places_reservees <= $grand->places_total) {
                $choix->push($d);
            }
        }

        return $choix->count() < 2 ? null : $this->proposition($choix);
    }

    /** Un seul départ peu rempli : le rattacher à un autre car du même événement qui a la place. */
    private function rattacher(Collection $faibles, Collection $autres): ?array
    {
        foreach ($faibles as $d) {
            $hote = $autres->first(fn (Depart $a) => $this->proches($a, $d) && $a->placesRestantes() >= $d->places_reservees);
            if ($hote) {
                return ['departs' => collect([$hote, $d]), 'cible' => $hote, 'places' => $hote->places_reservees + $d->places_reservees];
            }
        }

        return null;
    }

    private function proposition(Collection $departs): array
    {
        return ['departs' => $departs->values(), 'cible' => $this->vehiculesPossibles($departs)->first(), 'places' => (int) $departs->sum('places_reservees')];
    }

    private function proches(Depart $a, Depart $b): bool
    {
        return abs($a->depart_at->diffInMinutes($b->depart_at)) <= self::ECART_HEURES * 60;
    }

    /** Départs dont le véhicule peut prendre tout le monde, du plus juste au plus grand. */
    public function vehiculesPossibles(Collection $departs): Collection
    {
        return $departs->filter(fn (Depart $d) => $d->places_total >= $departs->sum('places_reservees'))->sortBy('places_total')->values();
    }

    /**
     * Arrêts où des clients attendent, avec une heure proposée : le dernier arrêt garde la sienne, pour arriver à l'heure ;
     * les autres sont avancés si besoin pour laisser le temps de rouler. L'administrateur corrige avant de valider.
     *
     * @return Collection<int, array{zone_id: int, nom: string, personnes: int, heure: string, point_rdv: ?string}>
     */
    public function arrets(Collection $departs): Collection
    {
        $departs = $departs->each->loadMissing('tarifs.zone')->keyBy('id');
        $arrets = $this->enCours($departs->keys()->all())->with('zone')->get()->groupBy('zone_id')->map(function (Collection $r, $zoneId) use ($departs) {
            $passages = $r->map(function (Reservation $x) use ($departs) {
                $t = $departs[$x->depart_id]->tarifs->firstWhere('zone_id', $x->zone_id);

                return ['quand' => $this->passage($departs[$x->depart_id]->depart_at, $t?->heure_ramassage), 'point' => $t?->point_rdv];
            })->sortBy(fn ($p) => $p['quand']->timestamp)->first();

            return ['zone_id' => (int) $zoneId, 'nom' => $r->first()->zone?->nom ?? 'Arrêt', 'personnes' => (int) $r->sum('quantite'), 'quand' => $passages['quand'], 'point_rdv' => $passages['point']];
        })->sortByDesc(fn ($a) => $a['quand']->timestamp)->values();

        $suivant = null;

        return $arrets->map(function (array $a) use (&$suivant) {
            $limite = $suivant?->copy()->subMinutes(self::MINUTES_ENTRE_ARRETS);
            $suivant = $limite && $a['quand']->gt($limite) ? $limite : $a['quand'];

            return ['heure' => $suivant->format('H:i')] + collect($a)->except('quand')->all();
        })->reverse()->values();
    }

    /** Raison qui empêche le regroupement, ou null. */
    public function motifRefus(Collection $departs): ?string
    {
        return match (true) {
            $departs->count() < 2 => 'Choisissez au moins deux départs.',
            $departs->pluck('evenement_id')->unique()->count() > 1 => 'Ces départs ne vont pas au même événement.',
            $departs->map(fn (Depart $d) => $d->depart_at->toDateString())->unique()->count() > 1 => 'Ces départs ne sont pas le même jour.',
            $departs->contains(fn (Depart $d) => $d->statut !== 'ouvert' || $d->parti_at || $d->depart_at->isPast()) => 'Un de ces départs est fermé, annulé ou déjà parti.',
            Renfort::enAttente()->whereIn('depart_id', $departs->pluck('id'))->exists() => 'Un groupe attend un véhicule supplémentaire sur un de ces départs : réglez d’abord son cas.',
            $departs->sum('places_reservees') < 1 => 'Aucun client sur ces départs.',
            $this->vehiculesPossibles($departs)->isEmpty() => 'Aucun de ces véhicules n’a assez de places pour '.$departs->sum('places_reservees').' personnes.',
            default => null,
        };
    }

    /**
     * Applique le regroupement validé par l'administrateur.
     *
     * @param  list<int>  $ids  départs regroupés, celui du véhicule gardé compris
     * @param  array<int, array{heure: string, point_rdv?: ?string}>  $arrets  par zone_id
     * @return Depart le départ gardé
     */
    public function handle(array $ids, int $cibleId, array $arrets, User $admin): Depart
    {
        abort_unless($admin->estAdmin(), 403);

        return DB::transaction(function () use ($ids, $cibleId, $arrets, $admin) {
            $departs = Depart::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
            $departs->load('tarifs.zone', 'evenement', 'vehicule');
            $cible = $departs->firstWhere('id', $cibleId);
            $motif = $departs->count() !== count(array_unique($ids)) || ! $cible ? 'Un de ces départs n’existe plus.' : $this->motifRefus($departs);
            if (! $motif && $cible->places_total < $departs->sum('places_reservees')) {
                $motif = 'Ce véhicule n’a pas assez de places pour tout le monde.';
            }
            $this->refuser($motif);

            $resas = $this->enCours($ids)->with('zone', 'user')->orderBy('id')->lockForUpdate()->get();
            $zones = $resas->pluck('zone_id')->unique();
            $this->refuser($zones->diff(array_keys($arrets))->isNotEmpty() ? 'Une nouvelle réservation vient d’arriver. Fermez cette fenêtre et recommencez.' : null);

            // Heures choisies : l'ordre de passage suit les heures.
            $passages = $zones->mapWithKeys(fn ($z) => [$z => $this->passage($cible->depart_at, $arrets[$z]['heure'] ?? null)])->sortBy(fn (Carbon $q) => $q->timestamp);
            $this->refuser($passages->map->timestamp->unique()->count() < $passages->count() ? 'Deux arrêts ont la même heure : le car ne peut pas être aux deux endroits. Changez une des heures.' : null);
            $this->refuser($passages->first()->isPast() ? 'L’heure du premier arrêt est déjà passée.' : null);

            $avant = $resas->mapWithKeys(fn (Reservation $r) => [$r->id => $this->rendezVous($departs->firstWhere('id', $r->depart_id), (int) $r->zone_id)]);

            // Arrêts du car gardé. Sans événement Eloquent : chaque client reçoit un seul message, plus bas.
            $cible->tarifs()->whereNotIn('zone_id', $zones)->update(['actif' => false]);
            $ordre = 0;
            foreach ($passages as $zone => $quand) {
                $modele = $cible->tarifs->firstWhere('zone_id', $zone)
                    ?? $departs->map(fn (Depart $d) => $d->tarifs->firstWhere('zone_id', $zone))->filter()->first();
                $prix = $modele?->prix ?? (int) $resas->where('zone_id', $zone)->max(fn (Reservation $r) => $r->prix_initial ?: $r->prix_unitaire);
                $ligne = $cible->tarifs->firstWhere('zone_id', $zone) ?? $cible->tarifs()->make(
                    ['zone_id' => $zone, 'prix' => $prix, 'principal' => false, 'actif' => (bool) ($modele?->actif ?? true), 'lat' => $modele?->lat, 'lng' => $modele?->lng]);
                $point = array_key_exists('point_rdv', $arrets[$zone]) ? (trim((string) $arrets[$zone]['point_rdv']) ?: null) : $modele?->point_rdv;
                // Lieu changé : l'ancienne position GPS enverrait les clients au mauvais endroit.
                $lieu = $point !== $modele?->point_rdv ? ['lat' => null, 'lng' => null] : [];
                $ligne->fill(['ordre' => ++$ordre, 'heure_ramassage' => $quand->format('H:i:s'), 'point_rdv' => $point] + $lieu)->saveQuietly();
            }

            $places = app(GererPlaces::class);
            $deplacees = $resas->where('depart_id', '!=', $cible->id);
            foreach ($deplacees as $r) {
                $places->liberer($r);
                $r->billets()->where('statut', BilletStatus::Annule->value)->update(['siege' => null]);
                $billets = $r->billets()->where('statut', '!=', BilletStatus::Annule->value)->orderBy('id')->get();
                $sieges = $billets->isEmpty() ? [] : $places->siegesLibres($cible, $billets->count());
                $billets->each(fn ($b, $i) => $b->update(['depart_id' => $cible->id, 'siege' => $sieges[$i]]));
                $r->update(['depart_id' => $cible->id]);
                $places->bloquer($r);
            }

            $cible->refresh()->load('tarifs.zone', 'evenement', 'vehicule');
            $cible->forceFill(['depart_at' => $passages->first(), 'commune_depart' => $resas->firstWhere('zone_id', $passages->keys()->first())->zone?->nom])->saveQuietly();
            $vides = $departs->where('id', '!=', $cible->id);
            $vides->each(fn (Depart $d) => $d->refresh()->forceFill(['statut' => 'annule', 'annule_at' => now(), 'seuil_evalue_at' => now(), 'places_reservees' => 0])->saveQuietly());

            Audit::noter('depart.fusionne', 'Départs regroupés dans '.($cible->vehicule?->nom ?? 'un seul car').' : '.$cible->places_reservees.'/'.$cible->places_total.' places.', $cible,
                ['departs_vides' => $vides->pluck('id')->all(), 'reservations_deplacees' => $deplacees->pluck('id')->all()], null, $admin);

            DB::afterCommit(function () use ($resas, $deplacees, $avant, $cible) {
                foreach ($resas as $r) {
                    $r = $r->fresh(['user']);
                    $confirmee = $r->statut === ReservationStatus::Payee || $r->jour_j_at;
                    if ($confirmee && ($deplacees->contains('id', $r->id) || $avant[$r->id] !== $this->rendezVous($cible, (int) $r->zone_id))) {
                        rescue(fn () => Notifier::infoTrajet($r, 'Votre nouveau rendez-vous', $this->message($cible, $r)));
                    }
                }
            });

            return $cible;
        }, 3);
    }

    private function message(Depart $d, Reservation $r): string
    {
        $retour = $d->retourTexte();

        return 'votre voyage est maintenu : nous regroupons plusieurs départs dans le même car. Votre rendez-vous : '.$this->rendezVous($d, (int) $r->zone_id).'.'
            .($d->vehicule ? ' Véhicule : '.$d->vehicule->nom.'.' : '').($retour ? ' Retour : '.$retour.'.' : '')
            .' Vos billets QR restent valables et le prix ne change pas.';
    }

    /** « samedi 26 décembre à 17h40, Adjamé (devant la mairie) » */
    private function rendezVous(Depart $d, int $zoneId): string
    {
        $t = $d->tarifs->firstWhere('zone_id', $zoneId);
        $quand = $this->passage($d->depart_at, $t?->heure_ramassage);

        return $quand->locale('fr')->translatedFormat('l j F à H\hi').', '.$t?->zone?->nom.($t?->point_rdv ? ' ('.$t->point_rdv.')' : '');
    }

    /** Heure de passage avec sa date : au plus près du départ, même si le trajet passe minuit. */
    private function passage(Carbon $depart, ?string $heure): Carbon
    {
        if (blank($heure)) {
            return $depart->copy();
        }
        $quand = $depart->copy()->setTimeFromTimeString(substr($heure, 0, 5));
        $ecart = $depart->diffInMinutes($quand, false);

        return $ecart < -720 ? $quand->addDay() : ($ecart > 720 ? $quand->subDay() : $quand);
    }

    private function enCours(array $ids): \Illuminate\Database\Eloquent\Builder
    {
        return Reservation::query()->whereIn('depart_id', $ids)
            ->whereIn('statut', [ReservationStatus::APayer->value, ReservationStatus::EnVerification->value, ReservationStatus::Payee->value]);
    }

    private function refuser(?string $motif): void
    {
        if ($motif) {
            throw ValidationException::withMessages(['fusion' => $motif]);
        }
    }
}
