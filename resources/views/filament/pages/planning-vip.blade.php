<x-filament-panels::page>
    @php
        $jours = $this->jours();
        $debut = $this->debut();
        $couleurs = ['warning' => '#b45309', 'info' => '#1d4ed8', 'success' => '#12805c', 'gray' => '#6b7280', 'danger' => '#b91c1c'];
    @endphp
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;justify-content:space-between">
        <div style="display:flex;gap:8px">
            <x-filament::button color="gray" icon="heroicon-m-chevron-left" wire:click="decaler(-1)">Semaine précédente</x-filament::button>
            <x-filament::button color="gray" wire:click="aujourdhui">Cette semaine</x-filament::button>
            <x-filament::button color="gray" icon="heroicon-m-chevron-right" icon-position="after" wire:click="decaler(1)">Semaine suivante</x-filament::button>
        </div>
        <strong>Du {{ $debut->locale('fr')->translatedFormat('j F') }} au {{ $debut->copy()->addDays(6)->locale('fr')->translatedFormat('j F Y') }}</strong>
    </div>
    <p style="margin:0;color:#6b7280;font-size:14px">Courses privées (à gauche, en couleur) et départs en car qui mobilisent un véhicule (en gris) : un même véhicule ou chauffeur ne peut pas être affecté à deux créneaux qui se chevauchent.</p>

    <div style="display:grid;gap:12px;grid-template-columns:repeat(auto-fill,minmax(230px,1fr))">
        @foreach ($jours as $j)
            @php $estAujourdhui = $j['date']->isToday(); @endphp
            <section style="border:1px solid {{ $estAujourdhui ? '#FB7212' : '#e5e7eb' }};border-radius:12px;padding:12px;background:#fff">
                <h3 style="margin:0 0 8px;font-weight:700;text-transform:capitalize;color:{{ $estAujourdhui ? '#c2410c' : '#0e2a47' }}">{{ $j['date']->locale('fr')->translatedFormat('l j') }}</h3>
                @forelse ($j['vip'] as $v)
                    @php $c = $couleurs[$v->statut->getColor()] ?? '#6b7280'; @endphp
                    <div style="border-left:4px solid {{ $c }};background:#f9fafb;border-radius:8px;padding:8px 10px;margin-bottom:8px;font-size:13.5px">
                        <div style="display:flex;justify-content:space-between;gap:6px"><b>{{ $v->depart_at->format('H:i') }}{{ $v->retour_at ? '–'.$v->retour_at->format('H:i') : '' }}</b><span style="color:{{ $c }};font-weight:600">{{ $v->statut->getLabel() }}</span></div>
                        <div>{{ $v->commune_depart }} → {{ \Illuminate\Support\Str::limit($v->destination, 32) }}</div>
                        <div style="color:#6b7280">{{ $v->ref }} · {{ $v->categorie?->nom }} · {{ $v->nb_personnes }} pers.</div>
                        <div style="color:{{ $v->vehicule ? '#12805c' : '#b91c1c' }}">{{ $v->vehicule ? $v->vehicule->nom.($v->conducteur ? ' · '.$v->conducteur->name : ' · chauffeur à affecter') : 'Véhicule à affecter' }}</div>
                    </div>
                @empty
                    <p style="margin:0 0 8px;color:#9ca3af;font-size:13px">Aucune course privée</p>
                @endforelse
                @foreach ($j['departs'] as $d)
                    <div style="border-left:4px solid #cbd5e1;border-radius:8px;padding:6px 10px;margin-bottom:6px;font-size:12.5px;color:#4b5563">
                        <b>{{ $d->depart_at->format('H:i') }}{{ $d->retour_at ? '–'.$d->retour_at->format('H:i') : '' }}</b> · Car {{ $d->nom }} · {{ $d->vehicule?->nom }}{{ $d->conducteur ? ' · '.$d->conducteur->name : '' }}
                    </div>
                @endforeach
            </section>
        @endforeach
    </div>
</x-filament-panels::page>
