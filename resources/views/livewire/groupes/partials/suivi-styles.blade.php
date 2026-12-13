{{-- Mise en page des pages de suivi (voyage de groupe, transport régulier), reprise du suivi du transport privé. --}}
<style>
    .vip-suivi .back { display: inline-block; color: var(--muted); text-decoration: none; font-weight: 600; font-size: 14px; margin-bottom: 14px; }
    .vip-suivi .progress { display: flex; list-style: none; padding: 0; margin: 0 0 18px; gap: 4px; }
    .vip-suivi .progress li { flex: 1; text-align: center; font: 600 11px var(--body); text-transform: uppercase; letter-spacing: .04em; color: var(--muted); padding-top: 10px; border-top: 4px solid var(--line); }
    .vip-suivi .progress li.done { color: var(--brand); border-color: var(--brand); }
    .vip-suivi .progress li.on { color: var(--accent-dark); border-color: var(--accent); }
    .vip-tete { margin-bottom: 16px; }
    .vip-tete h1 { margin: 10px 0 4px; }
    .vip-badge { display: inline-flex; align-items: center; gap: 6px; background: linear-gradient(90deg, var(--accent), #ffb37a); color: #fff; font: 700 12px var(--body); text-transform: uppercase; letter-spacing: .06em; border-radius: 99px; padding: 4px 10px; }
    .vip-carte { margin-bottom: 16px; }
    .vip-carte .rhead { display: flex; justify-content: space-between; gap: 12px; align-items: flex-start; margin-bottom: 14px; }
    .vip-route { list-style: none; margin: 0 0 14px; padding: 0 0 0 4px; display: grid; gap: 14px; position: relative; }
    .vip-route li { display: flex; gap: 12px; align-items: flex-start; position: relative; }
    .vip-route li:not(:last-child)::after { content: ''; position: absolute; left: 5px; top: 16px; bottom: -14px; border-left: 2px dotted #c9d1dc; }
    .vip-route .pt { flex: none; width: 12px; height: 12px; border-radius: 50%; background: var(--brand); margin-top: 4px; }
    .vip-route .pt.fin { background: var(--accent); }
    .vip-route .pt.ret { background: var(--accent); }
    .vip-route small { display: block; color: var(--muted); font-size: 13px; }
    .vip-chauffeur { display: flex; align-items: center; gap: 12px; padding: 12px; border-radius: 14px; background: var(--soft); margin-bottom: 14px; }
    .vip-chauffeur small { display: block; color: var(--muted); }
    .vip-avatar { width: 46px; height: 46px; border-radius: 50%; display: grid; place-items: center; background: #fff; overflow: hidden; color: var(--brand); flex: none; }
    .vip-avatar img { width: 100%; height: 100%; object-fit: cover; }
    .vip-appel { margin-left: auto; width: 46px; height: 46px; border-radius: 50%; display: grid; place-items: center; background: var(--accent); color: #fff; }
    .vip-montants { display: grid; gap: 6px; border-top: 1px solid var(--line); padding-top: 12px; }
    .vip-montants div { display: flex; justify-content: space-between; }
    .vip-montants span { color: var(--muted); }
    .vip-message { background: var(--accent-soft); border: 1px solid #fcd3b5; border-radius: 12px; padding: 10px 12px; margin: 12px 0 0; }
    .vip-payer { margin-bottom: 16px; }
    .vip-acompte { width: 100%; margin-top: 10px; justify-content: center; }
    .vip-paiements { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
    .vip-paiements li { display: flex; justify-content: space-between; gap: 8px; align-items: center; }
    .vip-suivi .vip-badge { background: var(--accent); }
</style>
