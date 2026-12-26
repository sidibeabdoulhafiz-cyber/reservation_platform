<?php

namespace App\Filament\Resources\Communiques\Pages;

use App\Filament\Resources\Communiques\CommuniqueResource;
use App\Models\Communique;
use Livewire\Attributes\Locked;

/**
 * Aperçu fidèle de l'e-mail. Il est fabriqué au clic et non pendant l'affichage de la page :
 * Livewire ajoute alors des repères qui abîment la mise en page de l'e-mail.
 */
trait MontreApercu
{
    #[Locked]
    public string $apercuHtml = '';

    public function preparerApercu(Communique $c): void
    {
        $this->apercuHtml = CommuniqueResource::apercuHtml($c);
    }
}
