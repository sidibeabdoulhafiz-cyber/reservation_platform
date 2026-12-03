<?php

namespace App\Filament\Support;

use App\Actions\Evenements\ImporterDeparts;
use App\Models\Evenement;
use App\Models\Vehicule;
use App\Support\ExtractionDeparts;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/** Bouton « Importer depuis un PDF / une affiche » : lit le document et prépare les départs et arrêts. */
final class ImportDocument
{
    public static function action(?Evenement $pour = null): Action
    {
        return Action::make('importer')
            ->label($pour ? 'Importer zones et arrêts' : 'Importer depuis un PDF / une affiche')
            ->icon('heroicon-o-document-arrow-up')
            ->color('gray')
            ->modalHeading($pour ? 'Remplir les départs de « '.$pour->titre.' »' : 'Créer événements, départs et arrêts depuis un document')
            ->modalDescription('Chaque zone de ramassage (commune) devient un départ, avec ses arrêts dans l’ordre. Tout est créé FERMÉ : vérifiez les prix et les heures, puis ouvrez chaque départ.')
            ->modalSubmitActionLabel('Lire et préparer')
            ->stickyModalFooter()
            ->schema([
                FileUpload::make('fichier')->label('PDF ou image (affiche, capture du tableau)')
                    ->disk('local')->directory('imports')->visibility('private')->maxSize(10240)
                    ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png', 'image/webp'])
                    ->helperText(ExtractionDeparts::iaDisponible()
                        ? 'Lecture automatique par l’IA activée (PDF et images).'
                        : 'Les PDF sont lus automatiquement si le serveur le permet. Pour les images, ajoutez la clé IA (voir le guide) ou collez le texte ci-dessous.'),
                Textarea::make('texte')->label('… ou collez le texte du document')->rows(6)
                    ->placeholder("Himra\nsam. 26 déc. 2026, 14h00\nAbobo\nAbobo Gendarmerie, Terminus PK18 Agripac, Samaké\nCocody\nRiviera 2, Angré Pétro Ivoire"),
                Section::make('Valeurs par défaut (modifiables ensuite départ par départ)')->columns(2)->schema([
                    TextInput::make('prix')->label('Prix par arrêt')->numeric()->minValue(0)->suffix('FCFA')->required()
                        ->helperText('Un arrêt qui a déjà un prix par défaut garde le sien.'),
                    TextInput::make('places')->label('Places par départ')->numeric()->minValue(1)->default(30)->required(),
                    TextInput::make('avance_min')->label('Départ du 1er arrêt, avant le début (minutes)')->numeric()->minValue(0)->default(120)->required(),
                    TextInput::make('intervalle_min')->label('Minutes entre deux arrêts')->numeric()->minValue(0)->default(10)->required(),
                    TextInput::make('retour_apres_h')->label('Retour, heures après le début (vide = non précisé)')->numeric()->minValue(1)->maxValue(24),
                    Select::make('vehicule_id')->label('Véhicule (facultatif)')->options(fn () => Vehicule::where('actif', true)->pluck('nom', 'id')),
                ]),
            ])
            ->action(function (array $data, Action $action) use ($pour) {
                $affiche = null;
                try {
                    $docs = self::lire($data);
                    if (! $pour && ! empty($data['fichier']) && str_starts_with((string) mime_content_type(Storage::disk('local')->path($data['fichier'])), 'image/')) {
                        $affiche = self::copierAffiche(Storage::disk('local')->path($data['fichier']));
                    }
                } catch (RuntimeException $e) {
                    Notification::make()->title('Lecture impossible')->body($e->getMessage())->danger()->persistent()->send();
                    $action->halt();

                    return;
                } finally {
                    if (! empty($data['fichier'])) {
                        Storage::disk('local')->delete($data['fichier']);   // le document n'est pas conservé
                    }
                }

                // Une affiche sans zones crée quand même l'événement (titre, date, lieu lus sur l'affiche).
                if (! $pour && $affiche && $docs && collect($docs)->every(fn ($d) => ! $d['zones'])) {
                    $r = app(ImporterDeparts::class)->handle($docs[0], null, $data);
                    if (! $r['evenement']->image_path) {
                        $r['evenement']->update(['image_path' => $affiche]);
                    }
                    Notification::make()->title('Événement préparé depuis l’affiche')
                        ->body('« '.$r['evenement']->titre.' » est en brouillon. Vérifiez la date et le lieu, puis ajoutez les départs.')->success()->persistent()->send();

                    return redirect(\App\Filament\Resources\Evenements\EvenementResource::getUrl('edit', ['record' => $r['evenement']]));
                }

                if (! $docs) {
                    Notification::make()->title('Aucune zone de ramassage trouvée')
                        ->body('Vérifiez que le document liste des communes (Abobo, Cocody…) suivies de leurs arrêts.')->warning()->persistent()->send();
                    $action->halt();

                    return;
                }

                $import = app(ImporterDeparts::class);
                $lignes = [];
                foreach ($pour ? [self::meilleur($docs, $pour)] : $docs as $doc) {
                    $r = $import->handle($doc, $pour, $data);
                    if ($affiche && count($docs) === 1 && ! $r['evenement']->image_path) {
                        $r['evenement']->update(['image_path' => $affiche]);
                    }
                    $lignes[] = '« '.$r['evenement']->titre.' » : '.$r['crees'].' départ(s) créé(s)'.($r['ignores'] ? ', '.$r['ignores'].' déjà présent(s)' : '');
                }

                Notification::make()->title('Import terminé')->body(implode("\n", $lignes)."\nLes départs sont fermés : vérifiez-les puis ouvrez-les.")->success()->persistent()->send();
            });
    }

    /** Copie l'image en la ré-encodant (supprime les données cachées : GPS, appareil…) dans les affiches publiques. */
    private static function copierAffiche(string $chemin): ?string
    {
        $img = @imagecreatefromstring((string) file_get_contents($chemin));
        if (! $img) {
            return null;
        }
        $l = imagesx($img);
        if ($l > 1400) {
            $img = imagescale($img, 1400) ?: $img;
        }
        $nom = 'evenements/affiche-'.Str::random(20).'.jpg';
        ob_start();
        imagejpeg($img, null, 85);
        Storage::disk('public')->put($nom, (string) ob_get_clean());

        return $nom;
    }

    private static function lire(array $data): array
    {
        if (! empty($data['fichier'])) {
            $chemin = Storage::disk('local')->path($data['fichier']);
            $mime = (string) (mime_content_type($chemin) ?: '');
            if (! in_array($mime, ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'], true)) {
                throw new RuntimeException('Type de fichier non accepté.');
            }

            return ExtractionDeparts::depuisFichier($chemin, $mime);
        }
        if (filled($data['texte'] ?? null)) {
            return ExtractionDeparts::depuisTexte((string) $data['texte']);
        }
        throw new RuntimeException('Ajoutez un fichier ou collez le texte du document.');
    }

    /** Pour un événement donné : la partie du document qui le concerne (titre proche), sinon la première. */
    private static function meilleur(array $docs, Evenement $e): array
    {
        $t = Str::lower(Str::ascii($e->titre));

        return collect($docs)->first(fn ($d) => $d['titre'] && (str_contains($t, Str::lower(Str::ascii($d['titre']))) || str_contains(Str::lower(Str::ascii($d['titre'])), $t)))
            ?? collect($docs)->first(fn ($d) => $d['date'] && $e->debut_at && substr($d['date'], 0, 10) === $e->debut_at->toDateString())
            ?? $docs[0];
    }
}
