<div class="home">
    @php
        $enCours = $this->enCours;
        $hero = $this->heroImage;
        $nb = $this->evenements->count();
    @endphp

    {{-- 0. Promotion du moment : visible dès l'arrivée, avant la bannière --}}
    @php
        $promos = $this->promos;
        $promoUne = $promos->first();
        $fcfa = fn (int $v) => number_format($v, 0, ',', ' ').' F';
        $quandPromo = function (\App\Models\Promotion $p, bool $enCours) {
            $d = fn ($dt) => $dt->locale('fr')->translatedFormat('D j M');
            return $enCours
                ? 'jusqu’au '.$d($p->fin_at).' à '.$p->fin_at->format('H\hi')
                : 'du '.$d($p->debut_at).' à '.$p->debut_at->format('H\hi').' au '.$d($p->fin_at);
        };
    @endphp
    @if ($promoUne)
        <a href="#promo" class="bleed promo-ruban {{ $promoUne['en_cours'] ? 'actif' : 'bientot' }}" data-promo-ruban>
            <span class="pr-pastille">{{ $promoUne['en_cours'] ? 'Promo en cours' : 'Bientôt' }}</span>
            <span class="pr-txt"><b>{{ $promoUne['promotion']->nom }} : {{ $promoUne['promotion']->libelleReduction() }}</b> sur vos trajets, {{ $quandPromo($promoUne['promotion'], $promoUne['en_cours']) }}</span>
            <span class="pr-go">{{ $promoUne['en_cours'] ? 'J’en profite' : 'Voir' }} <x-ico name="arrow-right" size="16" /></span>
        </a>
    @endif

    {{-- 1. Bannière principale : carrousel (diapositives réglées dans l'administration) ou présentation seule --}}
    @php
        $diapos = $this->diapositives;
        $avecPresentation = (string) \App\Models\Setting::get('carrousel_presentation', '1') === '1';
        $delai = max(3, min(20, (int) \App\Models\Setting::get('carrousel_delai', 6)));
    @endphp
    @if ($diapos->isEmpty())
    <section class="bleed hero-home {{ $hero ? 'has-photo' : '' }}" @if ($hero) style="--hero: url('{{ $hero }}')" @endif>
        @unless ($hero)
            <svg class="hero-illu" viewBox="0 0 600 420" aria-hidden="true">
                <path d="M-20 360 C 120 300, 200 380, 320 300 S 520 200, 640 230" fill="none" stroke="rgba(255,255,255,.14)" stroke-width="46" stroke-linecap="round"/>
                <path d="M-20 360 C 120 300, 200 380, 320 300 S 520 200, 640 230" fill="none" stroke="rgba(255,255,255,.35)" stroke-width="3" stroke-dasharray="14 16"/>
                <g transform="translate(250 170)">
                    <rect x="0" y="0" width="220" height="104" rx="22" fill="#FB7212"/>
                    <rect x="16" y="16" width="44" height="34" rx="6" fill="#fff" opacity=".92"/>
                    <rect x="68" y="16" width="44" height="34" rx="6" fill="#fff" opacity=".92"/>
                    <rect x="120" y="16" width="44" height="34" rx="6" fill="#fff" opacity=".92"/>
                    <rect x="172" y="16" width="34" height="56" rx="6" fill="#fff" opacity=".92"/>
                    <rect x="0" y="62" width="220" height="8" fill="#e0600a"/>
                    <circle cx="52" cy="106" r="18" fill="#08305a"/><circle cx="52" cy="106" r="7" fill="#c3d2e4"/>
                    <circle cx="170" cy="106" r="18" fill="#08305a"/><circle cx="170" cy="106" r="7" fill="#c3d2e4"/>
                </g>
                <g fill="#fff" opacity=".9">
                    <path d="M512 92s-26-23-26-43a26 26 0 0 1 52 0c0 20-26 43-26 43z"/>
                </g>
                <circle cx="512" cy="50" r="9" fill="#0C4173"/>
            </svg>
        @endunless

        <div class="in">
            <div class="hero-text">
                <p class="hero-kicker">Transport événementiel à Abidjan</p>
                <h1>Zéro stress, zéro retard.<span class="h1-sub">Votre aller-retour en car pour vos événements et sorties.</span></h1>
                <p class="hero-long">Concert, festival ou match : réservez votre place dans un car qui passe près de chez vous et vous ramène après l’événement. Un billet QR par passager.</p>

                <div class="hero-cta">
                    <a href="#evenements" class="btn btn-lg">Voir les événements <x-ico name="arrow-right" size="18" /></a>
                    <a href="#comment-ca-marche" class="btn btn-lg btn-ghost-light">Comment ça marche</a>
                    <a href="{{ route('organisateurs') }}" class="btn btn-lg btn-ghost-light" data-devis-cta>Demander un devis <small style="font-weight:500;opacity:.85">(organisateurs)</small></a>
                </div>

                <ul class="hero-points">
                    <li><x-ico name="check-circle" size="18" /> Aller et retour inclus</li>
                    <li><x-ico name="check-circle" size="18" /> Paiement Mobile Money</li>
                    <li><x-ico name="check-circle" size="18" /> Billet QR par passager</li>
                </ul>
            </div>
        </div>
    </section>
    @else
    @php $total = $diapos->count() + ($avecPresentation ? 1 : 0); @endphp
    <section class="bleed hc" wire:ignore aria-roledescription="carrousel" aria-label="À l’affiche sur CotaTrans"
             x-data="ctCarrousel({{ $total }}, {{ $delai }})" x-on:mouseenter="survol = true" x-on:mouseleave="survol = false"
             x-on:focusin="survol = true" x-on:focusout="survol = false" x-on:keydown.left.prevent="aller(i - 1)" x-on:keydown.right.prevent="aller(i + 1)">
        @unless ($avecPresentation)
            <h1 class="sr">CotaTrans : votre transport aller-retour pour les événements et sorties à Abidjan</h1>
        @endunless
        <div class="hc-piste" x-ref="piste" x-on:scroll.debounce.80ms="suivre()" x-on:touchstart.passive="toucher()" x-on:pointerdown="toucher()">
            @if ($avecPresentation)
                <div class="hc-diapo hero-home {{ $hero ? 'has-photo' : '' }}" @if ($hero) style="--hero: url('{{ $hero }}')" @endif role="group" aria-roledescription="diapositive" aria-label="1 sur {{ $total }}">
        @unless ($hero)
            <svg class="hero-illu" viewBox="0 0 600 420" aria-hidden="true">
                <path d="M-20 360 C 120 300, 200 380, 320 300 S 520 200, 640 230" fill="none" stroke="rgba(255,255,255,.14)" stroke-width="46" stroke-linecap="round"/>
                <path d="M-20 360 C 120 300, 200 380, 320 300 S 520 200, 640 230" fill="none" stroke="rgba(255,255,255,.35)" stroke-width="3" stroke-dasharray="14 16"/>
                <g transform="translate(250 170)">
                    <rect x="0" y="0" width="220" height="104" rx="22" fill="#FB7212"/>
                    <rect x="16" y="16" width="44" height="34" rx="6" fill="#fff" opacity=".92"/>
                    <rect x="68" y="16" width="44" height="34" rx="6" fill="#fff" opacity=".92"/>
                    <rect x="120" y="16" width="44" height="34" rx="6" fill="#fff" opacity=".92"/>
                    <rect x="172" y="16" width="34" height="56" rx="6" fill="#fff" opacity=".92"/>
                    <rect x="0" y="62" width="220" height="8" fill="#e0600a"/>
                    <circle cx="52" cy="106" r="18" fill="#08305a"/><circle cx="52" cy="106" r="7" fill="#c3d2e4"/>
                    <circle cx="170" cy="106" r="18" fill="#08305a"/><circle cx="170" cy="106" r="7" fill="#c3d2e4"/>
                </g>
                <g fill="#fff" opacity=".9">
                    <path d="M512 92s-26-23-26-43a26 26 0 0 1 52 0c0 20-26 43-26 43z"/>
                </g>
                <circle cx="512" cy="50" r="9" fill="#0C4173"/>
            </svg>
        @endunless

        <div class="in hc-in">
            <div class="hero-text">
                <p class="hero-kicker">Transport événementiel à Abidjan</p>
                <h1>Zéro stress, zéro retard.<span class="h1-sub">Votre aller-retour en car pour vos événements et sorties.</span></h1>
                <p class="hero-long">Concert, festival ou match : réservez votre place dans un car qui passe près de chez vous et vous ramène après l’événement. Un billet QR par passager.</p>

                <div class="hero-cta">
                    <a href="#evenements" class="btn btn-lg">Voir les événements <x-ico name="arrow-right" size="18" /></a>
                    <a href="#comment-ca-marche" class="btn btn-lg btn-ghost-light">Comment ça marche</a>
                    <a href="{{ route('organisateurs') }}" class="btn btn-lg btn-ghost-light" data-devis-cta>Demander un devis <small style="font-weight:500;opacity:.85">(organisateurs)</small></a>
                </div>

                <ul class="hero-points">
                    <li><x-ico name="check-circle" size="18" /> Aller et retour inclus</li>
                    <li><x-ico name="check-circle" size="18" /> Paiement Mobile Money</li>
                    <li><x-ico name="check-circle" size="18" /> Billet QR par passager</li>
                </ul>
            </div>
        </div>
    </div>
            @endif
            @foreach ($diapos as $k => $d)
                @php
                    $rang = $k + ($avecPresentation ? 2 : 1);
                    $img = $d->imageUrl();
                    $evt = $d->estEvenement() ? $d->evenement : null;
                    $prix = $evt?->prixMin();
                @endphp
                <div class="hc-diapo {{ $evt ? 'hc-evt' : 'hc-libre' }} {{ $img ? 'a-image' : '' }}" @if ($img) style="--fond: url('{{ $img }}')" @endif
                     role="group" aria-roledescription="diapositive" aria-label="{{ $rang }} sur {{ $total }} : {{ $d->titreAffiche() }}" wire:key="diapo-{{ $d->id }}">
                    <div class="hc-fond" aria-hidden="true"></div>
                    <div class="in hc-in hc-grille">
                        <div class="hc-texte">
                            @if ($evt)
                                <p class="hero-kicker">À l’affiche · {{ $evt->debut_at->locale('fr')->translatedFormat('D j M') }} · {{ $evt->debut_at->format('H\hi') }}</p>
                            @endif
                            <h2 class="hc-titre">{{ $d->titreAffiche() }}</h2>
                            @if ($d->sous_titre || $evt)
                                <p class="hc-sous">{{ $d->sous_titre ?: ($evt->accroche ?: $evt->lieu.', '.$evt->ville) }}</p>
                            @endif
                            @if ($evt)
                                <ul class="hc-infos">
                                    <li><x-ico name="pin" size="17" /> {{ $evt->lieu }}</li>
                                    @if ($prix)
                                        <li><x-ico name="bus" size="17" /> Aller-retour dès <b>{{ number_format($prix, 0, ',', ' ') }} FCFA</b></li>
                                    @endif
                                </ul>
                            @endif
                            @if ($lien = $d->lien())
                                <div class="hero-cta">
                                    <a href="{{ $lien }}" class="btn btn-lg" @if (str_starts_with($lien, 'https://') && ! str_starts_with($lien, url('/'))) target="_blank" rel="noopener" @endif>{{ $d->texteBouton() }} <x-ico name="arrow-right" size="18" /></a>
                                    @if ($evt)
                                        <a href="#evenements" class="btn btn-lg btn-ghost-light">Tous les événements</a>
                                    @endif
                                </div>
                            @endif
                        </div>
                        @if ($evt && $img)
                            <a class="hc-affiche" href="{{ route('evenements.show', $evt) }}" tabindex="-1" aria-hidden="true">
                                <img src="{{ $img }}" alt="" loading="{{ $rang <= 2 ? 'eager' : 'lazy' }}" decoding="async">
                            </a>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        @if ($total > 1)
            <div class="hc-commandes">
                <div class="hc-points" role="tablist" aria-label="Choisir une diapositive">
                    @for ($n = 0; $n < $total; $n++)
                        <button type="button" role="tab" :aria-selected="i === {{ $n }}" :class="{ on: i === {{ $n }} }" x-on:click="aller({{ $n }})" aria-label="Diapositive {{ $n + 1 }}"><i :style="i === {{ $n }} && enMarche ? 'animation-duration: {{ $delai }}s' : ''"></i></button>
                    @endfor
                </div>
                <button type="button" class="hc-btn" x-on:click="pause = !pause" :aria-label="pause ? 'Reprendre le défilement' : 'Mettre en pause'" :title="pause ? 'Reprendre' : 'Pause'">
                    <svg x-show="!pause" width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/></svg>
                    <svg x-show="pause" x-cloak width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 5v14l12-7z"/></svg>
                </button>
                <button type="button" class="hc-btn hc-fleche" x-on:click="aller(i - 1)" aria-label="Diapositive précédente"><x-ico name="arrow-right" size="18" style="transform:rotate(180deg)" /></button>
                <button type="button" class="hc-btn hc-fleche" x-on:click="aller(i + 1)" aria-label="Diapositive suivante"><x-ico name="arrow-right" size="18" /></button>
            </div>
        @endif
    </section>
    @endif

    @if ($enCours->isNotEmpty())
        <div class="resume-list">
            @foreach ($enCours->take(3) as $ec)
                @php $aPayer = $ec->statut === \App\Enums\ReservationStatus::APayer; @endphp
                <a class="resume-card" href="{{ route('reservations.show', $ec) }}" wire:key="ec-{{ $ec->id }}">
                    <span class="rc-ico {{ $aPayer ? 'warn' : '' }}"><x-ico name="{{ $aPayer ? 'wallet' : 'clock' }}" size="22" /></span>
                    <span class="rc-txt">
                        <b>{{ $aPayer ? 'Réservation à finaliser' : 'Paiement en vérification' }}</b>
                        <small>{{ $ec->libelleOffre() }}@if ($aPayer && $ec->expire_at) · avant {{ $ec->expire_at->format('H\hi') }}@endif</small>
                    </span>
                    <span class="rc-go">{{ $aPayer ? 'Payer' : 'Suivre' }} <x-ico name="arrow-right" size="18" /></span>
                </a>
            @endforeach
            @if ($enCours->count() > 3)
                <a class="resume-more" href="{{ route('reservations.index') }}">Voir mes {{ $enCours->count() }} réservations en cours</a>
            @endif
        </div>
    @endif

    {{-- Promotions : ce qu'elles touchent, combien on gagne, quand en profiter --}}
    @foreach ($promos as $annonce)
        @php
            $p = $annonce['promotion'];
            $actif = $annonce['en_cours'];
            $cible = $actif ? $p->fin_at : $p->debut_at;
        @endphp
        <section @if ($loop->first) id="promo" @endif class="promo-spot {{ $actif ? 'actif' : 'bientot' }}" wire:key="promo-{{ $p->id }}" aria-labelledby="promo-titre-{{ $p->id }}">
            <div class="ps-tete">
                <span class="ps-remise" aria-hidden="true">{{ $p->libelleReduction() }}</span>
                <div class="ps-intro">
                    <p class="ps-kicker">{{ $actif ? 'Promotion en cours' : 'Promotion à venir' }}</p>
                    <h2 id="promo-titre-{{ $p->id }}">{{ $p->nom }} : {{ $p->libelleReduction() }} sur votre trajet</h2>
                    <p class="ps-quand">{{ rtrim(ucfirst($quandPromo($p, $actif)), '.') }}.
                        {{ $actif ? 'Le prix réduit s’applique déjà quand vous réservez.' : 'La réduction s’applique aux réservations faites pendant cette période.' }}</p>
                </div>
                <div class="ps-compte" wire:ignore x-data="{ fin: {{ $cible->getTimestamp() * 1000 }}, j: 0, h: 0, m: 0, s: 0, tic() { let r = Math.max(0, Math.floor((this.fin - Date.now()) / 1000)); this.j = Math.floor(r / 86400); this.h = Math.floor(r % 86400 / 3600); this.m = Math.floor(r % 3600 / 60); this.s = r % 60; } }"
                     x-init="tic(); setInterval(() => tic(), 1000)" role="timer" aria-label="{{ $actif ? 'Se termine' : 'Commence' }} le {{ $cible->locale('fr')->translatedFormat('j F à H\hi') }}">
                    <span class="ps-compte-lib">{{ $actif ? 'Se termine dans' : 'Commence dans' }}</span>
                    <span class="ps-compte-val" aria-hidden="true">
                        <span><b x-text="j">{{ (int) now()->diffInDays($cible) }}</b><small>j</small></span>
                        <span><b x-text="String(h).padStart(2, '0')">00</b><small>h</small></span>
                        <span><b x-text="String(m).padStart(2, '0')">00</b><small>min</small></span>
                        <span><b x-text="String(s).padStart(2, '0')">00</b><small>s</small></span>
                    </span>
                </div>
            </div>
            <ul class="ps-evts">
                @foreach ($annonce['evenements']->take(4) as $ligne)
                    @php $e = $ligne['evenement']; @endphp
                    <li>
                        <a href="{{ $e->urlPublique() }}" class="ps-evt">
                            <span class="ps-evt-txt"><b>{{ $e->titre }}</b><small>{{ $e->dateCourte() }}{{ $e->lieu ? ' · '.$e->lieu : '' }}</small></span>
                            <span class="ps-prix"><small>dès</small> <s aria-label="Prix normal">{{ $fcfa($ligne['avant']) }}</s> <b>{{ $fcfa($ligne['apres']) }}</b></span>
                            <span class="ps-go">{{ $actif ? 'Réserver' : 'Voir' }} <x-ico name="arrow-right" size="16" /></span>
                        </a>
                    </li>
                @endforeach
            </ul>
            @if ($annonce['evenements']->count() > 4)
                <p class="ps-plus">Et {{ $annonce['evenements']->count() - 4 }} autre(s) événement(s) concerné(s){{ $actif ? ' : repérez le badge '.$p->libelleReduction().' dans la liste ci-dessous' : '' }}.</p>
            @endif
        </section>
    @endforeach

    {{-- 2 & 3. Découverte et événements disponibles --}}
    <section id="evenements" class="sec">
        @php
            $cats = $this->categories;
            $filtre = $q !== '' || $quand !== 'tout' || $cat !== '';
            $icoCat = ['concert' => 'music', 'festival' => 'sparkles', 'match' => 'ball', 'sortie' => 'sun'];
        @endphp
        <div class="sec-head">
            <div>
                <h2 class="sec-title">Événements disponibles</h2>
                <p class="sec-lead" style="margin:0">Choisissez votre événement, on s’occupe du trajet.</p>
            </div>
        </div>

        <form class="search" role="search" wire:submit="$refresh">
            <label for="q" class="sr">Rechercher un événement</label>
            <x-ico name="search" size="20" class="search-ico" />
            <input id="q" type="search" wire:model.live.debounce.400ms="q" placeholder="Rechercher un artiste, un événement, un lieu…" autocomplete="off" enterkeyhint="search">
            @if ($q !== '')
                <button type="button" class="search-x" wire:click="$set('q', '')" aria-label="Effacer la recherche"><x-ico name="x" size="18" /></button>
            @endif
        </form>

        <div class="toolbar" role="group" aria-label="Filtrer les événements">
            @if (count($cats))
                <div class="chips" role="group" aria-label="Catégorie">
                    <button type="button" class="chip {{ $cat === '' ? 'on' : '' }}" wire:click="$set('cat', '')" aria-pressed="{{ $cat === '' ? 'true' : 'false' }}">Tout</button>
                    @foreach ($cats as $cle => $c)
                        <button type="button" class="chip {{ $cat === $cle ? 'on' : '' }}" wire:click="$set('cat', '{{ $cle }}')" aria-pressed="{{ $cat === $cle ? 'true' : 'false' }}">
                            <x-ico :name="$icoCat[$cle] ?? 'calendar'" size="17" /> {{ $c['lib'] }} <small>{{ $c['n'] }}</small>
                        </button>
                    @endforeach
                </div>
            @endif
            <label class="quand">
                <span class="sr">Période</span>
                <x-ico name="calendar" size="17" />
                <select wire:model.live="quand">
                    <option value="tout">Toutes dates</option>
                    <option value="semaine">Cette semaine</option>
                    <option value="mois">Ce mois-ci</option>
                </select>
            </label>
        </div>

        @if ($filtre)
            <p class="result-line" aria-live="polite">
                {{ $nb }} résultat{{ $nb > 1 ? 's' : '' }}@if ($q !== '') pour « {{ $q }} »@endif
                · <button type="button" class="linklike" wire:click="effacer">Effacer les filtres</button>
            </p>
        @endif

        <div wire:loading.class="loading" wire:target="q,quand,cat,effacer">
            @if ($this->evenements->isEmpty())
                <div class="panel empty">
                    <x-ico name="calendar" size="34" />
                    <h3>{{ $filtre ? 'Aucun événement ne correspond' : 'Aucun événement pour le moment' }}</h3>
                    <p class="hint">{{ $filtre ? 'Essayez un autre mot-clé, une autre catégorie ou une autre période.' : 'Les prochains départs seront publiés ici très bientôt.' }}</p>
                    @if ($filtre)
                        <button type="button" class="btn btn-ghost" style="margin-top:12px" wire:click="effacer">Voir tous les événements</button>
                    @endif
                </div>
            @else
                <div class="cards">
                    @foreach ($this->evenements as $evt)
                        @php
                            $prix = $evt->prixMin();
                            $places = $evt->departs->sum(fn ($d) => $d->placesRestantes());
                            $complet = $evt->departs->isNotEmpty() && $places === 0
                                && $evt->typesBillets->filter->enVente()->every(fn ($t) => $t->placesRestantes() === 0);
                            $nbArrets = $evt->departs->flatMap->tarifs->pluck('zone_id')->unique()->count();
                            $promo = $complet ? null : $evt->promotionVisible();
                        @endphp
                        <a class="card evt-card enter" style="--i: {{ min($loop->index, 8) }}" href="{{ route('evenements.show', $evt) }}" wire:key="evt-{{ $evt->id }}">
                            <div class="cover-wrap">
                                <x-evenement-cover :evenement="$evt" :badge="true" :eager="$loop->first" />
                                @if ($evt->a_la_une)
                                    <span class="une"><svg width="13" height="13" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2.5l2.9 6 6.6.9-4.8 4.6 1.2 6.5L12 17.4l-5.9 3.1 1.2-6.5L2.5 9.4l6.6-.9z"/></svg> À la une</span>
                                @endif
                                @if ($promo)
                                    <span class="flag flag-promo">Promo {{ $promo->libelleReduction() }}</span>
                                @endif
                                @if ($complet)
                                    <span class="flag flag-off">Complet</span>
                                @elseif ($evt->departs->isNotEmpty() && $places <= 10)
                                    <span class="flag flag-hot">Plus que {{ $places }} place{{ $places > 1 ? 's' : '' }}</span>
                                @endif
                            </div>
                            <div class="content">
                                <h3>{{ $evt->titre }}</h3>
                                <ul class="evt-meta">
                                    <li><x-ico name="calendar" size="16" /> {{ $evt->debut_at->locale('fr')->translatedFormat('l j F · H\hi') }}</li>
                                    <li><x-ico name="pin" size="16" /> {{ $evt->lieu }}, {{ $evt->ville }}</li>
                                    @if ($nbArrets > 0)
                                        <li><x-ico name="route" size="16" /> {{ $nbArrets }} arrêt{{ $nbArrets > 1 ? 's' : '' }} de ramassage</li>
                                    @endif
                                </ul>
                                <div class="foot">
                                    <div class="from">
                                        @if ($complet)
                                            <span>Aller-retour</span><b>Complet</b>
                                        @elseif ($prix)
                                            <span>Aller-retour dès</span><b>{{ number_format($prix, 0, ',', ' ') }} FCFA</b>
                                        @else
                                            <span>Aller-retour</span><b>Bientôt</b>
                                        @endif
                                    </div>
                                    <span class="go">{{ $complet ? 'Voir' : 'Réserver' }} <x-ico name="arrow-right" size="18" /></span>
                                </div>
                            </div>
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>

    {{-- 4. Fonctionnement : le trajet en 4 arrêts (CSS pur, se joue à l'apparition) --}}
    <div wire:ignore>
    <section id="comment-ca-marche" class="bleed sec-white">
        <div class="in">
            <h2 class="sec-title" data-anim>Comment ça marche ?</h2>
            <p class="sec-lead" data-anim>De chez vous jusqu’à l’événement : 4 étapes, 2 minutes.</p>

            <div class="trajet-how" data-anim>
                <div class="rt-road" aria-hidden="true"><i class="rt-fill"></i><span class="rt-bus"><x-ico name="bus" size="22" /></span></div>
                <ol class="rt-stops">
                    @foreach ([
                        ['search', 'Choisissez l’événement', 'Concert, festival, match : recherchez par nom, lieu ou catégorie.', '30 s'],
                        ['pin', 'Votre arrêt, vos amis', 'Prenez l’arrêt le plus proche et ajoutez vos passagers par leur nom.', '1 min'],
                        \App\Services\SasPay::actif()
                            ? ['wallet', 'Payez en ligne', 'Wave, Orange Money, MTN, Moov ou carte : un seul paiement pour tout le groupe.', '30 s']
                            : ['wallet', 'Payez en Mobile Money', 'Un seul paiement Wave pour tout le groupe, reçu lu automatiquement.', '30 s'],
                        ['qr', 'Montez à bord', 'Un QR code par passager, scanné à l’aller puis au retour.', 'Jour J'],
                    ] as $i => [$ico, $titre, $texte, $duree])
                        <li class="rt-stop" style="--i: {{ $i }}">
                            <span class="rt-dot"><x-ico :name="$ico" size="22" /></span>
                            <div class="rt-card">
                                <span class="rt-n">Arrêt {{ $i + 1 }} <em>{{ $duree }}</em></span>
                                <b>{{ $titre }}</b>
                                <p>{{ $texte }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>
            <p class="rt-cta" data-anim><a class="btn btn-lg" href="#evenements">Voir les prochains événements <x-ico name="arrow-right" size="18" /></a></p>
        </div>
    </section>
    </div>

    <div wire:ignore>
    {{-- Nos autres services : groupes et transport régulier (liens utiles aussi pour le référencement) --}}
    <section id="services" class="svc-sec svc-accueil" aria-labelledby="titre-services">
        <h2 id="titre-services" class="sec-title" data-anim>Groupes, écoles et entreprises</h2>
        <p class="sec-lead" data-anim>CotaTrans transporte aussi vos groupes de ville en ville et vos équipes au quotidien à Abidjan.</p>
        <div class="svc-cartes">
            <a class="svc-carte" href="{{ route('groupe.demande') }}" data-anim><x-ico name="route" size="24" /><div><b>Voyage de groupe</b><small>Location de car avec chauffeur : Abidjan – Yamoussoukro, Bouaké, San-Pédro… Devis gratuit.</small></div></a>
            <a class="svc-carte" href="{{ route('regulier.scolaire') }}" data-anim><x-ico name="bus" size="24" /><div><b>Transport scolaire</b><small>Ramassage des élèves et étudiants matin et soir, dans toutes les communes d’Abidjan.</small></div></a>
            <a class="svc-carte" href="{{ route('regulier.personnel') }}" data-anim><x-ico name="users" size="24" /><div><b>Transport du personnel</b><small>Vos employés à l’heure chaque jour, en car avec chauffeur, au forfait mensuel.</small></div></a>
        </div>
    </section>
    @include('livewire.groupes.partials.styles')

    {{-- 5. Avantages --}}
    <section id="avantages" class="sec">
        <h2 class="sec-title" data-anim>Pourquoi CotaTrans ?</h2>
        <p class="sec-lead" data-anim>Vous profitez de l’événement, on gère le trajet.</p>
        <div class="benefits">
            <div class="benefit" data-anim><span class="b-ico"><x-ico name="route" size="24" /></span><h3>Ramassage près de chez vous</h3><p>Un point de rassemblement principal et des arrêts dans les quartiers traversés, avec l’heure de passage.</p></div>
            <div class="benefit" data-anim><span class="b-ico"><x-ico name="bus" size="24" /></span><h3>Retour garanti</h3><p>Fini la chasse au taxi à la sortie : votre car vous ramène après l’événement.</p></div>
            <div class="benefit" data-anim><span class="b-ico"><x-ico name="users" size="24" /></span><h3>Pratique en groupe</h3><p>Réservez pour vos amis en une fois. Chacun reçoit son propre billet.</p></div>
            <div class="benefit" data-anim><span class="b-ico"><x-ico name="ticket" size="24" /></span><h3>Prix fixe, sans surprise</h3><p>Le prix affiché comprend l’aller et le retour. Rien à payer à bord.</p></div>
        </div>
    </section>

    {{-- 6. Sécurité & confiance --}}
    <section class="bleed trust">
        <div class="in">
            <div class="trust-head" data-anim>
                <h2>Voyagez en toute confiance</h2>
                <p>Chaque étape est contrôlée, du paiement à la montée dans le car.</p>
            </div>
            <ul class="trust-list">
                <li data-anim><x-ico name="shield" size="26" /><div><b>Paiements vérifiés</b><span>Chaque paiement est contrôlé par notre équipe avant l’émission des billets.</span></div></li>
                <li data-anim><x-ico name="qr" size="26" /><div><b>Billets infalsifiables</b><span>Un QR code unique par passager, scanné à la montée de l’aller et du retour.</span></div></li>
                <li data-anim><x-ico name="users" size="26" /><div><b>Liste des passagers à bord</b><span>L’agent connaît les passagers attendus à chaque arrêt.</span></div></li>
                <li data-anim><x-ico name="headset" size="26" /><div><b>Une équipe joignable</b><span>Une question avant ou pendant le trajet ? Nous vous répondons.</span></div></li>
            </ul>
        </div>
    </section>

    {{-- 7. Appel à l'action --}}
    <section class="cta-band" data-anim>
        <div>
            <h2>Prêt pour votre prochain événement ?</h2>
            <p>{{ auth()->check() ? 'Réservez votre place maintenant : les cars se remplissent vite.' : 'Créez votre compte en 30 secondes et réservez votre place, ou celles de vos amis.' }}</p>
        </div>
        <div class="cta-actions">
            @guest
                <a href="{{ route('register') }}" class="btn btn-lg">Créer mon compte</a>
            @endguest
            <a href="#evenements" class="btn btn-lg {{ auth()->check() ? '' : 'btn-ghost' }}">Voir les événements</a>
        </div>
    </section>
    </div>

    <style>
        /* Ruban de promotion, tout en haut */
        .promo-ruban { display: flex; align-items: center; gap: 10px; padding: 10px 20px; background: var(--accent); color: #fff; text-decoration: none; font-size: 14.5px; line-height: 1.35; }
        .promo-ruban:hover .pr-go, .promo-ruban:focus-visible .pr-go { text-decoration: underline; }
        .promo-ruban:focus-visible { outline: 3px solid #fff; outline-offset: -3px; }
        .pr-pastille { flex: none; background: #fff; color: var(--accent-dark); font: 700 11.5px var(--body); text-transform: uppercase; letter-spacing: .05em; border-radius: 99px; padding: 4px 9px; }
        .pr-txt { flex: 1; min-width: 0; }
        .pr-go { flex: none; display: inline-flex; align-items: center; gap: 4px; font-weight: 700; white-space: nowrap; }
        @media (max-width: 560px) { .pr-pastille { display: none; } .promo-ruban { padding: 9px 14px; font-size: 13.5px; } }
        @media (min-width: 1100px) { .promo-ruban { justify-content: center; } .pr-txt { flex: 0 1 auto; } }

        /* Bloc de promotion, avant la liste des événements */
        .promo-spot { margin: 22px 0 6px; border-radius: 22px; padding: 20px; color: #fff; background: linear-gradient(135deg, var(--brand-dark) 0%, var(--brand) 100%); box-shadow: 0 14px 34px rgba(12,65,115,.22); scroll-margin-top: 90px; }
        .ps-tete { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 14px 16px; align-items: start; }
        .ps-remise { display: grid; place-items: center; min-width: 86px; height: 86px; padding: 0 10px; border-radius: 20px; background: var(--accent); color: #fff; font: 800 1.45rem/1 var(--display, inherit); box-shadow: 0 8px 18px rgba(251,114,18,.4); }
        .ps-kicker { margin: 0 0 4px; font: 700 12px var(--body); letter-spacing: .08em; text-transform: uppercase; color: #ffb37a; }
        .ps-intro h2 { margin: 0; color: #fff; font-size: clamp(1.25rem, 3.6vw, 1.7rem); line-height: 1.2; }
        .ps-quand { margin: 6px 0 0; color: rgba(255,255,255,.82); font-size: 14.5px; }
        .ps-compte { grid-column: 1 / -1; display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.16); border-radius: 16px; padding: 10px 14px; }
        .ps-compte-lib { font-weight: 600; font-size: 14px; color: rgba(255,255,255,.86); }
        .ps-compte-val { display: flex; gap: 8px; }
        .ps-compte-val > span { display: grid; justify-items: center; min-width: 48px; background: #fff; color: var(--brand); border-radius: 10px; padding: 4px 6px; }
        .ps-compte-val b { font: 800 1.2rem/1.1 var(--display, inherit); font-variant-numeric: tabular-nums; }
        .ps-compte-val small { font-size: 11px; color: var(--muted); }
        .ps-evts { list-style: none; margin: 14px 0 0; padding: 0; display: grid; gap: 8px; }
        @media (min-width: 760px) { .ps-evts { grid-template-columns: 1fr 1fr; } }
        .ps-evt { display: flex; align-items: center; gap: 10px; background: #fff; color: var(--fg); border-radius: 14px; padding: 11px 12px; text-decoration: none; transition: transform .15s ease, box-shadow .15s ease; min-height: 56px; }
        .ps-evt:hover { transform: translateY(-2px); box-shadow: 0 8px 18px rgba(0,0,0,.18); }
        .ps-evt:focus-visible { outline: 3px solid var(--accent); outline-offset: 2px; }
        .ps-evt-txt { flex: 1; min-width: 0; display: grid; }
        .ps-evt-txt b { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ps-evt-txt small { color: var(--muted); font-size: 12.5px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ps-prix { flex: none; text-align: right; line-height: 1.15; }
        .ps-prix small { color: var(--muted); font-size: 11.5px; }
        .ps-prix s { color: var(--muted); font-size: 12.5px; }
        .ps-prix b { display: block; color: var(--accent-dark); font-size: 1.05rem; }
        .ps-go { flex: none; display: inline-flex; align-items: center; gap: 2px; font: 700 13px var(--body); color: var(--brand); }
        @media (max-width: 420px) { .ps-go { display: none; } .ps-remise { min-width: 70px; height: 70px; font-size: 1.15rem; } }
        .ps-plus { margin: 10px 0 0; font-size: 13.5px; color: rgba(255,255,255,.82); }
        @media (prefers-reduced-motion: reduce) { .ps-evt { transition: none; } .ps-evt:hover { transform: none; } }
        /* Recherche dans la section événements */
        /* Carrousel de l'accueil */
        .hc { position: relative; background: var(--brand-dark); color: #fff; overflow: hidden; }
        .hc-piste { display: flex; overflow-x: auto; scroll-snap-type: x mandatory; scrollbar-width: none; overscroll-behavior-x: contain; }
        .hc-piste::-webkit-scrollbar { display: none; }
        .hc-diapo { position: relative; flex: 0 0 100%; scroll-snap-align: start; scroll-snap-stop: always; min-height: clamp(520px, 74vh, 640px); display: flex; align-items: center; overflow: hidden; }
        .hc-diapo .hc-in { position: relative; z-index: 1; width: 100%; max-width: 1200px; margin: 0 auto; padding: 72px 20px 96px; }
        .hc-fond { position: absolute; inset: 0; background: radial-gradient(circle at 82% 30%, rgba(251,114,18,.35), transparent 42%), radial-gradient(circle at 70% 85%, rgba(255,255,255,.08), transparent 35%), linear-gradient(120deg, var(--brand-dark), var(--brand)); }
        .hc-libre.a-image .hc-fond { background: linear-gradient(90deg, rgba(8,48,90,.95) 0%, rgba(12,65,115,.82) 40%, rgba(12,65,115,.25) 75%, rgba(12,65,115,0) 100%), var(--fond) center / cover no-repeat; }
        .hc-evt.a-image .hc-fond { background: var(--fond) center / cover no-repeat; filter: blur(28px) saturate(1.2); transform: scale(1.2); }
        .hc-evt.a-image .hc-fond::after { content: ''; position: absolute; inset: 0; background: linear-gradient(90deg, rgba(8,48,90,.92), rgba(8,48,90,.7) 55%, rgba(8,48,90,.45)); }
        .hc-grille { display: grid; grid-template-columns: minmax(0, 1fr); gap: 28px; align-items: center; }
        @media (min-width: 900px) { .hc-evt .hc-grille { grid-template-columns: minmax(0, 1fr) minmax(0, 360px); gap: 56px; } }
        .hc-texte { max-width: 620px; }
        .hc-titre { font: 800 clamp(2.1rem, 5.6vw, 3.6rem)/1.05 var(--display); letter-spacing: -.025em; margin: 0 0 14px; color: #fff; }
        .hc-sous { font-size: clamp(1.02rem, 2vw, 1.2rem); line-height: 1.55; color: #e3ebf5; margin: 0 0 18px; max-width: 54ch; }
        .hc-infos { list-style: none; padding: 0; margin: 0 0 24px; display: flex; flex-wrap: wrap; gap: 8px 22px; color: #e3ebf5; font-weight: 500; }
        .hc-infos li { display: inline-flex; align-items: center; gap: 8px; }
        .hc-infos .ico { color: var(--accent); }
        .hc-infos b { color: #fff; }
        .hc-affiche { display: block; justify-self: center; width: 100%; max-width: 340px; aspect-ratio: 4 / 5; border-radius: 22px; overflow: hidden; box-shadow: 0 30px 60px rgba(0,0,0,.4); transform: rotate(1.5deg); transition: transform .35s; }
        .hc-affiche:hover { transform: rotate(0) scale(1.02); }
        .hc-affiche img { width: 100%; height: 100%; object-fit: cover; }
        .hc-commandes { position: absolute; left: 0; right: 0; bottom: 22px; z-index: 3; max-width: 1200px; margin: 0 auto; padding: 0 20px; display: flex; align-items: center; gap: 8px; pointer-events: none; }
        .hc-commandes > * { pointer-events: auto; }
        .hc-points { display: flex; gap: 6px; margin-right: auto; }
        .hc-points button { width: 34px; height: 30px; padding: 0; border: 0; background: none; cursor: pointer; display: grid; place-items: center; }
        .hc-points button::before { content: ''; grid-area: 1 / 1; width: 100%; height: 4px; border-radius: 4px; background: rgba(255,255,255,.35); }
        .hc-points i { grid-area: 1 / 1; justify-self: start; width: 0; height: 4px; border-radius: 4px; background: #fff; }
        .hc-points .on i { width: 100%; }
        .hc-points .on i[style*="animation"] { animation-name: hc-progres; animation-timing-function: linear; animation-fill-mode: both; }
        @keyframes hc-progres { from { width: 0; } to { width: 100%; } }
        .hc-btn { width: 42px; height: 42px; border-radius: 50%; border: 1.5px solid rgba(255,255,255,.4); background: rgba(8,48,90,.35); color: #fff; display: grid; place-items: center; cursor: pointer; backdrop-filter: blur(6px); }
        .hc-btn:hover { background: rgba(255,255,255,.16); }
        .hc .hero-home { background: var(--brand); }
        .hc .hero-home.has-photo { background: linear-gradient(90deg, rgba(8,48,90,.96) 0%, rgba(12,65,115,.88) 38%, rgba(12,65,115,.35) 70%, rgba(12,65,115,.05) 100%), var(--hero) center / cover no-repeat; }
        @media (max-width: 760px) {
            .hc-diapo { min-height: 0; align-items: stretch; }
            .hc-diapo .hc-in { padding: 30px 16px 84px; }
            .hc-evt .hc-grille { grid-template-columns: 1fr; gap: 0; }
            .hc-affiche { order: -1; justify-self: start; width: 118px; aspect-ratio: 4 / 5; border-radius: 14px; margin-bottom: 18px; transform: none; box-shadow: 0 14px 28px rgba(0,0,0,.35); }
            .hc-fleche { display: none; }
            .hc .hero-cta .btn-ghost-light { display: none; }
            .hc-commandes { bottom: 18px; padding: 0 16px; }
        }
        @media (prefers-reduced-motion: reduce) { .hc-piste { scroll-behavior: auto; } .hc-affiche { transition: none; } }

        .search { position: relative; display: flex; align-items: center; gap: 10px; background: #fff; border: 1.5px solid var(--line); border-radius: 14px; padding: 0 8px 0 16px; margin: 0 0 6px; min-height: 54px; transition: border-color .15s, box-shadow .15s; }
        .search:focus-within { border-color: var(--brand); box-shadow: 0 0 0 4px rgba(12,65,115,.12); }
        .search .search-ico { color: var(--muted); flex: none; }
        .search input { flex: 1; min-width: 0; border: 0; outline: none; font: 400 16px var(--body); color: var(--fg); padding: 14px 0; background: transparent; }
        .search input::-webkit-search-cancel-button { display: none; }
        .search-x { flex: none; width: 38px; height: 38px; border: 0; border-radius: 50%; background: var(--brand-soft); color: var(--brand); display: grid; place-items: center; cursor: pointer; }
        .hero-cta { display: flex; flex-wrap: wrap; gap: 12px; margin: 6px 0 22px; }
        .btn-ghost-light { background: rgba(255,255,255,.12); color: #fff; border: 1.5px solid rgba(255,255,255,.35); box-shadow: none; }
        .btn-ghost-light:hover { background: rgba(255,255,255,.22); color: #fff; }
        @media (max-width: 760px) { .hero-cta .btn { flex: 1 1 auto; justify-content: center; } .hero-cta .btn-ghost-light { display: none; } .hero-cta .btn:first-child { width: 100%; } }
        /* Barre de filtres (catégories + période), collante au défilement */
        .toolbar { position: sticky; top: 74px; z-index: 20; display: flex; align-items: center; gap: 10px; flex-wrap: wrap; justify-content: space-between; padding: 10px 0; margin: 0 0 18px; background: var(--bg); }
        .chips { display: flex; gap: 8px; overflow-x: auto; scrollbar-width: none; padding: 2px; margin: -2px; min-width: 0; flex: 1; }
        .chips::-webkit-scrollbar { display: none; }
        .chip { display: inline-flex; align-items: center; gap: 7px; flex: none; min-height: 42px; padding: 8px 15px; border-radius: 99px; border: 1.5px solid var(--line); background: #fff; color: var(--fg); font: 600 14.5px var(--body); cursor: pointer; transition: background .15s, border-color .15s, color .15s; }
        .chip small { font-weight: 700; font-size: 12px; min-width: 20px; padding: 1px 6px; border-radius: 99px; background: var(--brand-soft); color: var(--brand); }
        .chip:hover { border-color: var(--brand); }
        .chip.on { background: var(--brand); border-color: var(--brand); color: #fff; }
        .chip.on small { background: rgba(255,255,255,.2); color: #fff; }
        .quand { position: relative; display: inline-flex; align-items: center; gap: 6px; flex: none; min-height: 42px; padding: 0 12px; border: 1.5px solid var(--line); border-radius: 99px; background: #fff; color: var(--brand); }
        .quand select { border: 0; background: transparent; font: 600 14.5px var(--body); color: var(--fg); padding: 8px 4px; cursor: pointer; outline: none; }
        .quand:focus-within { border-color: var(--brand); }
        @media (max-width: 760px) {
            .toolbar { top: 62px; margin-left: -16px; margin-right: -16px; padding: 10px 16px; flex-wrap: nowrap; box-shadow: 0 6px 12px -10px rgba(12,65,115,.35); }
            .chip { min-height: 40px; padding: 7px 13px; font-size: 14px; }
            .quand { padding: 0 8px; } .quand .ico { display: none; } .quand select { field-sizing: content; max-width: 130px; font-size: 14px; }
            .hero-long { display: none; }
            .hero-home .hero-text h1 { margin-bottom: 22px; }
            .hero-home .in { padding-top: 32px !important; padding-bottom: 40px !important; }
            .hero-illu { opacity: .14 !important; bottom: auto; top: 10px; }
            .hero-points { gap: 6px 14px !important; }
        }
        /* Comment ça marche : route animée */
        .trajet-how { position: relative; margin-top: 8px; padding-top: 44px; --dur: 2.6s; }
        .trajet-how .rt-road { top: 71px; }
        .rt-road { position: absolute; left: 12.5%; right: 12.5%; top: 27px; height: 6px; border-radius: 6px; background: repeating-linear-gradient(90deg, #d5deea 0 14px, transparent 14px 24px); }
        .rt-fill { position: absolute; inset: 0; border-radius: 6px; background: linear-gradient(90deg, var(--brand), var(--accent)); transform-origin: left; transition: transform var(--dur) cubic-bezier(.45,.05,.3,1) .3s; }
        .rt-bus { position: absolute; top: 50%; left: 100%; width: 40px; height: 40px; margin: -62px 0 0 -20px; border-radius: 14px; background: var(--accent); color: #fff; display: grid; place-items: center; box-shadow: 0 8px 18px rgba(251,114,18,.4); transition: left var(--dur) cubic-bezier(.45,.05,.3,1) .3s; z-index: 2; }
        .js .trajet-how:not(.vu) .rt-fill { transform: scaleX(0); }
        .js .trajet-how:not(.vu) .rt-bus { left: 0; }
        .trajet-how.vu .rt-bus { animation: rt-bob 1.4s ease-in-out calc(var(--dur) + .3s) infinite; }
        @keyframes rt-bob { 50% { transform: translateY(-4px); } }
        .rt-bus::after { content: ''; position: absolute; left: 50%; bottom: -8px; margin-left: -6px; border: 6px solid transparent; border-top-color: var(--accent); border-bottom: 0; }
        .rt-stops { list-style: none; margin: 0; padding: 0; display: grid; grid-template-columns: repeat(4, 1fr); gap: 18px; position: relative; }
        .rt-stop { display: grid; grid-template-rows: auto 1fr; justify-items: center; text-align: center; gap: 14px; }
        .rt-card { height: 100%; }
        .rt-dot { width: 60px; height: 60px; border-radius: 50%; display: grid; place-items: center; background: var(--brand); color: #fff; border: 3px solid var(--brand); position: relative; z-index: 1; transition: background .35s, color .35s, border-color .35s, transform .35s; transition-delay: calc(.3s + var(--i) * var(--dur) / 3); }
        .js .trajet-how:not(.vu) .rt-dot { background: #fff; color: var(--muted); border-color: #d5deea; transform: scale(.9); }
        .rt-stop:last-child .rt-dot { background: var(--accent); border-color: var(--accent); }
        .rt-card { background: #fff; border: 1.5px solid var(--line); border-radius: var(--r); padding: 16px; width: 100%; transition: opacity .5s, transform .5s, border-color .2s, box-shadow .2s; transition-delay: calc(.4s + var(--i) * var(--dur) / 3), calc(.4s + var(--i) * var(--dur) / 3), 0s, 0s; }
        .js .trajet-how:not(.vu) .rt-card { opacity: .3; transform: translateY(10px); }
        .rt-stop:hover .rt-card { border-color: var(--brand); box-shadow: var(--shadow); }
        .rt-n { display: flex; justify-content: center; gap: 8px; align-items: center; font: 700 12.5px var(--body); letter-spacing: .05em; text-transform: uppercase; color: var(--accent); }
        .rt-n em { font-style: normal; text-transform: none; letter-spacing: 0; font-weight: 600; color: var(--brand); background: var(--brand-soft); padding: 2px 8px; border-radius: 99px; }
        .rt-card b { display: block; margin: 6px 0 4px; font-size: 1.08rem; color: var(--fg); }
        .rt-card p { margin: 0; color: var(--muted); font-size: 14.5px; }
        .rt-cta { text-align: center; margin: 28px 0 0; }
        @media (max-width: 760px) {
            .rt-road { left: 27px; right: auto; top: 30px; bottom: 30px; width: 6px; height: auto; background: repeating-linear-gradient(180deg, #d5deea 0 14px, transparent 14px 24px); }
            .rt-fill { transform-origin: top; background: linear-gradient(180deg, var(--brand), var(--accent)); }
            .js .trajet-how:not(.vu) .rt-fill { transform: scaleY(0); }
            .rt-bus { left: 50%; top: 100%; margin: -20px 0 0 -20px; transition: top var(--dur) cubic-bezier(.45,.05,.3,1) .3s, opacity .4s calc(var(--dur) + .3s); opacity: 0; }
            .rt-bus::after { display: none; }
            .js .trajet-how:not(.vu) .rt-bus { opacity: 1; }
            .trajet-how.vu .rt-bus { animation: none; }
            .js .trajet-how:not(.vu) .rt-bus { left: 50%; top: 0; }
            .trajet-how { padding-top: 0; }
            .trajet-how .rt-road { top: 30px; }
            .rt-stops { grid-template-columns: 1fr; gap: 14px; }
            .rt-stop { grid-template-rows: auto; grid-template-columns: 60px 1fr; justify-items: start; text-align: left; align-items: start; }
            .rt-n { justify-content: flex-start; }
            .rt-card { padding: 14px; }
        }
        @media (prefers-reduced-motion: reduce) { .rt-fill, .rt-bus, .rt-dot, .rt-card { transition: none !important; animation: none !important; } }
        .wrap:has(.home) { padding-top: 0; }

        /* Bannière */
        .hero-home { position: relative; background: var(--brand); color: #fff; overflow: hidden; }
        .hero-home.has-photo { background: linear-gradient(90deg, rgba(8,48,90,.96) 0%, rgba(12,65,115,.88) 38%, rgba(12,65,115,.35) 70%, rgba(12,65,115,.05) 100%), var(--hero) center / cover no-repeat, var(--brand); }
        .hero-home .in { position: relative; z-index: 1; padding-top: 88px; padding-bottom: 96px; }
        .hero-text { max-width: 640px; }
        .hero-home h1 { font: 800 clamp(2.3rem, 6.4vw, 4rem)/1.04 var(--display); letter-spacing: -.025em; margin: 0 0 18px; }
        .hero-kicker { display: inline-block; font: 600 13px var(--body); letter-spacing: .08em; text-transform: uppercase; color: #ffb07a; margin: 0 0 14px !important; }
        .h1-sub { display: block; font: 600 clamp(1.15rem, 2.6vw, 1.6rem)/1.3 var(--display); letter-spacing: 0; color: #fff; opacity: .92; margin-top: 12px; }
        .hero-home p { font-size: clamp(1.05rem, 2.2vw, 1.25rem); line-height: 1.55; color: #e3ebf5; margin: 0 0 28px; max-width: 54ch; }
        .hero-illu { position: absolute; right: -40px; bottom: 0; width: min(56vw, 640px); height: auto; opacity: .95; }
        @media (max-width: 860px) { .hero-illu { opacity: .22; width: 120vw; right: -30vw; } }
        .hero-points { list-style: none; padding: 0; margin: 24px 0 0; display: flex; flex-wrap: wrap; gap: 10px 24px; font-weight: 500; color: #e3ebf5; }
        .hero-points li { display: inline-flex; align-items: center; gap: 8px; }
        .hero-points .ico { color: var(--accent); }
        @media (max-width: 600px) {
            .hero-home .in { padding-top: 44px; padding-bottom: 52px; }
        }

        /* Reprise de réservation */
        .resume-list { display: grid; gap: 8px; max-width: 760px; margin: -28px auto 0; position: relative; z-index: 2; }
        .resume-list .resume-card { margin: 0; }
        .resume-more { text-align: center; font-weight: 600; padding: 6px; }
        .resume-card { display: flex; align-items: center; gap: 14px; background: #fff; border: 1px solid var(--line); border-radius: var(--r); padding: 14px 16px; margin: -28px auto 0; position: relative; z-index: 2; box-shadow: var(--shadow-lg); text-decoration: none; max-width: 760px; }
        .rc-ico { width: 44px; height: 44px; border-radius: 12px; display: grid; place-items: center; background: var(--brand-soft); color: var(--brand); flex: none; }
        .rc-ico.warn { background: var(--warn-soft); color: var(--warn); }
        .rc-txt { flex: 1; min-width: 0; display: grid; }
        .rc-txt small { color: var(--muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .rc-go { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; color: var(--accent-dark); }

        /* Sections */
        .sec { padding: 64px 0 24px; }
        .sec-head { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: flex-end; gap: 16px; margin-bottom: 18px; }
        .filters { display: flex; gap: 8px; overflow-x: auto; scrollbar-width: none; max-width: 100%; }
        .filters::-webkit-scrollbar { display: none; }
        .result-line { color: var(--muted); margin: -12px 0 20px; }
        .loading { opacity: .5; transition: opacity .15s; }

        /* Cartes événement */
        .evt-card .cover-wrap { position: relative; }
        .flag { position: absolute; top: 12px; right: 12px; font: 600 12.5px var(--body); padding: 5px 10px; border-radius: 99px; }
        .flag-hot { background: var(--accent); color: #fff; }
        .flag-off { background: rgba(15,27,45,.8); color: #fff; }
        .flag-promo { top: auto; right: auto; bottom: 12px; left: 12px; background: #12805c; color: #fff; box-shadow: 0 4px 12px rgba(0,0,0,.18); }
        .une { position: absolute; left: 12px; bottom: 12px; display: inline-flex; align-items: center; gap: 5px; font: 700 12.5px var(--body); padding: 5px 11px; border-radius: 99px; background: #fff; color: var(--brand); box-shadow: 0 4px 12px rgba(15,27,45,.18); }
        .une svg { color: var(--accent); }
        .evt-card .content { padding: 20px 22px 22px; display: flex; flex-direction: column; flex: 1; }
        .evt-card h3 { font: 600 1.3rem/1.25 var(--display); margin: 0 0 12px; color: var(--fg); }
        .evt-meta { list-style: none; margin: 0; padding: 0; display: grid; gap: 7px; color: var(--muted); font-size: 15px; }
        .evt-meta li { display: flex; align-items: center; gap: 8px; }
        .evt-meta .ico { color: var(--brand); }
        .evt-meta li:first-child { text-transform: capitalize; }
        .evt-card .foot { border-top: 1px solid var(--line); margin-top: auto; padding-top: 16px; display: flex; justify-content: space-between; align-items: flex-end; gap: 12px; }
        .evt-card .content > .evt-meta { margin-bottom: 20px; }
        .evt-card .from { display: grid; gap: 1px; font-size: 14px; color: var(--muted); }
        .evt-card .from b { font: 700 1.35rem var(--display); color: var(--brand); }
        .evt-card .go { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; color: #fff; background: var(--accent); padding: 10px 16px; border-radius: 12px; transition: background .15s; }
        .evt-card:hover .go { background: var(--accent-dark); }

        /* Comment ça marche (interactif) */
        .c1 { background: linear-gradient(135deg, #1d2b64, #FB7212); }
        .c2 { background: linear-gradient(135deg, #005f73, #f8b500); }

        /* Animations d'entrée et au défilement */
        .hero-text > * { animation: monte .7s cubic-bezier(.2,.7,.2,1) both; }
        .hero-text > *:nth-child(2) { animation-delay: .08s; }
        .hero-text > *:nth-child(3) { animation-delay: .16s; }
        .hero-text > *:nth-child(4) { animation-delay: .24s; }
        .hero-text > *:nth-child(5) { animation-delay: .32s; }
        .hero-illu { animation: roule 1.1s cubic-bezier(.2,.7,.2,1) .2s both; }
        @keyframes roule { from { transform: translateX(120px); opacity: 0; } to { transform: none; opacity: .95; } }
        .enter { animation: monte .55s cubic-bezier(.2,.7,.2,1) both; animation-delay: calc(var(--i, 0) * 70ms); }

        /* Avantages */
        .benefits { display: grid; gap: 18px; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
        .benefit { background: #fff; border: 1px solid var(--line); border-radius: var(--r-lg); padding: 24px 22px; }
        .b-ico { width: 48px; height: 48px; border-radius: 14px; background: var(--accent-soft); color: var(--accent-dark); display: grid; place-items: center; margin-bottom: 14px; }
        .benefit h3 { color: var(--fg); margin-bottom: 6px; }
        .benefit p { color: var(--muted); margin: 0; }

        /* Confiance */
        .trust { background: var(--brand); color: #fff; padding: 72px 0; margin-top: 64px; }
        .trust-head { max-width: 640px; margin-bottom: 32px; }
        .trust h2 { font: 700 clamp(1.55rem, 3.6vw, 2.2rem) var(--display); margin: 0 0 8px; }
        .trust-head p { color: #c9d8ea; font-size: 1.08rem; margin: 0; }
        .trust-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 16px; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); }
        .trust-list li { display: flex; gap: 14px; align-items: flex-start; background: rgba(255,255,255,.06); border: 1px solid rgba(255,255,255,.12); border-radius: var(--r); padding: 20px; }
        .trust-list .ico { color: var(--accent); margin-top: 2px; }
        .trust-list b { display: block; font-size: 1.05rem; margin-bottom: 4px; }
        .trust-list span { color: #c9d8ea; font-size: 15px; }

        /* CTA final */
        .cta-band { margin: 64px 0 8px; background: #fff; border: 1px solid var(--line); border-left: 6px solid var(--accent); border-radius: var(--r-lg); padding: 32px; display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 20px; box-shadow: var(--shadow); }
        .cta-band h2 { color: var(--brand); margin: 0 0 6px; }
        .cta-band p { color: var(--muted); margin: 0; max-width: 52ch; }
        .cta-actions { display: flex; gap: 12px; flex-wrap: wrap; }
        @media (max-width: 600px) {
            .sec { padding-top: 44px; }
            .sec-white, .trust { padding: 52px 0; }
            .cta-band { padding: 24px 20px; }
            .cta-actions, .cta-actions .btn { width: 100%; }
        }
    </style>
</div>
