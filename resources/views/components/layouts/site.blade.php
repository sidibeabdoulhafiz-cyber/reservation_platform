<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0C4173">
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/logo-icone.svg') }}">
    @php
        // ---------- SEO ----------
        $nomSite = 'CotaTrans';
        $titreComplet = isset($title) && $title
            ? $title.' · '.$nomSite
            : $nomSite.' · Transport aller-retour pour vos événements et sorties à Abidjan';
        $desc = $description ?? 'CotaTrans, le transport aller-retour de vos événements et sorties à Abidjan : concerts, festivals, matchs, journées récréatives. Réservez votre place en car, ramassage près de chez vous, paiement Mobile Money, billet QR code.';
        $urlCanonique = $canonical ?? url()->current();
        $imagePartage = $ogImage ?? asset('images/og-cotatrans.jpg');
        $prive = ($noindex ?? false) || request()->routeIs('login', 'register', 'password.*', 'verification.*', 'reservations.*', 'profile.*', 'controle.*', 'dashboard', 'dev.*');
        $gsc = \App\Models\Setting::get('google_site_verification');
    @endphp
    <title>{{ $titreComplet }}</title>
    <meta name="description" content="{{ \Illuminate\Support\Str::limit(strip_tags($desc), 160, '…') }}">
    <meta name="robots" content="{{ $prive ? 'noindex, nofollow' : 'index, follow, max-image-preview:large' }}">
    <link rel="canonical" href="{{ $urlCanonique }}">
    <meta name="application-name" content="CotaTrans">
    <meta name="apple-mobile-web-app-title" content="CotaTrans">
    <meta name="format-detection" content="telephone=no">
    <meta property="og:site_name" content="CotaTrans">
    <meta property="og:locale" content="fr_CI">
    <meta property="og:type" content="{{ $ogType ?? 'website' }}">
    <meta property="og:title" content="{{ $titreComplet }}">
    <meta property="og:description" content="{{ \Illuminate\Support\Str::limit(strip_tags($desc), 200, '…') }}">
    <meta property="og:url" content="{{ $urlCanonique }}">
    <meta property="og:image" content="{{ $imagePartage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $titreComplet }}">
    <meta name="twitter:description" content="{{ \Illuminate\Support\Str::limit(strip_tags($desc), 200, '…') }}">
    <meta name="twitter:image" content="{{ $imagePartage }}">
    @if ($gsc)
        <meta name="google-site-verification" content="{{ $gsc }}">
    @endif
    <link rel="apple-touch-icon" href="{{ asset('images/apple-touch-icon.png') }}">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <meta name="apple-mobile-web-app-title" content="CotaTrans">
    @php
        $reseaux = collect(\App\Filament\Pages\Settings::RESEAUX)->keys()->map(fn ($k) => \App\Models\Setting::get($k))->filter()->values()->all();
        $ldBase = [
            [
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => 'CotaTrans',
                'url' => url('/'),
                'logo' => asset('images/logo-icone.svg'),
                'description' => 'Transport aller-retour en car pour les événements et sorties : concerts, festivals, matchs.',
                'areaServed' => ['@type' => 'City', 'name' => 'Abidjan'],
                'sameAs' => $reseaux,
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebSite',
                'name' => 'CotaTrans',
                'url' => url('/'),
                'inLanguage' => 'fr',
                'potentialAction' => [
                    '@type' => 'SearchAction',
                    'target' => url('/').'?q={search_term_string}#evenements',
                    'query-input' => 'required name=search_term_string',
                ],
            ],
        ];
    @endphp
    <script type="application/ld+json">{!! json_encode(array_merge(request()->routeIs('home') ? $ldBase : [], $jsonld ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) !!}</script>
    <script>document.documentElement.classList.add('js');</script>
    <script>
        // Largeur de la barre de défilement (ordinateur) : garde les bandes pleine largeur bien centrées.
        (function () { var f = function () { var d = document.documentElement; d.style.setProperty('--sbw', (innerWidth - d.clientWidth) + 'px'); }; addEventListener('DOMContentLoaded', f); addEventListener('resize', f); })();
    </script>
    <script src="{{ asset('js/cotatrans-carrousel.js') }}?v={{ @filemtime(public_path('js/cotatrans-carrousel.js')) }}"></script>
    @livewireStyles
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,600..800&family=Outfit:wght@400;500;600;700;800&family=DM+Mono:wght@400;500&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/cotatrans.css') }}?v={{ @filemtime(public_path('css/cotatrans.css')) }}">
    @php
        // Décor de fête : page d'accueil seulement (Réglages > Décors de fête).
        $fete = request()->routeIs('home') ? \App\Support\Fetes::enCours() : null;
    @endphp
    @if ($fete)
        <link rel="stylesheet" href="{{ asset('css/fetes.css') }}?v={{ @filemtime(public_path('css/fetes.css')) }}">
    @endif
    @stack('head')
</head>
<body @class(['fete-'.$fete => $fete])>
    @if ($fete === 'nouvel-an')
        @include('partials.fete-ouverture')
    @endif
    @php
        $user = auth()->user();
        $estAccueil = request()->routeIs('home');
        // Espaces adaptés au rôle : chaque profil ne voit que ce qui lui sert.
        $role = ! $user ? 'visiteur' : ($user->estAdmin() ? 'admin' : ($user->estConducteur() ? 'conducteur' : ($user->peutScanner() ? 'controleur' : 'client')));
        $nbEnCours = $role === 'client' ? $user->reservations()->whereIn('statut', ['a_payer', 'en_verification'])->count() : 0;
        $nbAlertesNav = $user ? \App\Models\Alerte::where('user_id', $user->id)->whereNull('lu_at')->count() : 0;
        $nbMessages = match ($role) { 'client' => \App\Support\Discussion::nonLusClient($user), 'controleur', 'admin' => \App\Support\Discussion::nonLusAgent($user), default => 0 };
        $onglets = match ($role) {
            'visiteur' => [
                ['Accueil', route('home'), 'home', $estAccueil, 0],
                ['Événements', route('home').'#evenements', 'search', request()->routeIs('evenements.*'), 0],
                ['Devis', route('organisateurs'), 'chat', request()->routeIs('organisateurs'), 0],
                ['Connexion', route('login'), 'user', request()->routeIs('login', 'register'), 0],
            ],
            'conducteur' => [
                ['Mes trajets', route('conducteur.index'), 'route', request()->routeIs('conducteur.index', 'conducteur.trajet'), 0],
                ['Mon véhicule', route('conducteur.profil'), 'bus', request()->routeIs('conducteur.profil'), 0],
                ['Alertes', route('alertes'), 'bell', request()->routeIs('alertes'), $nbAlertesNav],
                ['Compte', route('profile.edit'), 'user', request()->routeIs('profile.*'), 0],
            ],
            'controleur' => [
                ['Passagers', route('controle.passagers'), 'users', request()->routeIs('controle.passagers'), 0],
                ['Contrôle', route('controle.scanner'), 'scan', request()->routeIs('controle.scanner'), 0],
                ...(\App\Support\Discussion::active() ? [['Messages', route('controle.discussions'), 'chat', request()->routeIs('controle.discussion*'), $nbMessages]] : []),
                ['Alertes', route('alertes'), 'bell', request()->routeIs('alertes'), $nbAlertesNav],
                ['Compte', route('profile.edit'), 'user', request()->routeIs('profile.*'), 0],
            ],
            'admin' => [
                ['Accueil', route('home'), 'home', $estAccueil, 0],
                ['Contrôle', route('controle.scanner'), 'scan', request()->routeIs('controle.*'), 0],
                ['Admin', url('/admin'), 'settings', false, 0],
                ['Compte', route('profile.edit'), 'user', request()->routeIs('profile.*'), 0],
            ],
            default => [
                ['Accueil', route('home'), 'home', $estAccueil || request()->routeIs('evenements.*'), 0],
                ['Réservations', route('reservations.index'), 'ticket', request()->routeIs('reservations.*'), $nbEnCours],
                ['Mon trajet', route('trajet'), 'route', request()->routeIs('trajet', 'discussion'), $nbMessages],
                ['Compte', route('profile.edit'), 'user', request()->routeIs('profile.*'), 0],
            ],
        };
        $accueilRole = match ($role) { 'conducteur' => route('conducteur.index'), 'controleur' => route('controle.scanner'), default => route('home') };
    @endphp

    <a href="#contenu" class="sr">Aller au contenu</a>

    @php
        $annonce = trim((string) \App\Models\Setting::get('message_global'));
        $annonceStyle = in_array(\App\Models\Setting::get('message_global_style'), ['promo', 'alerte'], true) ? \App\Models\Setting::get('message_global_style') : 'info';
        $annonceLien = \App\Models\Setting::get('message_global_lien');
        $annonceCle = substr(md5($annonce), 0, 10);
    @endphp
    @if ($annonce !== '' && ! request()->routeIs('controle.*'))
        <div class="annonce annonce-{{ $annonceStyle }} noprint" role="region" aria-label="Annonce"
             x-data="{ ferme: (() => { try { return localStorage.getItem('ct_annonce') === '{{ $annonceCle }}'; } catch (e) { return false; } })() }"
             x-show="! ferme" x-collapse.duration.250ms>
            <div class="annonce-in">
                <span class="annonce-ico" aria-hidden="true"><x-ico name="{{ $annonceStyle === 'alerte' ? 'alert' : ($annonceStyle === 'promo' ? 'ticket' : 'info') }}" size="18" /></span>
                <p>{{ $annonce }}</p>
                @if ($annonceLien)
                    <a href="{{ $annonceLien }}" class="annonce-lien">En savoir plus <x-ico name="arrow-right" size="16" /></a>
                @endif
                <button type="button" class="annonce-x" aria-label="Fermer l’annonce" @click="ferme = true; try { localStorage.setItem('ct_annonce', '{{ $annonceCle }}'); } catch (e) {}"><x-ico name="x" size="18" /></button>
            </div>
        </div>
        <script>try { if (localStorage.getItem('ct_annonce') === '{{ $annonceCle }}') document.currentScript.previousElementSibling.style.display = 'none'; } catch (e) {}</script>
    @endif
    <header class="site-top" x-data="{ s: false }" x-init="s = scrollY > 8" @scroll.window.passive="s = scrollY > 8" :class="{ scrolled: s }">
        <nav class="nav" aria-label="Navigation principale">
            <a href="{{ $accueilRole }}" class="brand" aria-label="CotaTrans, accueil">
                <img src="{{ asset('images/logo-horizontal.svg') }}" alt="CotaTrans" width="148" height="42">
                @if ($fete === 'noel')
                    <span class="fete-bonnet noprint" aria-hidden="true"><svg viewBox="0 0 46 36" width="30" height="24"><path d="M6 27C8 9 24-1 38 9c5 4 5 11 3 14-3-4-6-6-9-5 2 3 3 6 3 9Z" fill="#d62839"/><path d="M27 13c4 2 6 7 8 14h-8Z" fill="#a51424"/><rect x="2" y="25" width="37" height="9" rx="4.5" fill="#fff" stroke="#dfe7f0"/><circle cx="41" cy="24" r="5" fill="#fff" stroke="#dfe7f0"/></svg></span>
                @endif
            </a>

            <div class="nav-main">
                @foreach ($onglets as [$libelle, $lien, $ico, $actif, $badge])
                    @continue(in_array($libelle, ['Compte', 'Connexion', 'Devis'], true))
                    <a href="{{ $lien }}" @class(['on' => $actif])>{{ $libelle }}
                        @if ($badge > 0)
                            <span class="pastille">{{ $badge }}</span>
                        @endif
                    </a>
                @endforeach
                @guest
                    <a href="{{ route('home') }}#comment-ca-marche">Comment ça marche ?</a>
                @endguest
                @if (in_array($role, ['visiteur', 'client'], true))
                    <details class="menu-user menu-offres">
                        <summary @class(['on' => request()->routeIs('services', 'groupe.*', 'regulier.*', 'vip.*')])>Nos services <x-ico name="chevron-down" size="16" /></summary>
                        <div class="menu-pop">
                            <a href="{{ route('services') }}"><x-ico name="sparkle" size="18" /> <b>Tous nos services</b></a>
                            <a href="{{ route('groupe.demande') }}"><x-ico name="route" size="18" /> Voyage de groupe</a>
                            <a href="{{ route('regulier.scolaire') }}"><x-ico name="bus" size="18" /> Transport scolaire</a>
                            <a href="{{ route('regulier.personnel') }}"><x-ico name="users" size="18" /> Transport du personnel</a>
                            @if (\App\Support\TransportVip::actif())
                                <a href="{{ route('vip.demande') }}"><x-ico name="crown" size="18" /> Transport privé VIP</a>
                            @endif
                        </div>
                    </details>
                @endif
            </div>

            <div class="nav-user">
                @guest
                    <a href="{{ route('organisateurs') }}" class="nav-btn outline desk" data-devis-cta><x-ico name="chat" size="18" /> Devis</a>
                @endguest
                @auth
                    @php $nbAlertes = \App\Models\Alerte::where('user_id', $user->id)->whereNull('lu_at')->count(); @endphp
                    <a href="{{ route('alertes') }}" @class(['nav-btn outline', 'desk' => in_array($role, ['conducteur', 'controleur'], true)]) title="Alertes" aria-label="Alertes"><x-ico name="bell" size="18" />@if ($nbAlertes > 0)<span class="pastille">{{ $nbAlertes }}</span>@endif</a>
                    <details class="menu-user desk">
                        <summary class="nav-btn" aria-label="Mon compte">
                            <span class="avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
                            {{ \Illuminate\Support\Str::of($user->name)->before(' ') }}
                            <x-ico name="chevron-down" size="16" />
                        </summary>
                        <div class="menu-pop">
                            <a href="{{ route('profile.edit') }}"><x-ico name="user" size="18" /> Mon profil</a>
                            @if ($user->estConducteur())
                                <a href="{{ route('conducteur.index') }}"><x-ico name="bus" size="18" /> Mes trajets (chauffeur)</a>
                                <a href="{{ route('conducteur.profil') }}"><x-ico name="settings" size="18" /> Mon profil et mon véhicule</a>
                            @endif
                            @if ($user->peutScanner())
                                <a href="{{ route('controle.scanner') }}"><x-ico name="scan" size="18" /> Contrôle des billets</a>
                                <a href="{{ route('controle.passagers') }}"><x-ico name="users" size="18" /> Mes passagers</a>
                                @if (\App\Support\Discussion::active())<a href="{{ route('controle.discussions') }}"><x-ico name="chat" size="18" /> Discussions{{ $nbMessages ? ' ('.$nbMessages.')' : '' }}</a>@endif
                            @endif
                            @if ($user->estAdmin())
                                <a href="{{ url('/admin') }}"><x-ico name="settings" size="18" /> Administration</a>
                            @endif
                            <a href="{{ route('organisateurs') }}"><x-ico name="chat" size="18" /> Devis organisateur</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit"><x-ico name="logout" size="18" /> Déconnexion</button>
                            </form>
                        </div>
                    </details>
                @else
                    <a href="{{ route('login') }}" class="nav-btn desk">Connexion</a>
                    <a href="{{ route('register') }}" class="nav-btn fill">Créer un compte</a>
                @endauth
            </div>
        </nav>
    </header>
    @if ($fete)
        @include('partials.fete-bande')
    @endif

    <main id="contenu">
        <div class="wrap">
            @if (session('status') && request()->routeIs('home'))
                <div class="alert alert-ok" role="status" style="margin-top:16px"><x-ico name="check-circle" /> {{ session('status') }}</div>
            @endif

            {{ $slot }}
        </div>
    </main>

    @php
        $liensReseaux = collect(\App\Filament\Pages\Settings::RESEAUX)
            ->map(fn ($lib, $cle) => ['nom' => substr($cle, 7), 'lib' => explode(' (', $lib)[0], 'url' => \App\Models\Setting::get($cle)])
            ->filter(fn ($r) => filled($r['url']))->values();
        $telContact = \App\Models\Setting::get('contact_tel');
    @endphp
    @if ($fete === 'noel')
        @include('partials.fete-scene')
    @endif
    <footer class="site-foot">
        @if ($fete)
            <div class="fete-pied" aria-hidden="true"></div>
        @endif
        <div class="in">
            <div class="foot-brand">
                <img src="{{ asset('images/logo-horizontal-blanc.svg') }}" alt="CotaTrans" width="134" height="38" loading="lazy">
                <p>Le transport aller-retour de vos événements et sorties à Abidjan : concerts, festivals, matchs. Ramassage près de chez vous, un billet QR par passager.</p>
                {{-- Affiché seulement si l'appareil peut installer l'application (Android, ordinateur Chrome/Edge, iPhone avec Safari). --}}
                <button type="button" class="app-btn installer" data-installer-app hidden>
                    <span class="app-ico"><x-ico name="download" size="20" /></span>
                    <span class="app-txt"><small>Gratuit · alertes de départ</small><b>Installer l’application</b></span>
                </button>
                @if ($liensReseaux->isNotEmpty())
                    <div class="socials" aria-label="CotaTrans sur les réseaux sociaux">
                        @foreach ($liensReseaux as $r)
                            <a href="{{ $r['url'] }}" target="_blank" rel="noopener me" aria-label="CotaTrans sur {{ $r['lib'] }}" title="{{ $r['lib'] }}"><x-social :name="$r['nom']" /></a>
                        @endforeach
                    </div>
                @endif
            </div>
            <div class="foot-col">
                <h4>Voyager</h4>
                <a href="{{ route('home') }}#evenements">Événements</a>
                <a href="{{ route('home') }}#comment-ca-marche">Comment ça marche ?</a>
                <a href="{{ route('home') }}#avantages">Pourquoi CotaTrans</a>
                @auth
                    <a href="{{ route('reservations.index') }}">Mes réservations</a>
                @else
                    <a href="{{ route('register') }}">Créer un compte</a>
                @endauth
            </div>
            <div class="foot-col">
                <h4>Nos services</h4>
                <a href="{{ route('services') }}">Tous nos services</a>
                <a href="{{ route('groupe.demande') }}">Voyage de groupe en car</a>
                <a href="{{ route('regulier.scolaire') }}">Transport scolaire à Abidjan</a>
                <a href="{{ route('regulier.personnel') }}">Transport du personnel</a>
                @if (\App\Support\TransportVip::actif())
                    <a href="{{ route('vip.demande') }}">Transport privé VIP</a>
                @endif
            </div>
            <div class="foot-col">
                <h4>Organisateurs</h4>
                <a href="{{ route('organisateurs') }}">Proposer un événement</a>
                <a href="{{ route('organisateurs') }}#avantages-orga">Transport pour votre public</a>
            </div>
            <div class="foot-col">
                <h4>Aide</h4>
                <a href="{{ route('contact') }}">Nous contacter</a>
                @if ($telContact)
                    <a href="tel:{{ preg_replace('/[^\d+]/', '', $telContact) }}">{{ $telContact }}</a>
                @endif
                <a href="{{ route('confidentialite') }}">Confidentialité et cookies</a>
            </div>
        </div>
        <div class="copy">
            <span>© {{ date('Y') }} CotaTrans · Transport événementiel à Abidjan</span>
            <span>Paiement Mobile Money · Billet QR code</span>
        </div>
    </footer>

    @php
        // Pages ouvertes par un lien personnel signé : leur adresse ne part jamais vers la mesure d'audience.
        $lienPersonnel = request()->routeIs('billet.*', 'offres.*', 'avis');
        $ga4 = $lienPersonnel ? null : \App\Models\Setting::get('ga4_id');
        $pixel = $lienPersonnel ? null : \App\Models\Setting::get('meta_pixel_id');
    @endphp
    @php $mesure = (bool) ($ga4 || $pixel); @endphp
    {{-- Consentement cookies : la mesure d'audience n'est chargée qu'après accord. Toujours présent pour « Gérer mes cookies ». --}}
        <div class="cookie" x-data="{
                mesure: {{ $mesure ? 'true' : 'false' }},
                choix: (() => { try { return localStorage.getItem('ct_cookies'); } catch (e) { return null; } })(),
                ouvert: false,
                init() { this.ouvert = this.mesure && this.choix === null; if (this.mesure && this.choix === 'oui') this.charger(); window.addEventListener('ct-cookies', () => this.ouvert = true); },
                decider(v) { const avant = this.choix; this.choix = v; this.ouvert = false; try { localStorage.setItem('ct_cookies', v); } catch (e) {} if (v === 'oui') this.charger(); else if (avant === 'oui' && window.__ctMesure) location.reload(); },
                charger() {
                    if (window.__ctMesure) return; window.__ctMesure = true;
                    @if ($ga4)
                        const g = document.createElement('script'); g.async = true; g.src = 'https://www.googletagmanager.com/gtag/js?id={{ $ga4 }}'; document.head.appendChild(g);
                        window.dataLayer = window.dataLayer || []; window.gtag = function () { dataLayer.push(arguments); };
                        gtag('js', new Date()); gtag('config', '{{ $ga4 }}', { anonymize_ip: true });
                    @endif
                    @if ($pixel)
                        !function(f,b,e,v,n,t,s){if(f.fbq)return;n=f.fbq=function(){n.callMethod?n.callMethod.apply(n,arguments):n.queue.push(arguments)};if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';n.queue=[];t=b.createElement(e);t.async=!0;t.src=v;s=b.getElementsByTagName(e)[0];s.parentNode.insertBefore(t,s)}(window,document,'script','https://connect.facebook.net/en_US/fbevents.js');
                        fbq('init', '{{ $pixel }}'); fbq('track', 'PageView');
                    @endif
                    window.ctVider && window.ctVider();
                }
            }" x-show="ouvert" x-cloak x-transition.opacity role="dialog" aria-label="Cookies" @keydown.escape.window="ouvert = false">
            <template x-if="mesure">
                <div>
                    <p><b>Cookies</b> · On utilise des cookies de mesure d’audience pour améliorer CotaTrans et nos publicités. Les cookies indispensables (connexion, réservation) restent actifs dans tous les cas. <a href="{{ route('confidentialite') }}#cookies">En savoir plus</a></p>
                    <p class="cookie-etat" x-show="choix" x-text="choix === 'oui' ? 'Votre choix actuel : mesure d’audience acceptée.' : 'Votre choix actuel : mesure d’audience refusée.'"></p>
                    <div class="cookie-actions">
                        <button type="button" class="btn btn-ghost btn-sm" @click="decider('non')">Refuser</button>
                        <button type="button" class="btn btn-sm" @click="decider('oui')">Accepter</button>
                    </div>
                </div>
            </template>
            <template x-if="! mesure">
                <div>
                    <p><b>Cookies</b> · CotaTrans n’utilise actuellement que des cookies indispensables (connexion, sécurité, réservation en cours). Aucun cookie de mesure d’audience ou de publicité n’est déposé.</p>
                    <div class="cookie-actions"><button type="button" class="btn btn-sm" @click="ouvert = false">J’ai compris</button></div>
                </div>
            </template>
        </div>

    @php
        $waNumero = preg_replace('/\D/', '', (string) \App\Models\Setting::get('whatsapp_numero'));
        $waTexte = \App\Models\Setting::get('whatsapp_message') ?: 'Bonjour CotaTrans, j’ai une question.';
    @endphp
    @if (strlen($waNumero) >= 8 && ! request()->routeIs('controle.*', 'code.*', 'login', 'register', 'password.*'))
        <a href="https://wa.me/{{ $waNumero }}?text={{ rawurlencode($waTexte.(request()->routeIs('evenements.show') ? ' ('.url()->current().')' : '')) }}"
           class="wa-float noprint" target="_blank" rel="noopener" aria-label="Nous écrire sur WhatsApp" title="Une question ? Écrivez-nous sur WhatsApp">
            <x-social name="whatsapp" size="30" />
            <span class="wa-tip">Une question ?</span>
        </a>
    @endif

    <x-inviter-push />
    @if ($user && ($role === 'controleur' || request()->routeIs('controle*', 'trajet', 'reservations.show')) && ! request()->routeIs('discussion', 'controle.discussion'))
        <x-presence />
    @endif
    <x-question-remboursement />

    <dialog id="aide-installer-iphone" class="aide-installer" aria-label="Installer CotaTrans sur iPhone">
        <h2 style="font-size:1.2rem">Installer CotaTrans sur iPhone</h2>
        <ol style="padding-left:20px;line-height:1.7;margin:0 0 16px">
            <li>Touchez le bouton <b>Partager</b> (le carré avec une flèche vers le haut). Vous ne le voyez pas ? Touchez d’abord <b>•••</b>.</li>
            <li>Faites défiler et touchez <b>« Sur l’écran d’accueil »</b>.</li>
            <li>Touchez <b>Ajouter</b>. L’icône CotaTrans apparaît sur votre écran.</li>
        </ol>
        <p class="hint">Cette installation est aussi nécessaire pour recevoir les alertes sur iPhone.</p>
        <button type="button" class="btn btn-block" data-fermer-installer>J’ai compris</button>
    </dialog>
    <style>.aide-installer { border: 0; border-radius: var(--r-lg); max-width: min(420px, calc(100vw - 32px)); padding: 22px; box-shadow: var(--shadow-lg); } .aide-installer::backdrop { background: rgba(15,27,45,.55); } .installer[hidden] { display: none; }</style>
    <script>
        // Suivi des conversions (réservation, devis) : seulement si la personne a accepté la mesure d'audience.
        (function () {
            var file = [];
            window.ctVider = function () {
                if (!window.__ctMesure) return;
                while (file.length) {
                    var t = file.shift();
                    if (window.gtag) window.gtag('event', t === 'devis' ? 'generate_lead' : 'begin_checkout', { event_category: 'conversion', value: 1 });
                    if (window.fbq) window.fbq('track', t === 'devis' ? 'Lead' : 'InitiateCheckout');
                }
            };
            window.ctConversion = function (t) { file.push(t); window.ctVider(); };
            window.addEventListener('ct-conversion', function (e) { window.ctConversion((e.detail && (e.detail.type || (e.detail[0] && e.detail[0].type))) || 'devis'); });
            @if (session('ct_conversion'))
                window.ctConversion(@json(session('ct_conversion')));
            @endif
        })();
    </script>
    <script src="{{ asset('js/cotatrans-pwa.js') }}?v={{ @filemtime(public_path('js/cotatrans-pwa.js')) }}" defer></script>

    {{-- Barre d'onglets mobile --}}
    @php $avecPlus = in_array($role, ['visiteur', 'client'], true); @endphp
    <nav @class(['tabbar', 'tabbar-plus' => $avecPlus]) aria-label="Navigation mobile" style="--nb-onglets: {{ count($onglets) + ($avecPlus ? 1 : 0) }}">
        @foreach ($onglets as [$libelle, $lien, $ico, $actif, $badge])
            @if ($avecPlus && $loop->index === 2)
                <a href="{{ route('home') }}#evenements" class="tab-reserver" aria-label="Réserver un trajet">
                    <span class="tab-plus"><x-ico name="plus" size="26" /></span>
                </a>
            @endif
            <a href="{{ $lien }}" @class(['on' => $actif]) style="position:relative">
                <x-ico :name="$ico" size="22" />{{ $libelle }}
                @if ($badge > 0)
                    <span class="tab-badge" aria-label="{{ $badge }}">{{ $badge }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    {{-- Lecture automatique des reçus (doit être chargé avant Alpine) --}}
    <script src="{{ asset('js/cotatrans-preuve.js') }}?v={{ @filemtime(public_path('js/cotatrans-preuve.js')) }}"></script>
    <script>
        // Bouton « afficher / masquer » sur tous les champs mot de passe.
        (function () {
            function oeil() {
                document.querySelectorAll('input[type=password]:not([data-oeil]), input[data-oeil-type]:not([data-oeil])').forEach(function (i) {
                    i.setAttribute('data-oeil', '1');
                    var b = document.createElement('button');
                    b.type = 'button'; b.className = 'oeil'; b.setAttribute('aria-label', 'Afficher le mot de passe'); b.textContent = 'Afficher';
                    b.addEventListener('click', function () {
                        var vis = i.type === 'password'; i.type = vis ? 'text' : 'password';
                        b.textContent = vis ? 'Masquer' : 'Afficher'; b.setAttribute('aria-label', vis ? 'Masquer le mot de passe' : 'Afficher le mot de passe');
                    });
                    var w = document.createElement('span'); w.className = 'oeil-wrap';
                    i.parentNode.insertBefore(w, i); w.appendChild(i); w.appendChild(b);
                });
            }
            document.addEventListener('DOMContentLoaded', oeil);
            document.addEventListener('livewire:init', function () { Livewire.hook('morphed', function () { setTimeout(oeil, 0); }); });
        })();
    </script>
    @livewireScripts
    <script>
        // Apparition douce au défilement : un léger décalage entre éléments voisins.
        (() => {
            const io = 'IntersectionObserver' in window ? new IntersectionObserver((entrees) => {
                entrees.forEach((e) => { if (e.isIntersecting) { e.target.classList.add('vu'); io.unobserve(e.target); } });
            }, { threshold: .12, rootMargin: '0px 0px -40px 0px' }) : null;
            const brancher = () => document.querySelectorAll('[data-anim]:not(.vu):not([data-obs])').forEach((el) => {
                el.dataset.obs = '1';
                const freres = [...el.parentElement.children].filter((c) => c.hasAttribute('data-anim'));
                el.style.setProperty('--d', (Math.min(freres.indexOf(el), 5) * 0.08) + 's');
                io ? io.observe(el) : el.classList.add('vu');
            });
            document.addEventListener('DOMContentLoaded', brancher);
            document.addEventListener('livewire:navigated', brancher);
        })();
    </script>
    @stack('scripts')
</body>
</html>
