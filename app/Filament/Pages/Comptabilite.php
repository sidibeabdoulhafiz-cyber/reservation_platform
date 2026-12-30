<?php

namespace App\Filament\Pages;

use App\Actions\Comptabilite\NoterEntree;
use App\Actions\Comptabilite\SuivreArgent;
use App\Filament\Support\ClassementSortie;
use App\Models\EntreeArgent;
use App\Models\SortieArgent;
use App\Support\Comptabilite as Calcul;
use App\Support\ExportXlsx;
use App\Support\FraisPaiement;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Exceptions\Halt;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/** Comptabilité simple, mois par mois : entrées, frais, remboursements, dépenses, résultat. */
class Comptabilite extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-calculator';

    protected static ?string $navigationLabel = 'Comptabilité';

    protected static ?string $title = 'Comptabilité';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 4;

    protected string $view = 'filament.pages.comptabilite';

    #[Url]
    public string $mois = '';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->estAdmin() && SuivreArgent::pret();
    }

    public function debut(): Carbon
    {
        return preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/', $this->mois) ? Carbon::parse($this->mois.'-01') : now()->startOfMonth();
    }

    public function updatedMois(): void
    {
        $this->resetTable();
    }

    protected function getHeaderActions(): array
    {
        return [
            $this->noterEntreeAction(),
            ClassementSortie::noter(),
            Action::make('exporter')->label('Exporter (Excel)')->icon('heroicon-o-arrow-down-tray')->color('gray')->size('sm')
                ->action(function () {
                    $lignes = Calcul::journal($this->debut(), $this->debut()->copy()->endOfMonth());

                    return ExportXlsx::telecharger('comptabilite-'.$this->debut()->format('Y-m').'.xlsx',
                        ['Date', 'Sens', 'Service ou dépense', 'Client', 'Référence', 'Moyen', 'Entrée (FCFA)', 'Sortie (FCFA)', 'Note'], $lignes, 'comptabilite', $lignes->count() - 1);
                }),
        ];
    }

    /** Argent reçu en dehors du site. Ouvert depuis un contrat, tout est déjà rempli. */
    public function noterEntreeAction(): Action
    {
        return Action::make('noterEntree')->label('Noter une entrée')->icon('heroicon-o-banknotes')->size('sm')->visible(fn () => EntreeArgent::pret())
            ->modalHeading('Noter de l’argent reçu')
            ->modalDescription('Pour un contrat, des espèces ou un virement. Ne notez pas un paiement fait sur le site : il est déjà compté.')
            ->modalSubmitActionLabel('Enregistrer')->modalCancelActionLabel('Fermer')
            ->schema(function (array $arguments) {
                $c = ($arguments['contrat'] ?? null) ? Calcul::contrats($this->debut(), $this->debut()->copy()->endOfMonth())->firstWhere('id', (int) $arguments['contrat']) : null;

                return [
                    Hidden::make('contrat')->default($c['id'] ?? null),
                    TextInput::make('montant')->label('Montant reçu')->integer()->minValue(1)->maxValue(999999999)->suffix('FCFA')->required()->default(($c['reste'] ?? 0) ?: null),
                    TextInput::make('payeur')->label('Qui a payé ?')->maxLength(150)->required()->default($c['nom'] ?? null),
                    Select::make('service')->label('Service')->options(EntreeArgent::SERVICES)->native()->required(! $c)->hidden((bool) $c),
                    Select::make('moyen')->label('Moyen de paiement')->options(EntreeArgent::MOYENS)->native()->required(),
                    DatePicker::make('recu_at')->label('Reçu le')->maxDate(today())->required()
                        ->default(today()->betweenIncluded($this->debut(), $this->debut()->copy()->endOfMonth()) ? today() : $this->debut()->copy()->endOfMonth()->startOfDay()),
                    TextInput::make('note')->label('Note (facultatif)')->maxLength(500),
                ];
            })
            ->action(function (array $data) {
                try {
                    $e = app(NoterEntree::class)->handle($data, auth()->user());
                } catch (ValidationException $x) {
                    Notification::make()->danger()->title('Rien n’a été enregistré')->body(collect($x->errors())->flatten()->first())->persistent()->send();
                    throw new Halt;
                }
                Notification::make()->success()->title('Entrée enregistrée : '.FraisPaiement::f($e->montant))->send();
            });
    }

    public function annulerEntreeAction(): Action
    {
        return Action::make('annulerEntree')->label('Annuler')->color('gray')->size('sm')->link()->requiresConfirmation()
            ->modalHeading('Annuler cette entrée ?')->modalDescription('Si elle a été notée par erreur. Elle ne comptera plus dans le résultat.')
            ->modalSubmitActionLabel('Oui, annuler cette entrée')->modalCancelActionLabel('Fermer')
            ->action(function (array $arguments) {
                $fait = app(NoterEntree::class)->annuler(EntreeArgent::findOrFail($arguments['e'] ?? 0), auth()->user());
                Notification::make()->title($fait ? 'Entrée annulée' : 'Déjà annulée')->color($fait ? 'success' : 'warning')->send();
            });
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => SortieArgent::query()->with('auteur')->whereBetween('fait_at', [$this->debut(), $this->debut()->copy()->endOfMonth()]))
            ->defaultSort('fait_at', 'desc')
            ->heading('Sorties d’argent du mois')
            ->emptyStateHeading('Aucune sortie ce mois-ci')
            ->columns([
                TextColumn::make('fait_at')->label('Date')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('montant')->label('Montant')->state(fn (SortieArgent $record) => ClassementSortie::montant($record))->weight('bold'),
                TextColumn::make('categorie')->label('À quoi ça a servi')->badge()->placeholder('À classer')
                    ->formatStateUsing(fn (string $state) => SortieArgent::CATEGORIES[$state] ?? $state)
                    ->color(fn (?string $state) => match ($state) { 'remboursement' => 'info', 'benefice' => 'success', 'especes', 'partage' => 'info', 'ignore' => 'gray', default => 'warning' }),
                TextColumn::make('note')->label('Note')->wrap()
                    ->state(fn (SortieArgent $record) => $record->categorie === 'partage'
                        ? collect($record->lignes())->map(fn ($l) => (SortieArgent::CATEGORIES[$l['categorie']] ?? $l['categorie']).' : '.FraisPaiement::f($l['montant']).($l['note'] ? ' ('.$l['note'].')' : ''))->when($record->note, fn ($c) => $c->push($record->note))->all()
                        : $record->note)->listWithLineBreaks()->placeholder('—'),
                TextColumn::make('source')->label('Origine')->formatStateUsing(fn (string $state) => SortieArgent::SOURCES[$state] ?? $state)->toggleable(),
                TextColumn::make('auteur.name')->label('Classé par')->placeholder('—')->toggleable(),
            ])
            ->recordActions([
                ClassementSortie::classer(fn (array $arguments, $record) => $record)->visible(fn (SortieArgent $record) => ! $record->reservation_ids),
            ]);
    }

    protected function getViewData(): array
    {
        [$de, $a] = [$this->debut(), $this->debut()->copy()->endOfMonth()];

        return [
            'r' => Calcul::resume($de, $a),
            'services' => Calcul::parService($de, $a),
            'moyens' => Calcul::parMoyen($de, $a),
            'contrats' => Calcul::contrats($de, $a),
            'aRembourser' => Calcul::aRembourser(),
            'entrees' => EntreeArgent::pret() ? EntreeArgent::valables()->whereBetween('recu_at', [$de, $a])->orderByDesc('recu_at')->orderByDesc('id')->get() : collect(),
            'historique' => collect(range(0, 5))->map(function ($i) use ($de) {
                $m = $de->copy()->subMonths($i);
                $x = Calcul::resume($m, $m->copy()->endOfMonth());

                return ['cle' => $m->format('Y-m'), 'nom' => ucfirst($m->locale('fr')->translatedFormat('M Y')), 'entre' => $x['encaisse'] + $x['entrees'], 'sorti' => $x['frais'] + $x['rembourse'] + $x['depenses'], 'resultat' => $x['resultat']];
            }),
            'choix' => collect(range(0, 11))->mapWithKeys(fn ($i) => [($m = now()->startOfMonth()->subMonths($i))->format('Y-m') => ucfirst($m->locale('fr')->translatedFormat('F Y'))])->all(),
            'actuel' => $this->debut()->format('Y-m'),
        ];
    }
}
