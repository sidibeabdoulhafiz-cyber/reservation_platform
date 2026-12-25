<x-mail::message>
# {{ $r->renfort_at ? 'Votre réservation est annulée' : 'Votre départ est annulé' }}

Bonjour {{ \Illuminate\Support\Str::of($r->user->name)->before(' ') }}, @if ($r->renfort_at)
nous n’avons pas trouvé de véhicule supplémentaire pour votre groupe (**{{ $r->titreAvecDate() }}**, réservation {{ $r->ref }}).
@else
nous avons dû annuler le départ lié à **{{ $r->titreAvecDate() }}** (réservation {{ $r->ref }}).
@endif

<x-mail::panel>
@if ($r->remboursement_a_faire)
**Vous serez remboursé de {{ number_format((int) $r->montant, 0, ',', ' ') }} FCFA.** Notre équipe vous contactera pour effectuer le remboursement.
@else
**Vous n’avez rien à payer.** Si vous avez déjà envoyé un paiement, [écrivez-nous ici]({{ $lien }}) avec votre reçu ou l’ID de la transaction.
@endif
</x-mail::panel>

Vos billets ne sont plus valables. Nous sommes désolés pour ce désagrément.

L’équipe CotaTrans
</x-mail::message>
