<x-mail::message>
# {{ $complete ? 'Le client a complété sa demande' : ($m->estOrganisateur() ? 'Nouvelle demande organisateur' : 'Nouveau message de contact') }}

<x-mail::panel>
**De :** {{ $m->nom }}{{ $m->organisation ? ' ('.$m->organisation.')' : '' }}<br>
**E-mail :** {{ $m->email }}<br>
@if ($m->tel)
**Téléphone :** {{ $m->tel }}<br>
@endif
@if ($m->estOrganisateur())
**Événement :** {{ $m->evenement }}{{ $m->type_evenement ? ' ('.(\App\Support\DemandeTransport::TYPES[$m->type_evenement] ?? $m->type_evenement).')' : '' }}<br>
**Date :** {{ $m->date_evenement?->locale('fr')->translatedFormat('l j F Y') ?? 'non précisée' }}<br>
**Lieu :** {{ $m->lieu ?: 'non précisé' }}<br>
**Participants attendus :** {{ $m->participants ? number_format($m->participants, 0, ',', ' ') : 'non précisé' }}<br>
**Horaires :** {{ \App\Support\DemandeTransport::horaires($m) ?? 'non précisés' }}<br>
@if ($m->ouverture)
**Réservations :** {{ \App\Support\DemandeTransport::OUVERTURES[$m->ouverture] ?? $m->ouverture }}<br>
@endif
**Ramassage :** {{ $m->cotatrans_gere ? 'le client laisse CotaTrans gérer et attend une proposition. Quartiers : '.$m->quartiers : ($m->points_ramassage ? implode(' ; ', preg_split('/\s*\R\s*/u', trim($m->points_ramassage))) : 'non précisé') }}<br>
@else
**Sujet :** {{ $m->sujet ?: '—' }}<br>
@endif
</x-mail::panel>

@if ($m->deroulement)
**Déroulement :** {{ $m->deroulement }}

@endif
@if ($m->message)
{{ $m->message }}
@endif

<x-mail::button :url="url('/admin/messages')">
Voir dans l’administration
</x-mail::button>

Répondez directement à cet e-mail pour écrire à {{ $m->nom }}.
</x-mail::message>
