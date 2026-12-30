<x-mail::message>
{{-- Une ligne vide ferme la liste : sinon la suite du message reste décalée sous le dernier tiret. --}}
@php($liste = false)
@foreach (array_map('trim', preg_split('/\R/u', $texte)) as $ligne)
@php($tiret = (bool) preg_match('/^[-*] /', $ligne))
@if ($liste && ! $tiret)

@endif
@if ($ligne === '')

@else
{{ $ligne }}{!! $tiret ? '' : '<br>' !!}
@endif
@php($liste = $tiret)
@endforeach

<x-mail::panel>
**Votre message du {{ $m->created_at->format('d/m/Y') }}**<br>
{{ \Illuminate\Support\Str::limit($m->message ?: $m->objet(), 300) }}
</x-mail::panel>

@if ($completer)
Touchez ce bouton pour nous répondre. Merci de ne pas répondre directement à cet e-mail.
@else
Une autre question ? Écrivez-nous avec ce bouton. Merci de ne pas répondre directement à cet e-mail.
@endif

<x-mail::button :url="$lien">
{{ $completer ? 'Compléter ma demande' : 'Répondre à CotaTrans' }}
</x-mail::button>

@unless ($completer)
L’équipe CotaTrans
@endunless
</x-mail::message>
