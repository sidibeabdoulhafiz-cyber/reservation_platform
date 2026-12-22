@props(['size' => 16, 'pleine' => null])
{{-- Étoile d'avis : orange si pleine, gris clair sinon ; sans « pleine », elle prend la couleur du texte. --}}
<svg {{ $attributes }} width="{{ $size }}" height="{{ $size }}" viewBox="0 0 24 24" aria-hidden="true" fill="{{ $pleine === null ? 'currentColor' : ($pleine ? '#FB7212' : '#d6cfc2') }}"><path d="M12 2.2l3 6.3 6.8.9-5 4.8 1.3 6.8L12 17.7 5.9 21l1.3-6.8-5-4.8 6.8-.9z"/></svg>
