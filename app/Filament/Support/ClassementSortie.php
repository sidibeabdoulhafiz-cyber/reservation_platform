<?php

namespace App\Filament\Support;

use App\Actions\Comptabilite\ClasserSortie;
use App\Models\Reservation;
use App\Models\SortieArgent;
use App\Support\FraisPaiement;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Validation\ValidationException;

/** Fenêtres « C'est quoi ? » et « Noter une sortie » (tableau de bord et page Comptabilité). */
final class ClassementSortie
{
    /** @param callable(array<string, mixed>, mixed): ?SortieArgent $trouver */
    public static function classer(callable $trouver): Action
    {
        return Action::make('classer')->label(fn (array $arguments, $record = null) => $trouver($arguments, $record)?->categorie ? 'Corriger' : 'C’est quoi ?')
            ->icon('heroicon-o-tag')->size('sm')
            ->modalHeading(fn (array $arguments, $record = null) => ($s = $trouver($arguments, $record)) ? 'C’est quoi ? Sortie d’argent : '.self::montant($s) : 'Sortie d’argent')
            ->modalDescription(fn (array $arguments, $record = null) => ($s = $trouver($arguments, $record))
                ? 'Constatée le '.$s->fait_at?->locale('fr')->translatedFormat('j F à H\hi').' sur votre compte SasPay. Si ce n’est pas vous, changez tout de suite votre mot de passe SasPay et contactez-les.' : null)
            ->modalSubmitActionLabel('Enregistrer')->modalCancelActionLabel('Plus tard')
            ->schema(fn (array $arguments, $record = null) => self::champs($trouver($arguments, $record)))
            ->action(function (array $arguments, array $data, $livewire, $record = null) use ($trouver) {
                $s = $trouver($arguments, $record);
                abort_unless((bool) $s, 404);
                self::executer(fn () => app(ClasserSortie::class)->handle($s, $data, auth()->user()));
                $livewire->dispatch('remboursements-changes');
            });
    }

    public static function noter(): Action
    {
        return Action::make('noter')->label('Noter une sortie')->icon('heroicon-o-plus')->color('gray')->size('sm')
            ->modalHeading('Noter une sortie d’argent')
            ->modalDescription('Pour un retrait que SasPay n’a pas signalé, ou une dépense payée en espèces. Aucun argent n’est envoyé.')
            ->modalSubmitActionLabel('Enregistrer')
            ->schema([
                Radio::make('source')->label('L’argent vient de')->options(['manuel' => 'SasPay', 'caisse' => 'Espèces ou autre compte'])->default('manuel')->required()->inline(),
                DatePicker::make('fait_at')->label('Date')->default(today())->maxDate(today())->required(),
                ...self::champs(null),
            ])
            ->action(fn (array $data) => self::executer(fn () => app(ClasserSortie::class)->noter($data, auth()->user())));
    }

    public static function montant(SortieArgent $s): string
    {
        return $s->montant ? ($s->source === 'solde' && ! $s->categorie ? 'environ ' : '').FraisPaiement::f($s->montant) : 'montant inconnu';
    }

    private static function champs(?SortieArgent $s): array
    {
        return [
            TextInput::make('montant')->label('Montant exact')->numeric()->minValue(1)->maxValue(999999999)->suffix('FCFA')->default($s?->montant)
                ->hidden((bool) ($s?->reference && $s->montant))->required(fn (Get $get) => $get('categorie') !== 'ignore'),
            Select::make('categorie')->label('À quoi a servi cet argent ?')->options($s ? SortieArgent::CATEGORIES : collect(SortieArgent::CATEGORIES)->except('ignore')->all())
                ->default($s?->categorie)->required()->live()->native(false),
            CheckboxList::make('clients')->label('Clients remboursés')->bulkToggleable()->searchable()
                ->visible(fn (Get $get) => $get('categorie') === 'remboursement')->required()
                ->options(fn () => ClasserSortie::clients()->mapWithKeys(fn (Reservation $r) => [$r->id => ($r->user?->name ?? 'Client supprimé').' · '.$r->ref.' · '.FraisPaiement::f((int) $r->montant).($r->rembourse_at ? ' (déjà noté remboursé)' : '')])->all())
                ->helperText('Cochez seulement ceux qui ont vraiment reçu leur argent : ils sortent de la liste « À rembourser ».'),
            TextInput::make('note')->label('Note')->maxLength(500)->default($s?->note)->required(fn (Get $get) => in_array($get('categorie'), ['autre', 'ignore'], true)),
        ];
    }

    private static function executer(callable $f): void
    {
        try {
            $s = $f();
            Notification::make()->success()->title('Enregistré : '.SortieArgent::CATEGORIES[$s->categorie])->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Rien n’a été enregistré')->body(collect($e->errors())->flatten()->first())->persistent()->send();
        }
    }
}
