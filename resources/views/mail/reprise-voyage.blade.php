<x-mail::message>
# Votre voyage est maintenu

Bonjour {{ \Illuminate\Support\Str::of($r->user->name)->before(' ') }}, nous vous avions annoncé l’annulation de votre départ pour **{{ $r->titreAvecDate() }}**. **Cette annulation est levée : le voyage a bien lieu.** Nous nous excusons pour ce changement.

<x-mail::panel>
**Rendez-vous :** {{ $rendezVous }}

**Places :** {{ $r->quantite }} · **Réservation :** {{ $r->ref }}

Vous n’avez rien à repayer.
</x-mail::panel>

**Confirmez que vous venez.** Dès votre confirmation, vos QR codes sont réactivés et vous pourrez les faire scanner à la montée dans le car. Sans confirmation, ils ne marcheront pas.

<x-mail::button :url="$r->lienReprise()">
Je confirme ma place
</x-mail::button>

Un véhicule est mis à votre disposition. Si nous devons vous regrouper avec d’autres passagers dans un autre véhicule, vous serez informé et votre arrêt ne changera pas.

Vous ne pouvez plus venir ? Le même lien vous permet de demander votre remboursement.

L’équipe CotaTrans
</x-mail::message>
