{{-- Champs du trajet, communs à la demande de devis et à la page « Compléter ma demande ». --}}
<fieldset>
    <legend>L’événement</legend>
    <label class="field">De quel événement s’agit-il ? *
        <select wire:model.blur="type_evenement">
            <option value="">Choisir…</option>
            @foreach ($types as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach
        </select>
        @error('type_evenement') <span class="err">{{ $message }}</span> @enderror
    </label>
    <label class="field">Nom de l’événement ou de la sortie *
        <input type="text" wire:model.blur="evenement" maxlength="150" placeholder="Ex. Festival des grillades, Sortie à Assinie">
        @error('evenement') <span class="err">{{ $message }}</span> @enderror
    </label>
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
    @php($plusieurs = count($arrets) > 1)
    <div class="arrets" role="group" aria-labelledby="arrets-titre">
        <p id="arrets-titre">Où devons-nous venir vous chercher ? *</p>
        <small class="aide-champ">{{ $plusieurs ? 'Pour chaque point, le quartier avec un repère, et combien de personnes y montent.' : 'Vous ne partez pas tous du même endroit ? Ajoutez chaque point.' }}</small>
        @foreach ($arrets as $i => $a)
            <div class="arret {{ $plusieurs ? 'avec-nb' : '' }}" wire:key="arret-{{ count($arrets) }}-{{ $i }}">
                <input type="text" wire:model.blur="arrets.{{ $i }}.lieu" maxlength="200" aria-label="Point de ramassage {{ $i + 1 }}" placeholder="{{ ['Ex. Cocody, pharmacie Saint-Jean', 'Ex. Yopougon, Siporex', 'Ex. Marcory, grand marché'][$i] ?? 'Quartier et repère' }}">
                @if ($plusieurs)
                    <div class="arret-nb">
                        <label for="arret-nb-{{ $i }}">Personnes à ce point</label>
                        <input id="arret-nb-{{ $i }}" type="number" inputmode="numeric" min="1" wire:model.blur="arrets.{{ $i }}.nb" placeholder="Ex. 1">
                        <button type="button" class="arret-x" wire:click="retirerArret({{ $i }})" aria-label="Retirer le point {{ $i + 1 }}"><x-ico name="x" size="18" /></button>
                    </div>
                @endif
                @error("arrets.$i.lieu") <span class="err">{{ $message }}</span> @enderror
                @error("arrets.$i.nb") <span class="err">{{ $message }}</span> @enderror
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
            <button type="button" class="btn btn-ghost arret-plus" wire:click="ajouterArret"><x-ico name="plus" size="18" /> Ajouter un autre point</button>
        @endif
    </div>
    <label class="field">Type de trajet
        <select wire:model.live="type_trajet">
            <option value="aller_retour">Aller et retour</option>
            <option value="aller_simple">Aller seulement</option>
            <option value="a_definir">À définir avec vous</option>
        </select>
        @error('type_trajet') <span class="err">{{ $message }}</span> @enderror
    </label>
    <div class="grid2">
        <label class="field">Date de départ *
            <input type="date" wire:model.live.blur="date_evenement" min="{{ now()->toDateString() }}">
            @error('date_evenement') <span class="err">{{ $message }}</span> @enderror
        </label>
        <label class="field">Heure de départ {{ $horaires_inconnus ? '' : '*' }}
            <input type="time" wire:model.blur="heure_depart">
            @error('heure_depart') <span class="err">{{ $message }}</span> @enderror
        </label>
    </div>
    @if ($type_trajet !== 'aller_simple')
        <div class="grid2" wire:key="retour">
            <label class="field">Date de retour
                <input type="date" wire:model.blur="date_retour" min="{{ $date_evenement ?: now()->toDateString() }}">
                <small class="aide-champ">Vide si vous rentrez le jour même</small>
                @error('date_retour') <span class="err">{{ $message }}</span> @enderror
            </label>
            <label class="field">Heure de retour {{ $type_trajet === 'aller_retour' && ! $horaires_inconnus ? '*' : '' }}
                <input type="time" wire:model.blur="heure_retour">
                @error('heure_retour') <span class="err">{{ $message }}</span> @enderror
            </label>
        </div>
    @endif
    <label class="case-horaires"><input type="checkbox" wire:model.live="horaires_inconnus"> Je ne connais pas encore les horaires</label>
    <label class="field">Budget indicatif (FCFA)
        <input type="number" inputmode="numeric" min="0" step="1000" wire:model.blur="budget" placeholder="Facultatif">
        @error('budget') <span class="err">{{ $message }}</span> @enderror
    </label>
</fieldset>
<style>
    .arrets { display: grid; gap: 10px; margin: 0 0 18px; }
    .arrets #arrets-titre { margin: 0; font-weight: 500; font-size: 14.5px; color: var(--fg); }
    .arrets #arrets-titre + small { margin-top: -6px; }
    .arret { display: grid; gap: 8px; }
    .arret.avec-nb { padding: 12px; border: 1px solid var(--line); border-radius: 16px; background: rgba(12,65,115,.03); }
    .arret input, .panel .arret input[type=text], .panel .arret input[type=number] { width: 100%; min-width: 0; margin: 0; }
    .arret-nb { display: grid; grid-template-columns: minmax(0, 1fr) 84px 44px; gap: 8px; align-items: center; }
    .panel form .arret-nb label, .arret-nb label { margin: 0; font-size: 14.5px; font-weight: 500; }
    .panel .arret-nb input[type=number] { padding-left: 8px; padding-right: 8px; text-align: center; -moz-appearance: textfield; }
    .arret-nb input::-webkit-inner-spin-button { -webkit-appearance: none; }
    .total-arrets { font-weight: 600; }
    .arret-x { width: 44px; height: 44px; display: grid; place-items: center; background: none; border: 0; color: var(--muted); border-radius: 12px; cursor: pointer; }
    .arret-x:hover { color: var(--err); }
    .arret-plus { justify-self: start; min-height: 44px; }
    .aide-champ { color: var(--muted); font-weight: 400; font-size: 13.5px; }
    .case-horaires, .panel form label.case-horaires { display: flex; gap: 10px; align-items: center; min-height: 44px; margin: 0 0 12px; font-weight: 600; cursor: pointer; }
    .case-horaires input, .panel form .case-horaires input { flex: none; margin: 0; padding: 0; width: 22px; height: 22px; accent-color: var(--brand); }
</style>
