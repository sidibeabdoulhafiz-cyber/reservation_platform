<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex"><title>Clients à rembourser</title>
<style>body{font-family:system-ui,sans-serif;margin:24px;color:#111}table{border-collapse:collapse;width:100%}th,td{border:1px solid #bbb;padding:7px 8px;text-align:left;font-size:14px}th{background:#f0f0f0}td.n{text-align:right;white-space:nowrap}td.t{white-space:nowrap;font-weight:700}tr{break-inside:avoid}h2{font-size:17px;margin:22px 0 8px}img{height:40px}.noprint{margin-bottom:16px}.d{overflow-x:auto}@media print{.noprint{display:none}}</style></head>
<body>
<img src="{{ asset('images/logo-horizontal.svg') }}" alt="CotaTrans">
<h1>{{ $depart ? 'À rembourser si le départ est annulé' : 'Clients à rembourser' }}</h1>
<p>{{ $depart ? $depart->nom.' · '.$depart->evenement?->titre.' · '.$depart->depart_at->translatedFormat('l j F Y, H\hi') : 'Liste du '.now()->translatedFormat('l j F Y, H\hi') }}</p>
<p class="noprint"><button onclick="window.print()">Imprimer / enregistrer en PDF</button> <a href="{{ request()->fullUrlWithQuery(['format' => 'excel']) }}">Télécharger pour Excel</a></p>
@forelse ($lignes->groupBy('groupe') as $nom => $groupe)
<h2>{{ $nom }}</h2>
<div class="d"><table><thead><tr><th>Nom</th><th>Numéro</th><th>Montant</th><th>Places</th><th>Réf.</th><th>Paiement d’origine</th><th>Fait</th></tr></thead><tbody>
@foreach ($groupe as $l)
<tr><td>{{ $l['nom'] }}</td><td class="t">{{ $l['tel'] ?: 'Pas de numéro : '.$l['email'] }}</td><td class="n">{{ number_format($l['montant'], 0, ',', ' ') }} FCFA</td><td>{{ $l['places'] }}</td><td>{{ $l['ref'] }}</td><td>{{ $l['paiement'] }}</td><td>&nbsp;</td></tr>
@endforeach
</tbody></table></div>
@empty
<p>Personne à rembourser.</p>
@endforelse
<p><strong>Total : {{ $lignes->count() }} client(s), {{ $lignes->sum('places') }} place(s), {{ number_format($lignes->sum('montant'), 0, ',', ' ') }} FCFA</strong> · document confidentiel</p>
</body></html>
