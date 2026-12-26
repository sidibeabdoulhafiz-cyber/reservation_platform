@props(['messages'])
{{-- Liste native : sélecteur du téléphone, sans clavier. Le texte va dans le champ, l'agent relit avant d'envoyer. --}}
<select {{ $attributes->class('msg-prets') }} aria-label="Messages prêts">
    <option value="">Messages prêts</option>
    @foreach ($messages as $moment => $liste)
        <optgroup label="{{ $moment }}">
            @foreach ($liste as $nom => $texte)<option value="{{ $texte }}">{{ $nom }}</option>@endforeach
        </optgroup>
    @endforeach
</select>
