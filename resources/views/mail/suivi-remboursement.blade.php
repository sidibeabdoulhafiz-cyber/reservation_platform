@php $montant = number_format((int) $r->montant, 0, ',', ' ').' FCFA'; @endphp
<x-mail::message>
# {{ $preuve ? 'Votre remboursement a été envoyé' : ($r->peutAvoirContinue() ? 'Remboursé, ou avez-vous continué avec nous ?' : 'Avez-vous été remboursé ?') }}

Bonjour {{ \Illuminate\Support\Str::of($r->user->name)->before(' ') }},

@if ($preuve)
Vous nous avez dit ne pas avoir reçu votre remboursement. Nous avons vérifié : l’envoi a bien été fait. Voici la preuve{{ $capture ? ', avec la capture du virement en pièce jointe' : '' }}.
@else
{{ $texte }}
@endif

<x-mail::panel>
**Réservation :** {{ $r->ref }}{{ $r->titreAvecDate() ? ' · '.$r->titreAvecDate() : '' }}

**Montant :** {{ $montant }}
@if ($r->rembourse_at)

**Remboursement noté le :** {{ $r->rembourse_at->format('d/m/Y') }}
@endif
@if ($r->rembourse_reference)

**Référence :** {{ $r->rembourse_reference }}
@endif
</x-mail::panel>

{{ $preuve ? 'Regardez l’historique de votre compte mobile money, puis dites-nous si l’argent est arrivé.' : 'Touchez le bouton, puis choisissez votre réponse. Vous n’avez pas besoin de vous connecter.' }}

<x-mail::button :url="$r->lienRemboursement()">
{{ $preuve ? 'Confirmer la réception' : 'Répondre' }}
</x-mail::button>

Ce lien est personnel : ne le transférez pas. CotaTrans ne vous demandera jamais votre code secret ni votre mot de passe.

L’équipe CotaTrans
</x-mail::message>
