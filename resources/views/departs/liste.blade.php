<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Liste des passagers</title>
<style>body{font-family:system-ui,sans-serif;margin:24px;color:#111}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:6px 8px;text-align:left;font-size:14px}th{background:#f0f0f0}img{height:40px}.noprint{margin-bottom:16px}@media print{.noprint{display:none}}</style></head>
<body>
<img src="{{ asset('images/logo-horizontal.svg') }}" alt="CotaTrans" onerror="this.style.display='none'">
<h1>Départ {{ $depart->nom }} — {{ $depart->evenement?->titre }}</h1>
<p>{{ $depart->depart_at->translatedFormat('l j F Y, H\hi') }} · {{ $depart->vehicule?->nom }} {{ $depart->vehicule?->immatriculation }}@if($depart->conducteur) · Conducteur : {{ $depart->conducteur->name }}@endif</p>
<p class="noprint"><button onclick="window.print()">Imprimer / enregistrer en PDF</button></p>
<table><thead><tr><th>#</th><th>Passager</th><th>Arrêt et point de ramassage</th><th>Réf.</th><th>Présent</th></tr></thead><tbody>
@php $i = 0; @endphp
@foreach ($reservations as $r) @foreach ($r->nomsPassagers() as $nom) @php $i++; @endphp
<tr><td>{{ $i }}</td><td>{{ $nom }}</td><td>{{ $depart->ramassage((int) $r->zone_id, $r->zone?->nom) }}@if ($avant = $r->arretAvant()) (avant : {{ $avant }})@endif</td><td>{{ $r->ref }}@if ($r->aEncaisser()) <b>· à payer à la montée</b>@endif</td><td>&nbsp;</td></tr>
@endforeach @endforeach
</tbody></table>
<p>{{ $i }} passager(s) · document confidentiel</p>
</body></html>
