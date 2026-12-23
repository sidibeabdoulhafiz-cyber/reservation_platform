@php
    // Un administrateur connecté voit aussi ses essais, à la place exacte où le public voit les avis.
    $admin = auth()->user()?->role === 'admin';
    $avis = \App\Models\Avis::query()->when($admin, fn ($q) => $q->publies(), fn ($q) => $q->publics())->with(['user', 'evenement:id,titre'])->latest('publie_at')->limit(24)->get();
    // Chaque moitié du ruban doit dépasser la largeur d'un grand écran, sinon un vide apparaît.
    $fois = $avis->isEmpty() ? 0 : (int) ceil(8 / $avis->count());
    $defile = $avis->count() >= 3;
    $tour = $defile ? $fois * 2 : 1;
@endphp
{{-- Avis choisis par l'administrateur : ils avancent de la gauche vers la droite, comme des voitures sur la route. --}}
@if ($avis->isNotEmpty())
    <section class="bleed avis-bande" aria-labelledby="titre-avis" wire:ignore x-data="{ pause: false }">
        <div class="in avis-bande-tete">
            <div>
                <h2 id="titre-avis" class="sec-title">Ils ont voyagé avec nous</h2>
                <p>Des avis laissés par nos passagers après leur trajet, choisis par notre équipe.</p>
            </div>
            @if ($defile)
                <button type="button" class="avis-pause" x-on:click="pause = !pause" :aria-pressed="pause" x-text="pause ? 'Reprendre' : 'Mettre en pause'">Mettre en pause</button>
            @endif
        </div>
        <div @class(['avis-route', 'defile' => $defile]) :class="{ arret: pause }" @if ($defile) tabindex="0" role="region" aria-label="Avis des passagers" @endif>
            <div class="avis-ruban" style="--duree: {{ $avis->count() * $fois * 6 }}s">
                @for ($t = 0; $t < $tour; $t++)
                    <ul @if ($t) aria-hidden="true" class="copie" @endif>
                        @foreach ($avis as $a)
                            <li>
                                @if ($photo = $a->photoUrl())
                                    <img class="avis-tete" src="{{ $photo }}" alt="" width="46" height="46" loading="lazy" decoding="async">
                                @else
                                    <span class="avis-tete" aria-hidden="true">{{ $a->initiales() }}</span>
                                @endif
                                <div>
                                    <p class="avis-qui"><b>{{ $a->nomPublic() }}</b>
                                        <span role="img" aria-label="{{ $a->note }} étoiles sur 5">@for ($i = 1; $i <= 5; $i++)<x-etoile :pleine="$i <= $a->note" size="14" />@endfor</span></p>
                                    @if ($a->texte)<p class="avis-dit">{{ $a->texte }}</p>@endif
                                    <small>@if ($admin && $a->estEssai())<b class="avis-essai">Essai, visible par vous seul</b> · @endif{{ $a->evenement?->titre }}</small>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endfor
            </div>
        </div>
    </section>
    <style>
        .avis-bande { padding: 64px 0 20px; overflow: hidden; }
        .avis-bande-tete { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; }
        .avis-bande-tete .sec-title { margin-bottom: 6px; }
        .avis-bande-tete p { margin: 0; color: var(--muted); }
        .avis-pause { background: none; border: 1.5px solid var(--line-strong); border-radius: 99px; min-height: 40px; padding: 6px 16px; font: inherit; font-size: 14px; font-weight: 600; color: var(--brand); cursor: pointer; }
        .avis-route { padding: 22px 0 18px; }
        .avis-ruban { display: flex; width: max-content; }
        .avis-ruban ul { list-style: none; display: flex; margin: 0; padding: 0; }
        .avis-ruban li { display: flex; gap: 12px; width: 300px; margin-right: 14px; padding: 14px 16px; background: #fff; border: 1px solid var(--line); border-radius: 18px; }
        .avis-ruban li > div { min-width: 0; }
        .avis-tete { flex: none; width: 46px; height: 46px; border-radius: 50%; object-fit: cover; display: grid; place-items: center; background: var(--brand); color: #fff; font-weight: 800; font-size: 15px; letter-spacing: .02em; border: 2px solid var(--accent); }
        .avis-ruban li:nth-child(even) span.avis-tete { background: var(--accent-soft); color: var(--brand); }
        .avis-qui { display: flex; align-items: center; gap: 8px; margin: 0; line-height: 1.3; }
        .avis-qui b { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .avis-qui span { flex: none; display: inline-flex; }
        .avis-dit { margin: 4px 0 2px; font-size: 14.5px; line-height: 1.4; display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden; overflow-wrap: anywhere; }
        .avis-essai { color: var(--brand); }
        .avis-ruban small { display: block; color: var(--muted); font-size: 12.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .avis-route:not(.defile) .avis-ruban { width: auto; justify-content: center; padding: 0 16px; }
        .avis-route:not(.defile) .avis-ruban ul { flex-wrap: wrap; justify-content: center; row-gap: 14px; }
        .avis-route:not(.defile) .avis-ruban li { margin: 0 7px; }
        .avis-route.defile { overflow: hidden; -webkit-mask-image: linear-gradient(90deg, transparent, #000 7%, #000 93%, transparent); mask-image: linear-gradient(90deg, transparent, #000 7%, #000 93%, transparent); }
        .avis-route.defile .avis-ruban { animation: avis-roule var(--duree) linear infinite; will-change: transform; }
        .avis-route.defile:hover .avis-ruban, .avis-route.defile:focus-visible .avis-ruban, .avis-route.arret .avis-ruban { animation-play-state: paused; }
        @keyframes avis-roule { from { transform: translateX(-50%); } to { transform: translateX(0); } }
        @media (max-width: 560px) { .avis-bande { padding-top: 48px; } .avis-ruban li { width: 262px; padding: 12px 14px; } }
        /* Animations réduites sur l'appareil : on fait glisser les avis au doigt. */
        @media (prefers-reduced-motion: reduce) {
            .avis-pause, .avis-ruban .copie { display: none; }
            .avis-route.defile { overflow-x: auto; -webkit-mask-image: none; mask-image: none; padding-left: 16px; }
            .avis-route.defile .avis-ruban { animation: none; }
        }
    </style>
@endif
