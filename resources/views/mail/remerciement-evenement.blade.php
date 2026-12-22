<x-mail::message :fete="true">
# Merci, {{ \Illuminate\Support\Str::of($client->name)->before(' ') }} !

@foreach ($paragraphes as $p)
{!! nl2br(e($p), false) !!}

@endforeach
@if ($avis)
<div style="text-align:center;margin:26px 0;">
<p style="text-align:center;font-weight:700;margin:0 0 4px;">Quelle note donnez-vous à votre voyage ?</p>
<p style="text-align:center;margin:0 0 12px;font-size:38px;line-height:1.2;">@for ($i = 1; $i <= 5; $i++)<a href="{{ $avis }}&amp;note={{ $i }}" title="{{ $i }} sur 5" style="color:#FB7212;text-decoration:none;padding:0 5px;">&#9733;</a>@endfor</p>
</div>

<x-mail::button :url="$avis">
Donner mon avis
</x-mail::button>

@endif
@if ($services)
## Nous vous transportons aussi au quotidien

@foreach ($services as $s)
<x-mail::panel>
**{{ $s['titre'] }}**<br>
{{ $s['court'] }}<br>
[{{ $s['bouton'] }}]({{ $s['devis'] }}){!! $s['devis'] !== $s['url'] ? ' · [En savoir plus]('.$s['url'].')' : '' !!}
</x-mail::panel>
@endforeach

<x-mail::button :url="route('services')">
Découvrir tous nos services
</x-mail::button>
@endif
@if ($prochains->isNotEmpty())
## Vos prochaines sorties

@foreach ($prochains as $e)
- [{{ $e->titre }}]({{ $e->urlPublique() }}), {{ $e->debut_at->locale('fr')->translatedFormat('l j F') }} · {{ $e->lieu }}
@endforeach
@endif

Une question ? {!! $whatsapp ? '[Écrivez-nous sur WhatsApp]('.$whatsapp.') ou [par le site]('.route('contact').')' : '[Contactez-nous]('.route('contact').')' !!}.

À très bientôt sur la route,<br>
L’équipe CotaTrans

<x-slot:subcopy>
Vous recevez ce message car vous avez voyagé avec CotaTrans. [Ne plus recevoir ces e-mails]({{ $refus }}). Vos billets et rappels de départ continueront d’arriver.
</x-slot:subcopy>
</x-mail::message>
