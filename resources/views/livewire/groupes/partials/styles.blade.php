{{-- Styles communs des pages « Voyage de groupe », « Transport scolaire » et « Transport du personnel » (couleurs CotaTrans uniquement). --}}
<style>
    .svc-fil { font-size: 13.5px; color: var(--muted); margin: 4px 0 10px; }
    .svc-fil a { color: var(--muted); text-decoration: none; }
    .svc-fil a:hover { color: var(--brand); text-decoration: underline; }
    .svc-check, .panel form label.svc-check { display: flex; gap: 10px; align-items: center; font-weight: 600; margin: 4px 0 12px; cursor: pointer; }
    .svc-check input, .panel form .svc-check input { flex: none; margin: 0; padding: 0; width: 20px; height: 20px; accent-color: var(--brand); }
    .svc-jours { display: flex; flex-wrap: wrap; gap: 8px; margin: 6px 0 4px; }
    .svc-jours label, .panel form .svc-jours label { display: inline-flex; margin: 0; font-size: 14.5px; align-items: center; gap: 6px; border: 1.5px solid var(--line); border-radius: 99px; padding: 6px 12px; cursor: pointer; font-weight: 500; background: #fff; }
    .svc-jours label:has(input:checked) { border-color: var(--brand); background: var(--brand-soft); color: var(--brand); }
    .svc-jours input, .panel form .svc-jours input { accent-color: var(--brand); width: 16px; height: 16px; flex: none; margin: 0; padding: 0; }
    .svc-jours label { white-space: nowrap; }
    .svc-sec { max-width: 1080px; margin: 48px auto 0; }
    .svc-sec h2 { color: var(--fg); font-size: clamp(1.35rem, 3vw, 1.75rem); letter-spacing: -.025em; margin: 0 0 8px; }
    .svc-accueil { max-width: none; margin-top: 80px; }
    .svc-accueil h2.sec-title { font-size: clamp(1.7rem, 4vw, 2.6rem); letter-spacing: -.035em; }
    .svc-sec > p { color: var(--muted); max-width: 760px; }
    .svc-etapes { list-style: none; padding: 0; margin: 18px 0 0; display: grid; gap: 14px; counter-reset: etape; }
    @media (min-width: 760px) { .svc-etapes { grid-template-columns: repeat(3, 1fr); } }
    .svc-etapes li { background: #fff; border: 1px solid var(--line); border-radius: var(--r); padding: 18px; counter-increment: etape; }
    .svc-etapes li::before { content: counter(etape); display: grid; place-items: center; width: 34px; height: 34px; border-radius: 50%; background: var(--accent); color: #fff; font-weight: 700; margin-bottom: 10px; }
    .svc-etapes b { display: block; color: var(--brand); margin-bottom: 4px; }
    .svc-etapes span { color: var(--muted); font-size: 15px; }
    .svc-cartes { display: grid; gap: 12px; margin-top: 16px; }
    @media (min-width: 640px) { .svc-cartes { grid-template-columns: repeat(2, 1fr); } }
    @media (min-width: 960px) { .svc-cartes { grid-template-columns: repeat(3, 1fr); } }
    .svc-carte { display: flex; gap: 14px; align-items: flex-start; background: #fff; border: 1px solid var(--line); border-radius: 22px; padding: 20px; text-decoration: none; color: var(--fg); transition: transform .2s, border-color .2s, box-shadow .2s; }
    a.svc-carte:hover { border-color: var(--brand); box-shadow: var(--shadow); transform: translateY(-3px); }
    .svc-carte .ico { flex: none; color: var(--accent-dark); width: 46px; height: 46px; padding: 11px; border-radius: 14px; background: var(--accent-soft); }
    .svc-carte b { display: block; color: var(--fg); font: 700 1.08rem var(--display); letter-spacing: -.015em; margin-bottom: 2px; }
    .svc-carte small { display: block; color: var(--muted); font-size: 14px; }
    .svc-faq { margin-top: 14px; display: grid; gap: 10px; }
    .svc-faq details { background: #fff; border: 1px solid var(--line); border-radius: var(--r); padding: 14px 18px; }
    .svc-faq summary { cursor: pointer; font-weight: 600; color: var(--brand); list-style: none; display: flex; justify-content: space-between; gap: 12px; }
    .svc-faq summary::-webkit-details-marker { display: none; }
    .svc-faq summary::after { content: '+'; color: var(--accent); font-weight: 700; font-size: 1.2rem; line-height: 1; }
    .svc-faq details[open] summary::after { content: '–'; }
    .svc-faq p { color: var(--muted); margin: 10px 0 0; }
    .svc-autres { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 14px; }
    .svc-autres a { display: inline-flex; align-items: center; gap: 8px; border: 1.5px solid var(--brand); color: var(--brand); border-radius: 99px; padding: 8px 14px; text-decoration: none; font-weight: 600; background: #fff; }
    .svc-autres a:hover { background: var(--brand); color: #fff; }
</style>
