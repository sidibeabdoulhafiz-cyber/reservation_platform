<x-mail::message>
# {{ $r->renfort_at ? 'Votre réservation est annulée' : 'Votre départ est annulé' }}

Bonjour {{ \Illuminate\Support\Str::of($r->user->name)->before(' ') }}, @if ($r->renfort_at)
nous n’avons pas trouvé de véhicule supplémentaire pour votre groupe (**{{ $r->depart?->evenement?->titre }}**, réservation {{ $r->ref }}).
@else
le départ lié à **{{ $r->depart?->evenement?->titre }}** (réservation {{ $r->ref }}) n’a pas atteint {{ $seuil }} % de places vendues. Il est donc annulé.
@endif

<x-mail::panel>
@if ($r->remboursement_a_faire)
**Vous serez remboursé de {{ number_format((int) $r->montant, 0, ',', ' ') }} FCFA.** Notre équipe vous contactera pour effectuer le remboursement.
@else
**Vous n’avez rien à payer.** Si vous avez déjà envoyé un paiement, répondez à cet e-mail avec votre reçu.
@endif
</x-mail::panel>

Vos billets ne sont plus valables. Nous sommes désolés pour ce désagrément.

L’équipe CotaTrans
</x-mail::message>
