{{-- Champs du trajet, communs à la demande de devis et à la page « Compléter ma demande ». --}}
<fieldset>
    <legend>L’événement</legend>
    <label class="field">De quel événement s’agit-il ? *
        <select wire:model.live="type_evenement">
            <option value="">Choisir…</option>
            @foreach ($types as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach
        </select>
        @error('type_evenement') <span class="err">{{ $message }}</span> @enderror
    </label>
    <label class="field">Nom de l’événement ou de la sortie *
        <input type="text" wire:model.blur="evenement" maxlength="150" placeholder="Ex. Festival des grillades, Sortie à Assinie">
        @error('evenement') <span class="err">{{ $message }}</span> @enderror
    </label>
    @if ($type_evenement !== '')
        <label class="field" wire:key="ouverture">Qui réserve les places ?
            <select wire:model.blur="ouverture">
                @foreach (\App\Support\DemandeTransport::OUVERTURES as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach
            </select>
            @error('ouverture') <span class="err">{{ $message }}</span> @enderror
        </label>
    @endif
    <label class="field">Où allez-vous ? *
        <input type="text" wire:model.blur="lieu" maxlength="150" placeholder="Ex. Stade FHB, Plateau">
        @error('lieu') <span class="err">{{ $message }}</span> @enderror
    </label>
    <label class="field">Combien de personnes ? *
        <input type="number" inputmode="numeric" min="1" wire:model.blur="participants" placeholder="Ex. 40">
        @error('participants') <span class="err">{{ $message }}</span> @enderror
    </label>
    <label class="field">Comment va se dérouler la journée ?
        <textarea rows="3" wire:model.blur="deroulement" maxlength="3000" placeholder="Programme, arrêts en route, chauffeur qui attend sur place ou non…"></textarea>
        @error('deroulement') <span class="err">{{ $message }}</span> @enderror
    </label>
</fieldset>

<fieldset>
    <legend>Le trajet</legend>
    <label class="field">Type de trajet
        <select wire:model.live="type_trajet">
            <option value="aller_retour">Aller et retour</option>
            <option value="aller_simple">Aller seulement</option>
            <option value="a_definir">À définir avec vous</option>
        </select>
        @error('type_trajet') <span class="err">{{ $message }}</span> @enderror
    </label>
    <label class="field">Date de départ *
        <input type="date" wire:model.live.blur="date_evenement" min="{{ now()->toDateString() }}">
        @error('date_evenement') <span class="err">{{ $message }}</span> @enderror
    </label>
    <label class="field">À quelle heure devez-vous être sur place ?
        <input type="time" wire:model.blur="heure_arrivee">
        <small class="aide-champ">Vide si vous ne savez pas</small>
        @error('heure_arrivee') <span class="err">{{ $message }}</span> @enderror
    </label>
    <div class="qui-gere" role="radiogroup" aria-label="Qui organise le ramassage ?">
        <span class="qui-titre">Qui organise le ramassage ?</span>
        <label><input type="radio" name="cotatrans_gere" value="0" wire:model.live="cotatrans_gere" @checked(! $cotatrans_gere)> <span><b>J’indique mes points et mes heures</b></span></label>
        <label><input type="radio" name="cotatrans_gere" value="1" wire:model.live="cotatrans_gere" @checked($cotatrans_gere)> <span><b>Je laisse CotaTrans gérer</b><small>Nous vous proposons les points de ramassage, les arrêts et les heures.</small></span></label>
    </div>
    @if ($cotatrans_gere)
        <label class="field" wire:key="quartiers">Dans quels quartiers habitent les personnes à prendre ? *
            <textarea rows="2" wire:model.blur="quartiers" maxlength="1000" placeholder="Ex. Cocody, Yopougon, Marcory"></textarea>
            @error('quartiers') <span class="err">{{ $message }}</span> @enderror
        </label>
    @else
    <label class="field" wire:key="depart">Heure de départ {{ $horaires_inconnus ? '' : '*' }}
        <input type="time" wire:model.blur="heure_depart">
        @error('heure_depart') <span class="err">{{ $message }}</span> @enderror
    </label>
    @php($plusieurs = count($arrets) > 1)
    <div class="arrets" role="group" aria-label="Point de départ et arrêts en route">
        @foreach ($arrets as $i => $a)
            <div class="arret {{ $i ? 'en-route' : '' }}" wire:key="arret-{{ count($arrets) }}-{{ $i }}">
                <div class="arret-tete">
                    <label for="arret-lieu-{{ $i }}">{{ $i ? 'Arrêt en route '.$i.' *' : 'Point de départ *' }}</label>
                    @if ($i)<button type="button" class="arret-x" wire:click="retirerArret({{ $i }})" aria-label="Retirer l’arrêt {{ $i }}"><x-ico name="x" size="18" /></button>@endif
                </div>
                <input id="arret-lieu-{{ $i }}" type="text" wire:model.blur="arrets.{{ $i }}.lieu" maxlength="200" placeholder="{{ ['Ex. Cocody, pharmacie Saint-Jean', 'Ex. Bingerville, mairie', 'Ex. Marcory, grand marché'][$i] ?? 'Quartier et repère' }}">
                @error("arrets.$i.lieu") <span class="err">{{ $message }}</span> @enderror
                @if ($plusieurs)
                    <div class="arret-2">
                        @if ($i)
                            <label>Heure de passage {{ $horaires_inconnus ? '' : '*' }}
                                <input type="time" wire:model.blur="arrets.{{ $i }}.heure">
                            </label>
                        @endif
                        <label>{{ $i ? 'Personnes' : 'Personnes qui partent d’ici' }}
                            <input type="number" inputmode="numeric" min="1" wire:model.blur="arrets.{{ $i }}.nb" placeholder="Ex. 1">
                        </label>
                    </div>
                    @error("arrets.$i.heure") <span class="err">{{ $message }}</span> @enderror
                    @error("arrets.$i.nb") <span class="err">{{ $message }}</span> @enderror
                @endif
            </div>
        @endforeach
        @if ($plusieurs)
            {{-- Total calculé dans le téléphone, sans attendre le serveur ; le serveur le vérifie à l'envoi. --}}
            <small class="aide-champ total-arrets" role="status" x-data x-cloak
                x-show="Object.values($wire.arrets).some(a => a.nb > 0)"
                x-text="(() => { const n = Object.values($wire.arrets).reduce((t, a) => t + (parseInt(a.nb) || 0), 0), sur = parseInt($wire.participants) || 0, s = n > 1 ? 's' : ''; return n + ' personne' + s + ' répartie' + s + (sur ? ' sur ' + sur : ''); })()"></small>
        @endif
        @error('arrets') <span class="err">{{ $message }}</span> @enderror
        @if (count($arrets) < $this::ARRETS_MAX)
            <button type="button" class="btn btn-ghost arret-plus" wire:click="ajouterArret"><x-ico name="plus" size="18" /> Ajouter un arrêt en route</button>
            @unless ($plusieurs)<small class="aide-champ">Pour prendre d’autres personnes en chemin.</small>@endunless
        @endif
    </div>
    @endif
    @if ($type_trajet !== 'aller_simple')
        <div class="grid2" wire:key="retour">
            <label class="field">Date de retour
                <input type="date" wire:model.blur="date_retour" min="{{ $date_evenement ?: now()->toDateString() }}">
                <small class="aide-champ">Vide si vous rentrez le jour même</small>
                @error('date_retour') <span class="err">{{ $message }}</span> @enderror
            </label>
            <label class="field">Heure de retour {{ $type_trajet === 'aller_retour' && ! $horaires_inconnus && ! $cotatrans_gere ? '*' : '' }}
                <input type="time" wire:model.blur="heure_retour">
                @error('heure_retour') <span class="err">{{ $message }}</span> @enderror
            </label>
        </div>
    @endif
    @unless ($cotatrans_gere)
        <label class="case-horaires"><input type="checkbox" wire:model.live="horaires_inconnus"> Je ne connais pas encore les horaires</label>
    @endunless
    <label class="field">Budget indicatif (FCFA)
        <input type="number" inputmode="numeric" min="0" step="1000" wire:model.blur="budget" placeholder="Facultatif">
        @error('budget') <span class="err">{{ $message }}</span> @enderror
    </label>
</fieldset>
<style>
    .qui-gere { display: grid; gap: 8px; margin: 0 0 18px; }
    .qui-titre { font-weight: 600; font-size: 15px; }
    .qui-gere label, .panel form .qui-gere label { display: flex; gap: 12px; align-items: center; min-height: 52px; margin: 0; padding: 12px 14px; border: 1.5px solid var(--line-strong); border-radius: 14px; background: #fff; font-weight: 400; cursor: pointer; }
    .qui-gere label:has(input:checked) { border-color: var(--navy, #0C4173); background: rgba(12,65,115,.05); }
    .qui-gere input, .panel form .qui-gere input { flex: none; width: 22px; height: 22px; min-height: 0; margin: 0; padding: 0; accent-color: #0C4173; }
    .qui-gere b { font-weight: 600; font-size: 15px; }
    .qui-gere small { display: block; margin-top: 2px; color: var(--muted); font-size: 13.5px; }
    .arrets { display: grid; gap: 10px; margin: 0 0 18px; }
    .arret { display: grid; gap: 8px; }
    .arret.en-route { padding: 6px 12px 12px; border: 1px solid var(--line); border-radius: 16px; background: rgba(12,65,115,.03); }
    .arret-tete { display: flex; justify-content: space-between; align-items: center; gap: 8px; }
    .arret.en-route .arret-tete { min-height: 44px; }
    .panel form .arret label, .arret label { margin: 0; font-size: 14.5px; font-weight: 500; }
    .arret-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; align-items: end; }
    .arret-2 label { display: grid; gap: 6px; }
    .arret:not(.en-route) .arret-2 { grid-template-columns: minmax(0, 1fr); }
    .panel .arret input, .arret input { width: 100%; min-width: 0; margin: 0; min-height: 50px; font: 400 16px var(--body); background: #fff; border: 1.5px solid var(--line-strong); border-radius: 14px; padding: 10px 14px; color: var(--fg); }
    .arret input[type=time] { -webkit-appearance: none; appearance: none; }
    .arret-x { margin-right: -10px; width: 44px; height: 44px; display: grid; place-items: center; background: none; border: 0; color: var(--muted); border-radius: 12px; cursor: pointer; }
    .arret-x:hover { color: var(--err); }
    .total-arrets { font-weight: 600; }
    .arret-plus { justify-self: start; min-height: 44px; }
    .aide-champ { color: var(--muted); font-weight: 400; font-size: 13.5px; }
    .case-horaires, .panel form label.case-horaires { display: flex; gap: 10px; align-items: center; min-height: 44px; margin: 0 0 12px; font-weight: 600; cursor: pointer; }
    .case-horaires input, .panel form .case-horaires input { flex: none; margin: 0; padding: 0; width: 22px; height: 22px; accent-color: var(--brand); }
</style>
