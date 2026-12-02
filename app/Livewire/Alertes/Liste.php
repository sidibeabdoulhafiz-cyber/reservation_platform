<?php

namespace App\Livewire\Alertes;

use App\Models\Alerte;
use App\Support\Alertes;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.site')]
#[Title('Alertes')]
class Liste extends Component
{
    public function toutLire(): void
    {
        Alerte::where('user_id', Auth::id())->whereNull('lu_at')->update(['lu_at' => now()]);
    }

    public function basculer(): void
    {
        $u = Auth::user();
        $u->update(['alertes_actives' => ! $u->alertes_actives]);
    }

    public function render()
    {
        return view('livewire.alertes.liste', [
            'alertes' => Alerte::where('user_id', Auth::id())->latest()->limit(50)->get(),
            'actives' => (bool) Auth::user()->alertes_actives,
            'globalActif' => Alertes::actives(),
            'pushDispo' => Alertes::pushDisponible(),
            'clePublique' => config('cotatrans.vapid.public'),
        ]);
    }
}
