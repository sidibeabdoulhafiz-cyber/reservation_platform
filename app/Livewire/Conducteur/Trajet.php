<?php

namespace App\Livewire\Conducteur;

use App\Actions\Departs\SuivreApproche;
use App\Models\Depart;
use App\Models\Reservation;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.site')]
#[Title('Mon trajet')]
class Trajet extends Component
{
    public Depart $depart;

    public function mount(Depart $depart): void
    {
        $user = Auth::user();
        abort_unless($user?->estConducteur() && $depart->conducteur_id === $user->id, 403);
        $this->depart = $depart->load(['evenement', 'vehicule', 'tarifs.zone']);
    }

    /** Aucun montant ici : uniquement des nombres de places. */
    public function stats(): array
    {
        $payees = Reservation::where('depart_id', $this->depart->id)->attendues()->dansLeVehicule();
        $parZone = (clone $payees)->selectRaw('zone_id, sum(quantite) as n')->groupBy('zone_id')->pluck('n', 'zone_id');

        return [
            'vendues' => (int) (clone $payees)->sum('quantite'),
            'total' => (int) $this->depart->places_total,
            'parZone' => $parZone,
        ];
    }

    public function parti(): void
    {
        $this->agir('parti_at', 'conducteur.parti', 'Le véhicule est parti', 'votre véhicule vient de quitter le départ. Soyez prêt au point de ramassage indiqué sur votre billet.');
    }

    public function arrive(): void
    {
        if ($this->depart->fresh()->parti_at === null) {
            return; // on ne peut pas arriver sans être parti
        }
        $this->agir('arrive_at', 'conducteur.arrive', 'Le véhicule est arrivé', 'votre véhicule est arrivé à destination. Bon événement !');
    }

    /**
     * Position GPS envoyée par le téléphone du conducteur pendant le trajet (entre « Je suis parti » et « Arrivé »).
     * Seule la dernière position est gardée ; elle n'est visible que des passagers payés de ce départ.
     */
    public function position(mixed $lat, mixed $lng): void
    {
        abort_unless($this->depart->conducteur_id === Auth::id(), 403);
        if (! is_numeric($lat) || ! is_numeric($lng) || abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            return;
        }
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts('pos-depart:'.$this->depart->id, 12)) {
            return;   // au plus 12 positions par minute
        }
        \Illuminate\Support\Facades\RateLimiter::hit('pos-depart:'.$this->depart->id, 60);

        $d = Depart::whereKey($this->depart->id)->first();
        if (! $d || ! $d->enRoute()) {
            return;
        }
        $d->forceFill(['pos_lat' => round((float) $lat, 7), 'pos_lng' => round((float) $lng, 7), 'pos_at' => now()])->saveQuietly();
        // Après la réponse au conducteur : son téléphone n'attend pas l'envoi des notifications.
        $id = $d->id;
        defer(fn () => app(SuivreApproche::class)->handle($id), 'approche-'.$id);
    }

    private function agir(string $colonne, string $action, string $titre, string $texte): void
    {
        abort_unless($this->depart->conducteur_id === Auth::id(), 403);

        // Un double clic ne doit pas prévenir deux fois les passagers.
        $verrou = Cache::lock("conducteur-{$colonne}:{$this->depart->id}", 10);
        if (! $verrou->get()) {
            return;
        }
        try {
            $d = Depart::whereKey($this->depart->id)->firstOrFail();
            if ($d->{$colonne} !== null || $d->statut === 'annule') {
                return;
            }
            if ($colonne === 'parti_at') {
                $d->tarifs()->update(['car_passe_at' => null]);
            }
            $d->forceFill($colonne === 'arrive_at' ? [$colonne => now(), 'pos_lat' => null, 'pos_lng' => null, 'pos_at' => null] : [$colonne => now()])->save();
            Audit::noter($action, "{$titre} : départ {$d->id}", $d);

            Reservation::with('user')->where('depart_id', $d->id)->attendues()->dansLeVehicule()->get()
                ->each(fn (Reservation $r) => Notifier::infoTrajet($r, $titre, $texte, [
                    'url' => route('trajet', ['r' => $r->ref]), 'tag' => 'car-'.$d->id.'-'.$r->zone_id, 'fixe' => $colonne === 'parti_at',
                ]));
            $this->depart = $d->load(['evenement', 'vehicule', 'tarifs.zone']);
        } finally {
            $verrou->release();
        }
    }

    public function render()
    {
        return view('livewire.conducteur.trajet', ['s' => $this->stats()]);
    }
}
