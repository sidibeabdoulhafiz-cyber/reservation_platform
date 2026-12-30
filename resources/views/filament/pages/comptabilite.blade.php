<x-filament-panels::page>
    @php
        $f = fn ($n) => ($n < 0 ? '− ' : '').number_format(abs($n), 0, ',', ' ').' F';
        $avant = $historique[1];
        $ecart = $r['resultat'] - $avant['resultat'];
    @endphp
    <style>
        .cpt-g { display: grid; gap: 24px; } .cpt-g > * { min-width: 0; }
        @media (min-width: 1024px) { .cpt-g { grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: start; } }
        .cpt dl, .cpt p { margin: 0; }
        .cpt dl > div { display: flex; justify-content: space-between; align-items: baseline; gap: 16px; padding: 10px 0; border-top: 1px solid rgba(128,128,128,.22); }
        .cpt dl > div:first-child { border-top: 0; } .cpt dt { min-width: 0; overflow-wrap: anywhere; } .cpt dd { margin: 0; font-weight: 600; white-space: nowrap; font-variant-numeric: tabular-nums; text-align: right; }
        .cpt dt small, .cpt dd small { display: block; font-size: .82rem; font-weight: 400; opacity: .75; }
        .cpt .sous { padding-left: 18px; font-size: .92rem; opacity: .8; }
        .cpt .tot { border-top: 2px solid currentColor; font-size: 1.15rem; font-weight: 700; }
        .cpt .gros { font-size: clamp(2rem, 9vw, 2.75rem); line-height: 1.1; font-weight: 800; letter-spacing: -.02em; font-variant-numeric: tabular-nums; }
        .cpt .aide { margin-top: 12px; font-size: .87rem; opacity: .75; }
        .cpt table { width: 100%; font-variant-numeric: tabular-nums; font-size: .92rem; } .cpt th { font-weight: 500; opacity: .75; text-align: right; padding: 0 0 6px; } .cpt td { text-align: right; padding: 0; border-top: 1px solid rgba(128,128,128,.22); white-space: nowrap; }
        .cpt th:first-child, .cpt td:first-child { text-align: left; } .cpt td button { min-height: 44px; font-weight: 600; text-decoration: underline; text-underline-offset: 3px; } .cpt td:last-child { font-weight: 700; }
        .cpt .ici { background: rgba(251,114,18,.12); }
        @media (max-width: 420px) { .cpt table { font-size: .82rem; } }
    </style>
    <div style="max-width:260px">
        <x-filament::input.wrapper><x-filament::input.select wire:model.live="mois" aria-label="Mois">
            @foreach ($choix as $v => $nom)<option value="{{ $v === now()->format('Y-m') ? '' : $v }}" @selected($v === $actuel)>{{ $nom }}</option>@endforeach
        </x-filament::input.select></x-filament::input.wrapper>
    </div>
    @if ($r['aClasser'])<p style="margin:0;font-weight:600">{{ $r['aClasser'] }} sortie{{ $r['aClasser'] > 1 ? 's' : '' }} encore à classer : le résultat n’en tient pas compte.</p>@endif
    <div class="cpt-g">
        <x-filament::section class="cpt" heading="Résultat du mois">
            <p class="gros">{{ $f($r['resultat']) }}</p>
            <p style="margin:4px 0 14px">{{ $ecart === 0 ? 'Comme le mois d’avant' : $f(abs($ecart)).' de '.($ecart > 0 ? 'plus' : 'moins').' que le mois d’avant ('.$f($avant['resultat']).')' }}</p>
            <dl>
                <div><dt>Encaissé sur le site</dt><dd>{{ $f($r['encaisse']) }}</dd></div>
                <div><dt>Reçu en dehors du site<small>Contrats, espèces, virements notés par vous</small></dt><dd>{{ $f($r['entrees']) }}</dd></div>
                <div><dt>Frais SasPay (estimés)</dt><dd>{{ $f(-$r['frais']) }}</dd></div>
                <div><dt>Remboursé aux clients</dt><dd>{{ $f(-$r['rembourse']) }}</dd></div>
                <div><dt>Dépenses</dt><dd>{{ $f(-$r['depenses']) }}</dd></div>
                @foreach ($r['parDepense'] as $c => $m)<div class="sous"><dt>{{ \App\Models\SortieArgent::DEPENSES[$c] }}</dt><dd>{{ $f($m) }}</dd></div>@endforeach
                <div class="tot"><dt>Résultat</dt><dd>{{ $f($r['resultat']) }}</dd></div>
                <div><dt>Déjà retiré pour vous</dt><dd>{{ $f($r['benefice']) }}</dd></div>
                @if ($r['especes'])<div><dt>Gardé en espèces, pas encore dépensé</dt><dd>{{ $f($r['especes']) }}</dd></div>@endif
            </dl>
            @if ($aRembourser)<p style="margin-top:12px;font-weight:600">À ne pas dépenser : {{ $f($aRembourser) }} appartiennent encore à des clients. <a href="{{ \App\Filament\Pages\Remboursements::getUrl() }}" style="text-decoration:underline">Voir les remboursements</a></p>@endif
            <p class="aide">Résumé pour vous aider, sans valeur de comptabilité officielle. Les frais de retrait ne sont pas comptés. Un mois peut différer du solde SasPay, qui garde l’argent des mois d’avant.</p>
        </x-filament::section>

        <div style="display:grid;gap:24px">
            @if ($contrats->isNotEmpty())
                <x-filament::section class="cpt" heading="Contrats du mois" :description="($reste = $contrats->sum('reste')) ? 'Reste à recevoir : '.$f($reste) : 'Tout est reçu'">
                    <dl>
                        @foreach ($contrats as $c)
                            <div wire:key="ct-{{ $c['id'] }}"><dt>{{ $c['nom'] }}<small>{{ $c['ref'] }} · {{ $f($c['prevu']) }} par mois</small></dt>
                                <dd>@if ($c['reste']){{ ($this->noterEntreeAction)(['contrat' => $c['id']])->label('Noter '.$f($c['reste'])) }}@else Reçu @endif</dd></div>
                        @endforeach
                    </dl>
                </x-filament::section>
            @endif
            <x-filament::section class="cpt" heading="Par service">
                @if ($services->isEmpty())<p>Rien d’encaissé ce mois-ci.</p>@endif
                <dl>
                    @foreach ($services as $nom => $s)<div><dt>{{ $nom }}</dt><dd>{{ $f($s['encaisse']) }}@if ($s['rembourse'])<small>{{ $f($s['rembourse']) }} remboursés</small>@endif</dd></div>@endforeach
                </dl>
            </x-filament::section>
            @if ($moyens->isNotEmpty())
                <x-filament::section class="cpt" heading="Par moyen de paiement">
                    <dl>@foreach ($moyens as $nom => $m)<div><dt>{{ $nom }}</dt><dd>{{ $f($m) }}</dd></div>@endforeach</dl>
                </x-filament::section>
            @endif
        </div>

        <x-filament::section class="cpt" heading="Les 6 derniers mois" description="En FCFA. Touchez un mois pour l’ouvrir.">
            <table>
                <thead><tr><th scope="col">Mois</th><th scope="col">Entré</th><th scope="col">Sorti</th><th scope="col">Résultat</th></tr></thead>
                <tbody>
                    @foreach ($historique as $h)
                        <tr wire:key="h-{{ $h['cle'] }}" @class(['ici' => $h['cle'] === $actuel])>
                            <td><button type="button" wire:click="$set('mois', '{{ $h['cle'] === now()->format('Y-m') ? '' : $h['cle'] }}')">{{ $h['nom'] }}</button></td>
                            @foreach (['entre', 'sorti', 'resultat'] as $k)<td>{{ rtrim($f($h[$k]), ' F') }}</td>@endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </x-filament::section>

        @if ($entrees->isNotEmpty())
            <x-filament::section class="cpt" heading="Entrées notées par vous">
                <dl>
                    @foreach ($entrees as $e)
                        <div wire:key="en-{{ $e->id }}"><dt>{{ $e->payeur }}<small>{{ $e->recu_at->format('d/m/Y') }} · {{ \App\Models\EntreeArgent::SERVICES[$e->service] ?? $e->service }} · {{ \App\Models\EntreeArgent::MOYENS[$e->moyen] ?? $e->moyen }}</small>@if ($e->note)<small>{{ $e->note }}</small>@endif</dt>
                            <dd>{{ $f($e->montant) }}<small>{{ ($this->annulerEntreeAction)(['e' => $e->id]) }}</small></dd></div>
                    @endforeach
                </dl>
            </x-filament::section>
        @endif
    </div>
    {{ $this->table }}
</x-filament-panels::page>
