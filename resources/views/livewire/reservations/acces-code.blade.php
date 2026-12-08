<div class="narrow acces-prive">
    <div class="panel acces-carte">
        <span class="acces-ico" aria-hidden="true"><x-ico name="lock" size="26" /></span>
        <p class="kicker">Événement privé</p>
        <h1>{{ $evenement->titre }}</h1>
        <p class="hint">{{ $evenement->debut_at->locale('fr')->translatedFormat('l j F Y · H\hi') }} · {{ $evenement->lieu }}</p>
        <p>L’organisateur a protégé cette page par un code. Saisissez le code qu’il vous a transmis pour réserver votre transport.</p>
        <form wire:submit="verifierCode" class="acces-form">
            <label class="field">Code d’accès
                <input type="text" wire:model="code" autocomplete="off" autocapitalize="characters" spellcheck="false" required maxlength="60" autofocus>
                @error('code') <span class="err" role="alert">{{ $message }}</span> @enderror
            </label>
            <button class="cta" type="submit" wire:loading.attr="disabled">Accéder à la réservation</button>
        </form>
    </div>
    <style>
        .acces-carte { text-align: center; max-width: 460px; margin: 24px auto; padding: 28px 22px; }
        .acces-ico { display: inline-grid; place-items: center; width: 56px; height: 56px; border-radius: 50%; background: var(--brand-soft); color: var(--brand); margin-bottom: 8px; }
        .acces-form { text-align: left; margin-top: 16px; display: grid; gap: 12px; }
    </style>
</div>
