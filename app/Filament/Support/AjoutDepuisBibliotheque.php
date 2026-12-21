<?php

namespace App\Filament\Support;

use App\Actions\Itineraires\CreerDepartDepuisItineraire;
use App\Models\Evenement;
use App\Models\Itineraire;
use App\Models\Vehicule;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Carbon;

/**
 * « Ajouter depuis la bibliothèque » : on coche les itinéraires déjà enregistrés, on donne l'heure du premier arrêt,
 * et un départ est créé pour chacun avec ses arrêts, ses prix et ses écarts d'horaire. Aucune ressaisie.
 */
final class AjoutDepuisBibliotheque
{
    public static function action(callable $evenement): Action
    {
        return Action::make('depuisBibliotheque')
            ->label('Depuis la bibliothèque')
            ->icon('heroicon-o-rectangle-stack')
            ->color('primary')
            ->modalHeading('Ajouter des départs depuis la bibliothèque')
            ->modalDescription('Cochez les trajets à proposer pour cet événement. Arrêts, prix et points de rendez-vous sont repris tels quels ; vous pourrez modifier chaque départ ensuite.')
            ->modalSubmitActionLabel('Créer les départs')
            ->modalWidth('4xl')
            ->stickyModalFooter()
            ->schema(fn () => [
                CheckboxList::make('itineraires')->label('Itinéraires')->required()
                    ->options(fn () => self::itineraires()->mapWithKeys(fn (Itineraire $i) => [$i->id => $i->nom.' · '.$i->fourchettePrix()]))
                    ->descriptions(fn () => self::itineraires()->mapWithKeys(fn (Itineraire $i) => [$i->id => $i->parcours(8)
                        .($i->utilisations ? ' · utilisé '.$i->utilisations.' fois' : '')]))
                    ->disableOptionWhen(fn (string $value) => $evenement()->departs()->where('itineraire_id', $value)->exists())
                    ->searchable()->bulkToggleable()->columns(1)
                    ->noSearchResultsMessage('Aucun itinéraire ne correspond.')
                    ->helperText('Les itinéraires grisés sont déjà sur cet événement. La bibliothèque se remplit toute seule à chaque départ enregistré.'),
                Section::make('Horaires et véhicule')->compact()->columns(3)->schema([
                    DatePicker::make('jour')->label('Date du départ')->native(false)->displayFormat('D d/m/Y')->required()
                        ->default(fn () => $evenement()->debut_at?->format('Y-m-d')),
                    TimePicker::make('heure')->label('Heure au 1er arrêt')->seconds(false)->required()
                        ->default(fn () => $evenement()->debut_at?->copy()->subHours(2)->format('H:i'))
                        ->helperText('Les autres arrêts suivent avec les écarts enregistrés.'),
                    Select::make('retour_apres_min')->label('Retour')->options(\App\Models\Depart::RETOURS)->default(30)->selectablePlaceholder(false)->live(),
                    TimePicker::make('retour')->label('Heure du retour')->seconds(false)->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => ! (int) $get('retour_apres_min'))
                        ->helperText('Facultatif : départ du lieu de l’événement.'),
                    Select::make('vehicule_id')->label('Véhicule')->options(fn () => Vehicule::where('actif', true)->orderBy('nom')->pluck('nom', 'id'))
                        ->placeholder('À choisir plus tard'),
                    TextInput::make('places')->label('Places par départ')->numeric()->minValue(1)->default(30)
                        ->helperText('Ignoré si un véhicule est choisi (sa capacité).'),
                    Radio::make('statut')->label('Visible des clients')->options(['ouvert' => 'Oui, ouvert', 'ferme' => 'Non, fermé'])->default('ouvert')->inline(),
                ]),
            ])
            ->action(function (array $data, Action $action) use ($evenement) {
                $e = $evenement();
                $jour = substr((string) $data['jour'], 0, 10);
                $departAt = Carbon::parse($jour.' '.substr((string) $data['heure'], 0, 5));
                $retourAt = filled($data['retour'] ?? null) ? Carbon::parse(($e->fin_at ?? $e->debut_at ?? $departAt)->format('Y-m-d').' '.substr((string) $data['retour'], 0, 5)) : null;
                if ($retourAt && $retourAt->lte($departAt)) {
                    $retourAt->addDay();   // retour après minuit
                }

                $creer = app(CreerDepartDepuisItineraire::class);
                $n = 0;
                foreach (Itineraire::actifs()->whereIn('id', (array) $data['itineraires'])->get() as $i) {
                    if ($e->departs()->where('itineraire_id', $i->id)->exists()) {
                        continue;
                    }
                    $creer->handle($i, $e, [
                        'depart_at' => $departAt, 'retour_at' => $retourAt, 'retour_apres_min' => (int) ($data['retour_apres_min'] ?? 0), 'vehicule_id' => $data['vehicule_id'] ?? null,
                        'places' => (int) ($data['places'] ?? 30), 'statut' => $data['statut'] ?? 'ouvert',
                    ]);
                    $n++;
                }

                Notification::make()->success()->title($n.' départ'.($n > 1 ? 's' : '').' créé'.($n > 1 ? 's' : ''))
                    ->body($n ? 'Vérifiez le véhicule et les places de chaque départ si besoin.' : 'Ces itinéraires étaient déjà sur l’événement.')->send();
            });
    }

    /** @return \Illuminate\Support\Collection<int, Itineraire> */
    private static function itineraires()
    {
        return once(fn () => Itineraire::actifs()->with('arrets.zone')->orderByDesc('dernier_usage_at')->orderBy('nom')->get());
    }
}
