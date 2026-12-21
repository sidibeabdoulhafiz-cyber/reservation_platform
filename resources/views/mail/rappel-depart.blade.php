@php $v = $r->depart->vehicule; @endphp
<x-mail::message :fete="true">
@if ($moment === 'veille')
# C’est demain : votre point de rencontre
@else
# Votre car passe bientôt
@endif

Bonjour {{ \Illuminate\Support\Str::of($r->user->name)->before(' ') }}, voici votre rendez-vous pour **{{ $evt?->titre }}**.

<x-mail::panel>
**Où :** {{ $arret?->point_rdv ? $arret->point_rdv.', ' : '' }}{{ $r->zone?->nom }}<br>
**Quand :** {{ $r->depart->depart_at->locale('fr')->translatedFormat('l j F') }}, le car passe à **{{ $heure }}**<br>
**Soyez là à {{ $presence }}**, 10 minutes avant<br>
@if ($v)
**Votre car :** {{ mb_strtolower($v->couleurNom()) }}{{ $v->immatriculation ? ', plaque '.$v->immatriculation : '' }}<br>
@endif
@if ($r->depart->retourTexte())
**Retour :** le car repart de {{ $evt?->lieu }} {{ $r->depart->retour_at ? 'à ' : '' }}{{ $r->depart->retourTexte('H\hi') }}<br>
@endif
**Passagers :** {{ $r->billets->pluck('nom_passager')->filter()->implode(', ') ?: $r->quantite }}
@if ($r->aEncaisser())
<br>**À payer à la montée :** {{ number_format((int) $r->montant, 0, ',', ' ') }} FCFA, en espèces ou par mobile money
@endif
</x-mail::panel>

<x-mail::button :url="$carte">
Voir le lieu sur la carte
</x-mail::button>

## Le car n’attend pas

D’autres passagers comptent sur lui aux arrêts suivants. À **{{ $heure }}**, il part, **même si vous n’êtes pas là**. C’est la même règle au retour.

**Une place manquée à cause d’un retard est perdue : elle n’est ni remboursée, ni reportée.** Si c’est CotaTrans qui annule, vous êtes remboursé à 100 %.

Pour être tranquille :

- partez de chez vous en avance, surtout s’il y a des embouteillages ;
- préparez votre QR code (à l’écran ou imprimé), un par passager ;
- prévenez les personnes qui voyagent avec vous de l’heure du rendez-vous.

[Afficher mes billets]({{ route('reservations.show', $r) }}) · [Suivre mon car en direct]({{ route('trajet', ['r' => $r->ref]) }})

{{ $moment === 'veille' ? 'À demain, à l’heure !' : 'À tout de suite, à l’heure !' }}<br>
L’équipe CotaTrans
</x-mail::message>
