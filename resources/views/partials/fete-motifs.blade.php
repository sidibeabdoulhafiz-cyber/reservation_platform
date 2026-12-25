{{-- Bande des fêtes de l'année (voir Fetes::BANDES), aux couleurs CotaTrans. Les dessins sont décoratifs ; le texte reste lisible par tous. --}}
@php
    $bande = \App\Support\Fetes::BANDES[$fete];
    $mouvement = ['lanterne' => 'fm-balance', 'mouton' => 'fm-flotte', 'croissant' => 'fm-balance', 'etoile' => 'fm-brille', 'coeur' => 'fm-bat', 'fleur' => 'fm-balance', 'oeuf' => 'fm-balance', 'engrenage' => 'fm-tourne', 'drapeau' => 'fm-ondule', 'feu' => 'fm-eclat', 'colombe' => 'fm-flotte', 'cravate' => 'fm-balance', 'mosquee' => ''];
    // Le dessin le plus proche du texte reste sur mobile, les autres apparaissent quand il y a la place.
    $cotes = ['gauche' => array_combine(['loin', 'moyen', 'pres'], $bande['gauche']), 'droite' => array_combine(['pres', 'moyen', 'loin'], $bande['droite'])];
@endphp
<svg width="0" height="0" style="position:absolute" aria-hidden="true">
    <defs>
        <symbol id="m-lanterne" viewBox="0 0 58 64"><path d="M29 0v12" stroke="#ffb07a" stroke-width="2"/><path d="M19 20c0-6 5-9 10-9s10 3 10 9Z" fill="#FB7212"/><path d="M17 20h24l4 13-5 17H18l-5-17Z" fill="#f5b82e"/><path d="M24 20l-3 13 3 17M34 20l3 13-3 17M13 33h32" stroke="#FB7212" stroke-width="2.4" fill="none"/><circle cx="29" cy="35" r="5" fill="#fff"/><path d="M16 50h26l-3 5H19Z" fill="#FB7212"/><path d="M29 55v8" stroke="#ffb07a" stroke-width="3" stroke-linecap="round"/></symbol>
        <symbol id="m-croissant" viewBox="0 0 58 64"><path d="M40 8A25 25 0 1 0 51 47 21 21 0 1 1 40 8Z" fill="#f5b82e"/><path d="M42 19l2.500 6.500L51 28l-6.500 2.500L42 37l-2.500-6.500L33 28l6.500-2.500Z" fill="#fff"/></symbol>
        <symbol id="m-etoile" viewBox="0 0 58 64"><path d="M29 14c2 13 5 16 18 18-13 2-16 5-18 18-2-13-5-16-18-18 13-2 16-5 18-18Z" fill="#f5b82e"/><circle cx="46" cy="14" r="3" fill="#ffb07a"/><circle cx="11" cy="50" r="2.500" fill="#fff"/></symbol>
        <symbol id="m-mosquee" viewBox="0 0 58 64"><path d="M29 6v8" stroke="#f5b82e" stroke-width="2.500"/><path d="M29 12c3 7 15 10 15 22H14c0-12 12-15 15-22Z" fill="#fff"/><path d="M12 34h34v26H12Z" fill="#d5e2f1"/><path d="M23 60V48c0-4 6-8 6-8s6 4 6 8v12Z" fill="#0C4173"/><path d="M3 22h7v38H3ZM48 22h7v38h-7Z" fill="#fff"/><path d="M2 22 6.500 11 11 22ZM47 22l4.500-11L56 22Z" fill="#FB7212"/></symbol>
        <symbol id="m-mouton" viewBox="0 0 58 64"><path d="M17 44v13M25 46v11M36 46v11M43 44v13" stroke="#2b1a12" stroke-width="4" stroke-linecap="round"/><path d="M12 42a8 8 0 0 1 0-14 9 9 0 0 1 12-9 10 10 0 0 1 16 1 9 9 0 0 1 9 11 8 8 0 0 1-4 15 9 9 0 0 1-12 3 10 10 0 0 1-13-1 7 7 0 0 1-8-6Z" fill="#fff"/><path d="M41 22c6-3 13 0 14 8 0 6-4 10-8 10s-8-5-8-10Z" fill="#4a2f20"/><path d="M41 22c-5-2-8 1-8 5 0 5 6 6 8 3 1-2 0-4-2-4" stroke="#f5b82e" stroke-width="3" fill="none" stroke-linecap="round"/><circle cx="49" cy="28" r="1.600" fill="#fff"/></symbol>
        <symbol id="m-coeur" viewBox="0 0 58 64"><path d="M29 54C12 42 5 33 5 23c0-8 6-13 12-13 5 0 10 3 12 8 2-5 7-8 12-8 6 0 12 5 12 13 0 10-7 19-24 31Z" fill="#FB7212"/><path d="M13 24c0-4 2-6 5-6" stroke="#ffd9c0" stroke-width="3.500" stroke-linecap="round" fill="none"/></symbol>
        <symbol id="m-fleur" viewBox="0 0 58 64"><path d="M29 30v32" stroke="#6fc79f" stroke-width="3.500" stroke-linecap="round"/><path d="M29 52c-3-9-10-10-16-9 1 7 8 11 16 9ZM29 57c3-8 10-9 15-8-1 6-8 10-15 8Z" fill="#6fc79f"/><g fill="#ffb07a">@foreach ([0, 72, 144, 216, 288] as $a)<ellipse cx="29" cy="11" rx="7" ry="10" transform="rotate({{ $a }} 29 22)"/>@endforeach</g><circle cx="29" cy="22" r="6.500" fill="#f5b82e"/></symbol>
        <symbol id="m-oeuf" viewBox="0 0 58 64"><path d="M29 6c11 0 20 18 20 32 0 13-9 21-20 21S9 51 9 38C9 24 18 6 29 6Z" fill="#fff"/><path d="M11 29h36l2 8-6 5-7-5-7 5-7-5-7 5-6-5Z" fill="#FB7212"/><circle cx="22" cy="20" r="3" fill="#f5b82e"/><circle cx="35" cy="20" r="3" fill="#f5b82e"/><circle cx="20" cy="50" r="3" fill="#5fa3e0"/><circle cx="29" cy="52" r="3" fill="#5fa3e0"/><circle cx="38" cy="50" r="3" fill="#5fa3e0"/></symbol>
        <symbol id="m-engrenage" viewBox="0 0 58 64"><g fill="#f5b82e">@foreach ([0, 45, 90, 135] as $a)<rect x="24" y="8" width="10" height="48" rx="3" transform="rotate({{ $a }} 29 32)"/>@endforeach<circle cx="29" cy="32" r="18"/></g><circle cx="29" cy="32" r="8" fill="#0a3157"/></symbol>
        <symbol id="m-drapeau" viewBox="0 0 58 64"><path d="M6 6v56" stroke="#d5e2f1" stroke-width="4" stroke-linecap="round"/><path d="M8 9h16v30H8Z" fill="#FF8200"/><path d="M24 9h16v30H24Z" fill="#fff"/><path d="M40 9h16v30H40Z" fill="#009A44"/></symbol>
        <symbol id="m-feu" viewBox="0 0 58 64"><g stroke-width="3" stroke-linecap="round">@foreach (range(0, 330, 30) as $a)<path d="M29 20V{{ $a % 60 ? 12 : 6 }}" stroke="{{ $a % 60 ? '#fff' : '#FB7212' }}" transform="rotate({{ $a }} 29 32)"/>@endforeach</g><circle cx="29" cy="32" r="3.500" fill="#f5b82e"/></symbol>
        <symbol id="m-colombe" viewBox="0 0 58 64"><path d="M4 26c10 2 14 6 18 10C20 22 24 10 34 4c1 10 2 16 6 22 4-4 10-4 13 0l5 3-6 2c-1 12-10 20-22 20-6 0-10 2-15 6 0-6 1-9 4-12C11 41 6 34 4 26Z" fill="#fff"/><circle cx="48" cy="28" r="1.600" fill="#0C4173"/><path d="M57 30c-2 7-5 11-9 14" stroke="#6fc79f" stroke-width="2.500" fill="none" stroke-linecap="round"/><path d="M54 37c4 0 5 3 5 5-4 0-6-2-5-5ZM50 41c-4-1-6 1-7 3 4 2 6 0 7-3Z" fill="#6fc79f"/></symbol>
        <symbol id="m-cravate" viewBox="0 0 58 64"><path d="M12 6 29 18 46 6l5 12-14 10-8-8-8 8L7 18Z" fill="#fff"/><path d="M24 18h10l3 7-4 5h-8l-4-5Z" fill="#d95e06"/><path d="M25 30h8l6 22-10 10-10-10Z" fill="#FB7212"/><path d="m22 43 13-6M20 51l17-8" stroke="#ffd9c0" stroke-width="3"/></symbol>
    </defs>
</svg>
<div class="fm noprint">
    <div class="fm-in">
        @foreach ($cotes as $cote => $dessins)
            @if ($cote === 'droite')
                <div class="fm-texte"><p class="fm-titre">{{ $bande['titre'] }}</p><p class="fm-sous">{{ $bande['texte'] }}</p></div>
            @endif
            <div class="fm-cote {{ $cote }}" aria-hidden="true">
                @foreach ($dessins as $place => $m)<svg class="{{ $place }} {{ $mouvement[$m] }}"><use href="#m-{{ $m }}"/></svg>@endforeach
            </div>
        @endforeach
    </div>
    <div class="fm-route" aria-hidden="true"><svg class="fm-car" viewBox="0 0 46 20"><rect x="1" y="1" width="44" height="14" rx="4" fill="#FB7212"/><path d="M5 4h7v5H5ZM14 4h7v5h-7ZM23 4h7v5h-7ZM33 4h10l1 6H33Z" fill="#fff"/><circle cx="11" cy="15.500" r="4" fill="#061d36" stroke="#fff" stroke-width="1.500"/><circle cx="35" cy="15.500" r="4" fill="#061d36" stroke="#fff" stroke-width="1.500"/></svg></div>
</div>
