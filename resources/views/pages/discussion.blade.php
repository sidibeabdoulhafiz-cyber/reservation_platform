@php
    $retour = $role === 'client' ? route('trajet') : route('controle.discussions', ['depart' => $depart->id]);
    $rapides = $role === 'client'
        ? ['Je suis à l’arrêt', 'Je suis en route', 'J’ai un peu de retard', 'Où est le car ?', 'Où êtes-vous garé ?']
        : ['Nous arrivons bientôt', 'Le car est à l’arrêt', 'Où êtes-vous ?', 'Le car part dans 5 minutes', 'Merci, bien reçu'];
    $qui = $role === 'client' ? match (count($depart->idsControleurs())) { 0 => 'Votre voyage', 1 => 'Agent de bord', default => 'Agents de bord' } : $depart->nom;
    $lui = $role === 'client' ? match (count($depart->idsControleurs())) { 0 => 'L’équipe CotaTrans n’est', 1 => 'L’agent de bord n’est', default => 'Vos agents de bord ne sont' } : 'Ce client n’est';
@endphp
<x-layouts.site :title="'Discussion · '.$nom" :noindex="true">
    <h1 class="sr">Discussion avec {{ $nom }}</h1>
    <div class="chat" id="chat" data-donnees="{{ json_encode($donnees) }}">
        <header class="chat-tete">
            <a href="{{ $retour }}" class="chat-ico" aria-label="Retour"><x-ico name="arrow-left" size="22" /></a>
            <span class="chat-rond" aria-hidden="true">{{ mb_strtoupper(mb_substr($nom, 0, 1)) }}</span>
            <span class="chat-qui"><b>{{ $nom }}</b>@if ($tel !== '')<small class="chat-tel">{{ $tel }}</small>@endif<small>{{ $qui }} · {{ $depart->depart_at->format('d/m à H\hi') }}</small><small class="chat-la" data-la role="status"></small></span>
        </header>
        @if ($ramassages->isNotEmpty())<p class="chat-ou"><x-ico name="pin" size="16" /> <span>Monte à <b>{{ $ramassages->implode(' et ') }}</b></span></p>@endif
        <x-activer-push class="chat-push" titre="Soyez prévenu à chaque message" texte="Même quand CotaTrans est fermé." />
        <p class="chat-etat" data-etat role="status" hidden></p>
        <div class="chat-fil" data-fil role="log" aria-live="polite" aria-label="Messages" tabindex="0">
            <button type="button" class="chat-plus" data-plus hidden>Voir les messages précédents</button>
            <p class="chat-note">{{ $role === 'client' ? 'Votre discussion est privée : les autres passagers ne la voient pas. L’agent de bord et l’équipe CotaTrans peuvent la lire.' : 'Discussion privée avec ce client. L’équipe CotaTrans peut aussi la lire.' }}</p>
            <div data-messages></div>
        </div>
        <button type="button" class="chat-bas" data-bas hidden aria-label="Aller au dernier message"><x-ico name="chevron-down" size="22" /></button>
        <p class="chat-absent" data-absent data-lui="{{ $lui }}" role="status" hidden></p>
        <div class="chat-pied" data-pied>
            <div class="chat-rapides" aria-label="Réponses rapides">@if ($role === 'agent')<x-messages-prets data-prets :messages="\App\Support\MessagesAgent::pour($depart, auth()->user(), $ramassages->implode(' et ') ?: null)" />@endif @foreach ($rapides as $t)<button type="button" data-rapide>{{ $t }}</button>@endforeach</div>
            <form data-form>
                <textarea data-champ rows="1" maxlength="{{ \App\Support\Discussion::LONGUEUR }}" placeholder="Message" aria-label="Votre message" autocomplete="off"></textarea>
                <button type="submit" class="chat-envoi" data-envoi aria-label="Envoyer" disabled><svg width="22" height="22" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M3 20.5 21.5 12 3 3.5v6.6L15 12 3 13.9z"/></svg></button>
            </form>
        </div>
        <p class="chat-fini" data-fini hidden>Cette discussion est terminée. Pour toute question, <a href="{{ route('contact') }}">contactez-nous</a>.</p>
    </div>
    <style>
        body { overflow: hidden; }
        .chat { position: fixed; top: 0; left: 0; right: 0; height: 100vh; height: 100dvh; z-index: 70; max-width: 760px; margin: 0 auto; display: flex; flex-direction: column; background: #eef1f4; overscroll-behavior: none; }
        .chat [hidden] { display: none !important; }
        .chat-tete { flex: none; display: flex; align-items: center; gap: 10px; padding: calc(8px + env(safe-area-inset-top)) 8px 8px; background: var(--brand); color: #fff; }
        .chat-ico { flex: none; width: 44px; height: 44px; display: grid; place-items: center; border-radius: 50%; color: #fff; } .chat-ico:active { background: rgba(255,255,255,.18); }
        .chat-rond { flex: none; width: 40px; height: 40px; border-radius: 50%; display: grid; place-items: center; background: var(--accent); font: 700 17px var(--body); }
        .chat-qui { flex: 1; min-width: 0; display: grid; line-height: 1.25; } .chat-qui b, .chat-qui small { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; } .chat-qui small { font-size: 13px; opacity: .85; }
        .chat-qui .chat-tel { font-size: 14.5px; font-weight: 600; opacity: 1; -webkit-user-select: text; user-select: text; }
        .chat-ou { flex: none; display: flex; align-items: center; gap: 8px; margin: 0; padding: 9px 14px; background: #fff; border-bottom: 1px solid var(--line); font-size: 14px; line-height: 1.35; } .chat-ou svg { flex: none; color: var(--accent-dark); }
        .chat-etat { flex: none; margin: 0; padding: 7px 14px; text-align: center; font-size: 13.5px; background: #fff3ea; color: #7a3300; } .chat-etat a { font-weight: 700; }
        .chat .chat-push { flex: none; margin: 0; padding: 8px 12px; border: 0; border-bottom: 1px solid var(--line); border-radius: 0; } .chat-push .btn { min-height: 44px; }
        .chat-la { display: flex; align-items: center; gap: 6px; font-weight: 600; } .chat-la::before { content: ''; flex: none; width: 9px; height: 9px; border-radius: 50%; background: #b9c4d0; } .chat-la.oui::before { background: #4ade80; }
        .chat-absent { flex: none; margin: 0; padding: 8px 14px; font-size: 13.5px; line-height: 1.4; text-align: center; background: #fff; border-top: 1px solid var(--line); color: var(--fg); }
        .chat-fil { flex: 1; min-height: 0; overflow-y: auto; -webkit-overflow-scrolling: touch; overscroll-behavior: contain; padding: 12px 10px; outline: none; }
        .chat-note { margin: 0 auto 12px; max-width: 34ch; text-align: center; font-size: 12.5px; line-height: 1.4; color: var(--muted); }
        .chat-plus { display: block; margin: 0 auto 12px; min-height: 44px; padding: 0 18px; border-radius: 99px; border: 1px solid var(--line); background: #fff; color: var(--brand); font: 600 14px var(--body); }
        .chat-jour { margin: 12px auto; width: fit-content; padding: 4px 12px; border-radius: 99px; background: #fff; color: var(--muted); font-size: 12.5px; }
        .bulle { width: fit-content; max-width: 82%; margin: 0 0 4px; padding: 8px 12px 6px; border-radius: 18px; background: #fff; box-shadow: 0 1px 1px rgba(11,29,51,.1); font-size: 16px; line-height: 1.4; }
        .bulle p { margin: 0; white-space: pre-wrap; overflow-wrap: anywhere; } .bulle a { color: inherit; text-decoration: underline; }
        .bulle.autre { border-bottom-left-radius: 5px; margin-right: auto; } .bulle.moi { border-bottom-right-radius: 5px; margin-left: auto; background: #d9e8f7; }
        .bulle .qui { display: block; font: 700 12.5px var(--body); color: var(--accent-dark); }
        .bulle .pied { display: flex; justify-content: flex-end; align-items: center; gap: 4px; font-size: 11.5px; color: #5b6878; } .bulle .coche { font-size: 12px; letter-spacing: -4px; padding-right: 4px; } .bulle .coche.lu { color: #0b74d1; font-weight: 700; }
        .bulle.echec { background: #fde8e6; } .bulle .refaire { min-height: 44px; padding: 0; border: 0; background: none; color: var(--err); font: 600 13px var(--body); text-align: left; }
        .chat-bas { position: absolute; right: 14px; bottom: calc(136px + env(safe-area-inset-bottom)); width: 44px; height: 44px; border-radius: 50%; border: 0; background: #fff; color: var(--brand); display: grid; place-items: center; box-shadow: var(--shadow); } .chat-bas.neuf { background: var(--accent); color: #fff; }
        .chat-pied { flex: none; background: #fff; border-top: 1px solid var(--line); padding-bottom: env(safe-area-inset-bottom); }
        .clavier .chat-absent { display: none; }
        .clavier .chat-pied { padding-bottom: 0; }
        .chat-rapides { display: flex; gap: 8px; overflow-x: auto; padding: 8px 10px 0; scrollbar-width: none; } .chat-rapides::-webkit-scrollbar { display: none; }
        .chat-rapides button { flex: none; min-height: 38px; padding: 0 14px; border-radius: 99px; border: 1px solid var(--line-strong); background: #fff; color: var(--brand); font: 500 14px var(--body); }
        .chat-rapides .msg-prets { flex: none; width: 158px; text-align: center; text-align-last: center; min-height: 44px; margin: 0; padding: 0 14px; border-radius: 99px; border: 0; background: var(--brand); color: #fff; font: 600 16px var(--body); -webkit-appearance: none; appearance: none; } .msg-prets option, .msg-prets optgroup { color: #111; background: #fff; }
        .chat-rapides button { min-height: 44px; }
        .chat-pied form { display: flex; align-items: flex-end; gap: 8px; padding: 8px 10px; margin: 0; }
        .chat-pied textarea { flex: 1; min-width: 0; resize: none; font: 400 16px/1.4 var(--body); color: var(--fg); padding: 11px 16px; height: 46px; max-height: 130px; border: 1.5px solid var(--line-strong); border-radius: 23px; background: #fff; outline: none; } .chat-pied textarea:focus { border-color: var(--brand); }
        .chat-envoi { flex: none; width: 46px; height: 46px; border: 0; border-radius: 50%; display: grid; place-items: center; background: var(--accent); color: #fff; } .chat-envoi:disabled { background: #c9d1da; }
        .chat-fini { flex: none; margin: 0; padding: 16px 16px calc(16px + env(safe-area-inset-bottom)); text-align: center; background: #fff; border-top: 1px solid var(--line); font-size: 15px; }
        @media (min-width: 800px) { .chat { box-shadow: 0 0 60px rgba(11,29,51,.35); } }
    </style>
    <script src="{{ asset('js/cotatrans-chat.js') }}?v={{ @filemtime(public_path('js/cotatrans-chat.js')) }}" defer></script>
</x-layouts.site>
