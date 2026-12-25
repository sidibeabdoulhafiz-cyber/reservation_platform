<x-mail::message>
# {{ $titre }}

{{ $texte }}

**Où en sont les réponses (en personnes) :** {{ $bilan['oui'] }} confirmée(s), {{ $bilan['attente'] }} en attente, {{ $bilan['non'] }} refusée(s).

<x-mail::button :url="url('/admin/remboursements')">
Voir les réponses
</x-mail::button>
</x-mail::message>
