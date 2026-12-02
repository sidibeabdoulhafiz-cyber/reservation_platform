<div class="narrow">
    <header class="page-head">
        <div><p class="kicker" style="margin:0 0 4px">Notifications</p><h1>Alertes</h1></div>
    </header>

    @unless ($globalActif)
        <p class="card" style="padding:12px">Les alertes sont désactivées par l’administrateur pour le moment.</p>
    @endunless

    <div class="card" style="padding:14px;margin-bottom:16px">
        <label style="display:flex;gap:8px;align-items:center">
            <input type="checkbox" wire:click="basculer" @checked($actives)> Recevoir mes alertes
        </label>

        @if ($pushDispo && $actives)
            <p style="margin:10px 0 6px"><button type="button" class="btn" id="btn-push" data-cle="{{ $clePublique }}" style="display:none">Activer les notifications sur cet appareil</button></p>
        @endif
        <p><small>Les notifications sur l’appareil demandent votre permission dans le navigateur. Sur iPhone, installez d’abord l’application (Partager puis « Sur l’écran d’accueil »). Sinon, vos alertes restent visibles ici.</small></p>
    </div>

    <p><button type="button" class="btn" wire:click="toutLire">Tout marquer comme lu</button></p>

    @forelse ($alertes as $a)
        <div class="card" style="padding:12px;margin-bottom:8px;{{ $a->lu_at ? 'opacity:.7' : 'border-left:4px solid #FB7212' }}">
            <strong>{{ $a->titre }}</strong><br>{{ $a->texte }}<br>
            <small>{{ $a->created_at->diffForHumans() }}</small>
            @if ($a->url) · <a href="{{ $a->url }}">Ouvrir</a> @endif
        </div>
    @empty
        <p>Aucune alerte pour le moment.</p>
    @endforelse

    @if ($pushDispo)
        <script src="{{ asset('js/cotatrans-push.js') }}?v={{ @filemtime(public_path('js/cotatrans-push.js')) }}" defer></script>
    @endif
</div>
