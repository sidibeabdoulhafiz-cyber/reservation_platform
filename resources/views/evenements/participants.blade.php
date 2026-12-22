<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Participants par commune · {{ $evenement->titre }}</title>
<style>body{font-family:system-ui,sans-serif;margin:24px;color:#111}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:6px 8px;text-align:left;font-size:14px}th{background:#f0f0f0}thead{display:table-header-group}tr{break-inside:avoid}td.t{white-space:nowrap}img{height:40px}h1{font-size:22px;margin:10px 0 2px}h2{font-size:18px;margin:0 0 8px}p{margin:4px 0 12px}.d{overflow-x:auto}.commune{margin-bottom:32px}.noprint a,.noprint button{display:inline-block;margin:0 6px 8px 0;padding:8px 14px;border:1px solid #0C4173;border-radius:99px;background:#fff;color:#0C4173;font:600 14px system-ui;text-decoration:none;cursor:pointer}.noprint .on{background:#0C4173;color:#fff}.noprint button{background:#FB7212;border-color:#FB7212;color:#111}@media print{body{margin:0}.noprint{display:none}.commune+.commune{break-before:page}}</style></head>
<body>
<div class="noprint">
    <button onclick="window.print()">{{ $choix !== '' ? 'Imprimer cette commune' : 'Imprimer toutes les communes' }}</button>
    <a href="{{ request()->fullUrlWithQuery(['format' => 'excel']) }}">Excel</a>
    <p>
        <a @class(['on' => $choix === '']) href="{{ route('evenements.participants', $evenement->id) }}">Toutes ({{ $communes->sum('n') }})</a>
        @foreach ($communes as $cle => $c)
            <a @class(['on' => $choix === $cle]) href="{{ route('evenements.participants', [$evenement->id, 'commune' => $cle]) }}">{{ $c['nom'] }} ({{ $c['n'] }})</a>
        @endforeach
    </p>
</div>
@forelse ($groupes as $g)
<section class="commune">
    <img src="{{ asset('images/logo-horizontal.svg') }}" alt="CotaTrans">
    <h1>{{ $g->first()['commune'] }} : {{ $g->count() }} participant{{ $g->count() > 1 ? 's' : '' }}</h1>
    <p>{{ $evenement->titre }} · {{ $evenement->lieu }} · {{ $g->pluck('jour')->unique()->implode(', ') }}</p>
    <div class="d"><table><thead><tr><th>#</th><th>Participant</th><th>Numéro</th><th>Arrêt</th><th>Heure</th><th>Véhicule</th><th>Réf.</th><th>Présent</th></tr></thead><tbody>
    @foreach ($g as $l)
        <tr><td>{{ $loop->iteration }}</td><td>{{ $l['nom'] }}</td><td class="t">{{ $l['tel'] }}</td><td>{{ $l['arret'] }}</td><td class="t">{{ $l['heure'] }}</td><td>{{ $l['vehicule'] }}</td><td class="t">{{ $l['ref'] }}@if ($l['a_payer']) <b>· à payer</b>@endif</td><td>&nbsp;</td></tr>
    @endforeach
    </tbody></table></div>
    <p>Le numéro est celui de la personne qui a réservé. Document confidentiel.</p>
</section>
@empty
<p>Aucun participant pour le moment.</p>
@endforelse
</body></html>
