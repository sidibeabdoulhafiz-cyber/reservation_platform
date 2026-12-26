<x-mail::message>
# {{ $c->sujet }}

Bonjour {{ \Illuminate\Support\Str::of($client->name)->before(' ') }},

@foreach ($paragraphes as $p)
{!! nl2br(e($p), false) !!}

@endforeach
@if ($c->bouton_texte && $c->bouton_url)
<x-mail::button :url="$c->bouton_url" :color="str_contains($c->bouton_url, 'whatsapp.com/') ? 'whatsapp' : 'primary'">
{{ $c->bouton_texte }}
</x-mail::button>

@endif
L’équipe CotaTrans
@if ($refus)

<x-slot:subcopy>
Vous recevez ce message car vous avez un compte CotaTrans. [Ne plus recevoir ces e-mails]({{ $refus }}). Vos billets et rappels de départ continueront d’arriver.
</x-slot:subcopy>
@endif
</x-mail::message>
