{{-- Écran « Bonne année » : montré une fois par visite, fermé au moindre clic. Caché par défaut : sans JavaScript, le site reste accessible. --}}
<div id="fete-ouverture" class="fete-ouverture noprint" role="dialog" aria-modal="true" aria-labelledby="fete-titre" hidden>
    <div class="fete-etoiles" aria-hidden="true"></div>
    @foreach ([[18, 24, 0], [80, 20, .7], [12, 74, 1.3], [86, 72, 1.9], [50, 12, 2.4]] as [$x, $y, $delai])
        <svg class="fete-feu" viewBox="-60 -60 120 120" style="left:{{ $x }}%;top:{{ $y }}%;animation-delay:{{ $delai }}s" aria-hidden="true">
            @for ($a = 0; $a < 360; $a += 30)
                <g transform="rotate({{ $a }})"><path d="M0-20V-46" stroke="{{ $a % 60 ? '#fff' : '#FB7212' }}" stroke-width="3" stroke-linecap="round"/><circle cy="-54" r="2.6" fill="#ffb07a"/></g>
            @endfor
        </svg>
    @endforeach
    <div class="fete-carte">
        <img src="{{ asset('images/logo-horizontal-blanc.svg') }}" alt="CotaTrans" width="148" height="42">
        <p class="fete-annee" aria-hidden="true">{{ \App\Support\Fetes::annee() }}</p>
        <h2 id="fete-titre">Bonne et heureuse année {{ \App\Support\Fetes::annee() }} !</h2>
        <p>Merci de voyager avec nous. Que chaque sortie de cette année soit une belle route.</p>
        <button type="button" class="btn btn-lg">Entrer sur le site</button>
    </div>
</div>
<script>
    (function () {
        var o = document.getElementById('fete-ouverture'), cle = 'ct_annee_{{ \App\Support\Fetes::annee() }}';
        try { if (sessionStorage.getItem(cle)) return; } catch (e) {}
        var b = o.querySelector('button'), racine = document.documentElement;
        o.hidden = false; racine.style.overflow = 'hidden'; b.focus({ preventScroll: true });
        function fermer() {
            try { sessionStorage.setItem(cle, '1'); } catch (e) {}
            document.removeEventListener('keydown', touche); racine.style.overflow = ''; o.classList.add('fermee');
            setTimeout(function () { o.remove(); }, 450);
        }
        function touche(e) { if (e.key === 'Escape') fermer(); else if (e.key === 'Tab') { e.preventDefault(); b.focus(); } }
        o.addEventListener('click', fermer); document.addEventListener('keydown', touche);
    })();
</script>
