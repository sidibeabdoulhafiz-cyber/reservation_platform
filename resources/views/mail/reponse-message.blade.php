<x-mail::message>
@foreach (preg_split('/\R/u', $texte) as $ligne)
{{ $ligne }}<br>
@endforeach

<x-mail::panel>
**Votre message du {{ $m->created_at->format('d/m/Y') }}**<br>
{{ \Illuminate\Support\Str::limit($m->message ?: $m->objet(), 300) }}
</x-mail::panel>

Une autre question ? Écrivez-nous avec ce bouton. Merci de ne pas répondre directement à cet e-mail.

<x-mail::button :url="$lien">
Répondre à CotaTrans
</x-mail::button>

L’équipe CotaTrans
</x-mail::message>
