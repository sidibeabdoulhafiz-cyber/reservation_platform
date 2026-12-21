<x-mail::message :fete="true">
@if ($moment === 'veille')
# C’est demain !
@else
# Votre car part bientôt
@endif

Bonjour {{ \Illuminate\Support\Str::of($r->user->name)->before(' ') }}, voici les informations de votre départ pour **{{ $evt?->titre }}**.

<x-mail::panel>
**Aller ({{ $r->depart->nom }}) :** {{ $r->depart->depart_at->locale('fr')->translatedFormat('l j F') }} · passage vers **{{ $arret?->heure() ?? $r->depart->depart_at->format('H\hi') }}**<br>
**Votre arrêt :** {{ $r->zone?->nom }}{{ $arret?->point_rdv ? ' · '.$arret->point_rdv : '' }}<br>
@if ($r->depart->retour_at)
**Retour :** départ de {{ $evt?->lieu }} vers {{ $r->depart->retour_at->format('H\hi') }}<br>
@endif
**Passagers :** {{ $r->billets->pluck('nom_passager')->filter()->implode(', ') ?: $r->quantite }}
@if ($r->aEncaisser())
<br>**À payer à la montée :** {{ number_format((int) $r->montant, 0, ',', ' ') }} FCFA, en espèces ou par mobile money
@endif
</x-mail::panel>

Merci d’être au point de rendez-vous **10 minutes avant** l’heure de passage, avec votre QR code (à l’écran ou imprimé). Un QR code par passager, contrôlé à l’aller et au retour.

<x-mail::button :url="route('reservations.show', $r)">
Afficher mes billets
</x-mail::button>

Bon événement,<br>
L’équipe CotaTrans
</x-mail::message>
