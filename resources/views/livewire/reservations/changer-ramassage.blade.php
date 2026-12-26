{{-- Le client demande un autre point de ramassage ; l'équipe valide. --}}
@php
    $demande = $r->changementsArret()->where('statut', \App\Models\ChangementArret::DEMANDE)->latest('id')->first();
    $refusRamassage = \App\Actions\Reservations\ChangerArret::refus($r);
@endphp
<section class="panel noprint ramassage" id="ramassage">
    <h3>Mon point de ramassage</h3>
    <p class="ram-actuel"><x-ico name="pin" size="18" /> <span>{{ $r->depart->ramassage((int) $r->zone_id, $r->zone?->nom) }}</span></p>
    @error('arret') <p class="err" role="alert">{{ $message }}</p> @enderror

    @if ($demande && ! $refusRamassage)
        <div class="alert alert-warn" role="status" wire:poll.20s.visible>
            <div><strong>Demande envoyée :</strong> {{ $demande->apres() }}@if ($demande->difference !== 0) ({{ $demande->differenceTexte() }})@endif.<br>
            L’équipe CotaTrans doit la valider. En attendant, votre rendez-vous reste celui ci-dessus.</div>
        </div>
        <button type="button" class="linklike" wire:click="retirerDemandeRamassage" wire:confirm="Retirer votre demande et garder votre point de ramassage actuel ?">Retirer ma demande</button>
    @elseif ($refusRamassage)
        <p class="hint" style="margin:0">{{ $refusRamassage }}</p>
    @elseif (! $choixRamassage)
        <button type="button" class="btn btn-ghost" wire:click="$set('choixRamassage', true)">Changer de point de ramassage</button>
        <p class="hint" style="margin:8px 0 0">Possible jusqu’au {{ $r->depart->depart_at->copy()->subDay()->locale('fr')->translatedFormat('l j F') }} à minuit, sur le trajet de votre car.</p>
    @else
        @php $points = \App\Actions\Reservations\ChangerArret::choix($r); $pris = $points->first(fn ($c) => (int) $c['tarif']->id === (int) $nouveauPoint); @endphp
        @if ($points->isEmpty())
            <p class="hint">Votre car n’a pas d’autre arrêt ouvert en ce moment.</p>
        @else
            <fieldset class="ram-choix">
                <legend>Où voulez-vous monter ?</legend>
                @foreach ($points as $c)
                    @php $t = $c['tarif']; @endphp
                    <label wire:key="point-{{ $t->id }}">
                        <input type="radio" name="point" value="{{ $t->id }}" wire:model.live="nouveauPoint">
                        <span><b>{{ $t->zone->nom }}</b>
                            <small>{{ $t->point_rdv ?: 'Point précis à confirmer' }} · {{ $t->heure() ?? $r->depart->depart_at->format('H\hi') }}</small>
                            <small>{{ $c['difference'] === 0 ? 'Même prix' : number_format(abs($c['difference']), 0, ',', ' ').' FCFA de '.($c['difference'] > 0 ? 'plus' : 'moins') }}</small></span>
                    </label>
                @endforeach
            </fieldset>
            @if ($pris)
                <p class="hint">{{ $r->quantite > 1 ? 'Vos '.$r->quantite.' places changent ensemble. ' : '' }}@if ($pris['difference'] !== 0){{ $r->aEncaisser() ? 'Votre montant à payer à la montée sera ajusté. ' : ($pris['difference'] > 0 ? 'Vous réglez '.number_format($pris['difference'], 0, ',', ' ').' FCFA de supplément avec l’équipe avant la validation. ' : 'Cet arrêt est moins cher, la différence n’est pas remboursée. ') }}@endif Votre rendez-vous change seulement après la validation de l’équipe.</p>
            @endif
        @endif
        <div class="ram-boutons">
            @if ($points->isNotEmpty())<button type="button" class="btn" wire:click="demanderRamassage" wire:loading.attr="disabled" @disabled(! $pris)>Envoyer ma demande</button>@endif
            <button type="button" class="btn btn-ghost" wire:click="$set('choixRamassage', false)">Fermer</button>
        </div>
    @endif

    <style>
        .ramassage { margin-bottom: 16px; scroll-margin-top: 90px; } .ramassage h3 { margin: 0 0 6px; }
        .ram-actuel { display: flex; gap: 8px; margin: 0 0 12px; font-weight: 600; overflow-wrap: anywhere; } .ram-actuel svg { flex: none; margin-top: 2px; color: var(--accent-dark); }
        .ram-choix { border: 0; margin: 0 0 12px; padding: 0; min-width: 0; display: grid; gap: 8px; } .ram-choix legend { padding: 0; margin-bottom: 8px; font-weight: 600; }
        .ram-choix label { display: flex; align-items: center; gap: 12px; padding: 12px; border: 1.5px solid var(--line); border-radius: 14px; cursor: pointer; }
        .ram-choix label:has(input:checked) { border-color: var(--accent); background: var(--accent-soft); }
        .ram-choix input { flex: none; width: 22px; height: 22px; margin: 0; accent-color: var(--accent); }
        .ram-choix span { display: grid; min-width: 0; overflow-wrap: anywhere; } .ram-choix small { color: var(--muted); font-size: 14px; }
        .ram-boutons { display: flex; flex-wrap: wrap; gap: 10px; }
        .ramassage .linklike { margin-top: 10px; min-height: 44px; }
    </style>
</section>
