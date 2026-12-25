<x-filament-panels::page>
    @php $f = fn ($n) => number_format($n, 0, ',', ' ').' F'; @endphp
    <style>
        .cpt { max-width: 640px; } .cpt dl { margin: 0; }
        .cpt dl > div { display: flex; justify-content: space-between; gap: 16px; padding: 9px 0; border-top: 1px solid rgba(128,128,128,.22); }
        .cpt dl > div:first-child { border-top: 0; } .cpt dd { margin: 0; font-weight: 600; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .cpt .sous { padding-left: 18px; font-size: .92rem; opacity: .8; }
        .cpt .tot { border-top: 2px solid currentColor; font-size: 1.15rem; font-weight: 700; }
    </style>
    <div style="max-width:260px">
        <x-filament::input.wrapper><x-filament::input.select wire:model.live="mois" aria-label="Mois">
            @foreach ($choix as $v => $nom)<option value="{{ $v === now()->format('Y-m') ? '' : $v }}" @selected($v === $actuel)>{{ $nom }}</option>@endforeach
        </x-filament::input.select></x-filament::input.wrapper>
    </div>
    @if ($r['aClasser'])<p style="margin:0;font-weight:600">{{ $r['aClasser'] }} sortie{{ $r['aClasser'] > 1 ? 's' : '' }} encore à classer : le résultat n’en tient pas compte.</p>@endif
    <x-filament::section class="cpt" heading="Résultat du mois">
        <dl>
            <div><dt>Encaissé (paiements des clients)</dt><dd>{{ $f($r['encaisse']) }}</dd></div>
            <div><dt>Frais SasPay (estimés)</dt><dd>− {{ $f($r['frais']) }}</dd></div>
            <div><dt>Remboursé aux clients</dt><dd>− {{ $f($r['rembourse']) }}</dd></div>
            <div><dt>Dépenses</dt><dd>− {{ $f($r['depenses']) }}</dd></div>
            @foreach ($r['parDepense'] as $c => $m)<div class="sous"><dt>{{ \App\Models\SortieArgent::DEPENSES[$c] }}</dt><dd>{{ $f($m) }}</dd></div>@endforeach
            <div class="tot"><dt>Résultat</dt><dd>{{ $f($r['resultat']) }}</dd></div>
            <div><dt>Déjà retiré pour vous</dt><dd>{{ $f($r['benefice']) }}</dd></div>
            @if ($r['especes'])<div><dt>Gardé en espèces, pas encore dépensé</dt><dd>{{ $f($r['especes']) }}</dd></div>@endif
        </dl>
        <p style="margin:12px 0 0;font-size:.87rem;opacity:.75">Résumé pour vous aider, sans valeur de comptabilité officielle. Les frais de retrait ne sont pas comptés. Un mois peut différer du solde SasPay, qui garde l’argent des mois d’avant.</p>
    </x-filament::section>
    {{ $this->table }}
</x-filament-panels::page>
