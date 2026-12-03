<?php

namespace App\Filament\Support;

use App\Actions\Evenements\ImporterDeparts;
use App\Filament\Resources\Evenements\EvenementResource;
use App\Models\Evenement;
use App\Models\Vehicule;
use App\Support\ExtractionDeparts;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\ViewField;
use Filament\Actions\Action as LienNotification;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Bouton « Importer depuis un PDF / une affiche ».
 * Le document est lu DANS LE NAVIGATEUR (OCR Tesseract.js pour les images, pdf.js pour les PDF) et remplit le formulaire ;
 * l'administrateur vérifie puis valide. Tout est créé en brouillon (événement) / fermé (départs), modifiable ensuite.
 */
final class ImportDocument
{
    public static function action(?Evenement $pour = null): Action
    {
        return Action::make('importer')
            ->label($pour ? 'Importer zones et arrêts' : 'Importer depuis un PDF / une affiche')
            ->icon('heroicon-o-document-arrow-up')
            ->color('gray')
            ->modalHeading($pour ? 'Remplir les départs de « '.$pour->titre.' »' : 'Créer un événement depuis une affiche ou un PDF')
            ->modalDescription('Chaque zone de ramassage (commune) devient un départ, avec ses arrêts dans l’ordre. Tout est créé en brouillon : vous pourrez tout modifier ensuite.')
            ->modalSubmitActionLabel('Lire et préparer')
            ->modalWidth('3xl')
            ->stickyModalFooter()
            ->schema([
                ViewField::make('lecteur')->hiddenLabel()->view('filament.import-lecteur')->dehydrated(false),
                Section::make('Événement')->columns(2)->compact()->visible(! $pour)->schema([
                    TextInput::make('titre')->label('Titre')->maxLength(150)->columnSpanFull(),
                    DatePicker::make('jour')->label('Date')->native(false)->displayFormat('d/m/Y'),
                    TimePicker::make('heure')->label('Heure de début')->seconds(false),
                    TextInput::make('lieu')->label('Lieu')->maxLength(150)->columnSpanFull(),
                ]),
                Textarea::make('texte')->label('Zones et arrêts (texte lu ou collé)')->rows(5)
                    ->placeholder("Abobo\nAbobo Gendarmerie, Terminus PK18 Agripac, Samaké\nCocody\nRiviera 2, Angré Pétro Ivoire"),
                Section::make('Valeurs par défaut des départs')->columns(2)->compact()->schema([
                    TextInput::make('prix')->label('Prix par arrêt')->numeric()->minValue(0)->suffix('FCFA')->required()
                        ->helperText('Modifiable ensuite arrêt par arrêt.'),
                    TextInput::make('places')->label('Places par départ')->numeric()->minValue(1)->default(30)->required(),
                    TextInput::make('avance_min')->label('Départ du 1er arrêt (minutes avant le début)')->numeric()->minValue(0)->default(120)->required(),
                    TextInput::make('intervalle_min')->label('Minutes entre deux arrêts')->numeric()->minValue(0)->default(10)->required(),
                    TextInput::make('retour_apres_h')->label('Retour (heures après le début)')->numeric()->minValue(1)->maxValue(24),
                    Select::make('vehicule_id')->label('Véhicule')->options(fn () => Vehicule::where('actif', true)->pluck('nom', 'id')),
                ]),
            ])
            ->action(function (array $data, Action $action, $livewire) use ($pour) {
                $affiche = self::affiche($livewire);
                $docs = filled($data['texte'] ?? null) ? ExtractionDeparts::depuisTexte((string) $data['texte']) : [];
                $docs = self::completer($docs, $data);

                if (! $docs || ! collect($docs)->contains(fn ($d) => $d['zones'] || (! $pour && filled($d['titre']) && filled($d['date'])))) {
                    Notification::make()->title('Rien à importer')
                        ->body('Indiquez le titre et la date de l’événement, ou des communes (Abobo, Cocody…) suivies de leurs arrêts.')->warning()->persistent()->send();
                    $action->halt();

                    return null;
                }

                $import = app(ImporterDeparts::class);
                $resultats = [];
                foreach ($pour ? [self::meilleur($docs, $pour)] : $docs as $doc) {
                    $r = $import->handle($doc, $pour, $data);
                    if ($affiche && ! $r['evenement']->image_path) {
                        $r['evenement']->update(['image_path' => $affiche]);
                    }
                    $resultats[] = $r;
                }

                $notif = Notification::make()->title('Import terminé')->success()->persistent()
                    ->body(collect($resultats)->map(fn ($r) => '« '.$r['evenement']->titre.' » : '.$r['crees'].' départ(s) créé(s)'.($r['ignores'] ? ', '.$r['ignores'].' déjà présent(s)' : ''))->implode("\n")
                        ."\nTout est en brouillon : vérifiez, modifiez, puis ouvrez les départs.")
                    ->actions(collect($resultats)->take(6)->map(fn ($r) => LienNotification::make('e'.$r['evenement']->id)->label('Modifier « '.Str::limit($r['evenement']->titre, 24).' »')
                        ->url(EvenementResource::getUrl('edit', ['record' => $r['evenement']])))->all());
                $notif->send();

                // Un seul événement : on ouvre directement sa fiche pour le modifier.
                return count($resultats) === 1 ? redirect(EvenementResource::getUrl('edit', ['record' => $resultats[0]['evenement']])) : null;
            });
    }

    /** Champs saisis (titre, date, heure, lieu) : ils complètent ou corrigent ce qui a été lu. */
    private static function completer(array $docs, array $data): array
    {
        $date = filled($data['jour'] ?? null) ? substr((string) $data['jour'], 0, 10).' '.(filled($data['heure'] ?? null) ? substr((string) $data['heure'], 0, 5) : '20:00') : null;
        $saisie = array_filter(['titre' => $data['titre'] ?? null, 'date' => $date, 'lieu' => $data['lieu'] ?? null], 'filled');
        if (! $saisie) {
            return $docs;
        }
        if (! $docs) {
            return [['titre' => null, 'date' => null, 'lieu' => null, 'description' => null, 'zones' => [], ...$saisie]];
        }
        if (count($docs) === 1) {
            $docs[0] = [...$docs[0], ...$saisie];
        }

        return $docs;
    }

    /** Affiche envoyée par le lecteur : ré-encodée (supprime GPS et données cachées) dans les images publiques. */
    private static function affiche($livewire): ?string
    {
        $f = $livewire->affiche ?? null;
        if (! $f instanceof TemporaryUploadedFile) {
            return null;
        }
        try {
            $img = @imagecreatefromstring((string) file_get_contents($f->getRealPath()));
            if (! $img) {
                return null;
            }
            if (imagesx($img) > 1400) {
                $img = imagescale($img, 1400) ?: $img;
            }
            $nom = 'evenements/affiche-'.Str::random(20).'.jpg';
            ob_start();
            imagejpeg($img, null, 85);
            Storage::disk('public')->put($nom, (string) ob_get_clean());

            return $nom;
        } finally {
            $f->delete();
            $livewire->affiche = null;
        }
    }

    private static function meilleur(array $docs, Evenement $e): array
    {
        $t = Str::lower(Str::ascii($e->titre));

        return collect($docs)->first(fn ($d) => $d['titre'] && (str_contains($t, Str::lower(Str::ascii($d['titre']))) || str_contains(Str::lower(Str::ascii($d['titre'])), $t)))
            ?? collect($docs)->first(fn ($d) => $d['date'] && $e->debut_at && substr($d['date'], 0, 10) === $e->debut_at->toDateString())
            ?? $docs[0];
    }
}
