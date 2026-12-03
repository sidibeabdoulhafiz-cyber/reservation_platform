@props(['vehicule'])
@if ($vehicule)
    @once
        <script type="importmap">{"imports":{"three":"{{ asset('vendor/three/three.module.min.js') }}"}}</script>
        <style>
            .v3d{border-radius:18px;overflow:hidden;background:radial-gradient(circle at 50% 30%,#fff,#eef1f6);border:1px solid #e3e7ee;margin:12px 0}
            .v3d-scene{position:relative;min-height:220px;touch-action:none}
            .v3d-scene canvas{display:block}
            .v3d-lancer{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;width:100%;min-height:220px;border:0;background:transparent;font:inherit;font-weight:700;cursor:pointer;color:#0E2A47}
            .v3d-info{display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center;padding:10px 14px;font-size:14px;background:#fff;border-top:1px solid #e3e7ee}
            .v3d-badge{background:#0E2A47;color:#fff;border-radius:99px;padding:2px 10px;font-size:12px}
            .v3d-badge.vip{background:#b8860b}
            .v3d.erreur .v3d-scene::after{content:"Vue 3D indisponible sur cet appareil";display:block;padding:20px;text-align:center}
        </style>
        <script type="module" src="{{ asset('js/vehicule-3d.js') }}?v={{ @filemtime(public_path('js/vehicule-3d.js')) }}"></script>
    @endonce
    <figure class="v3d" data-vehicule-3d data-categorie="{{ $vehicule->categorie ?? 'standard' }}" data-couleur="{{ $vehicule->couleurSure() }}" data-modele="{{ $vehicule->modele3dUrl() }}" wire:ignore>
        <div class="v3d-scene">
            <button type="button" class="v3d-lancer"><x-ico name="bus" size="34" /> Voir le véhicule en 3D<small style="font-weight:400">Tournez-le avec le doigt</small></button>
        </div>
        <figcaption class="v3d-info">
            <strong>{{ $vehicule->nom }}</strong>
            <span @class(['v3d-badge', 'vip' => $vehicule->categorie === 'vip'])>{{ $vehicule->categorieLibelle() }}</span>
            <span>{{ $vehicule->capacite }} places</span>
            @if ($vehicule->description)<span style="flex-basis:100%;color:#555">{{ $vehicule->description }}</span>@endif
        </figcaption>
    </figure>
@endif
