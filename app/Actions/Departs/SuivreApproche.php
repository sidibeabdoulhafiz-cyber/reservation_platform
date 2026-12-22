<?php

namespace App\Actions\Departs;

use App\Models\Depart;
use App\Models\DepartZone;
use App\Models\Reservation;
use App\Support\Alertes;
use App\Support\Approche;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * À chaque position du conducteur : met à jour, chez les passagers qui attendent, UNE notification qui reste à l'écran
 * (« Votre car arrive dans 4 min »). Elle sonne au début du suivi, à 10, 5 et 2 min, puis à l'arrivée ; sinon elle change sans bruit.
 */
class SuivreApproche
{
    private const PALIERS = [2, 5, 10];

    /** @return list<array> notifications préparées (utile aux tests) */
    public function handle(int $departId): array
    {
        $verrou = Cache::lock('approche:'.$departId, 60);
        if (! $verrou->get()) {
            return [];   // l'envoi précédent n'est pas fini : la prochaine position suffira
        }
        try {
            $d = Depart::with(['tarifs.zone', 'vehicule', 'evenement'])->find($departId);
            if (! $d?->positionRecente()) {
                return [];
            }
            $parZone = Reservation::with('user')->where('depart_id', $d->id)->attendues()->dansLeVehicule()
                ->whereDoesntHave('billets', fn ($q) => $q->whereNotNull('aller_scanne_at'))->get()->groupBy('zone_id');
            $envois = [];
            foreach ($d->tarifs as $arret) {
                $a = Approche::pour($d, $arret, $parZone->keys());
                if ($a) {
                    array_push($envois, ...$this->arret($d, $arret, $a, $parZone->get($arret->zone_id, collect())));
                }
            }
            Alertes::pousser($envois);

            return $envois;
        } finally {
            $verrou->release();
        }
    }

    private function arret(Depart $d, DepartZone $arret, array $a, Collection $reservations): array
    {
        $cle = "approche:{$d->id}:{$arret->zone_id}";
        $avant = Cache::get($cle);
        $nom = $arret->point_rdv ?: ($arret->zone?->nom ?? 'votre arrêt');
        $v = $d->vehicule;
        $car = $v ? 'Car '.mb_strtolower($v->couleurNom()).($v->immatriculation ? ' · '.$v->immatriculation : '') : 'Car CotaTrans';

        if ($a['etat'] === 'sur_place') {
            if ($arret->car_passe_at) {
                return [];
            }
            $arret->forceFill(['car_passe_at' => now()])->saveQuietly();
            Cache::put($cle, ['etat' => 'sur_place'], now()->addHours(12));
            $texte = 'Montez maintenant, le car n’attend pas les retardataires. '.$car.' · '.$nom.'. Préparez votre QR code.';

            return $this->envois($d, $reservations, '🚌 Votre car est là !', $texte, true, true, 10);
        }

        if ($a['etat'] === 'passe') {
            if (($avant['etat'] ?? null) !== 'sur_place') {
                return [];
            }
            Cache::put($cle, ['etat' => 'passe'], now()->addHours(12));

            return $this->envois($d, $reservations, 'Votre car a quitté votre arrêt', 'Il a quitté '.$nom.' à '.now()->format('H\hi').'.', false, false);
        }

        $palier = collect(self::PALIERS)->first(fn (int $p) => $a['minutes'] <= $p);
        $sonne = $avant === null || ($palier !== null && ($avant['palier'] === null || $palier < $avant['palier']));
        $pas = $a['minutes'] <= 15 ? 1 : 5;
        if (! $sonne && abs($avant['minutes'] - $a['minutes']) < $pas && $avant['at'] > now()->subSeconds(60)->getTimestamp()) {
            return [];
        }
        $max = max($avant['max'] ?? 0, $a['km']);
        Cache::put($cle, [
            'etat' => 'approche', 'minutes' => $a['minutes'], 'at' => now()->getTimestamp(), 'max' => $max,
            'palier' => $palier === null ? ($avant['palier'] ?? null) : min($palier, $avant['palier'] ?? $palier),
        ], now()->addHours(12));

        $pleins = min(9, max(1, (int) round((1 - $a['km'] / max($max, 0.01)) * 10)));
        $texte = str_repeat('▰', $pleins).str_repeat('▱', 10 - $pleins).' '.Approche::distance($a['km'])."\n"
            .($a['minutes'] <= 5 ? 'Soyez déjà à ' : 'Rendez-vous : ').$nom.' · '.$car."\nMis à jour à ".now()->format('H\hi');

        return $this->envois($d, $reservations, '🚌 Votre car arrive dans '.$a['minutes'].' min', $texte, $sonne, true, $pleins);
    }

    private function envois(Depart $d, Collection $reservations, string $titre, string $texte, bool $sonne, bool $fixe, ?int $avancee = null): array
    {
        return $reservations->filter(fn (Reservation $r) => $r->user)->unique('user_id')->map(fn (Reservation $r) => [
            'user' => $r->user, 'titre' => $titre, 'texte' => $texte, 'url' => route('trajet', ['r' => $r->ref]),
            'tag' => 'car-'.$d->id.'-'.$r->zone_id,   // un suivi par arrêt : le client a pu réserver pour un proche ailleurs
            'fixe' => $fixe, 'sonne' => $sonne, 'ttl' => 180,
            // Image du car qui avance vers l'arrêt (1 à 10), déjà prête sur le serveur.
            'image' => $avancee ? '/images/suivi/'.$avancee.'.png' : null, 'bouton' => 'Voir le car sur la carte',
        ])->values()->all();
    }
}
