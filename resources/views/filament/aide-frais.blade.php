@php
    use App\Support\FraisPaiement as F;
    $enc = F::encaissement($prix);
    $ret = F::retrait($prix);
    $net = F::net($prix);
    $fixe = F::retraitFixe();
    $boite = 'border-radius:.75rem;padding:.75rem .9rem;font-size:.8125rem;line-height:1.45;';
    $ligne = 'display:flex;justify-content:space-between;gap:1rem;';
    $badge = 'display:inline-block;border-radius:999px;padding:.05rem .5rem;font-weight:600;';
@endphp
<style>
    .af-net{background:rgba(22,163,74,.14);color:rgb(21,128,61)}
    .af-alerte{color:rgb(146,64,14)}
    .af-l span:last-child{white-space:nowrap}
    .dark .af-net{background:rgba(74,222,128,.16);color:rgb(134,239,172)}
    .dark .af-alerte{color:rgb(253,186,116)}
</style>
<div style="display:grid;gap:.5rem;margin-top:.25rem">
    <div style="{{ $boite }}background:rgba(100,116,139,.08);border:1px solid rgba(100,116,139,.25)">
        <div style="font-weight:600;margin-bottom:.35rem">Le client paie {{ F::f($prix) }}. Ce qu'il vous reste :</div>
        <div class="af-l" style="{{ $ligne }}"><span>Frais d'encaissement ({{ rtrim(rtrim(number_format(config('cotatrans.frais.encaissement_taux'), 1, ',', ''), '0'), ',') }} % + {{ F::encaissementFixe() }} F)</span><span>− {{ F::f($enc) }}</span></div>
        <div class="af-l" style="{{ $ligne }}"><span>Frais de retrait vers Wave ({{ rtrim(rtrim(number_format(config('cotatrans.frais.retrait_taux'), 1, ',', ''), '0'), ',') }} %)</span><span>− {{ F::f($ret) }}</span></div>
        <div style="{{ $ligne }}margin-top:.3rem;padding-top:.3rem;border-top:1px dashed rgba(100,116,139,.35)">
            <strong>Net estimé par billet</strong>
            <span class="af-net" style="{{ $badge }}">{{ F::f($net) }}</span>
        </div>
        <div style="opacity:.75;margin-top:.3rem">+ {{ $fixe }} F fixes une seule fois par retrait, quel que soit le montant retiré.</div>
    </div>

    @if ($prix < 1500)
        <div style="{{ $boite }}background:rgba(245,158,11,.10);border:1px solid rgba(245,158,11,.35)" class="af-alerte">
            Petit montant : les {{ F::encaissementFixe() }} F fixes pris sur chaque paiement pèsent lourd. Ils ne comptent qu'une fois si le client réserve plusieurs places d'un coup. Laissez aussi plusieurs paiements s'accumuler avant de retirer vers Wave.
        </div>
    @endif

    @if ($suggestions)
        <div style="{{ $boite }}background:rgba(59,130,246,.07);border:1px solid rgba(59,130,246,.25)">
            <div style="font-weight:600">Pour recevoir {{ F::f($prix) }} nets, affichez au moins {{ F::f(F::prixPourNet($prix)) }}.</div>
            <div style="opacity:.8">Prix ronds proposés (boutons ci-dessous) :</div>
            @foreach ($suggestions as $s)
                <div class="af-l" style="{{ $ligne }}margin-top:.2rem"><span>{{ $s['libelle'] }} : <strong>{{ F::f($s['prix']) }}</strong></span><span>net ≈ {{ F::f($s['net']) }}</span></div>
            @endforeach
            <div style="opacity:.75;margin-top:.35rem">Conseil : mettez directement ce prix rond sur le billet plutôt qu'une ligne « frais de transaction » au paiement. Les clients paient plus facilement un prix clair.</div>
        </div>
    @endif
</div>
