<div class="evt-page">
    @php
        $evt = $this->evenement;
        $depart = $this->depart;
        $tarif = $this->tarif;
        $prix = $this->prixUnitaire;
        $max = $this->maxPossible;
        $complet = $this->canal === 'transport' ? ($depart && $this->restant === 0 && ! $this->renfort) : ($this->typeBillet && $this->restant === 0);
        $n = 1;
        $transport = $canal === 'transport';
    @endphp

    <a href="{{ route('home') }}#evenements" class="back noprint"><x-ico name="arrow-left" size="18" /> Tous les événements</a>

    {{-- En-tête événement --}}
    <header class="evt-hero">
        <x-evenement-cover :evenement="$evt" :badge="false" :eager="true" class="evt-cover" />
        <div class="evt-info">
            @if ($evt->estPrive())
                <div class="prive-tag"><x-ico name="lock" size="15" /> Événement privé · accès sur invitation</div>
            @endif
            <h1>{{ $evt->titre }}</h1>
            @if ($evt->accroche)
                <p class="lead">{{ $evt->accroche }}</p>
            @endif
            <ul class="facts">
                <li class="fact-date"><x-ico name="calendar" size="17" /> {{ $evt->debut_at->locale('fr')->translatedFormat('l j F Y · H\hi') }}</li>
                <li><x-ico name="pin" size="17" /> {{ $evt->lieu }}, {{ $evt->ville }}</li>
                @if ($depart)
                    <li><x-ico name="bus" size="17" /> Départ {{ $depart->nom }} · {{ $depart->depart_at->format('H\hi') }}@if ($depart->retourTexte()) · retour {{ $depart->retourTexte('H\hi') }}@endif</li>
                @endif
            </ul>
            <x-partage :url="$evt->urlPublique()" titre="Partager"
                :texte="'🚌 '.$evt->titre.' · '.$evt->debut_at->locale('fr')->translatedFormat('j F').' à '.$evt->lieu.' : réservez votre aller-retour en car avec CotaTrans'" />
            @if ($evt->description)
                <details class="desc">
                    <summary>À propos de l’événement</summary>
                    <p>{!! nl2br(e($evt->description)) !!}</p>
                </details>
            @endif
        </div>
    </header>

    @if (! $this->open)
        <div class="alert alert-warn"><x-ico name="info" /> Les réservations sont fermées pour le moment. Revenez un peu plus tard.</div>
    @endif

    @if ($errors->has('reservation') || $errors->has('quantite') || $errors->has('depart_id') || $errors->has('zone_id') || $errors->has('type_billet_id'))
        <div class="alert alert-err" role="alert">
            <x-ico name="alert" />
            <div>
                @foreach (['reservation', 'quantite', 'depart_id', 'zone_id', 'type_billet_id'] as $k)
                    @error($k) <div>{{ $message }}</div> @enderror
                @endforeach
            </div>
        </div>
    @endif

    @if ($this->departs->isEmpty() && $this->typesBillets->isEmpty())
        <div class="panel empty">
            <x-ico name="calendar" size="34" />
            <h3>Pas encore de départ ouvert</h3>
            <p class="hint">Les places pour cet événement ne sont pas encore en vente. Revenez bientôt.</p>
            <a href="{{ route('home') }}#evenements" class="btn btn-ghost" style="margin-top:12px">Voir d’autres événements</a>
        </div>
    @else
        {{-- Passagers gérés dans le navigateur : ajout/retrait instantanés, noms invités obligatoires. --}}
        <form class="booking" wire:submit="reserve" novalidate
              x-data="{
                  qte: $wire.entangle('quantite'),
                  noms: $wire.entangle('passagers'),
                  tels: $wire.entangle('telephones'),
                  moi: $wire.entangle('pourMoi'),
                  tente: false,
                  fcfa(v) { return String(Math.max(0, v || 0)).replace(/\B(?=(\d{3})+(?!\d))/g, ' '); },
                  ajuster() { const n = this.noms.slice(0, this.qte); while (n.length < this.qte) n.push(''); this.noms = n;
                      const t = this.tels.slice(0, this.qte); while (t.length < this.qte) t.push(''); this.tels = t; },
                  autres: null,
                  choisir(m) {
                      if (m === this.moi || (m && $wire.dejaRef)) return;
                      // Les noms déjà écrits reviennent si le client change d'avis.
                      if (m) { this.autres = { noms: [...this.noms], tels: [...this.tels] }; this.noms = ['']; this.tels = ['']; this.qte = 1; }
                      else if (this.autres) { this.qte = Math.max(1, Math.min(this.autres.noms.length, $wire.maxQte)); this.noms = this.autres.noms; this.tels = this.autres.tels; this.ajuster(); }
                      this.moi = m; this.tente = false; if (! m) this.$nextTick(() => this.$root.querySelector('.pax-list input')?.focus());
                  },
                  ajouter() { if (this.moi || this.qte >= $wire.maxQte) return; this.qte++; this.ajuster(); this.$nextTick(() => { const l = this.$root.querySelectorAll('.pax-list input[type=text]'); l[l.length - 1]?.focus(); }); },
                  moins() { if (this.qte > 1) { this.qte--; this.ajuster(); } },
                  retirer(i) { if (this.qte <= 1) return; this.noms = this.noms.filter((_, k) => k !== i); this.tels = this.tels.filter((_, k) => k !== i); this.qte--; },
                  manque(i) { return ! this.moi && (this.noms[i] || '').replace(/[^\p{L}]/gu, '').length < 2; },
                  verifierNoms(e) {
                      this.ajuster();
                      const i = this.noms.findIndex((_, k) => this.manque(k));
                      if (i === -1) return true;
                      this.tente = true; e.preventDefault(); e.stopImmediatePropagation();
                      this.$nextTick(() => { const champ = this.$root.querySelectorAll('.pax-list input[type=text]')[i]; champ?.scrollIntoView({ behavior: 'smooth', block: 'center' }); setTimeout(() => champ?.focus({ preventScroll: true }), 350); });
                      return false;
                  },
              }">
            <div class="panel steps-panel">
                @if ($evt->surPlusieursJours() && $this->jours->isNotEmpty())
                    <fieldset class="jours-evt">
                        <legend><span class="num">{{ $n++ }}</span> Quel jour venez-vous ? <span class="nb-departs">{{ $evt->joursListe()->count() }} jours</span></legend>
                        <div class="jours-chx" role="radiogroup" aria-label="Jour de l’événement">
                            @foreach ($evt->joursListe() as $dj)
                                @php $j = $dj->toDateString(); $dj = $dj->copy()->locale('fr'); $onJ = $jour === $j; $dispo = $this->jours->contains($j); @endphp
                                <button type="button" role="radio" aria-checked="{{ $onJ ? 'true' : 'false' }}" @class(['on' => $onJ]) wire:key="jour-{{ $j }}" wire:click="choisirJour('{{ $j }}')" @disabled(! $dispo)>
                                    <small>{{ $dj->translatedFormat('D') }}</small><b>{{ $dj->format('j') }}</b><small>{{ $dispo ? $dj->translatedFormat('M') : 'Bientôt' }}</small>
                                </button>
                            @endforeach
                        </div>
                        <p class="hint step-hint">Chaque jour a ses propres départs et billets. Pour venir plusieurs jours, faites une réservation par jour.</p>
                    </fieldset>
                @endif
                @if ($this->departs->isNotEmpty() && $this->typesBillets->isNotEmpty())
                    <div class="seg seg-full" role="tablist" aria-label="Type de réservation">
                        <button type="button" role="tab" aria-selected="{{ $transport ? 'true' : 'false' }}" class="{{ $transport ? 'on' : '' }}" wire:click="$set('canal', 'transport')"><x-ico name="bus" size="18" /> Transport</button>
                        <button type="button" role="tab" aria-selected="{{ ! $transport ? 'true' : 'false' }}" class="{{ ! $transport ? 'on' : '' }}" wire:click="$set('canal', 'billet')"><x-ico name="ticket" size="18" /> Billet d’entrée</button>
                    </div>
                @endif

                @if ($transport)
                    @if ($this->departs->count() > 1)
                        <fieldset>
                            @php $nbDeparts = $this->departs->count(); @endphp
                            <legend><span class="num">{{ $n++ }}</span> Choisissez votre départ <span class="nb-departs">{{ $nbDeparts }} départs</span></legend>
                            <div class="defile" x-data="{ debut: true, fin: {{ $nbDeparts > 2 ? 'false' : 'true' }},
                                    maj() { const c = $refs.c; this.debut = c.scrollLeft < 8; this.fin = c.scrollLeft + c.clientWidth >= c.scrollWidth - 8; },
                                    suivant(s) { $refs.c.scrollBy({ left: s * $refs.c.clientWidth * 0.8, behavior: 'smooth' }); } }"
                                 x-init="$nextTick(() => maj())" :class="{ 'a-gauche': !debut, 'a-droite': !fin }">
                            <div class="chips departs {{ $nbDeparts <= 2 ? 'deux' : '' }}" role="radiogroup" aria-label="Départ" x-ref="c" x-on:scroll.passive="maj()">
                                @foreach ($this->departs as $d)
                                    @php $reste = $d->placesRestantes(); $choisi = (int) $depart_id === $d->id; $extra = $reste === 0 && $d->accepteRenfort(); @endphp
                                    <button type="button" class="chip {{ $choisi ? 'on' : '' }}" wire:key="dep-{{ $d->id }}" role="radio" aria-checked="{{ $choisi ? 'true' : 'false' }}"
                                            wire:click="choisirDepart({{ $d->id }})" x-on:click="$el.parentElement.querySelectorAll('.chip').forEach(e => e.classList.remove('on')); $el.classList.add('on')" @disabled($reste === 0 && ! $extra)>
                                        <span>
                                            <b>{{ $d->nom }}</b>
                                            @if ($d->vehicule)<small>{{ $d->vehicule->nom }}</small>@endif
                                            <small>{{ $d->depart_at->locale('fr')->translatedFormat('D j M · H\hi') }}</small>
                                            <small @class(['low' => $reste <= 3])>{{ $reste === 0 ? ($extra ? 'Complet · autre véhicule possible' : 'Complet') : $reste.' place'.($reste > 1 ? 's' : '').' restante'.($reste > 1 ? 's' : '').' sur '.$d->places_total }}</small>
                                        </span>
                                    </button>
                                @endforeach
                            </div>
                                <button type="button" class="defile-btn droite" x-show="!fin" x-on:click="suivant(1)" aria-label="Voir les autres départs"><x-ico name="arrow-right" size="18" /></button>
                                <button type="button" class="defile-btn gauche" x-show="!debut" x-cloak x-on:click="suivant(-1)" aria-label="Départs précédents"><x-ico name="arrow-left" size="18" /></button>
                            </div>
                            @if ($nbDeparts > 2)
                                <p class="defile-aide">Faites glisser pour voir les {{ $nbDeparts }} départs →</p>
                            @endif
                        </fieldset>
                    @endif

                    @if ($depart?->vehicule)
                        <div wire:key="v3d-{{ $depart->id }}-{{ $depart->vehicule->id }}">
                            <x-vehicule-3d :vehicule="$depart->vehicule" />
                        </div>
                    @endif

                    @if ($depart)
                        @php $rempli = $depart->places_total > 0 ? min(100, (int) round($depart->places_reservees / $depart->places_total * 100)) : 0; @endphp
                        <div class="places-car" role="status">
                            <div><x-ico name="bus" size="18" /> <span>{{ $depart->vehicule?->nom ?? 'Départ '.$depart->nom }}</span>
                                <b>{{ $this->restant === 0 ? 'Complet' : $this->restant.' place'.($this->restant > 1 ? 's' : '').' restante'.($this->restant > 1 ? 's' : '').' sur '.$depart->places_total }}</b></div>
                            <span class="places-jauge" aria-hidden="true"><i style="width:{{ $rempli }}%"></i></span>
                        </div>
                    @endif

                    <fieldset>
                        <legend><span class="num">{{ $n++ }}</span> Où montez-vous ?</legend>
                        <p class="hint step-hint">Le car passe par ces arrêts, dans cet ordre. Choisissez le plus proche de chez vous.</p>
                        @php $promoDepart = $this->tarifs->map->promotionAppliquee()->filter()->first(); @endphp
                        @if ($promoDepart)
                            <div class="promo-band" role="note">
                                <span class="promo-pill">{{ $promoDepart->libelleReduction() }}</span>
                                <span><b>{{ $promoDepart->nom }}</b> · prix réduits jusqu’au {{ $promoDepart->fin_at->locale('fr')->translatedFormat('j F à H\hi') }}</span>
                            </div>
                        @endif
                        <ol class="route" role="radiogroup" aria-label="Itinéraire">
                            @foreach ($this->tarifs as $t)
                                @php $choisi = (int) $zone_id === $t->zone_id; @endphp
                                <li class="stop {{ $t->principal ? 'principal' : '' }} {{ $choisi ? 'on' : '' }}" wire:key="z-{{ $t->id }}">
                                    <button type="button" class="body" role="radio" aria-checked="{{ $choisi ? 'true' : 'false' }}"
                                            aria-label="{{ $t->zone->nom }}, passage vers {{ $t->heure() ?? 'heure à confirmer' }}, {{ number_format($t->prixApplique(), 0, ',', ' ') }} francs{{ $t->promotionAppliquee() ? ' au lieu de '.number_format($t->prix, 0, ',', ' ') : '' }}"
                                            wire:click="choisirArret({{ $t->zone_id }})"
                                            x-on:click="$el.closest('ol').querySelectorAll('.stop').forEach(e => e.classList.remove('on')); $el.parentElement.classList.add('on')">
                                        <span class="time">{{ $t->heure() ?? '—' }}</span>
                                        <span class="dot" aria-hidden="true"></span>
                                        <span class="name">
                                            <b>{{ $t->zone->nom }} @if ($t->principal)<span class="tag-main">Principal</span>@endif</b>
                                            @if ($t->point_rdv)<small>{{ $t->point_rdv }}</small>@endif
                                        </span>
                                        @if ($t->promotionAppliquee())
                                            <span class="price promo"><s aria-label="Prix normal">{{ number_format($t->prix, 0, ',', ' ') }} F</s> {{ number_format($t->prixApplique(), 0, ',', ' ') }} F</span>
                                        @else
                                            <span class="price">{{ number_format($t->prix, 0, ',', ' ') }} F</span>
                                        @endif
                                    </button>
                                </li>
                            @endforeach
                        </ol>
                        <div class="route-end"><span></span><x-ico name="flag" size="18" /><span>Arrivée : {{ $evt->lieu }}</span></div>
                    </fieldset>
                @else
                    <fieldset>
                        <legend><span class="num">{{ $n++ }}</span> Catégorie de billet</legend>
                        <div class="opts" role="radiogroup" aria-label="Catégorie de billet">
                            @foreach ($this->typesBillets as $cat)
                                @php $reste = $cat->placesRestantes(); $choisi = (int) $type_billet_id === $cat->id; @endphp
                                <button type="button" class="opt {{ $choisi ? 'on' : '' }}" wire:key="cat-{{ $cat->id }}" role="radio" aria-checked="{{ $choisi ? 'true' : 'false' }}"
                                        wire:click="choisirCategorie({{ $cat->id }})" x-on:click="$el.parentElement.querySelectorAll('.opt').forEach(e => e.classList.remove('on')); $el.classList.add('on')" @disabled($reste === 0)>
                                    <span>
                                        <span>
                                            <b>{{ $cat->nom }}</b>
                                            @if ($cat->libelleValidite())<small class="cat-jour">{{ $cat->libelleValidite() }}</small>@endif
                                            <small>{{ $cat->description ?: ($reste === 0 ? 'Épuisé' : $reste.' restant(s)') }}</small>
                                        </span>
                                        <span class="price">{{ number_format($cat->prix, 0, ',', ' ') }} F</span>
                                    </span>
                                </button>
                            @endforeach
                        </div>
                    </fieldset>
                @endif

                <fieldset x-on:voir-passagers.window="$nextTick(() => $el.scrollIntoView({ behavior: 'smooth', block: 'start' }))" style="scroll-margin-top:90px">
                    <legend><span class="num">{{ $n++ }}</span> Qui voyage ?</legend>
                    <div class="qui" role="radiogroup" aria-label="Pour qui réservez-vous ?">
                        <button type="button" role="radio" x-on:click="choisir(true)" :class="{ on: moi }" :aria-checked="moi ? 'true' : 'false'" @class(['on' => $pourMoi]) @disabled($dejaRef !== '')>
                            <x-ico name="user" size="22" /><span><b>Pour moi</b><small>{{ $dejaRef !== '' ? 'Vous avez déjà votre billet' : '1 billet, à mon nom' }}</small></span>
                        </button>
                        <button type="button" role="radio" x-on:click="choisir(false)" :class="{ on: ! moi }" :aria-checked="moi ? 'false' : 'true'" @class(['on' => ! $pourMoi])>
                            <x-ico name="users" size="22" /><span><b>Pour quelqu’un d’autre</b><small>1 ou plusieurs billets, à leurs noms</small></span>
                        </button>
                    </div>
                    @if ($dejaRef !== '')
                        <div class="deja-billet" role="status">
                            <x-ico name="ticket" size="20" />
                            <span><b>Vous avez déjà un billet à votre nom pour ce trajet.</b> Celui-ci est donc pour quelqu’un d’autre : écrivez son nom ci-dessous. <a href="{{ route('reservations.show', $dejaRef) }}">Voir ma réservation {{ $dejaRef }}</a></span>
                        </div>
                    @endif
                    <div class="pour-moi" x-show="moi" @if (! $pourMoi) style="display:none" @endif>
                        <x-ico name="ticket" size="24" />
                        <div>
                            <b>1 billet pour vous, et vous seul</b>
                            @auth
                                <p>Au nom de <strong>{{ auth()->user()->name }}</strong>. <a href="{{ route('profile.edit') }}">Corriger mon nom</a></p>
                            @else
                                <p>Au nom que vous écrivez plus bas, dans « Votre compte ».</p>
                            @endauth
                            <p>D’autres personnes viennent avec vous ? Réservez d’abord votre billet, puis revenez ici et choisissez « Pour quelqu’un d’autre ».</p>
                        </div>
                    </div>
                    <p class="autres-aide" x-show="! moi" @if ($pourMoi) style="display:none" @endif>Combien de personnes ? Écrivez le nom de chacune : elle aura son propre billet. <b>Ces billets ne sont pas pour vous.</b></p>
                    <div class="qty-row">
                        <div class="stepper" x-show="! moi" @if ($pourMoi) style="display:none" @endif>
                            <button type="button" x-on:click="moins()" :disabled="qte <= 1" aria-label="Retirer une personne" @disabled($quantite <= 1)><x-ico name="minus" /></button>
                            <output aria-live="polite" x-text="qte">{{ $quantite }}</output>
                            <button type="button" x-on:click="ajouter()" :disabled="qte >= $wire.maxQte" aria-label="Ajouter une personne" @disabled($quantite >= $max)><x-ico name="plus" /></button>
                        </div>
                        <span class="hint" style="margin:0">
                            @if ($complet)
                                <strong style="color:var(--err)">Complet</strong>
                            @else
                                <span x-show="! moi" @if ($pourMoi) style="display:none" @endif><span x-text="qte + ' personne' + (qte > 1 ? 's' : '')">{{ $quantite }} personne{{ $quantite > 1 ? 's' : '' }}</span> · max {{ $this->maxParCommande }} par réservation · </span>{{ $this->restant }} place{{ $this->restant > 1 ? 's' : '' }} libre{{ $this->restant > 1 ? 's' : '' }}
                            @endif
                        </span>
                    </div>
                    @if ($transport && $depart && ! $complet)
                        <p class="places-apres" x-show="qte <= $wire.reste" @if ($quantite > $this->restant) style="display:none" @endif
                           x-text="$wire.reste - qte > 0 ? 'Après votre réservation, il restera ' + ($wire.reste - qte) + ' place' + ($wire.reste - qte > 1 ? 's' : '') + ' dans ce véhicule.' : (qte > 1 ? 'Vous prenez les dernières places de ce véhicule.' : 'Vous prenez la dernière place de ce véhicule.')"></p>
                        <div class="renfort-note" role="status" x-show="qte > $wire.reste" @if ($quantite <= $this->restant) style="display:none" @endif>
                            <x-ico name="bus" size="20" />
                            <span><b>Votre commande est acceptée.</b>
                                <span x-text="$wire.reste === 0 ? 'Ce véhicule est complet.' : 'Il ne reste que ' + $wire.reste + ' place' + ($wire.reste > 1 ? 's' : '') + ' dans ce véhicule.'"></span>
                                Un autre véhicule sera mis à la disposition de votre groupe, qui voyagera ensemble. Si nous n’en trouvons pas, vous êtes remboursé à 100 %.</span>
                        </div>
                    @endif

                    <ol class="pax-list" x-show="! moi" wire:ignore @if ($pourMoi) style="display:none" @endif>
                        <template x-for="(nom, i) in noms" :key="i">
                            <li :class="{ 'pax-manque': tente && manque(i) }">
                                <label class="field">
                                    <span x-text="(noms.length > 1 ? 'Personne ' + (i + 1) + ' · n' : 'N') + 'om et prénom (obligatoire)'"></span>
                                    <span class="pax-input">
                                        <input type="text" x-model="noms[i]" maxlength="120" autocomplete="off" autocapitalize="words" enterkeyhint="next"
                                               :required="! moi" :aria-invalid="tente && manque(i) ? 'true' : 'false'"
                                               placeholder="Nom et prénom">
                                        <button type="button" class="pax-del" x-show="noms.length > 1" x-on:click="retirer(i)" :aria-label="'Retirer la personne ' + (i + 1)"><x-ico name="x" size="18" /></button>
                                    </span>
                                </label>
                                <label class="pax-tel">
                                    <span class="sr">Numéro WhatsApp de cette personne (facultatif)</span>
                                    <input type="tel" x-model="tels[i]" inputmode="tel" maxlength="20" autocomplete="off" placeholder="Son WhatsApp (facultatif, pour lui envoyer son billet)">
                                </label>
                                <span class="err" x-show="tente && manque(i)" x-text="'Écrivez le nom et le prénom de cette personne.'"></span>
                            </li>
                        </template>
                    </ol>
                    @foreach ([...$errors->get('passagers.*'), ...$errors->get('telephones.*')] as $msgs)
                        <span class="err" role="alert" style="display:block;margin-bottom:10px">{{ $msgs[0] }}</span>
                    @endforeach
                    <button type="button" class="add-pax" x-show="! moi && qte < $wire.maxQte" x-on:click="ajouter()" @if ($pourMoi || $quantite >= $max) style="display:none" @endif><x-ico name="plus" size="18" /> Ajouter une personne</button>
                    <p class="hint" x-show="! moi" @if ($pourMoi) style="display:none" @endif><x-ico name="info" size="15" style="vertical-align:-2px" /> Après le paiement, vous recevez un PDF par personne, à lui envoyer sur WhatsApp. Elle n’a pas besoin de compte. Son QR code est unique{{ $transport ? ' et vaut pour l’aller et le retour' : '' }}.</p>
                    <p class="hint" x-show="moi" @if (! $pourMoi) style="display:none" @endif><x-ico name="info" size="15" style="vertical-align:-2px" /> Après le paiement, vous recevez votre billet par e-mail. Il reste aussi dans « Mes réservations ».{{ $transport ? ' Il vaut pour l’aller et le retour.' : '' }}</p>
                </fieldset>

                @guest
                    <div id="inscription" x-ref="ident" @class(['ident', 'attention' => $errors->hasAny(['nom', 'tel', 'email', 'password'])])
                         x-data="{ secoue: false }"
                         x-on:attirer-inscription.window="secoue = false; $nextTick(() => { $el.scrollIntoView({ behavior: 'smooth', block: 'center' }); secoue = true; setTimeout(() => secoue = false, 1300); const i = $el.querySelector('input'); if (i) setTimeout(() => i.focus({ preventScroll: true }), 500); })"
                         :class="{ 'shake': secoue }">
                        <div class="ident-banner">
                            <x-ico name="user" size="20" />
                            <div><b>Dernière étape : votre compte</b><span>30 secondes, pour recevoir vos billets et les retrouver à tout moment.</span></div>
                        </div>
                        <fieldset>
                            <legend><span class="num">{{ $n++ }}</span> Votre compte</legend>
                            <div class="seg" role="tablist">
                                <button type="button" role="tab" class="{{ $mode === 'inscription' ? 'on' : '' }}" wire:click="$set('mode', 'inscription')">Je suis nouveau</button>
                                <button type="button" role="tab" class="{{ $mode === 'connexion' ? 'on' : '' }}" wire:click="$set('mode', 'connexion')">J’ai déjà un compte</button>
                            </div>

                            @if ($mode === 'inscription')
                                <p class="hint" style="margin:0 0 14px">Un compte est nécessaire pour retrouver vos billets. Il est créé en même temps que votre réservation.</p>
                                <div class="grid2">
                                    <label class="field">Nom complet
                                        <input type="text" wire:model.blur="nom" autocomplete="name" placeholder="Awa Koné">
                                        @error('nom') <span class="err">{{ $message }}</span> @enderror
                                    </label>
                                    <label class="field">Téléphone (WhatsApp)
                                        <input type="tel" wire:model.blur="tel" inputmode="tel" autocomplete="tel" placeholder="07 00 00 00 00">
                                        @error('tel') <span class="err">{{ $message }}</span> @enderror
                                    </label>
                                    <label class="field">E-mail
                                        <input type="email" wire:model.blur="email" autocomplete="email" placeholder="awa@exemple.com">
                                        @error('email') <span class="err">{{ $message }}</span> @enderror
                                    </label>
                                    <label class="field">Mot de passe
                                        <input type="password" wire:model="password" autocomplete="new-password" placeholder="8 caractères, dont un chiffre">
                                        @error('password') <span class="err">{{ $message }}</span> @enderror
                                    </label>
                                </div>
                            @else
                                <div class="grid2">
                                    <label class="field">E-mail
                                        <input type="email" wire:model.blur="email" autocomplete="username">
                                        @error('email') <span class="err">{{ $message }}</span> @enderror
                                    </label>
                                    <label class="field">Mot de passe
                                        <input type="password" wire:model="password" autocomplete="current-password">
                                        @error('password') <span class="err">{{ $message }}</span> @enderror
                                    </label>
                                </div>
                                <a class="hint" href="{{ route('password.request') }}">Mot de passe oublié ?</a>
                            @endif
                        </fieldset>
                    </div>
                @endguest
            </div>

            {{-- Récapitulatif --}}
            <aside class="side">
                <div class="recap panel">
                    <h3 class="recap-title">Votre trajet</h3>
                    @if ($transport && $depart)
                        <ol class="legs-list">
                            <li>
                                <span class="leg-tag">Aller</span>
                                <div>
                                    <small class="leg-nom">Départ {{ $depart->nom }}</small>
                                    <b>{{ $depart->depart_at->locale('fr')->translatedFormat('D j M') }} · {{ $tarif?->heure() ?? $depart->depart_at->format('H\hi') }}</b>
                                    <small>{{ $tarif?->zone?->nom ?? 'Votre arrêt' }}{{ $tarif?->point_rdv ? ' ('.$tarif->point_rdv.')' : '' }} → {{ $evt->lieu }}</small>
                                </div>
                            </li>
                            <li>
                                <span class="leg-tag ret">Retour</span>
                                <div>
                                    <b @if ($depart->retour_apres_min || ! $depart->retour_at) style="text-transform:none" @endif>{{ $depart->retourTexte('D j M · H\hi') ?? 'Après l’événement' }}</b>
                                    <small>{{ $evt->lieu }} → {{ $tarif?->zone?->nom ?? 'votre arrêt' }}</small>
                                </div>
                            </li>
                        </ol>
                    @elseif (! $transport)
                        <p class="hint" style="margin:0 0 8px">{{ $this->typeBillet?->nom }} · {{ $evt->debut_at->locale('fr')->translatedFormat('D j M · H\hi') }}</p>
                    @endif

                    <div class="recap-lines">
                        {{-- Avec une promotion : prix normal, puis la remise, puis le total réduit (6 000 − 1 000 = 5 000). --}}
                        @php $remiseU = $transport && $tarif?->promotionAppliquee() ? (int) $tarif->prix - $tarif->prixApplique() : 0; @endphp
                        <div><span x-text="qte + ' × ' + fcfa($wire.prixU + {{ $remiseU }}) + ' F'">{{ $quantite }} × {{ number_format($prix + $remiseU, 0, ',', ' ') }} F</span><span x-text="fcfa(($wire.prixU + {{ $remiseU }}) * qte) + ' F'">{{ number_format(($prix + $remiseU) * $quantite, 0, ',', ' ') }} F</span></div>
                        @if ($remiseU > 0)
                            <div class="recap-promo"><span>{{ $tarif->promotionAppliquee()->nom }}</span><span x-text="'−' + fcfa({{ $remiseU }} * qte) + ' F'">−{{ number_format($remiseU * $quantite, 0, ',', ' ') }} F</span></div>
                        @endif
                        <div class="recap-total"><span>Total</span><span x-text="fcfa($wire.prixU * qte) + ' FCFA'">{{ number_format($prix * $quantite, 0, ',', ' ') }} FCFA</span></div>
                    </div>

                    <ul class="reassure">
                        <li><x-ico name="wallet" size="17" /> {{ \App\Services\SasPay::actif() ? 'Wave, Orange Money, MTN, Moov ou carte' : 'Paiement Mobile Money (Wave)' }}</li>
                        @if ($transport && \App\Support\PaiementJourJ::actif())
                            <li><x-ico name="check-circle" size="17" /> Payez maintenant ou le jour J, à la montée</li>
                        @endif
                        @if ($transport)
                            <li><x-ico name="shield" size="17" /> Départ annulé par CotaTrans : remboursé à 100 %</li>
                        @endif
                        <li><x-ico name="qr" size="17" /> Un billet QR par passager</li>
                        <li><x-ico name="clock" size="17" /> Places bloquées {{ (int) \App\Models\Setting::get('delai_paiement_min', 30) }} min, le temps de choisir et de payer</li>
                    </ul>
                </div>

                <div class="bar">
                    <button class="cta" type="submit" @disabled(! $this->open || $prix < 1 || $complet) wire:loading.attr="disabled" wire:target="reserve"
                        @guest
                            x-on:click="
                                if (! verifierNoms($event)) return;
                                const bloc = document.getElementById('inscription');
                                const champs = bloc ? [...bloc.querySelectorAll('input')].filter(i => i.offsetParent !== null) : [];
                                if (champs.some(i => ! i.value.trim())) { $event.preventDefault(); window.dispatchEvent(new CustomEvent('attirer-inscription')); }
                            "
                        @endguest
                        @auth x-on:click="verifierNoms($event)" @endauth>
                        <span wire:loading.remove wire:target="reserve">{{ $complet ? 'Complet' : (auth()->check() ? 'Réserver et payer' : 'Créer mon compte et réserver') }}</span>
                        <span wire:loading wire:target="reserve">Un instant…</span>
                        <span class="amt" x-text="fcfa($wire.prixU * qte) + ' F'">{{ number_format($prix * $quantite, 0, ',', ' ') }} F</span>
                    </button>
                </div>
            </aside>
        </form>
    @endif

    @if (\App\Support\TransportVip::actif())
        {{-- Offre secondaire : discrète, sous la réservation du car (qui reste l'offre principale). --}}
        <a class="vip-teaser noprint" href="{{ route('vip.demande', ['evenement' => $evt->slug]) }}">
            <span class="vip-teaser-ico" aria-hidden="true"><x-ico name="crown" size="20" /></span>
            <span class="vip-teaser-txt">
                <b>Besoin de plus de confort ?</b>
                <span>Découvrez notre transport privé : un véhicule avec chauffeur rien que pour vous et vos proches.</span>
            </span>
            <x-ico name="arrow-right" size="18" />
        </a>
    @endif

    <style>
        .evt-hero { display: grid; gap: 20px; margin-bottom: 26px; }
        .evt-cover { border-radius: 28px; box-shadow: var(--shadow-lg); }
        .evt-info h1 { font-size: clamp(2rem, 5vw, 3.2rem); letter-spacing: -.04em; line-height: 1.02; }
        @media (min-width: 900px) { .evt-hero { grid-template-columns: minmax(0, 1.05fr) minmax(0, 1fr); align-items: center; gap: 36px; } }
        .evt-info h1 { color: var(--fg); }
        .prive-tag { display: inline-flex; align-items: center; gap: 6px; background: var(--fg); color: #fff; font: 600 12.5px var(--body); border-radius: 99px; padding: 5px 11px; margin-bottom: 10px; }
        .lead { color: var(--muted); font-size: 1.08rem; margin: 0 0 14px; }
        .facts { list-style: none; padding: 0; margin: 0; display: flex; flex-wrap: wrap; gap: 8px; }
        .facts li { display: inline-flex; align-items: center; gap: 8px; background: #fff; border: 1px solid var(--line); padding: 8px 14px; border-radius: 99px; font-size: 14.5px; font-weight: 500; box-shadow: var(--shadow-sm); }
        .facts .ico { color: var(--accent-dark); }
        .facts .fact-date { text-transform: capitalize; }
        .desc { margin-top: 14px; }
        .desc summary { cursor: pointer; font-weight: 600; color: var(--brand); min-height: 32px; }
        .desc p { color: var(--muted); }
        .booking { display: grid; grid-template-columns: minmax(0, 1fr); gap: 20px; align-items: start; }
        .booking > * { min-width: 0; max-width: 100%; }
        @media (min-width: 960px) { .booking { grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); gap: 28px; } .side { position: sticky; top: calc(var(--head-h) + 16px); } .side .bar { position: static; background: none; padding: 14px 0 0; } }
        .seg { display: inline-flex; background: var(--bg); border: 1px solid var(--line); border-radius: 99px; padding: 4px; margin-bottom: 14px; gap: 4px; }
        .seg button { border: 0; background: none; padding: 9px 16px; border-radius: 99px; font: 500 15px var(--body); cursor: pointer; color: var(--muted); min-height: 42px; display: inline-flex; align-items: center; justify-content: center; gap: 8px; }
        .seg button.on { background: var(--brand); color: #fff; font-weight: 600; box-shadow: 0 6px 14px -6px rgba(12,65,115,.6); }
        .seg-full { display: grid; grid-template-columns: 1fr 1fr; width: 100%; margin-bottom: 24px; }
        .step-hint { margin: -4px 0 12px; }
        .jours-evt { margin-bottom: 22px; }
        .jours-chx { display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
        .jours-chx button { display: grid; justify-items: center; gap: 1px; min-width: 70px; padding: 10px 12px; border-radius: 18px; border: 1.5px solid var(--line); background: #fff; color: var(--ink, #10233a); font: inherit; cursor: pointer; -webkit-tap-highlight-color: transparent; }
        .jours-chx button b { font: 800 24px/1.1 var(--display); letter-spacing: -.03em; }
        .jours-chx button small { font-size: 12px; text-transform: capitalize; color: var(--muted); }
        .jours-chx button.on { background: var(--brand); border-color: var(--brand); color: #fff; }
        .jours-chx button.on small { color: rgba(255,255,255,.8); }
        .jours-chx button:disabled { opacity: .45; cursor: not-allowed; border-style: dashed; }
        .cat-jour { display: inline-block; font-weight: 700; color: var(--accent, #FB7212); }
        .qui { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-bottom: 16px; }
        .qui button { display: flex; align-items: center; gap: 12px; text-align: left; padding: 14px; min-height: 64px; border: 1.5px solid var(--line); border-radius: 18px; background: #fff; color: var(--fg); font: inherit; cursor: pointer; -webkit-tap-highlight-color: transparent; }
        .qui button .ico { flex: none; color: var(--brand); }
        .qui button b, .qui button small { display: block; line-height: 1.25; }
        .qui button small { color: var(--muted); font-size: 13px; margin-top: 2px; }
        .qui button.on { border-color: var(--brand); background: var(--brand-soft); box-shadow: inset 0 0 0 1px var(--brand); }
        .qui button:disabled { opacity: .6; cursor: not-allowed; }
        .pour-moi { display: flex; gap: 14px; background: var(--brand-soft); border-radius: 18px; padding: 16px; margin-bottom: 16px; }
        .pour-moi .ico { flex: none; color: var(--brand); }
        .pour-moi b { color: var(--brand); }
        .pour-moi p { margin: 4px 0 0; font-size: 15px; line-height: 1.45; }
        .pour-moi p strong { font-weight: 700; }
        .autres-aide { margin: 0 0 14px; font-size: 15.5px; line-height: 1.45; }
        .deja-billet { display: flex; gap: 12px; align-items: flex-start; background: var(--accent-soft); border: 1px solid #ffd9b8; border-radius: 16px; padding: 12px 14px; margin: 0 0 16px; font-size: 14.5px; }
        .deja-billet .ico { flex: none; color: var(--accent-dark); }
        .deja-billet a { font-weight: 600; white-space: nowrap; }
        .pax-tel { display: block; margin: -2px 0 14px; }
        @media (max-width: 420px) { .qui button { flex-direction: column; align-items: flex-start; gap: 6px; } }
        .qty-row { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; margin-bottom: 16px; }
        .pax-list { list-style: none; padding: 0; margin: 0; display: grid; gap: 2px; }
        .pax-list .field { margin-bottom: 10px; }
        .pax-list .err { display: block; margin: -4px 0 10px; }
        .pax-manque input { border-color: var(--err) !important; background: #fff5f5 !important; }
        .pax-list .field > span:first-child { color: var(--muted); font-size: 13.5px; }
        .pax-input { display: flex; gap: 8px; }
        .pax-input input { flex: 1; min-width: 0; }
        .pax-del { flex: none; width: 54px; border: 1.5px solid var(--line); border-radius: 14px; background: #fff; color: var(--muted); cursor: pointer; display: grid; place-items: center; }
        .pax-del:hover { color: var(--err); border-color: var(--err); }
        .places-car { display: grid; gap: 10px; background: #fff; border: 1px solid var(--line); border-radius: 18px; padding: 14px 16px; margin: 0 0 22px; }
        .places-car > div { display: flex; align-items: center; gap: 8px; flex-wrap: wrap; }
        .places-car .ico { color: var(--brand); }
        .places-car b { margin-left: auto; color: var(--accent-dark); }
        .places-jauge { height: 8px; border-radius: 99px; background: var(--brand-soft); overflow: hidden; }
        .places-jauge i { display: block; height: 100%; border-radius: 99px; background: var(--accent); }
        .places-apres { margin: -4px 0 14px; color: var(--muted); font-size: 14.5px; }
        .renfort-note { display: flex; gap: 12px; align-items: flex-start; background: var(--accent-soft); border: 1px solid #ffd9b8; border-radius: 16px; padding: 12px 14px; margin: 0 0 16px; font-size: 14.5px; }
        .renfort-note .ico { flex: none; color: var(--accent-dark); }
        .add-pax { display: inline-flex; align-items: center; gap: 8px; border: 1.5px dashed var(--line-strong); background: none; color: var(--brand); font: 600 15px var(--body); border-radius: 99px; padding: 10px 16px; min-height: 46px; cursor: pointer; width: 100%; justify-content: center; }
        .add-pax:hover { border-color: var(--brand); background: var(--brand-soft); }
.ident { margin-top: 4px; padding: 22px; border: 2px solid var(--accent); border-radius: var(--r-lg); background: linear-gradient(#fff, #fff) padding-box; box-shadow: 0 0 0 6px var(--accent-soft); transition: box-shadow .3s; }
        .ident-banner { display: flex; gap: 12px; align-items: flex-start; background: var(--accent-soft); color: var(--accent-dark); border-radius: 16px; padding: 12px 14px; margin-bottom: 16px; }
        .ident-banner b { display: block; color: var(--fg); }
        .ident-banner span { font-size: 14px; color: var(--muted); }
        .ident.attention { animation: pulse-ring 1.6s ease-out 2; }
        .ident.shake { animation: shake .6s cubic-bezier(.36,.07,.19,.97) both, pulse-ring 1.2s ease-out; }
        @keyframes shake { 10%, 90% { transform: translateX(-2px); } 20%, 80% { transform: translateX(4px); } 30%, 50%, 70% { transform: translateX(-8px); } 40%, 60% { transform: translateX(8px); } }
        @keyframes pulse-ring { 0% { box-shadow: 0 0 0 0 rgba(251,114,18,.55); } 100% { box-shadow: 0 0 0 18px rgba(251,114,18,0); } }
        .ident fieldset { margin-bottom: 0; }
        /* Récapitulatif façon billet : en-tête bleu nuit, talon perforé avant le total */
        .recap.panel { padding: 0; overflow: hidden; border-radius: 26px; box-shadow: var(--shadow); }
        .recap.panel > * { margin-left: 22px; margin-right: 22px; }
        .recap.panel > .recap-title:first-child { margin: 0 0 18px; padding: 18px 22px; background: var(--brand); color: #fff; font-size: 1.15rem; }
        .recap.panel > :last-child { margin-bottom: 22px; }
        .recap-title { color: var(--brand); margin-bottom: 14px; }
        .legs-list { list-style: none; margin: 0 0 16px; padding: 0; display: grid; gap: 12px; }
        .legs-list li { display: flex; gap: 12px; align-items: flex-start; }
        .legs-list b { display: block; text-transform: capitalize; }
        .legs-list small { color: var(--muted); font-size: 14px; }
        .leg-tag { flex: none; font: 700 11.5px var(--body); text-transform: uppercase; letter-spacing: .08em; background: var(--brand); color: #fff; border-radius: 99px; padding: 5px 10px; min-width: 62px; text-align: center; }
        .leg-tag.ret { background: var(--accent); }
        .recap-lines { position: relative; border-top: 2px dashed var(--line); padding-top: 16px; display: grid; gap: 6px; }
        .recap.panel .recap-lines::before, .recap.panel .recap-lines::after { content: ''; position: absolute; top: -12px; width: 22px; height: 22px; border-radius: 50%; background: var(--bg); border: 1px solid var(--line); }
        .recap.panel .recap-lines::before { left: -34px; } .recap.panel .recap-lines::after { right: -34px; }
        .recap-lines > div { display: flex; justify-content: space-between; color: var(--muted); }
        .recap-total { color: var(--fg) !important; font-weight: 700; font-size: 1.2rem; padding-top: 6px; align-items: baseline; }
        .recap-total span:last-child { font: 800 1.5rem var(--display); letter-spacing: -.03em; }
        .recap-total span:last-child { color: var(--brand); }
        .price.promo { color: var(--ok, #12805c); }
        .price.promo s { color: var(--muted); font-weight: 500; font-size: .86em; margin-right: 4px; }
        .promo-band { display: flex; gap: 10px; align-items: center; background: var(--accent-soft); border: 1px solid #ffd9b8; color: var(--fg); border-radius: 16px; padding: 10px 12px; margin: 0 0 12px; font-size: 14.5px; }
        .promo-pill { flex: none; background: var(--accent); color: #fff; font: 700 13px var(--body); border-radius: 99px; padding: 4px 10px; }
        .recap-promo { color: var(--ok, #12805c) !important; font-weight: 600; }
        .vip-teaser { display: flex; align-items: center; gap: 14px; margin: 22px 0 0; padding: 18px 20px; border-radius: 22px; text-decoration: none; color: #fff;
            background: linear-gradient(135deg, var(--brand-dark) 0%, var(--brand) 100%); box-shadow: var(--shadow-sm); }
        .vip-teaser:hover { box-shadow: var(--shadow); }
        .vip-teaser-ico { flex: none; width: 42px; height: 42px; border-radius: 50%; display: grid; place-items: center; background: linear-gradient(135deg, var(--accent), #ffb37a); color: #fff; }
        .vip-teaser-txt { display: grid; gap: 2px; flex: 1; }
        .vip-teaser-txt span { color: rgba(255,255,255,.78); font-size: 14px; }
        @media (max-width: 959px) { .vip-teaser { margin-bottom: 24px; } }
        .reassure { list-style: none; padding: 14px 0 0; margin: 14px 0 0; border-top: 1px solid var(--line); display: grid; gap: 8px; color: var(--muted); font-size: 14.5px; }
        .reassure li { display: flex; gap: 8px; align-items: center; }
        .reassure .ico { color: var(--ok); }
        @media (max-width: 959px) {
            .side .bar { position: fixed; left: 0; right: 0; bottom: calc(var(--tabbar-h) + env(safe-area-inset-bottom)); padding: 10px 16px 12px; background: linear-gradient(transparent, var(--bg) 26%); z-index: 30; }
            .evt-page { padding-bottom: 80px; }
        }
    </style>
</div>
