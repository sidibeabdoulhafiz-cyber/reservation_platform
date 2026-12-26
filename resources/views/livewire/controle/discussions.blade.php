<div class="narrow ds" @if ($this->depart) wire:poll.5s.visible @endif x-data="{ q: '', tous: false, net(t) { return t.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '') } }" x-on:a-tous-envoye="tous = false">
    @php $d = $this->depart; @endphp
    <header class="page-head"><div>
        <p class="kicker" style="margin:0 0 4px">Agent de bord</p>
        <h1>Discussions</h1>
    </div></header>

    <x-activer-push titre="Soyez prévenu à chaque message" texte="Vos clients vous écrivent : recevez leurs messages même quand CotaTrans est fermé." />

    @if (! $d)
        <section class="panel"><p style="margin:0">Aucun véhicule ne vous est confié. Vos clients pourront vous écrire dès que l’équipe vous choisit comme agent d’un départ.</p></section>
    @else
        @if ($this->departs->count() > 1)
            <label class="field">Départ
                <select wire:model.live="departId">
                    @foreach ($this->departs as $x)
                        <option value="{{ $x->id }}" @selected($x->is($d))>{{ $x->nom }} · {{ $x->evenement?->titre }} · {{ $x->depart_at->format('d/m H\hi') }}</option>
                    @endforeach
                </select>
            </label>
        @else
            <p class="muted" style="margin:0 0 14px">{{ $d->nom }} · {{ $d->evenement?->titre }} · {{ $d->depart_at->format('d/m H\hi') }}</p>
        @endif

        @if ($info)<div class="alert" role="status" style="margin:0 0 12px"><span>{{ $info }}</span></div>@endif

        <button type="button" class="btn btn-block" x-show="!tous" x-on:click="tous = true; $nextTick(() => $refs.tous.focus())"><x-ico name="users" size="18" /> Écrire à tous les clients</button>
        <form class="panel" x-show="tous" x-cloak wire:submit="envoyerATous">
            <x-messages-prets class="ds-prets" :messages="\App\Support\MessagesAgent::pour($d, auth()->user(), aTous: true)" x-on:change="if ($event.target.value) { $wire.texte = $event.target.value; $event.target.selectedIndex = 0; }" wire:ignore wire:key="prets-{{ $d->id }}" />
            <label class="field">Message à tous les clients de {{ $d->nom }}
                <textarea x-ref="tous" wire:model="texte" rows="4" maxlength="{{ \App\Support\Discussion::LONGUEUR }}" placeholder="Ex. Le car est arrivé à la mairie, vous pouvez venir."></textarea>
                @error('texte') <span class="err">{{ $message }}</span> @enderror
            </label>
            <p class="hint" style="margin-top:-6px">Chacun le reçoit dans sa discussion privée. Personne ne voit les autres clients.</p>
            <div style="display:flex;gap:10px;flex-wrap:wrap">
                <button class="btn" wire:loading.attr="disabled" wire:target="envoyerATous">Envoyer à tous</button>
                <button type="button" class="btn btn-ghost" x-on:click="tous = false">Annuler</button>
            </div>
        </form>

        @if ($this->conversations->count() > 6)
            <label class="field" style="margin:14px 0 0"><span class="sr">Chercher un client</span><input type="search" x-model="q" placeholder="Nom ou numéro" autocomplete="off"></label>
        @endif
        <ul class="ds-liste">
            @forelse ($this->conversations as $c)
                <li wire:key="c-{{ $d->id }}-{{ $c['id'] }}" x-show="net(@js($c['nom'])).includes(net(q)) || (q.replace(/\D/g, '').length > 3 && @js(preg_replace('/\D/', '', $c['tel'])).includes(q.replace(/\D/g, '')))">
                    <a href="{{ route('controle.discussion', [$d, $c['id']]) }}" @class(['nonlu' => $c['nonLus']])>
                        <span @class(['ds-rond', 'la' => $c['enLigne']]) aria-hidden="true">{{ mb_strtoupper(mb_substr($c['nom'], 0, 1)) }}</span>
                        <span class="ds-txt"><b>{{ $c['nom'] }}</b>@if ($c['tel'] !== '')<small class="ds-tel">{{ $c['tel'] }}</small>@endif<small>{{ $c['apercu'] ?? 'Écrire un message' }}</small><small class="ds-det">@if ($c['enLigne'])<span class="ds-la">En ligne</span> · @endif{{ $c['detail'] }}</small></span>
                        <span class="ds-fin">@if ($c['quand'])<time>{{ $c['quand'] }}</time>@endif @if ($c['nonLus'])<span class="ds-nb" aria-label="{{ $c['nonLus'] }} non lu{{ $c['nonLus'] > 1 ? 's' : '' }}">{{ $c['nonLus'] }}</span>@endif</span>
                    </a>
                </li>
            @empty
                <li><p class="muted" style="padding:16px;margin:0">Aucun client sur ce départ pour le moment.</p></li>
            @endforelse
        </ul>
    @endif

    <style>
        .ds-prets { width: 100%; height: 48px; margin: 0 0 12px; padding: 0 16px; border: 0; border-radius: 99px; background: var(--brand); color: #fff; font: 600 16px var(--body); text-align: center; text-align-last: center; -webkit-appearance: none; appearance: none; } .ds-prets option, .ds-prets optgroup { color: #111; background: #fff; }
        .ds-liste { list-style: none; margin: 14px 0 0; padding: 0; background: #fff; border: 1px solid var(--line); border-radius: 20px; overflow: hidden; }
        .ds-liste li + li { border-top: 1px solid var(--line); }
        .ds-liste a { display: flex; align-items: center; gap: 12px; padding: 12px 14px; min-height: 72px; text-decoration: none; }
        .ds-liste a:active { background: var(--brand-soft); }
        .ds-rond { flex: none; width: 46px; height: 46px; border-radius: 50%; display: grid; place-items: center; background: var(--brand); color: #fff; font: 700 18px var(--body); }
        .ds-rond { position: relative; } .ds-rond.la::after { content: ''; position: absolute; right: 0; bottom: 0; width: 13px; height: 13px; border-radius: 50%; background: #1f9d57; border: 2px solid #fff; } .ds-la { color: #12723f; font-weight: 600; }
        .ds-txt { flex: 1; min-width: 0; display: grid; } .ds-txt b, .ds-txt small { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ds-txt small { font-size: 14px; color: var(--muted); } .ds-txt .ds-det { font-size: 13px; white-space: normal; }
        .ds-txt .ds-tel { color: var(--brand); font-weight: 600; }
        .nonlu .ds-txt small:not(.ds-det):not(.ds-tel) { color: var(--fg); font-weight: 600; }
        .ds-fin { flex: none; display: grid; justify-items: end; gap: 6px; align-self: start; padding-top: 2px; } .ds-fin time { font-size: 12.5px; color: var(--muted); }
        .ds-nb { min-width: 22px; height: 22px; padding: 0 6px; border-radius: 99px; background: var(--accent); color: #fff; font: 700 12.5px/22px var(--body); text-align: center; }
    </style>
</div>
