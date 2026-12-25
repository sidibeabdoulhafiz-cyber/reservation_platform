<?php

namespace App\Filament\Pages;

use App\Actions\Comptabilite\SuivreArgent;
use App\Filament\Support\ClassementSortie;
use App\Models\SortieArgent;
use App\Support\Comptabilite as Calcul;
use App\Support\FraisPaiement;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Support\Carbon;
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
        return [ClassementSortie::noter()];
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
        return [
            'r' => Calcul::resume($this->debut(), $this->debut()->copy()->endOfMonth()),
            'choix' => collect(range(0, 11))->mapWithKeys(fn ($i) => [($m = now()->startOfMonth()->subMonths($i))->format('Y-m') => ucfirst($m->locale('fr')->translatedFormat('F Y'))])->all(),
            'actuel' => $this->debut()->format('Y-m'),
        ];
    }
}
