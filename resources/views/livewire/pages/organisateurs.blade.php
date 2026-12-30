<div class="page-form">
    <section class="form-intro">
        <h1>Un meilleur transport, c’est plus de public à votre événement</h1>
        <p class="lead-txt">Concert, festival, match, journée rétro ou sortie : CotaTrans organise l’aller-retour de votre public, de la vente des places jusqu’au contrôle à la montée.</p>
        <p class="lead-txt"><b>Pourquoi nous confier le transport ?</b> Beaucoup de participants renoncent à venir à cause d’un mauvais transport : trop cher, trop loin, pas de retour sûr. CotaTrans règle ce problème pour vous, et votre public est plus nombreux.</p>
        <ul class="perks" id="avantages-orga">
            <li><x-ico name="route" /> <span><b>Lignes et arrêts sur mesure</b> dans les quartiers de votre public</span></li>
            <li><x-ico name="wallet" /> <span><b>Vente en ligne</b> et paiement Mobile Money, sans gestion de caisse</span></li>
            <li><x-ico name="qr" /> <span><b>Billets QR</b> contrôlés à l’aller et au retour</span></li>
            <li><x-ico name="chat" /> <span><b>Un lien à partager</b> à votre communauté dès l’accord trouvé</span></li>
        </ul>
        <p class="hint">Réponse sous 48 h ouvrées. Aucun engagement.</p>
    </section>

    <section class="panel form-card">
        @if ($envoye)
            <div class="done" role="status">
                <span class="done-ico"><x-ico name="check-circle" size="34" /></span>
                <h2>Demande envoyée ! Nous préparons votre devis.</h2>
                <p>Merci {{ \Illuminate\Support\Str::of($nom)->before(' ') }}. Nous étudions votre événement et revenons vers vous à <strong>{{ $email }}</strong>.</p>
                <a href="{{ route('home') }}" class="btn btn-ghost">Retour à l’accueil</a>
            </div>
        @else
            <h2>Demander un devis en 2 minutes</h2>
            <p class="hint">Vous partez en petit groupe, avec un car rien que pour vous ? <a href="{{ route('groupe.demande') }}">Demandez plutôt un voyage de groupe</a> : vous suivez votre devis en ligne.</p>
            <form wire:submit="envoyer" novalidate>
                <div class="hp" aria-hidden="true"><label>Site web <input type="text" wire:model="site_web" tabindex="-1" autocomplete="off"></label></div>

                <fieldset>
                    <legend>Vous</legend>
                    <div class="grid2">
                        <label class="field">Nom complet *
                            <input type="text" wire:model.blur="nom" autocomplete="name">
                            @error('nom') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Organisation
                            <input type="text" wire:model.blur="organisation" autocomplete="organization" placeholder="Facultatif">
                        </label>
                        <label class="field">E-mail *
                            <input type="email" wire:model.blur="email" autocomplete="email">
                            @error('email') <span class="err">{{ $message }}</span> @enderror
                        </label>
                        <label class="field">Téléphone / WhatsApp *
                            <input type="tel" wire:model.blur="tel" inputmode="tel" autocomplete="tel">
                            @error('tel') <span class="err">{{ $message }}</span> @enderror
                        </label>
                    </div>
                </fieldset>

                @include('livewire.pages.partials.champs-trajet')

                <label class="field">Autres précisions
                    <textarea rows="2" wire:model.blur="message" maxlength="3000" placeholder="Facultatif"></textarea>
                    @error('message') <span class="err">{{ $message }}</span> @enderror
                </label>

                <button type="submit" class="cta center" wire:loading.attr="disabled">
                    <span wire:loading.remove wire:target="envoyer">Demander mon devis</span>
                    <span wire:loading wire:target="envoyer">Envoi…</span>
                </button>
                <p class="hint" style="text-align:center">En envoyant ce formulaire, vous acceptez d’être recontacté par CotaTrans. <a href="{{ route('confidentialite') }}">Confidentialité</a></p>
            </form>
        @endif
    </section>
    @include('livewire.pages.partials.form-styles')
</div>
