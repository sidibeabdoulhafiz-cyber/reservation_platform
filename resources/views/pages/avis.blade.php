@php
    $mots = [1 => 'Très déçu', 2 => 'Déçu', 3 => 'Correct', 4 => 'Très bien', 5 => 'Excellent'];
    $choisie = (int) old('note', $note);
    $nouveau = session('avis_ok');
@endphp
<x-layouts.site title="Donner mon avis" :noindex="true" description="Votre avis sur votre voyage avec CotaTrans.">
    <div class="narrow avis-page">
        @if ($essai)<p class="avis-info" role="status"><b>Essai</b> : vous suivez le même chemin qu’un client. Votre avis arrive dans « Avis des clients » avec la mention « Essai ». Le public ne le verra pas.</p>@endif
        @if ($refus)
            <section class="panel avis-merci">
                <h1>{{ $evenement->titre }}</h1>
                <p role="alert">{{ $refus }}</p>
                <a class="btn" href="{{ route('home') }}">Aller à l’accueil</a>
            </section>
        @elseif ($fini)
            <section class="panel avis-merci">
                <p class="avis-etoiles-fixes" role="img" aria-label="{{ $avis?->note }} étoiles sur 5">@for ($i = 1; $i <= 5; $i++)<x-etoile :pleine="$i <= $avis?->note" size="34" />@endfor</p>
                <h1>{{ $nouveau ? 'Merci pour votre avis, '.\Illuminate\Support\Str::before($client->name, ' ').' !' : 'Vous avez déjà donné votre avis' }}</h1>
                <p>{{ $nouveau ? 'Notre équipe le lit avec attention. Il nous aide à améliorer vos prochains trajets.' : 'Merci '.\Illuminate\Support\Str::before($client->name, ' ').', il est bien enregistré pour '.$evenement->titre.'.' }}</p>
                <div class="actions" style="display:flex;flex-wrap:wrap;gap:12px;justify-content:center">
                    <a class="btn" href="{{ route('home') }}">Aller à l’accueil</a>
                    <a class="btn btn-ghost" href="{{ $lien }}&amp;modifier=1">Modifier mon avis</a>
                </div>
            </section>

            @if ($avis && $avis->accord_public === null)
                {{-- L'avis est déjà enregistré : fermer cette fenêtre sans répondre le laisse privé. --}}
                <div x-data="{
                    etat: 'question', envoi: false, erreur: false, part: false,
                    // La réponse d'abord, l'accueil ensuite. replace : « Retour » ne ramène pas ici.
                    fermer() { if (this.part) return; this.part = true; setTimeout(() => location.replace(@js(route('home'))), 190) },
                    async repondre(oui) {
                        this.envoi = true; this.erreur = false;
                        const corps = new FormData($refs.form); corps.set('accord', oui ? 1 : 0);
                        try {
                            const r = await fetch($refs.form.action, { method: 'POST', body: corps, headers: { Accept: 'application/json' } });
                            if (! r.ok) throw new Error();
                            if (oui) { this.etat = 'oui'; $nextTick(() => $refs.fin.focus()); setTimeout(() => this.fermer(), 3000) } else { this.etat = 'non'; this.fermer() }
                        } catch (e) { this.erreur = true }
                        this.envoi = false;
                    },
                }" x-init="setTimeout(() => $refs.fen.showModal(), 650)">
                    <dialog x-ref="fen" class="avis-fen" :class="{ part }" aria-labelledby="avis-fen-titre" x-on:cancel.prevent="fermer()" x-on:click.self="fermer()">
                        <form x-ref="form" method="POST" action="{{ \App\Models\Avis::lien($client, $evenement, 'avis.accord') }}" x-show="etat !== 'oui'" x-on:submit.prevent="repondre($event.submitter?.value === '1')">
                            @csrf
                            <h2 id="avis-fen-titre">Afficher votre avis sur notre site ?</h2>
                            <div class="avis-apercu">
                                @if ($photo = $avis->photoUrl())<img class="avis-rond" src="{{ $photo }}" alt="">@else<span class="avis-rond" aria-hidden="true">{{ $avis->initiales() }}</span>@endif
                                <div>
                                    <b>{{ $avis->nomPublic() }}</b>
                                    <span class="avis-pluie" role="img" aria-label="{{ $avis->note }} étoiles sur 5">@for ($i = 1; $i <= 5; $i++)<x-etoile :pleine="$i <= $avis->note" size="18" style="--n: {{ $i }}" />@endfor</span>
                                    @if ($avis->texte)<p>{{ $avis->texte }}</p>@endif
                                </div>
                            </div>
                            <p class="avis-fen-note">Les visiteurs le verront comme ceci, si notre équipe le retient.</p>
                            <p class="error" role="alert" x-show="erreur" x-cloak>La réponse n’est pas partie. Vérifiez votre connexion et réessayez.</p>
                            <div class="avis-choix">
                                <button type="submit" name="accord" value="1" class="btn btn-lg" :disabled="envoi">Oui, l’afficher</button>
                                <button type="submit" name="accord" value="0" class="btn btn-lg btn-ghost" :disabled="envoi">Non merci</button>
                            </div>
                        </form>
                        <div class="avis-fen-ok" x-show="etat === 'oui'" x-cloak role="status">
                            <svg viewBox="0 0 64 64" width="76" height="76" aria-hidden="true"><circle cx="32" cy="32" r="29" /><path d="m20 33 8.5 8.5L45 25" /></svg>
                            <h2>C’est noté, merci !</h2>
                            <p>Votre avis pourra apparaître sur notre page d’accueil.</p>
                            <button type="button" class="btn btn-lg" x-ref="fin" x-on:click="fermer()">Aller à l’accueil</button>
                        </div>
                    </dialog>
                </div>
            @endif
        @else
            <header>
                <p class="kicker" style="margin:0 0 4px">{{ $evenement->titre }}</p>
                <h1>Comment s’est passé votre voyage ?</h1>
            </header>
            @if ($errors->any())<p class="avis-info" role="alert"><b>Votre avis n’est pas encore envoyé.</b> {{ $errors->first() }}</p>@endif

            <form method="POST" action="{{ $lien }}" enctype="multipart/form-data" class="panel" x-data="{ note: {{ $choisie }}, vue: 0, guide: {{ $choisie ? 'false' : 'true' }}, arrive: {{ $choisie ? 'true' : 'false' }}, reste: 0, photo: null, envoi: false, mots: @js($mots) }" x-on:submit="envoi = true">
                @csrf
                <fieldset class="avis-note">
                    <legend>Votre note</legend>
                    <div @class(['avis-etoiles', 'guide' => ! $choisie, 'arrive' => $choisie]) :class="{ guide, arrive }" x-on:pointerdown="guide = arrive = false" x-on:focusin="guide = false" x-on:mouseleave="vue = 0">
                        @for ($i = 1; $i <= 5; $i++)
                            <label :class="{ pleine: {{ $i }} <= (vue || note) }" @class(['pleine' => $i <= $choisie]) style="--n: {{ $i }}" x-on:mouseenter="vue = {{ $i }}; guide = false">
                                <input type="radio" name="note" value="{{ $i }}" x-on:change="note = {{ $i }}; vue = 0; guide = false" @checked($choisie === $i) required>
                                <x-etoile size="46" /><span class="sr-only">{{ $i }} étoile{{ $i > 1 ? 's' : '' }} : {{ $mots[$i] }}</span>
                            </label>
                        @endfor
                        {{-- Le doigt passe d'étoile en étoile tant que le client n'a rien touché. --}}
                        <svg class="avis-doigt" x-show="guide" viewBox="0 0 24 24" width="34" height="34" aria-hidden="true"><path d="M9 11V4.5a1.75 1.75 0 0 1 3.5 0V10l5.2 1.1a2.6 2.6 0 0 1 2 3l-.7 4a4.2 4.2 0 0 1-4.1 3.4h-2.4a4.6 4.6 0 0 1-3.6-1.8l-4-5.2a1.7 1.7 0 0 1 2.5-2.3z"/></svg>
                    </div>
                    <p class="avis-mot" aria-live="polite" x-text="mots[vue || note] ?? 'Touchez une étoile'">{{ $mots[$choisie] ?? 'Touchez une étoile' }}</p>
                    @error('note')<p class="error">{{ $message }}</p>@enderror
                </fieldset>

                <label class="field">Votre avis (facultatif)
                    <textarea name="texte" rows="4" maxlength="500" x-ref="texte" x-init="reste = $refs.texte.value.length" x-on:input="reste = $el.value.length" placeholder="Le chauffeur, l’heure de départ, le confort, le retour…">{{ old('texte', $avis?->texte) }}</textarea>
                    <small class="hint"><span x-text="reste">0</span> sur 500 caractères</small>
                </label>
                @error('texte')<p class="error">{{ $message }}</p>@enderror

                <label class="avis-photo">
                    <span class="avis-rond" :style="photo ? `background-image:url(${photo})` : ''"
                        @if ($p = ($avis?->photoUrl() ?? $client->photoUrl())) style="background-image:url('{{ $p }}')" @endif>@if (! $p)<span x-show="!photo">{{ (new \App\Models\Avis)->setRelation('user', $client)->initiales() }}</span>@endif</span>
                    <span><b>Ajouter ma photo</b><small>Facultatif. Sans photo, vos initiales s’affichent.</small></span>
                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" x-on:change="const f = $el.files[0]; photo = f ? URL.createObjectURL(f) : null">
                </label>
                @error('photo')<p class="error">{{ $message }}</p>@enderror

                <button type="submit" class="btn btn-lg" :disabled="envoi" x-text="envoi ? 'Envoi…' : 'Envoyer mon avis'">Envoyer mon avis</button>
            </form>
        @endif
    </div>
    <style>
        .avis-page { padding-top: 12px; }
        .avis-page h1 { font-size: clamp(1.7rem, 6vw, 2.4rem); letter-spacing: -.03em; line-height: 1.08; margin: 0 0 18px; text-wrap: balance; }
        .avis-page form { display: grid; gap: 20px; }
        .avis-note { border: 0; margin: 0; padding: 0; text-align: center; }
        .avis-note legend { width: 100%; font-weight: 700; margin-bottom: 8px; }
        .avis-etoiles { display: inline-flex; position: relative; }
        .avis-etoiles label { position: relative; padding: 4px; cursor: pointer; color: var(--line-strong); transition: color .15s, transform .15s; }
        .avis-etoiles label.pleine { color: var(--accent); }
        .avis-etoiles label:active { transform: scale(.88); }
        .avis-etoiles input { position: absolute; inset: 0; opacity: 0; cursor: pointer; margin: 0; }
        .avis-etoiles label:has(:focus-visible) { outline: 3px solid var(--brand); outline-offset: 1px; border-radius: 10px; }
        .avis-mot { margin: 6px 0 0; font-weight: 700; color: var(--brand); min-height: 1.5em; }
        .avis-photo { display: flex; align-items: center; gap: 14px; cursor: pointer; position: relative; }
        .avis-photo input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
        .avis-photo:has(:focus-visible) { outline: 3px solid var(--brand); outline-offset: 4px; border-radius: 12px; }
        .avis-photo b, .avis-photo small { display: block; }
        .avis-photo small { color: var(--muted); }
        .avis-rond { flex: none; width: 56px; height: 56px; border-radius: 50%; display: grid; place-items: center; background: var(--brand) center / cover; color: #fff; font-weight: 800; border: 2px solid var(--accent); }
        .avis-page form .btn { width: 100%; justify-content: center; }
        .avis-info { margin: 0 0 16px; padding: 12px 16px; background: var(--accent-soft); color: var(--brand); border: 1.5px solid var(--accent); border-radius: 14px; }
        .avis-merci { text-align: center; }
        .avis-etoiles-fixes { margin: 0 0 10px; }
        .avis-page .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }

        /* Invitation : les étoiles s'allument de la 1re à la 5e, le doigt les suit. S'arrête au premier geste. */
        .avis-etoiles label svg { transform-origin: 50% 55%; }
        .avis-etoiles.guide { padding-bottom: 26px; }
        .avis-etoiles.guide label svg { animation: avis-allume 3.2s calc((var(--n) - 1) * .26s) ease-out infinite backwards; }
        .avis-doigt { position: absolute; left: 0; bottom: 0; pointer-events: none; fill: #fff; stroke: var(--brand); stroke-width: 1.6; stroke-linejoin: round; filter: drop-shadow(0 3px 5px rgba(12, 65, 115, .28)); animation: avis-glisse 3.2s ease-in-out infinite; }
        .avis-etoiles:not(.guide):not(.arrive) label.pleine svg { animation: avis-saute .38s calc((var(--n) - 1) * .05s) cubic-bezier(.2, 1.5, .4, 1) backwards; }
        /* Note déjà choisie dans l'e-mail : les étoiles s'allument une à une à l'arrivée. */
        .avis-etoiles.arrive label.pleine svg { animation: avis-arrive .7s calc(.5s + (var(--n) - 1) * .2s) cubic-bezier(.2, 1.4, .4, 1) backwards; }
        @keyframes avis-arrive { 0% { color: var(--line-strong); transform: scale(.7); } 45% { color: var(--accent); transform: scale(1.35) rotate(-8deg); } 100% { color: var(--accent); transform: none; } }
        @keyframes avis-teinte { 0%, 64%, 100% { color: var(--line-strong); } 12%, 50% { color: var(--accent); } }
        @keyframes avis-teinte-une { from { color: var(--line-strong); } }
        @keyframes avis-allume { 0% { color: var(--line-strong); transform: none; } 7% { color: var(--accent); transform: scale(1.24) rotate(-6deg); } 14%, 52% { color: var(--accent); transform: none; } 64%, 100% { color: var(--line-strong); transform: none; } }
        @keyframes avis-glisse { 0% { transform: translateX(14px); opacity: 0; } 5% { opacity: 1; } 34% { transform: translateX(230px); } 39% { transform: translateX(230px) translateY(-5px) scale(.86); } 45%, 58% { transform: translateX(230px); opacity: 1; } 66%, 100% { transform: translateX(230px); opacity: 0; } }
        @keyframes avis-saute { from { transform: scale(.6); } to { transform: none; } }

        /* Fenêtre d'accord */
        .avis-fen { border: 0; padding: 0; width: min(440px, calc(100vw - 28px)); max-height: calc(100dvh - 28px); overflow: auto; border-radius: 26px; color: var(--fg); text-align: center; background: radial-gradient(90% 60% at 50% 0%, var(--accent-soft), transparent 72%) #fff; box-shadow: 0 30px 80px -20px rgba(6, 29, 54, .55), 0 0 0 5px rgba(255, 255, 255, .22); }
        .avis-fen[open] { animation: avis-entre .46s cubic-bezier(.2, 1.25, .35, 1); }
        .avis-fen::backdrop { background: rgba(6, 29, 54, .62); -webkit-backdrop-filter: blur(5px); backdrop-filter: blur(5px); animation: avis-voile .3s ease-out; }
        .avis-fen.part { opacity: 0; transform: translateY(14px) scale(.97); transition: opacity .18s, transform .18s; }
        .avis-fen.part::backdrop { opacity: 0; transition: opacity .18s; }
        .avis-page .avis-fen form, .avis-fen-ok { display: block; padding: 28px 22px 22px; }
        .avis-fen h2 { margin: 0 0 18px; font: 800 1.55rem/1.15 var(--display); letter-spacing: -.025em; color: var(--brand); text-wrap: balance; }
        .avis-apercu { display: flex; gap: 12px; text-align: left; background: #fff; border: 1px solid var(--line); border-radius: 18px; padding: 14px 16px; box-shadow: 0 10px 26px -12px rgba(12, 65, 115, .3); }
        .avis-apercu > div { min-width: 0; }
        .avis-apercu .avis-rond { object-fit: cover; }
        .avis-apercu b, .avis-pluie { display: block; }
        .avis-apercu p { margin: 4px 0 0; font-size: 15px; line-height: 1.4; overflow-wrap: anywhere; display: -webkit-box; -webkit-line-clamp: 4; -webkit-box-orient: vertical; overflow: hidden; }
        .avis-fen[open] .avis-pluie svg { animation: avis-saute .42s calc(.25s + var(--n) * .08s) cubic-bezier(.2, 1.6, .4, 1) backwards; }
        .avis-fen-note { margin: 14px 0 18px; font-size: 14.5px; color: var(--muted); }
        .avis-choix { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }
        .avis-choix .btn { padding-inline: 10px; }
        .avis-fen-ok svg { fill: none; stroke: var(--accent); stroke-width: 5; stroke-linecap: round; stroke-linejoin: round; margin-bottom: 8px; }
        .avis-fen-ok circle { stroke-dasharray: 183; animation: avis-trace183 .5s ease-out backwards; }
        .avis-fen-ok path { stroke-dasharray: 37; animation: avis-trace37 .3s .42s ease-out backwards; }
        .avis-fen-ok h2 { margin-bottom: 6px; }
        .avis-fen-ok p { margin: 0 0 18px; }
        @keyframes avis-entre { from { opacity: 0; transform: translateY(34px) scale(.92); } to { opacity: 1; transform: none; } }
        @keyframes avis-voile { from { opacity: 0; } to { opacity: 1; } }
        @keyframes avis-trace183 { from { stroke-dashoffset: 183; } to { stroke-dashoffset: 0; } }
        @keyframes avis-trace37 { from { stroke-dashoffset: 37; } to { stroke-dashoffset: 0; } }
        @media (prefers-reduced-motion: reduce) {
            .avis-etoiles label, .avis-fen.part { transition: none; }
            .avis-etoiles label svg, .avis-doigt, .avis-fen[open], .avis-fen::backdrop, .avis-fen svg, .avis-fen svg * { animation: none !important; }
            /* Téléphone en « animations réduites » ou en économie de batterie : la couleur avance, sans aucun mouvement. */
            .avis-etoiles.guide label svg { animation: avis-teinte 3.2s calc((var(--n) - 1) * .3s) ease-out infinite backwards !important; }
            .avis-etoiles.arrive label.pleine svg { animation: avis-teinte-une .4s calc(.5s + (var(--n) - 1) * .2s) ease-out backwards !important; }
        }
    </style>
</x-layouts.site>
