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
    <label class="field">Points de ramassage *
        <textarea rows="3" wire:model.blur="points_ramassage" maxlength="1000" placeholder="Un par ligne. Ex. Cocody, pharmacie Saint-Jean"></textarea>
        @error('points_ramassage') <span class="err">{{ $message }}</span> @enderror
    </label>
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
    .aide-champ { color: var(--muted); font-weight: 400; font-size: 13.5px; }
    .case-horaires, .panel form label.case-horaires { display: flex; gap: 10px; align-items: center; min-height: 44px; margin: 0 0 12px; font-weight: 600; cursor: pointer; }
    .case-horaires input, .panel form .case-horaires input { flex: none; margin: 0; padding: 0; width: 22px; height: 22px; accent-color: var(--brand); }
</style>
