@props(['titre' => 'Suivez votre car sans ouvrir le site', 'texte' => 'Votre billet, puis l’arrivée de votre car minute par minute, directement sur votre téléphone.'])
{{-- Invitation à activer les notifications. Le script l'affiche seulement si elle est utile sur cet appareil. --}}
@if (auth()->check() && (auth()->user()->alertes_actives ?? true) && \App\Support\Alertes::actives() && \App\Support\Alertes::pushDisponible())
    <div {{ $attributes->merge(['class' => 'push-carte noprint']) }} data-push data-cle="{{ config('cotatrans.vapid.public') }}" data-compte="{{ auth()->id() }}" wire:ignore hidden>
        <div class="push-txt" aria-live="polite"><b>{{ $titre }}</b><small data-push-texte>{{ $texte }}</small></div>
        <button type="button" class="btn" data-push-bouton>Activer</button>
    </div>
    @once
        <style>
            .push-carte { display: flex; align-items: center; gap: 12px; padding: 14px 16px; margin: 0 0 16px; border-radius: 16px; background: #fff; border: 1px solid var(--line); border-left: 4px solid var(--accent); color: var(--fg); }
            .push-carte[hidden] { display: none; }
            .push-txt { flex: 1; min-width: 0; display: grid; gap: 2px; }
            .push-txt small { color: var(--muted); font-size: 13.5px; line-height: 1.4; }
            .push-carte .btn { flex: none; }
            .push-carte .btn[hidden] { display: none; }
        </style>
    @endonce
    {{-- Le script vient de la fenêtre du site (x-inviter-push, dans la mise en page), aux mêmes conditions. --}}
@endif
