@php
    $services = \App\Support\Services::tous();
    $whatsapp = \App\Support\Services::whatsapp();
    $titre = 'Nos services de transport à Abidjan';
    $description = 'Transport du personnel, des élèves et des étudiants, voyages de groupe, transport privé et transport d’événements à Abidjan, en car avec chauffeur. Devis gratuit.';
@endphp
<x-layouts.site :title="$titre" :description="$description" :canonical="route('services')"
    :jsonld="[\App\Support\Seo::filAriane(['Accueil' => route('home'), 'Nos services' => route('services')])]">
    <nav class="svc-fil" aria-label="Fil d’Ariane"><a href="{{ route('home') }}">Accueil</a> › <span>Nos services</span></nav>

    <header class="sv-tete">
        <h1>Un car et un chauffeur, pour chaque besoin</h1>
        <p>Au quotidien pour vos équipes et vos élèves, ou pour un seul voyage : dites-nous qui vous êtes, nous préparons le trajet.</p>
        <nav class="sv-choix" aria-label="Choisir un service">
            @foreach ($services as $cle => $s)
                <a href="#{{ $cle }}"><x-ico :name="$s['ico']" size="18" /> {{ $s['titre'] }}</a>
            @endforeach
        </nav>
    </header>

    <div class="sv-liste">
        @foreach ($services as $cle => $s)
            <article id="{{ $cle }}" @class(['sv', 'sv-fort' => $loop->first])>
                <div class="sv-txt">
                    <h2>{{ $s['titre'] }}</h2>
                    <p>{{ $s['court'] }}</p>
                    <p class="sv-pour"><b>Pour qui ?</b> {{ $s['pour'] }}</p>
                </div>
                <ul>
                    @foreach ($s['points'] as $p)<li><x-ico name="check" size="18" /> {{ $p }}</li>@endforeach
                </ul>
                <div class="sv-act">
                    <a class="btn" href="{{ $s['devis'] }}">{{ $s['bouton'] }}</a>
                    @if ($s['devis'] !== $s['url'])<a class="sv-plus" href="{{ $s['url'] }}">En savoir plus <x-ico name="arrow-right" size="16" /></a>@endif
                </div>
            </article>
        @endforeach
    </div>

    <section class="svc-sec">
        <h2>Du premier message au premier trajet</h2>
        <ol class="svc-etapes">
            <li><b>Vous décrivez votre besoin</b><span>Nombre de personnes, lieux, jours et horaires. Trois minutes suffisent, sans créer de compte.</span></li>
            <li><b>Vous recevez un devis</b><span>Gratuit et sans engagement. Un lien personnel vous permet de le suivre et de l’accepter.</span></li>
            <li><b>Votre transport démarre</b><span>Vous connaissez le véhicule, le chauffeur et son numéro avant le premier départ.</span></li>
        </ol>
    </section>

    <section class="sv-aide">
        <div><h2>Vous hésitez entre deux services ?</h2><p>Expliquez-nous simplement votre situation, nous vous orientons.</p></div>
        <div class="sv-act">
            @if ($whatsapp)<a class="btn btn-wa" href="{{ $whatsapp }}" target="_blank" rel="noopener"><x-social name="whatsapp" size="18" /> Écrire sur WhatsApp</a>@endif
            <a class="btn btn-ghost" href="{{ route('contact') }}">Nous contacter</a>
        </div>
    </section>

    @include('livewire.groupes.partials.styles')
    <style>
        .sv-tete { max-width: 820px; margin-bottom: 34px; }
        .sv-tete h1 { font-size: clamp(2rem, 5.4vw, 3.3rem); letter-spacing: -.04em; line-height: 1.03; margin: 0 0 12px; text-wrap: balance; }
        .sv-tete > p { color: var(--muted); font-size: 1.1rem; max-width: 60ch; margin: 0 0 18px; }
        .sv-choix { display: flex; flex-wrap: wrap; gap: 8px; }
        .sv-choix a { display: inline-flex; align-items: center; gap: 8px; min-height: 44px; padding: 8px 14px; border: 1.5px solid var(--line); border-radius: 99px; background: #fff; color: var(--fg); font-weight: 600; font-size: 15px; text-decoration: none; }
        .sv-choix a:hover { border-color: var(--brand); color: var(--brand); }
        .sv-choix .ico { color: var(--accent-dark); }
        .sv-liste { display: grid; gap: 14px; }
        .sv { display: grid; gap: 16px; background: #fff; border: 1px solid var(--line); border-radius: 24px; padding: 22px; scroll-margin-top: 100px; }
        .sv h2 { margin: 0 0 6px; font-size: clamp(1.35rem, 3vw, 1.7rem); letter-spacing: -.025em; }
        .sv p { margin: 0 0 8px; }
        .sv .sv-pour { color: var(--muted); font-size: 14.5px; margin: 0; }
        .sv ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; align-content: center; }
        .sv li { display: flex; gap: 10px; align-items: flex-start; }
        .sv li .ico { flex: none; color: var(--accent-dark); margin-top: 3px; }
        .sv-act { display: flex; flex-wrap: wrap; align-items: center; gap: 12px 18px; }
        .sv-plus { display: inline-flex; align-items: center; gap: 6px; font-weight: 600; min-height: 44px; text-decoration: none; }
        .sv-plus:hover { text-decoration: underline; }
        .sv-fort { background: var(--brand); border-color: var(--brand); color: #fff; }
        .sv-fort h2, .sv-fort .sv-plus { color: #fff; }
        .sv-fort .sv-pour { color: rgba(255,255,255,.82); }
        .sv-fort li .ico { color: #ffb07a; }
        .sv-aide { display: flex; flex-wrap: wrap; justify-content: space-between; align-items: center; gap: 18px; margin-top: 48px; padding: 24px; border-radius: 24px; background: var(--accent-soft); }
        .sv-aide h2 { margin: 0 0 4px; font-size: 1.35rem; }
        .sv-aide p { margin: 0; color: var(--muted); }
        @media (min-width: 900px) { .sv { grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr) 210px; align-items: center; gap: 32px; padding: 28px; } .sv .sv-act { flex-direction: column; align-items: stretch; text-align: center; gap: 6px; } .sv .sv-act .btn, .sv .sv-plus { justify-content: center; } }
        @media (max-width: 560px) { .sv-choix { flex-wrap: nowrap; overflow-x: auto; scrollbar-width: none; margin: 0 -16px; padding: 0 16px 4px; } .sv-choix a { white-space: nowrap; } .sv .btn, .sv-aide .btn { width: 100%; justify-content: center; } }
    </style>
</x-layouts.site>
