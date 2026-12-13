<?php

namespace App\Filament\Concerns;

use App\Models\User;
use App\Models\Vehicule;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;
use Illuminate\Validation\ValidationException;

/** Outils partagés par les écrans « Voyages de groupe » et « Transport régulier ». */
trait GereDossiersTransport
{
    /** Lance une étape ; une règle non respectée devient un message clair au lieu d'une erreur. */
    protected static function essayer(Action $action, \Closure $etape, string $succes): void
    {
        try {
            $etape();
            Notification::make()->success()->title($succes)->send();
        } catch (ValidationException $e) {
            Notification::make()->danger()->title('Impossible')->body(implode(' ', $e->validator->errors()->all()))->persistent()->send();
            $action->halt();
        }
    }

    /** Champ « véhicules et chauffeurs » (une ligne par véhicule). $etat(Vehicule|User) renvoie un libellé de disponibilité. */
    protected static function champAffectations(\Closure $etatVehicule, \Closure $etatChauffeur, string $aideNote): Repeater
    {
        return Repeater::make('affectations')->label('Véhicules et chauffeurs')
            ->schema([
                Select::make('vehicule_id')->label('Véhicule')->searchable()
                    ->options(fn () => Vehicule::query()->where('actif', true)->orderBy('nom')->get()
                        ->mapWithKeys(fn (Vehicule $v) => [$v->id => $v->nom.' · '.$v->capacite.' pl.'.$etatVehicule($v)])->all()),
                Select::make('conducteur_id')->label('Chauffeur')->searchable()
                    ->options(fn () => User::query()->where('role', 'conducteur')->where('actif', true)->orderBy('name')->get()
                        ->mapWithKeys(fn (User $u) => [$u->id => $u->name.$etatChauffeur($u)])->all()),
                TextInput::make('note')->label('Circuit / remarque')->maxLength(150)->placeholder($aideNote),
            ])
            ->columns(3)->defaultItems(1)->addActionLabel('Ajouter un véhicule')->reorderable(false);
    }

    /** @param array<string, ?string> $lignes */
    protected static function tableau(array $lignes): HtmlString
    {
        $html = '';
        foreach ($lignes as $k => $v) {
            if ($v === null || $v === '') {
                continue;
            }
            $html .= '<tr><th style="text-align:left;padding:4px 12px 4px 0;color:#6b7280;font-weight:500;vertical-align:top">'.e($k).'</th><td style="padding:4px 0">'.nl2br(e($v)).'</td></tr>';
        }

        return new HtmlString('<table style="width:100%;font-size:14px">'.$html.'</table>');
    }

    protected static function fcfa(?int $v): ?string
    {
        return $v ? number_format($v, 0, ',', ' ').' FCFA' : null;
    }
}
