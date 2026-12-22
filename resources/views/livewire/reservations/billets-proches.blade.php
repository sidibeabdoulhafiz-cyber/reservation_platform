{{-- Billets achetés pour d'autres personnes : une ligne par personne, repliée, que le client peut masquer. --}}
@php $n = $proches->count(); @endphp
@if ($r->proches_masques_at)
    <p class="noprint" style="text-align:center;margin:18px 0">
        <button type="button" class="linklike" wire:click="basculerProches"><x-ico name="users" size="16" style="vertical-align:-3px" /> Afficher {{ $n > 1 ? 'les '.$n.' billets' : 'le billet' }} de mes proches</button>
    </p>
@else
    <section class="panel proches noprint" aria-labelledby="titre-proches">
        <div class="proches-tete">
            <h3 id="titre-proches">{{ $n > 1 ? 'Billets de vos proches ('.$n.')' : 'Billet de votre proche' }}</h3>
            <button type="button" class="linklike" wire:click="basculerProches">Masquer</button>
        </div>
        <p class="hint" style="margin:0 0 6px">Envoyez à chacun son billet. Chaque QR code est différent et ne sert qu’à une personne.</p>
        <ul>
            @foreach ($proches as $billet)
                <li wire:key="p-{{ $billet->id }}">
                    <div class="proche-nom"><b>{{ $billet->nom_passager }}</b><small>@if ($billet->siege)Siège {{ $billet->siege }} · @endif<span class="mono">{{ $billet->numero }}</span></small></div>
                    <x-partage-billet :billet="$billet" />
                    <details wire:ignore.self>
                        <summary>Voir le QR code</summary>
                        <x-billet :billet="$billet" :reservation="$r" />
                    </details>
                </li>
            @endforeach
        </ul>
    </section>
@endif
<style>
    .proches { margin-top: 20px; }
    .proches-tete { display: flex; justify-content: space-between; align-items: center; gap: 12px; }
    .proches-tete h3 { margin: 0; }
    .proches ul { list-style: none; margin: 0; padding: 0; }
    .proches li { display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px; padding: 16px 0; border-top: 1px solid var(--line); }
    .proches li:first-child { border-top: 0; }
    .proche-nom b, .proche-nom small { display: block; overflow-wrap: anywhere; }
    .proche-nom small { color: var(--muted); font-size: 13px; }
    .proches details summary { cursor: pointer; color: var(--brand); font-weight: 600; min-height: 32px; }
    .proches details[open] summary { margin-bottom: 10px; }
    .partage-billet { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; }
    .partage-billet .hint { flex-basis: 100%; margin: 0; }
    @media (min-width: 640px) { .proches li { grid-template-columns: minmax(0, 1fr) auto; } .proches details { grid-column: 1 / -1; } }
</style>
