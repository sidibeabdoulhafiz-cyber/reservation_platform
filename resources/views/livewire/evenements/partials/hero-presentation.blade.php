{{-- Présentation de CotaTrans (bannière seule ou 1re diapositive du carrousel). $hero : photo de fond facultative. --}}
<div class="in hero-grid">
    <div class="hero-text">
        <h1>Zéro stress, <em>zéro retard.</em><span class="h1-sub">Votre aller-retour en car pour vos événements et sorties.</span></h1>
        <p class="hero-long">Concert, festival ou match : réservez votre place dans un car qui passe près de chez vous et vous ramène après l’événement. Un billet QR par passager.</p>

        <div class="hero-cta">
            <a href="#evenements" class="btn btn-lg">Voir les événements <x-ico name="arrow-right" size="18" /></a>
            <a href="#comment-ca-marche" class="btn btn-lg btn-ghost-light">Comment ça marche</a>
        </div>
        <a href="{{ route('organisateurs') }}" class="hero-orga" data-devis-cta><x-ico name="chat" size="17" /> <span class="hero-orga-pre">Organisateur ?</span> <b>Demander un devis transport</b> <x-ico name="arrow-right" size="15" /></a>

        <ul class="hero-points">
            <li><x-ico name="check-circle" size="18" /> Aller et retour inclus</li>
            <li><x-ico name="check-circle" size="18" /> Paiement Mobile Money</li>
            <li><x-ico name="check-circle" size="18" /> Billet QR par passager</li>
        </ul>
    </div>

    @unless ($hero)
        {{-- Illustration : un billet CotaTrans type (décoratif, données d'exemple). --}}
        <div class="hero-visu" aria-hidden="true">
            <div class="pass">
                <div class="pass-top">
                    <img src="{{ asset('images/logo-icone-blanc.svg') }}" alt="" width="30" height="30">
                    <div><small>Billet aller-retour</small><b>Concert · Sam. 20h00</b></div>
                    <span class="pass-ex">Exemple</span>
                </div>
                <div class="pass-route">
                    <div class="pr-pt"><small>Ramassage</small><b>Cocody</b><span>17h30</span></div>
                    <div class="pr-ligne"><i></i><span class="pr-bus"><x-ico name="bus" size="18" /></span></div>
                    <div class="pr-pt fin"><small>Arrivée</small><b>Le Plateau</b><span>18h45</span></div>
                </div>
                <div class="pass-ret"><x-ico name="route" size="16" /> Retour garanti après l’événement · <b>23h30</b></div>
                <div class="pass-perf"></div>
                <div class="pass-bas">
                    <svg class="pass-qr" viewBox="0 0 21 21" shape-rendering="crispEdges">
                        @php
                            // Motif de QR décoratif (stable d'un chargement à l'autre).
                            $cases = '';
                            for ($y = 0; $y < 21; $y++) {
                                for ($x = 0; $x < 21; $x++) {
                                    $coin = ($x < 7 && $y < 7) || ($x > 13 && $y < 7) || ($x < 7 && $y > 13);
                                    if ($coin) { continue; }
                                    if ((($x * 7 + $y * 13 + $x * $y) % 5) < 2) { $cases .= "<rect x=\"$x\" y=\"$y\" width=\"1\" height=\"1\"/>"; }
                                }
                            }
                        @endphp
                        <g fill="#0b1d33">{!! $cases !!}</g>
                        @foreach ([[0, 0], [14, 0], [0, 14]] as [$cx, $cy])
                            <rect x="{{ $cx + .5 }}" y="{{ $cy + .5 }}" width="6" height="6" fill="none" stroke="#0b1d33" stroke-width="1"/>
                            <rect x="{{ $cx + 2 }}" y="{{ $cy + 2 }}" width="3" height="3" fill="#0b1d33"/>
                        @endforeach
                    </svg>
                    <div class="pass-infos">
                        <div><small>Passager</small><b>1 / 3</b></div>
                        <div><small>Paiement</small><b class="ok">Confirmé</b></div>
                        <div class="mono">CT-7Q4K-21</div>
                    </div>
                </div>
            </div>
            <div class="pass-notif"><span class="pn-ico"><x-ico name="bell" size="16" /></span><span><b>Votre car arrive</b><small>Arrêt Cocody · dans 6 min</small></span></div>
        </div>
    @endunless
</div>
