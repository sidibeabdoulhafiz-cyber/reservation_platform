<?php

namespace App\Livewire\Controle;

use App\Models\MessageVoyage;
use App\Models\Reservation;
use App\Support\Discussion;
use App\Support\Presence;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;

/** Les discussions de l'agent de bord, départ par départ : les nouveaux messages en haut, comme une messagerie. */
#[Layout('components.layouts.site')]
#[Title('Discussions')]
class Discussions extends MesPassagers
{
    public string $texte = '';

    public ?string $info = null;

    /** @return Collection<int, array> */
    #[Computed]
    public function conversations(): Collection
    {
        $d = $this->depart;
        if (! $d) {
            return collect();
        }
        $resas = Reservation::where('depart_id', $d->id)->attendues()->dansLeVehicule()->whereNotNull('user_id')
            ->with(['user:id,name,tel', 'zone:id,nom'])->orderBy('id')->get()->groupBy('user_id');
        $derniers = MessageVoyage::with('client:id,name,tel')->whereIn('id', MessageVoyage::where('depart_id', $d->id)->groupBy('client_id')->selectRaw('max(id)'))->get()->keyBy('client_id');
        $nonLus = MessageVoyage::where('depart_id', $d->id)->where('de_client', true)->whereNull('lu_at')->groupBy('client_id')->selectRaw('client_id, count(*) as n')->pluck('n', 'client_id');

        $ids = $resas->keys()->merge($derniers->keys())->unique();
        $enLigne = Presence::enLigne($ids->map(fn ($id) => (int) $id)->values()->all());

        return $ids->map(function ($id) use ($d, $resas, $derniers, $nonLus, $enLigne) {
            $r = $resas->get($id);
            $m = $derniers->get($id);

            return [
                'id' => (int) $id,
                'nom' => $r?->first()->user?->name ?? $m?->client?->name ?? 'Client',
                'tel' => trim((string) ($r?->first()->user?->tel ?? $m?->client?->tel)),
                'detail' => $r ? 'Monte à '.$r->unique('zone_id')->map(fn ($x) => $d->ramassage((int) $x->zone_id, $x->zone?->nom))->implode(' et ').' · '.$r->sum('quantite').' place'.($r->sum('quantite') > 1 ? 's' : '') : 'N’est plus sur ce départ',
                'apercu' => $m ? ($m->de_client ? '' : 'Vous : ').\Illuminate\Support\Str::limit((string) preg_replace('/\s+/u', ' ', $m->texte), 70) : null,
                'quand' => $m ? ($m->created_at->isToday() ? $m->created_at->format('H:i') : $m->created_at->format('d/m')) : null,
                'enLigne' => in_array((int) $id, $enLigne, true),
                'dernier' => (int) $m?->id,
                'nonLus' => (int) ($nonLus[$id] ?? 0),
            ];
        })->sortBy([['dernier', 'desc'], ['nom', 'asc']])->values();
    }

    public function envoyerATous(): void
    {
        $d = $this->depart;
        abort_unless($d && Discussion::estAgent(Auth::user(), $d), 403);
        $this->texte = Discussion::propre($this->texte);
        $this->validate(['texte' => ['required', 'string', 'max:'.Discussion::LONGUEUR]], ['texte.required' => 'Écrivez votre message.', 'texte.max' => 'Message trop long.']);
        if (! Discussion::ouverte($d) || ! RateLimiter::attempt('chat-tous:'.Auth::id(), 5, fn () => true, 300)) {
            $this->addError('texte', Discussion::ouverte($d) ? 'Trop de messages à tous. Attendez quelques minutes.' : 'Les discussions de ce départ sont terminées.');

            return;
        }
        $n = Discussion::envoyerATous($d, Auth::user(), $this->texte);
        $this->reset('texte');
        $this->info = $n ? 'Message envoyé à '.$n.' client'.($n > 1 ? 's' : '').'.' : 'Aucun client sur ce départ pour le moment.';
        unset($this->conversations);
        $this->dispatch('a-tous-envoye');
    }

    public function render()
    {
        abort_unless(Auth::user()?->peutScanner() && Discussion::active(), 403);

        return view('livewire.controle.discussions');
    }
}
