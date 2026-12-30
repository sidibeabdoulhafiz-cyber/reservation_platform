{{-- Services de CotaTrans, mis en avant dès l'arrivée. $avecEvenements : des événements sont ouverts à la réservation. --}}
@php
    $services = \App\Support\Services::tous();
    $une = $services['personnel'];
    $whatsapp = \App\Support\Services::whatsapp();
@endphp
<section id="services" class="svh" data-services aria-labelledby="titre-services">
    <h2 id="titre-services" class="sec-title">Un transport pour chaque besoin</h2>
    <p class="sec-lead">Un car, un chauffeur, un devis gratuit. Choisissez ce qui vous correspond.</p>

    <article class="svh-une" data-service>
        <div>
            <h3><a href="{{ $une['url'] }}">{{ $une['titre'] }}</a></h3>
            <p>{{ $une['court'] }}</p>
            <p class="svh-pour">{{ $une['pour'] }}</p>
        </div>
        <ul>
            @foreach ($une['points'] as $p)<li><x-ico name="check" size="18" /> {{ $p }}</li>@endforeach
        </ul>
        <div class="svh-act">
            <a class="btn btn-lg" href="{{ $une['devis'] }}">{{ $une['bouton'] }}</a>
            @if ($whatsapp)<a class="btn btn-lg btn-ghost-light" href="{{ $whatsapp }}" target="_blank" rel="noopener"><x-social name="whatsapp" size="18" /> WhatsApp</a>@endif
        </div>
    </article>

    <div class="svh-grille">
        @foreach (collect($services)->except('personnel') as $s)
            <a class="svh-carte" href="{{ $s['url'] }}" data-service>
                <span class="svh-ico"><x-ico :name="$s['ico']" size="24" /></span>
                <span class="svh-txt"><b>{{ $s['titre'] }}</b><span>{{ $s['court'] }}</span><small>{{ $s['pour'] }}</small></span>
                <span class="svh-go">{{ $s['bouton'] }} <x-ico name="arrow-right" size="16" /></span>
            </a>
        @endforeach
        @if ($avecEvenements)
            <a class="svh-carte" href="#evenements" data-service>
                <span class="svh-ico"><x-ico name="calendar" size="24" /></span>
                <span class="svh-txt"><b>Aller à un événement</b><span>Votre place aller-retour en car pour un concert, un festival ou un match.</span><small>Seul, en couple ou entre amis</small></span>
                <span class="svh-go">Voir les événements <x-ico name="arrow-right" size="16" /></span>
            </a>
        @endif
    </div>

    <div @unless ($avecEvenements) id="comment-ca-marche" @endunless class="svh-etapes" data-service>
        <h3>Comment ça marche ?</h3>
        <ol>
            <li><b>Vous décrivez votre besoin</b><span>Lieux, jours, horaires et nombre de personnes. Trois minutes, sans compte.</span></li>
            <li><b>Vous recevez un devis</b><span>Gratuit et sans engagement, avec un lien pour le suivre et l’accepter.</span></li>
            <li><b>Votre transport démarre</b><span>Vous connaissez le véhicule et le chauffeur avant le premier départ.</span></li>
        </ol>
    </div>
</section>
<style>
    .svh { margin-top: 56px; scroll-margin-top: 90px; }
    .svh-une { position: relative; display: grid; gap: 20px; margin-top: 22px; padding: 26px 22px; border-radius: 28px; background: var(--brand); color: #fff; }
    .svh-une h3 { margin: 0 0 8px; font: 800 clamp(1.7rem, 6vw, 2.5rem)/1.05 var(--display); letter-spacing: -.035em; text-wrap: balance; }
    .svh-une h3 a { color: #fff; text-decoration: none; }
    .svh-une p { margin: 0; font-size: 1.08rem; line-height: 1.5; max-width: 46ch; }
    .svh-une .svh-pour { margin-top: 10px; font-size: 15px; color: #c9d8ea; }
    .svh-une ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; align-content: center; }
    .svh-une li { display: flex; gap: 10px; line-height: 1.4; } .svh-une li .ico { flex: none; margin-top: 2px; color: #ffb07a; }
    .svh-act { display: flex; flex-wrap: wrap; gap: 10px; }
    .svh-grille { display: grid; gap: 12px; margin-top: 12px; }
    .svh-carte { display: grid; grid-template-columns: 48px minmax(0, 1fr); gap: 4px 14px; padding: 18px; border: 1px solid var(--line); border-radius: 22px; background: #fff; color: var(--fg); text-decoration: none; -webkit-tap-highlight-color: transparent; transition: border-color .2s, box-shadow .2s; }
    .svh-carte:active { border-color: var(--brand); }
    .svh-carte:focus-visible { outline: 3px solid var(--accent); outline-offset: 2px; }
    .svh-ico { display: grid; place-items: center; width: 48px; height: 48px; border-radius: 14px; background: var(--accent-soft); color: var(--accent-dark); }
    .svh-txt { display: grid; gap: 4px; align-content: start; }
    .svh-txt b { font: 700 1.18rem/1.2 var(--display); letter-spacing: -.02em; } .svh-txt span { line-height: 1.45; } .svh-txt small { font-size: 14px; line-height: 1.4; color: var(--muted); }
    .svh-go { grid-column: 2; display: inline-flex; align-items: center; gap: 6px; margin-top: 8px; font-weight: 700; color: var(--brand); }
    .svh-etapes { margin-top: 36px; scroll-margin-top: 90px; } .svh-etapes h3 { margin: 0 0 14px; font: 800 1.45rem var(--display); letter-spacing: -.025em; }
    .svh-etapes ol { list-style: none; margin: 0; padding: 0; display: grid; gap: 18px; counter-reset: e; }
    .svh-etapes li { position: relative; display: grid; gap: 3px; padding-left: 50px; counter-increment: e; }
    .svh-etapes li::before { content: counter(e); position: absolute; left: 0; top: 0; display: grid; place-items: center; width: 36px; height: 36px; border-radius: 50%; background: var(--brand); color: #fff; font-weight: 700; }
    .svh-etapes span { color: var(--muted); line-height: 1.45; }
    @media (hover: hover) { .svh-carte:hover { border-color: var(--brand); box-shadow: var(--shadow); } }
    @media (max-width: 560px) { .svh { margin-top: 40px; } .svh-act .btn { flex: 1 1 100%; justify-content: center; } }
    @media (min-width: 760px) { .svh-grille { grid-template-columns: repeat(2, minmax(0, 1fr)); } .svh-etapes ol { grid-template-columns: repeat(3, 1fr); } }
    @media (min-width: 980px) { .svh-une { grid-template-columns: minmax(0, 1.2fr) minmax(0, 1fr); gap: 26px 48px; padding: 44px; } .svh-act { grid-column: 1 / -1; } }
</style>
@push('scripts')
    <script src="{{ asset('vendor/gsap/gsap.min.js') }}" defer></script>
    <script src="{{ asset('vendor/gsap/ScrollTrigger.min.js') }}" defer></script>
    <script src="{{ asset('js/cotatrans-services.js') }}?v={{ @filemtime(public_path('js/cotatrans-services.js')) }}" defer></script>
@endpush
