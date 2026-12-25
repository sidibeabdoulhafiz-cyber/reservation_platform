<?php

namespace App\Filament\Pages\Auth;

use App\Support\GardeConnexion;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login;

/** Seule porte qui demande le code de l'application : la session en garde la preuve (voir ExigerCodeEmail). */
class Connexion extends Login
{
    public function authenticate(): ?LoginResponse
    {
        $reponse = parent::authenticate();
        if ($reponse) {
            session()->put(GardeConnexion::SESSION_ADMIN, auth()->id());
        }

        return $reponse;
    }
}
