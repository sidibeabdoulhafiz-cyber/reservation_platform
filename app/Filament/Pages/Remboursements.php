<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\Remboursements as Cadre;
use App\Mail\SuiviRemboursement;
use App\Models\Reservation;
use App\Support\EnvoiRemboursements;
use BackedEnum;
use App\Support\ExempleEmail;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** Le cadre « Remboursements » du tableau de bord, accessible directement par le menu. */
class Remboursements extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-uturn-left';

    protected static ?string $navigationLabel = 'Remboursements';

    protected static ?string $title = 'Annulations et remboursements';

    protected static ?string $slug = 'remboursements';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->estAdmin();
    }

    public static function getNavigationBadge(): ?string
    {
        $n = (int) Reservation::where('remboursement_a_faire', true)->whereNull('rembourse_at')->sum('quantite');

        return $n ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Personnes annulées, pas encore remboursées';
    }

    /** Proposé à l'administrateur : rien ne part sans sa validation. */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('demander')->label('Faire le point avec les clients')->icon('heroicon-o-envelope')
                ->visible(fn () => EnvoiRemboursements::demandables()->exists())
                ->modalHeading('Envoyer l’e-mail « Remboursé, ou avez-vous continué avec nous ? »')
                ->modalDescription('Chaque client reçoit un lien protégé, rien que pour lui, et répond sans se connecter. « J’ai reçu l’argent » ou « J’ai continué avec CotaTrans » (départ passé) : il sort des remboursements. « Je n’ai rien reçu » après un remboursement noté : il passe dans « Remboursements réclamés ». Une réponse qui ferme le dossier est toujours confirmée une deuxième fois, et le client peut la corriger. Les clients dont le voyage est déjà confirmé ne sont pas dans cette liste.')
                ->modalSubmitActionLabel('Valider et envoyer')->modalCancelActionLabel('Fermer')
                ->schema(function () {
                    $clients = EnvoiRemboursements::demandables()->with('user')->orderBy('id')->get();

                    return [
                        Textarea::make('texte')->label('Message')->rows(4)->required()->maxLength(600)->default(EnvoiRemboursements::texte())
                            ->helperText('La réservation, le montant et le bouton pour répondre sont ajoutés tout seuls.'),
                        CheckboxList::make('clients')->label('Clients')->bulkToggleable()->required()
                            ->options($clients->mapWithKeys(fn (Reservation $r) => [$r->id => $r->user->name.' · '.number_format((int) $r->montant, 0, ',', ' ').' F · '.($r->rembourse_at ? 'noté remboursé le '.$r->rembourse_at->format('d/m') : 'à rembourser')
                                .($r->rembourse_mail_demande_at ? ' (déjà demandé le '.$r->rembourse_mail_demande_at->format('d/m').')' : '')])->all())
                            ->default($clients->whereNull('rembourse_mail_demande_at')->whereNull('rembourse_client')->modelKeys()),
                    ];
                })
                ->extraModalFooterActions(ExempleEmail::bouton())
                ->action(function (array $data, Action $action, array $arguments) {
                    if ($arguments['exemple'] ?? false) {
                        return ExempleEmail::ou($action, $arguments, fn () => new SuiviRemboursement(EnvoiRemboursements::demandables()->whereKey($data['clients'])->firstOrFail(), false, trim($data['texte'])), fn () => null);
                    }
                    $n = EnvoiRemboursements::demander($data['clients'], $data['texte'], auth()->user());
                    Notification::make()->title($n ? 'E-mails validés : '.$n : 'Déjà envoyé il y a moins d’une heure')->body($n ? 'Ils partent dans les prochaines minutes. Les réponses arrivent ici.' : null)->color($n ? 'success' : 'warning')->send();
                }),
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [Cadre::make(['surPage' => true])];
    }

    public function getHeaderWidgetsColumns(): int|array
    {
        return 1;
    }
}
