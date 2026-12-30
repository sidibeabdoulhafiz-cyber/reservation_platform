{{-- Présentation de CotaTrans (bannière seule ou 1re diapositive du carrousel). $hero : photo de fond facultative. --}}
<div class="in hero-grid">
    <div class="hero-text">
        <h1>Zéro stress, <em>zéro retard.</em><span class="h1-sub">Votre transport en car avec chauffeur, à Abidjan et de ville en ville.</span></h1>
        <p class="hero-long">Votre personnel, vos élèves, votre club, votre groupe ou votre événement : dites-nous qui vous transportez, nous préparons le véhicule, le chauffeur et le trajet.</p>

        <div class="hero-cta">
            <a href="#services" class="btn btn-lg">Choisir mon service <x-ico name="arrow-right" size="18" /></a>
            @if ($avecEvenements)<a href="#evenements" class="btn btn-lg btn-ghost-light">Voir les événements</a>@else<a href="#comment-ca-marche" class="btn btn-lg btn-ghost-light">Comment ça marche</a>@endif
        </div>
        <a href="{{ route('organisateurs') }}" class="hero-orga" data-devis-cta><x-ico name="chat" size="17" /> <span class="hero-orga-pre">Vous organisez un événement ?</span> <b>Demander un devis transport</b> <x-ico name="arrow-right" size="15" /></a>

        <ul class="hero-points">
            <li><x-ico name="check-circle" size="18" /> Devis gratuit</li>
            <li><x-ico name="check-circle" size="18" /> Chauffeur dédié</li>
            <li><x-ico name="check-circle" size="18" /> Paiement Mobile Money</li>
        </ul>
    </div>

    @unless ($hero)
        {{-- Illustration : un circuit CotaTrans type (décoratif, données d'exemple). --}}
        <div class="hero-visu" aria-hidden="true">
            <div class="pass">
                <div class="pass-top">
                    <img src="{{ asset('images/logo-icone-blanc.svg') }}" alt="" width="30" height="30">
                    <div><small>Transport du personnel</small><b>Circuit du matin · lun. au ven.</b></div>
                    <span class="pass-ex">Exemple</span>
                </div>
                <div class="pass-route">
                    <div class="pr-pt"><small>Ramassage</small><b>Yopougon</b><span>06h15</span></div>
                    <div class="pr-ligne"><i></i><span class="pr-bus"><x-ico name="bus" size="18" /></span></div>
                    <div class="pr-pt fin"><small>Arrivée</small><b>Zone 4</b><span>07h30</span></div>
                </div>
                <div class="pass-ret"><x-ico name="route" size="16" /> Retour après le travail · <b>17h30</b></div>
                <div class="pass-perf"></div>
                <div class="pass-bas">
                    <div class="pass-arrets"><span>Siporex</span><span>Niangon</span><span>Treichville</span></div>
                    <div class="pass-infos">
                        <div><small>Équipe</small><b>28 personnes</b></div>
                        <div><small>Forfait</small><b class="ok">Au mois</b></div>
                    </div>
                </div>
            </div>
            <div class="pass-notif"><span class="pn-ico"><x-ico name="bell" size="16" /></span><span><b>Votre car arrive</b><small>Arrêt Siporex · dans 6 min</small></span></div>
        </div>
    @endunless
</div>
