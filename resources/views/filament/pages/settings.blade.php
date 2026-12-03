<x-filament-panels::page>
    <form wire:submit="save">
        {{ $this->form }}

        {{-- Bouton toujours visible en bas de l'écran, même au milieu d'un long formulaire --}}
        <div style="position: sticky; bottom: 0; z-index: 20; margin-top: 1.5rem; padding: .75rem 0; background: linear-gradient(to top, rgb(var(--gray-50, 249 250 251)) 70%, transparent);">
            <x-filament::button type="submit" size="lg" wire:loading.attr="disabled">Enregistrer les réglages</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
