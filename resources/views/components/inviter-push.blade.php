{{--
    Notifications actives par défaut, sur tout le site, pour chaque compte connecté.
    CotaTrans ne demande rien : seule la question du téléphone s'affiche, une fois. Déjà accordée : l'appareil est abonné en silence.
    Cette fenêtre ne sert qu'à l'iPhone : Apple exige d'abord d'ajouter CotaTrans à l'écran d'accueil.
--}}
@if (auth()->check() && (auth()->user()->alertes_actives ?? true) && \App\Support\Alertes::actives() && \App\Support\Alertes::pushDisponible())
    {{-- Jamais par-dessus le formulaire de réservation, le scanner ou la conduite (les autres pages des agents et chauffeurs la montrent) : l'abonnement automatique y marche quand même. --}}
    <div class="push-invite noprint" role="dialog" aria-labelledby="push-invite-titre" hidden
         data-push-invite data-cle="{{ config('cotatrans.vapid.public') }}" data-compte="{{ auth()->id() }}"
         data-discret="{{ request()->routeIs('evenements.*', 'controle.scanner', 'conducteur.trajet') ? '1' : '0' }}">
        <span class="push-invite-ico"><x-ico name="bell" size="24" /></span>
        <div class="push-invite-txt">
            <b id="push-invite-titre">Ne ratez pas votre car</b>
            <p>Ajoutez CotaTrans à votre écran d’accueil pour recevoir votre billet et l’arrivée de votre car.</p>
        </div>
        <div class="push-invite-act">
            <button type="button" class="btn" data-push-oui>Voir comment faire</button>
            <button type="button" class="push-invite-non" data-push-non>Plus tard</button>
        </div>
    </div>
    <script src="{{ asset('js/cotatrans-push.js') }}?v={{ @filemtime(public_path('js/cotatrans-push.js')) }}" defer></script>
@endif
