<x-mail::message>
# {{ $titre }}

@if ($pourEquipe)
{{ $texte }}
@else
Bonjour {{ \Illuminate\Support\Str::of($v->contact_nom ?: $v->user->name)->before(' ') }}, {{ $texte }}
@endif

<x-mail::panel>
**{{ $v->ref }}** · {{ $v->categorie?->nom ?? 'Transport privé' }} · {{ $v->nb_personnes }} personne{{ $v->nb_personnes > 1 ? 's' : '' }}<br>
{{ $v->trajet() }}<br>
{{ $v->depart_at->locale('fr')->translatedFormat('l j F Y à H\hi') }}@if ($v->evenement) · {{ $v->evenement->titre }}@endif
@if ($v->prix_final)
<br>Tarif : **{{ number_format($v->prix_final, 0, ',', ' ') }} FCFA**
@endif
</x-mail::panel>

<x-mail::button :url="$url">
{{ $pourEquipe ? 'Ouvrir les demandes VIP' : 'Voir ma réservation' }}
</x-mail::button>

L’équipe CotaTrans
</x-mail::message>
