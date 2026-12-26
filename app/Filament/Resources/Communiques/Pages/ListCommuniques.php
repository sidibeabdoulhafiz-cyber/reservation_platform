<?php

namespace App\Filament\Resources\Communiques\Pages;

use App\Filament\Resources\Communiques\CommuniqueResource;
use App\Filament\Widgets\QuotaDesEmails;
use App\Models\Communique;
use App\Support\MessagesPrets;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Resources\Pages\ListRecords;

class ListCommuniques extends ListRecords
{
    use MontreApercu;

    protected static string $resource = CommuniqueResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('communique')->label('Nouveau communiqué')->icon('heroicon-o-megaphone')->url(CommuniqueResource::getUrl('create')),
            Action::make('nouveaute')->label('Annoncer une nouveauté')->icon('heroicon-o-sparkles')->color('info')->url(CommuniqueResource::getUrl('create', ['genre' => 'nouveaute'])),
            ActionGroup::make(collect(Communique::GENRES)->map(fn (string $nom, string $genre) => ActionGroup::make(
                collect(MessagesPrets::noms($genre))->map(fn (string $nom, string $cle) => Action::make($cle)->label(($genre === 'excuses' ? 'Excuses : ' : '').($genre === 'excuses' ? mb_strtolower($nom) : $nom))->url(CommuniqueResource::getUrl('create', ['genre' => $cle])))->values()->all()
            )->dropdown(false))->values()->all())->label('Messages prêts à envoyer')->icon('heroicon-o-document-text')->color('gray')->button()->dropdownMaxHeight('60vh')->dropdownWidth(\Filament\Support\Enums\Width::Small)->dropdownPlacement('bottom-start'),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [QuotaDesEmails::class];
    }
}
