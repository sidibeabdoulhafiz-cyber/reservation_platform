<x-layouts.site :title="$title ?? 'Connexion'">
    <section class="auth-wrap">
        {{-- Panneau de marque (ordinateur) : rappelle ce que le compte apporte. --}}
        <aside class="auth-side" aria-hidden="true">
            <img src="{{ asset('images/logo-horizontal-blanc.svg') }}" alt="" width="148" height="42" class="auth-side-logo">
            <p class="auth-side-titre">Votre place, votre arrêt, <em>votre billet.</em></p>
            <ul>
                <li><x-ico name="ticket" size="18" /> Vos billets QR toujours sous la main</li>
                <li><x-ico name="bell" size="18" /> Les alertes de départ de votre car</li>
                <li><x-ico name="users" size="18" /> Réservez pour vos amis en une fois</li>
            </ul>
            <div class="auth-side-route"><i></i><span><x-ico name="bus" size="18" /></span></div>
        </aside>
        <div class="panel auth">
            <img src="{{ asset('images/logo-icone.svg') }}" alt="" class="auth-logo" width="44" height="52">
            {{ $slot }}
        </div>
    </section>
    <style>
        .auth-wrap { padding: 12px 0 24px; display: grid; gap: 0; max-width: 980px; margin: 0 auto; }
        @media (min-width: 900px) { .auth-wrap { grid-template-columns: minmax(0, .9fr) minmax(0, 1fr); padding-top: 24px; } }
        .auth-side { display: none; }
        @media (min-width: 900px) {
            .auth-side { position: relative; overflow: hidden; display: flex; flex-direction: column; padding: 36px 34px; border-radius: 28px 0 0 28px; color: #fff;
                background: radial-gradient(70% 60% at 100% 0%, rgba(251,114,18,.38), transparent 60%), linear-gradient(160deg, var(--brand), var(--brand-deep)); }
            .auth-side::before { content: ''; position: absolute; inset: 0; opacity: .5; background-image: radial-gradient(rgba(255,255,255,.14) 1px, transparent 1.2px); background-size: 22px 22px; -webkit-mask-image: linear-gradient(200deg, #000, transparent 60%); mask-image: linear-gradient(200deg, #000, transparent 60%); }
            .auth-side > * { position: relative; }
            .auth-side-logo { align-self: flex-start; height: 38px; width: auto; margin-bottom: auto; }
            .auth-side-titre { font: 800 2.2rem/1.04 var(--display); letter-spacing: -.04em; margin: 48px 0 22px; }
            .auth-side-titre em { font-style: normal; color: var(--accent); }
            .auth-side ul { list-style: none; margin: 0 0 32px; padding: 0; display: grid; gap: 12px; color: #c9d8ea; }
            .auth-side li { display: flex; align-items: center; gap: 10px; }
            .auth-side li .ico { color: var(--accent); flex: none; }
            .auth-side-route { position: relative; height: 34px; }
            .auth-side-route i { position: absolute; left: 0; right: 0; top: 50%; border-top: 2px dashed rgba(255,255,255,.3); }
            .auth-side-route span { position: absolute; top: 0; left: 0; width: 34px; height: 34px; border-radius: 11px; display: grid; place-items: center; background: var(--accent); color: #fff; animation: auth-roule 6s ease-in-out infinite alternate; }
            @keyframes auth-roule { to { left: calc(100% - 34px); } }
            .auth-wrap .auth { border-radius: 0 28px 28px 0; border-left: 0; }
            .auth-wrap .auth-logo { display: none; }
        }
        .auth { max-width: none; padding: 36px 34px; box-shadow: var(--shadow); }
        @media (max-width: 899px) { .auth { max-width: 480px; width: 100%; margin: 0 auto; } }
        .auth-logo { height: 52px; width: auto; margin-bottom: 14px; }
        .auth .hero h1 { font-size: 2rem; letter-spacing: -.035em; }
        .auth .cta { margin-top: 6px; justify-content: center; }
        .auth-alt { margin-top: 20px; padding-top: 18px; border-top: 1px solid var(--line); text-align: center; color: var(--muted); }
        .auth-alt a { color: var(--brand); font-weight: 600; }
        .auth-head { margin-bottom: 18px; }
        .auth-head p { margin: 4px 0 0; }
        .auth-form { display: grid; gap: 6px; }
        .auth-form > label:not(.check), .label-row label { font-weight: 600; font-size: 15px; margin-top: 10px; }
        .auth-form input:not([type=checkbox]) { width: 100%; min-height: 54px; font-size: 16px; }
        .label-row { display: flex; justify-content: space-between; align-items: baseline; gap: 12px; }
        .label-row a { color: var(--brand); font-weight: 600; font-size: 14.5px; }
        .field-hint { margin: 0; font-size: 13.5px; color: var(--muted); }
        .auth-form .check { display: flex; gap: 10px; align-items: center; margin: 12px 0 4px; font-weight: 500; }
        .auth-form .check input { width: 20px; height: 20px; accent-color: var(--accent); }
        .auth-form .cta { margin-top: 14px; min-height: 56px; width: 100%; font-size: 17px; }
        @media (max-width: 600px) {
            .auth-wrap { padding: 0 0 16px; }
            .auth { padding: 22px 18px; border-radius: var(--r); box-shadow: none; border: 0; background: transparent; }
            .auth-logo { display: none; }
            .auth .hero h1 { font-size: 1.75rem; }
        }
        @media (prefers-reduced-motion: reduce) { .auth-side-route span { animation: none; } }
    </style>
</x-layouts.site>
