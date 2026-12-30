<?php

namespace App\Filament\Pages;

use App\Support\ExempleEmail;
use App\Support\ExemplesEmails;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Livewire\Attributes\Locked;

/** Chaque e-mail automatique du site, à voir à l'écran ou à recevoir soi-même, avec un client inventé. */
class TesterEmails extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-eye';

    protected static ?string $navigationLabel = 'Tester les e-mails';

    protected static ?string $title = 'Tester les e-mails';

    protected ?string $subheading = 'Recevez chaque e-mail comme vos clients le voient, avec un client inventé. Rien ne part chez un vrai client.';

    protected static ?string $slug = 'tester-les-emails';

    protected static string|\UnitEnum|null $navigationGroup = 'Plateforme';

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.pages.tester-emails';

    /** Fabriqué au clic : pendant l'affichage, Livewire ajouterait des repères qui abîment la mise en page. */
    #[Locked]
    public string $apercuHtml = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->estAdmin();
    }

    public function voirAction(): Action
    {
        return Action::make('voir')->label('Voir')->icon('heroicon-o-eye')->color('gray')->size('sm')
            ->modalHeading(fn (array $arguments) => $this->nom($arguments))
            ->modalSubmitAction(false)->modalCancelActionLabel('Fermer')
            ->mountUsing(function (array $arguments) {
                $this->apercuHtml = ExempleEmail::html(ExemplesEmails::creer($this->cle($arguments)), auth()->user());
            })
            ->modalContent(fn () => view('filament.apercu-communique', ['html' => $this->apercuHtml]));
    }

    public function recevoirAction(): Action
    {
        return Action::make('recevoir')->label('M’envoyer')->icon('heroicon-o-paper-airplane')->size('sm')
            ->action(function (array $arguments) {
                try {
                    $email = ExemplesEmails::creer($this->cle($arguments));
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()->danger()->title('Cet exemple n’a pas pu être préparé')->send();

                    return;
                }
                ExempleEmail::envoyer($email, auth()->user());
            });
    }

    private function cle(array $arguments): string
    {
        abort_unless(is_string($cle = $arguments['cle'] ?? null) && ExemplesEmails::existe($cle), 404);

        return $cle;
    }

    private function nom(array $arguments): string
    {
        return collect(ExemplesEmails::liste())->collapse()->get($this->cle($arguments))[0];
    }
}
