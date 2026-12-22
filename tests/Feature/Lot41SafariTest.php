<?php

/*
 * Safari (iPhone) : ce que Chrome accepte et que Safari refuse ou gère mal.
 */
it('n’utilise pas de « lookbehind », refusé par Safari avant la version 16.4', function () {
    // Une seule expression (?<=…) ou (?<!…) empêche tout le fichier de se charger.
    $fautifs = [];
    foreach ([...glob(public_path('js/*.js')), public_path('sw.js')] as $f) {
        if (preg_match('/\(\?<[=!]/', preg_replace('~^\s*//.*$~m', '', (string) file_get_contents($f)))) {
            $fautifs[] = basename($f);
        }
    }
    expect($fautifs)->toBe([]);
});

it('garde les champs de la réservation à 16 px : en dessous, l’iPhone zoome la page', function () {
    $vue = (string) file_get_contents(resource_path('views/livewire/reservations/create.blade.php'));
    expect(preg_match('/(input|select|textarea)[^{}]*\{[^}]*font-size:\s*(1[0-5]|\d)(\.\d+)?px/', $vue))->toBe(0);
});
