<x-filament-widgets::widget>
    <x-filament::section icon="heroicon-o-shield-exclamation" icon-color="danger" heading="Protégez votre compte : 2 minutes">
        <p style="margin:0 0 12px">Activez la <strong>double authentification</strong>. Même si quelqu’un connaît votre e-mail et votre mot de passe, il ne pourra pas entrer sans votre téléphone. Il vous faut une application comme Google Authenticator. Gardez les codes de secours en lieu sûr.</p>
        <x-filament::button tag="a" :href="filament()->getProfileUrl()" icon="heroicon-o-shield-check">Activer maintenant</x-filament::button>
    </x-filament::section>
</x-filament-widgets::widget>
