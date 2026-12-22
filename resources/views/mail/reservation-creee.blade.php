@php $evt = $r->evenement(); $arret = $r->depart?->tarifs->firstWhere('zone_id', $r->zone_id); @endphp
<x-mail::message :fete="true">
# Plus qu’une étape, {{ \Illuminate\Support\Str::of($r->user->name)->before(' ') }} !

Votre réservation pour **{{ $evt?->titre }}** est enregistrée. Vos places sont bloquées{{ $r->expire_at ? ' jusqu’à '.$r->expire_at->format('H\hi') : '' }} : choisissez votre paiement pour les confirmer.

<x-mail::panel>
**Réservation :** {{ $r->ref }}<br>
@if ($r->dateVoyage())
**Date :** {{ $r->dateVoyage() }}<br>
@endif
@if ($r->zone)
**Montée :** {{ $r->zone->nom }}{{ $arret?->heure() ? ' · vers '.$arret->heure() : '' }}<br>
@endif
**Places :** {{ $r->quantite }}<br>
**Total à payer :** {{ number_format($r->montant, 0, ',', ' ') }} FCFA
</x-mail::panel>

<x-mail::button :url="route('reservations.show', $r)">
Payer et envoyer mon reçu
</x-mail::button>

@if (\App\Support\PaiementJourJ::refus($r) === null)
Vous préférez payer à la montée ? Ouvrez votre réservation et choisissez **« Payer le jour J »**.

@endif
@if ($r->type === \App\Enums\ReservationType::Transport)
@if ($r->renfort_at)
**Un véhicule supplémentaire pour votre groupe.** Le premier véhicule n’avait plus assez de places : un autre sera mis à votre disposition après votre paiement. Nous vous prévenons dès qu’il est affecté.
@elseif ($r->depart)
**{{ $r->depart->placesRestantes() > 0 ? 'Il reste '.$r->depart->placesRestantes().' place'.($r->depart->placesRestantes() > 1 ? 's' : '').' dans votre véhicule.' : 'Votre véhicule est complet.' }}**
@endif

**Remboursement garanti.** En cas de force majeure ou si CotaTrans doit annuler le départ, vous êtes remboursé à 100 %.
@endif

Passé ce délai, les places sont automatiquement libérées.

À très vite à bord,<br>
L’équipe CotaTrans
</x-mail::message>
