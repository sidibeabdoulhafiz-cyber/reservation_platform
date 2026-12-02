<x-mail::message>
# {{ $titre }}

Bonjour {{ \Illuminate\Support\Str::of($r->user->name)->before(' ') }}, {{ $texte }}

<x-mail::button :url="route('reservations.show', $r)">
Voir ma réservation
</x-mail::button>

L’équipe CotaTrans
</x-mail::message>
