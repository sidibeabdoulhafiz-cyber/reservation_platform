@props(['vehicule', 'chauffeur' => null])
{{-- Carte véhicule fixe (image 3D rendue une fois, aucune interaction) : couleur, plaque, places. --}}
@if ($vehicule)
    @once
        <script type="importmap">{"imports":{"three":"{{ asset('vendor/three/three.module.min.js') }}"}}</script>
        <script type="module" src="{{ asset('js/vehicule-3d.js') }}?v={{ @filemtime(public_path('js/vehicule-3d.js')) }}"></script>
        <style>
            .veh-carte{display:flex;align-items:center;gap:12px;padding:10px 12px;margin:12px 0;border-radius:16px;background:#f5f7fa;border:1px solid #e6ebf2}
            .veh-carte img{width:120px;height:75px;object-fit:contain;flex:none}
            .veh-carte img.veh-photo{object-fit:cover;border-radius:12px;background:#e6ebf2}
            .veh-carte div{display:grid;gap:3px;min-width:0;font-size:14px}
            .veh-plaque{justify-self:start;font:700 13px ui-monospace,monospace;letter-spacing:.08em;padding:2px 8px;border:2px solid #111;border-radius:5px;background:#fff}
            .veh-pastille{display:inline-block;width:11px;height:11px;border-radius:50%;border:1px solid rgba(0,0,0,.2);vertical-align:-1px}
        </style>
    @endonce
    <div class="veh-carte" wire:ignore>
        @if ($photo = $vehicule->photoUrl())
            <img src="{{ $photo }}" class="veh-photo" alt="Photo du véhicule {{ $vehicule->nom }}" width="120" height="75" loading="lazy" decoding="async">
        @else
            <img data-vehicule-img data-couleur="{{ $vehicule->couleurSure() }}" data-modele="{{ $vehicule->modele3dUrl() }}" alt="Véhicule {{ $vehicule->couleurNom() }}" width="120" height="75" loading="lazy">
        @endif
        <div>
            <b>{{ $vehicule->nom }}</b>
            <span><span class="veh-pastille" style="background: {{ $vehicule->couleurSure() }}"></span> {{ ucfirst($vehicule->couleurNom()) }} · {{ $vehicule->capacite }} places</span>
            @if ($vehicule->immatriculation)<span class="veh-plaque">{{ $vehicule->immatriculation }}</span>@endif
            @if ($vehicule->description)<small style="color:#5b6573">{{ $vehicule->description }}</small>@endif
        </div>
    </div>
@endif
