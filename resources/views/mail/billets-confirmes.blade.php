<x-mail::message :fete="true">
# {{ $r->aEncaisser() ? 'Vos places sont réservées !' : 'C’est confirmé, bon voyage !' }}

Bonjour {{ \Illuminate\Support\Str::of($r->user->name)->before(' ') }}, {{ $r->aEncaisser() ? 'vos places sont gardées et vous payez à la montée.' : 'votre paiement est validé.' }} Voici {{ $r->billets->count() > 1 ? 'vos '.$r->billets->count().' billets' : 'votre billet' }} pour **{{ $evt?->titre }}**.

<x-mail::panel>
**Événement :** {{ $evt?->titre }} · {{ $evt?->debut_at?->locale('fr')->translatedFormat('l j F à H\hi') }}<br>
**Lieu :** {{ $evt?->lieu }}, {{ $evt?->ville }}<br>
@if ($r->depart)
**Départ du car :** {{ $r->depart->nom }} · {{ $r->depart->depart_at->locale('fr')->translatedFormat('l j F à H\hi') }}<br>
**Votre arrêt :** {{ $r->zone?->nom }}{{ $arret?->heure() ? ' · passage vers '.$arret->heure() : '' }}{{ $arret?->point_rdv ? ' · '.$arret->point_rdv : '' }}<br>
@endif
**Réservation :** {{ $r->ref }}
@if ($r->aEncaisser())
<br>**À payer à la montée :** {{ number_format((int) $r->montant, 0, ',', ' ') }} FCFA, en espèces ou par mobile money
@endif
</x-mail::panel>

<x-mail::table>
| Billet | Passager | Siège |
|:-------|:---------|:-----:|
@foreach ($r->billets as $b)
| {{ $b->numero }} | {{ $b->nom_passager ?: 'Passager' }} | {{ $b->siege ?: '—' }} |
@endforeach
</x-mail::table>

Les QR codes sont en **pièces jointes**. Présentez-les à l’agent de bord au moment de monter, à l’écran ou imprimés. Un QR code par passager, contrôlé à l’aller et au retour.

<x-mail::button :url="route('reservations.show', $r)">
Voir mes billets
</x-mail::button>

@if ($r->type === \App\Enums\ReservationType::Transport)
@if ($r->renfort_at)
**Un véhicule supplémentaire pour votre groupe.** Le premier véhicule n’avait plus assez de places : un autre sera mis à votre disposition. Nous vous prévenons dès qu’il est affecté.
@elseif ($r->depart)
**{{ $r->depart->placesRestantes() > 0 ? 'Il reste '.$r->depart->placesRestantes().' place'.($r->depart->placesRestantes() > 1 ? 's' : '').' dans votre véhicule.' : 'Votre véhicule est complet.' }}**
@endif

**Remboursement garanti.** En cas de force majeure ou si CotaTrans doit annuler le départ, vous êtes remboursé à 100 %.
@endif

@if ($evt?->lien_whatsapp)
**Rejoignez la communauté (facultatif) :** infos de dernière minute et prochains événements sur notre [groupe WhatsApp]({{ $evt->lien_whatsapp }}).
@endif

Merci d’être au point de rendez-vous 10 minutes avant le passage du car.

Bon événement,<br>
L’équipe CotaTrans
</x-mail::message>
