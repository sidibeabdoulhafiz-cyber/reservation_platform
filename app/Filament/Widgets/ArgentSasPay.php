<?php

namespace App\Filament\Widgets;

use App\Actions\Comptabilite\SuivreArgent;
use App\Filament\Support\ClassementSortie;
use App\Models\SortieArgent;
use App\Services\SasPay;
use App\Support\ListeRemboursements;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Locked;

/** Argent sur SasPay (lecture seule) et sorties à classer. Aucun bouton ne déplace de l'argent. */
class ArgentSasPay extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions, InteractsWithSchemas;

    protected string $view = 'filament.widgets.argent-saspay';

    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    /** Sortie à présenter tout de suite dans une fenêtre (une seule fois par connexion). */
    #[Locked]
    public ?int $aPresenter = null;

    public static function canView(): bool
    {
        return (bool) auth()->user()?->estAdmin() && SuivreArgent::pret() && (SasPay::estConfigure() || SortieArgent::exists());
    }

    public function mount(): void
    {
        $vues = (array) session('sorties_vues', []);
        $this->aPresenter = SortieArgent::aClasser()->whereNotIn('id', $vues)->orderBy('id')->value('id');
        if ($this->aPresenter) {
            session()->put('sorties_vues', [...$vues, $this->aPresenter]);
        }
    }

    public function classerAction(): Action
    {
        return ClassementSortie::classer(fn (array $arguments) => SortieArgent::find($arguments['s'] ?? 0));
    }

    public function noterAction(): Action
    {
        return ClassementSortie::noter();
    }

    public function actualiserAction(): Action
    {
        return Action::make('actualiser')->label('Actualiser')->icon('heroicon-o-arrow-path')->color('gray')->size('sm')
            ->action(function () {
                if (! RateLimiter::attempt('solde-saspay', 6, fn () => true, 60)) {
                    Notification::make()->warning()->title('Patientez une minute')->send();

                    return;
                }
                $ok = app(SuivreArgent::class)->relever();
                Notification::make()->title($ok ? 'Solde à jour' : 'SasPay ne répond pas pour le moment')->color($ok ? 'success' : 'warning')->send();
            });
    }

    protected function getViewData(): array
    {
        return [
            'solde' => SuivreArgent::etat(),
            'configure' => SasPay::estConfigure(),
            'aRembourser' => (int) ListeRemboursements::aFaire()->sum('montant'),
            'aClasser' => SortieArgent::aClasser()->orderByDesc('fait_at')->limit(20)->get(),
        ];
    }
}
