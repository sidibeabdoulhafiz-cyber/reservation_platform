<x-mail::message>
# {{ $titre }}

@foreach ($lignes as $ligne)
- {{ $ligne }}
@endforeach

**Rien n’a été annulé.** Dans le tableau de bord, encart « Remboursements », choisissez « Maintenir », « Annuler ce départ » ou, si une proposition est affichée, regroupez plusieurs départs dans un seul car. Sans action de votre part, le départ est maintenu et les clients gardent leurs billets.

<x-mail::button :url="url('/admin')">
Ouvrir le tableau de bord
</x-mail::button>
</x-mail::message>
