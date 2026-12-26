<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('reservations:expirer')->everyMinute();
Schedule::command('reservations:rappels')->everyFifteenMinutes()->withoutOverlapping();
Schedule::command('clients:remercier')->everyFiveMinutes()->withoutOverlapping();
Schedule::call(fn () => \App\Support\EnvoiCommunique::lot())->name('communiques-envoyer')->everyMinute()->withoutOverlapping(10);
Schedule::call(fn () => \App\Support\EnvoiRemboursements::lot())->name('remboursements-emails')->everyMinute()->withoutOverlapping(10);
Schedule::call(fn () => \App\Support\SuiviAutomatique::passer())->name('suivi-automatique')->everyThirtyMinutes()->withoutOverlapping(10);
Schedule::command('emails:suivre')->everyTenMinutes()->withoutOverlapping();
Schedule::command('departs:evaluer-seuil')->everyFifteenMinutes()->withoutOverlapping();
Schedule::call(fn () => \App\Services\SasPay::estConfigure() && app(\App\Services\SasPay::class)->verifierEnAttente())->name('saspay-verifier')->everyFiveMinutes()->withoutOverlapping();

// Lit le solde SasPay et signale les sorties d'argent à classer (ne déplace jamais d'argent).
Schedule::call(fn () => \App\Services\SasPay::estConfigure() && rescue(fn () => app(\App\Services\SasPay::class)->completerMoyens()))->name('saspay-moyens')->everyFiveMinutes()->withoutOverlapping();
Schedule::call(fn () => app(\App\Actions\Comptabilite\SuivreArgent::class)->relever())->name('saspay-solde')->everyTenMinutes()->withoutOverlapping();

// Remplit la bibliothèque d'itinéraires avec les départs déjà créés (une fois, après la mise à jour du lot 24).
\Illuminate\Support\Facades\Artisan::command('itineraires:remplir', function () {
    $m = app(\App\Actions\Itineraires\MemoriserItineraire::class);
    $avant = \App\Models\Itineraire::count();
    $n = 0;
    \App\Models\Depart::query()->orderBy('id')->each(function (\App\Models\Depart $d) use ($m, &$n) {
        if ($m->depuisDepart($d)) {
            $n++;
        }
    });
    $this->info($n.' départ(s) parcouru(s), '.(\App\Models\Itineraire::count() - $avant).' itinéraire(s) ajouté(s) à la bibliothèque.');
})->purpose('Ajoute à la bibliothèque les trajets des départs existants');
