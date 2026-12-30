<?php

namespace App\Providers;

use App\Mail\Transport\BrevoTransport;
use App\Support\GardeConnexion;
use App\Support\JournalEmails;
use Illuminate\Auth\Events\Attempting;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Un client ne peut pas glisser un faux lien « [Cliquez ici](…) » dans un e-mail reçu par l'équipe.
        \Illuminate\Mail\Markdown::withSecuredEncoding();

        if ($this->app->environment('production')) {
            URL::forceHttps();
            // Hébergement mutualisé : les liens restent https://domaine/… même si le site est servi via public/.
            $racine = (string) config('app.url');
            if (filter_var($racine, FILTER_VALIDATE_URL) && ! str_contains($racine, '<')) {
                URL::forceRootUrl($racine);
            }
        }

        // Formulaires de l'administration : le bouton « Enregistrer » reste toujours visible en bas de l'écran.
        \Filament\Pages\BasePage::stickyFormActions();
        foreach ([\Filament\Actions\CreateAction::class, \Filament\Actions\EditAction::class] as $classe) {
            $classe::configureUsing(fn ($action) => $action->stickyModalFooter()->stickyModalHeader());
        }

        // Mot de passe : 8 caractères minimum, avec au moins une lettre et un chiffre (12 pour un administrateur connecté).
        Password::defaults(fn () => Password::min(auth()->user()?->estAdmin() ? 12 : 8)->letters()->numbers());

        // Essais de mot de passe comptés par compte, même si l'adresse IP change.
        Event::listen(Attempting::class, [GardeConnexion::class, 'tentative']);
        Event::listen(Login::class, [GardeConnexion::class, 'reussie']);
        Event::listen(PasswordReset::class, [GardeConnexion::class, 'motDePasseRefait']);

        Event::listen(\Illuminate\Mail\Events\MessageSending::class, [\App\Support\ExempleEmail::class, 'preparer']);
        Event::listen(MessageSent::class, [JournalEmails::class, 'remis']);

        // MAIL_MAILER=brevo : envoi par l'API Brevo (voir config/mail.php).
        Mail::extend('brevo', fn (array $config) => new BrevoTransport(
            (string) ($config['key'] ?? config('services.brevo.key', '')),
        ));
    }
}
