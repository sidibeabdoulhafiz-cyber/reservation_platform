<x-mail::message>
# {{ $titre }}

@if ($pourEquipe)
{{ $texte }}
@else
Bonjour {{ \Illuminate\Support\Str::of($d->contact_nom)->before(' ') }}, {{ $texte }}
@endif

<x-mail::panel>
**{{ $d->ref }}**<br>
@foreach ($lignes as $l)
{{ $l }}<br>
@endforeach
</x-mail::panel>

<x-mail::button :url="$url">
{{ $bouton }}
</x-mail::button>

@unless ($pourEquipe)
Ce lien est personnel : il permet de suivre votre demande sans créer de compte.
@endunless

L’équipe CotaTrans
</x-mail::message>
