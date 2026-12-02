<x-mail::message>
# Votre départ est annulé

Bonjour {{ \Illuminate\Support\Str::of($r->user->name)->before(' ') }}, le départ lié à **{{ $r->depart?->evenement?->titre }}** (réservation {{ $r->ref }}) n’a pas atteint {{ $seuil }} % de places vendues. Il est donc annulé.

<x-mail::panel>
**Vous serez remboursé de {{ number_format((int) $r->montant, 0, ',', ' ') }} FCFA.** Notre équipe vous contactera pour effectuer le remboursement.
</x-mail::panel>

Vos billets ne sont plus valables. Nous sommes désolés pour ce désagrément.

L’équipe CotaTrans
</x-mail::message>
