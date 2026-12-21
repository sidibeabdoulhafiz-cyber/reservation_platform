<x-mail::message>
# {{ $titre }}

{{ $texte }}

Ajoutez un véhicule depuis le tableau de bord : le groupe y sera placé et prévenu automatiquement. Si aucun véhicule n’est disponible, vous pourrez l’annuler et le rembourser au même endroit.

<x-mail::button :url="url('/admin')">
Ouvrir le tableau de bord
</x-mail::button>
</x-mail::message>
