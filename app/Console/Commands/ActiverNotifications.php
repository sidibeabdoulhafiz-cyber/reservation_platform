<?php

namespace App\Console\Commands;

use App\Support\Alertes;
use Illuminate\Console\Command;

/** Crée les deux clés des notifications dans le .env du serveur, une seule fois. */
class ActiverNotifications extends Command
{
    protected $signature = 'notifications:activer';

    protected $description = 'Active les notifications sur téléphone (crée les clés dans le fichier .env)';

    public function handle(): int
    {
        if (Alertes::pushDisponible()) {
            $this->info('Les notifications sont déjà actives. Rien n’a été changé.');

            return self::SUCCESS;
        }
        if (! class_exists(\Minishlink\WebPush\VAPID::class)) {
            $this->error('Bibliothèque absente : lancez « composer install --no-dev » puis recommencez.');

            return self::FAILURE;
        }
        $fichier = app()->environmentFilePath();
        $env = is_file($fichier) ? (string) file_get_contents($fichier) : '';
        // Clés déjà écrites (configuration en cache) : les remplacer couperait tous les appareils abonnés.
        if (preg_match('/^VAPID_(PUBLIC|PRIVATE)_KEY=\S+/m', $env)) {
            $this->warn('Des clés existent déjà dans le .env. Lancez « php artisan optimize:clear » puis « php artisan optimize ».');

            return self::FAILURE;
        }
        $cles = \Minishlink\WebPush\VAPID::createVapidKeys();
        $env = (string) preg_replace('/^VAPID_(PUBLIC|PRIVATE)_KEY=\s*$\R?/m', '', $env);
        file_put_contents($fichier, rtrim($env)."\n\nVAPID_PUBLIC_KEY={$cles['publicKey']}\nVAPID_PRIVATE_KEY={$cles['privateKey']}\n", LOCK_EX);
        $this->info('Clés créées dans le .env. Gardez-les : si elles changent, les clients devront réactiver leurs notifications.');
        $this->line('Terminez avec : php artisan optimize:clear puis php artisan optimize');

        return self::SUCCESS;
    }
}
