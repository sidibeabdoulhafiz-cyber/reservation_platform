<?php

namespace App\Filament\Support;

use App\Actions\Evenements\ImporterDeparts;
use App\Filament\Resources\Evenements\EvenementResource;
use App\Models\Evenement;
use App\Models\Vehicule;
use App\Support\ExtractionDeparts;
use App\Support\StructureImport;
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
    /**
     * @param  Evenement|null  $pour  événement existant (onglet Départs ou fiche) : seuls ses départs sont créés
     */
    public static function action(?Evenement $pour = null, bool $dansOnglet = false): Action
    {
        return Action::make('importer')
            ->label($pour ? ($dansOnglet ? 'Importer (image, PDF, texte)' : 'Importer des départs') : 'Importer depuis un PDF / une affiche')
            ->icon('heroicon-o-document-arrow-up')
            ->color('gray')
            ->modalHeading($pour ? 'Importer les départs de « '.$pour->titre.' »' : 'Créer un événement depuis une affiche ou un PDF')
            ->modalDescription('Image, capture, PDF ou texte collé : les départs, arrêts, prix et heures sont lus dans votre navigateur, puis affichés pour que vous corrigiez. Les départs sont créés fermés (invisibles des clients) et rejoignent la bibliothèque d’itinéraires.')
            ->modalSubmitActionLabel($pour ? 'Créer les départs' : 'Créer')
            ->modalWidth('6xl')
            ->stickyModalFooter()
            ->schema(fn () => [
                ...self::lecteur($pour ? 'departs' : 'evenement', $pour),
                Section::make('Événement')->columns(2)->compact()->visible(! $pour)->schema([
                    TextInput::make('titre')->label('Titre')->maxLength(150)->columnSpanFull(),
                    DatePicker::make('jour')->label('Date')->native(false)->displayFormat('d/m/Y'),
                    TimePicker::make('heure')->label('Heure de début')->seconds(false),
                    TextInput::make('lieu')->label('Lieu')->maxLength(150)->columnSpanFull(),
                ]),
                Section::make('Valeurs par défaut (seulement là où le document ne dit rien)')->columns(3)->compact()->schema([
                    TextInput::make('prix')->label('Prix d’un arrêt sans prix')->numeric()->minValue(0)->suffix('FCFA')
                        ->helperText('Sinon : le prix habituel de l’arrêt s’il est connu.'),
                    TextInput::make('avance_min')->label('1er arrêt : minutes avant le début')->numeric()->minValue(0)->default(120)->required()
                        ->helperText('Si l’heure n’est pas dans le document.'),
                    TextInput::make('intervalle_min')->label('Minutes entre deux arrêts')->numeric()->minValue(0)->default(10)->required(),
                    \Filament\Forms\Components\Select::make('retour_apres_min')->label('Retour')->options(\App\Models\Depart::RETOURS)->default(30)->selectablePlaceholder(false)->live(),
                    TextInput::make('retour_apres_h')->label('Retour (heures après le début)')->visible(fn (\Filament\Schemas\Components\Utilities\Get $get) => ! (int) $get('retour_apres_min'))->numeric()->minValue(1)->maxValue(24),
                    Select::make('vehicule_id')->label('Véhicule')->options(fn () => Vehicule::where('actif', true)->pluck('nom', 'id')),
                    TextInput::make('places')->label('Places par départ')->numeric()->minValue(1)->default(30)->required(),
                ]),
            ])
            ->action(function (array $data, Action $action, $livewire) use ($pour) {
                $affiche = $pour ? null : self::affiche($livewire);
                $docs = self::documents($data);
                $docs = self::completer($docs, $data);

                if (! $docs || ! collect($docs)->contains(fn ($d) => $d['zones'] || (! $pour && filled($d['titre']) && filled($d['date'])))) {
                    Notification::make()->title('Rien à importer')
                        ->body('Choisissez un document ou collez un texte, puis vérifiez l’aperçu : au moins un départ avec ses arrêts.')->warning()->persistent()->send();
                    $action->halt();

                    return null;
                }
                $choisis = $pour ? [self::meilleur($docs, $pour)] : $docs;
                if ($manque = self::sansPrix($choisis, $data)) {
                    Notification::make()->title('Prix manquants')
                        ->body('Ces arrêts n’ont pas de prix : '.$manque.'. Complétez-les dans l’aperçu ou indiquez un « prix d’un arrêt sans prix ».')->warning()->persistent()->send();
                    $action->halt();

                    return null;
                }

                $import = app(ImporterDeparts::class);
                $resultats = [];
                foreach ($choisis as $doc) {
                    $r = $import->handle($doc, $pour, $data);
                    if ($affiche && ! $r['evenement']->image_path) {
                        $r['evenement']->update(['image_path' => $affiche]);
                    }
                    $resultats[] = $r;
                }

                $notif = Notification::make()->title('Import terminé')->success()->persistent()
                    ->body(collect($resultats)->map(fn ($r) => '« '.$r['evenement']->titre.' » : '.$r['crees'].' départ(s) créé(s)'.($r['ignores'] ? ', '.$r['ignores'].' déjà présent(s)' : ''))->implode("\n")
                        ."\nLes départs sont fermés : vérifiez véhicule et places, puis ouvrez-les.");
                if (! $pour) {
                    $notif->actions(collect($resultats)->take(6)->map(fn ($r) => LienNotification::make('e'.$r['evenement']->id)->label('Modifier « '.Str::limit($r['evenement']->titre, 24).' »')
                        ->url(EvenementResource::getUrl('edit', ['record' => $r['evenement']])))->all());
                }
                $notif->send();

                // Création d'un seul événement : on ouvre directement sa fiche pour le modifier.
                return ! $pour && count($resultats) === 1 ? redirect(EvenementResource::getUrl('edit', ['record' => $resultats[0]['evenement']])) : null;
            });
    }

    /** Import dans la bibliothèque seulement (page Itinéraires) : aucun événement ni départ n'est créé. */
    public static function bibliotheque(): Action
    {
        return Action::make('importerBibliotheque')
            ->label('Importer (image, PDF, texte)')
            ->icon('heroicon-o-document-arrow-up')
            ->color('gray')
            ->modalHeading('Enregistrer des itinéraires depuis un document')
            ->modalDescription('Les trajets lus deviennent des itinéraires réutilisables. Ils seront proposés quand vous ajouterez des départs à un événement.')
            ->modalSubmitActionLabel('Enregistrer les itinéraires')
            ->modalWidth('6xl')
            ->stickyModalFooter()
            ->schema(fn () => [
                ...self::lecteur('bibliotheque', null),
                TextInput::make('prix')->label('Prix d’un arrêt sans prix')->numeric()->minValue(0)->suffix('FCFA'),
                TextInput::make('intervalle_min')->label('Minutes entre deux arrêts (si l’heure n’est pas lue)')->numeric()->minValue(0)->default(10),
            ])
            ->action(function (array $data, Action $action) {
                $docs = self::documents($data);
                $zones = collect($docs)->flatMap(fn ($d) => $d['zones']);
                if ($zones->isEmpty()) {
                    Notification::make()->title('Rien à enregistrer')->body('Aucun trajet avec des arrêts dans l’aperçu.')->warning()->send();
                    $action->halt();

                    return;
                }
                if ($manque = self::sansPrix($docs, $data)) {
                    Notification::make()->title('Prix manquants')->body('Ces arrêts n’ont pas de prix : '.$manque.'.')->warning()->persistent()->send();
                    $action->halt();

                    return;
                }
                $import = app(ImporterDeparts::class);
                $memo = app(\App\Actions\Itineraires\MemoriserItineraire::class);
                $avant = \App\Models\Itineraire::count();
                $prixDefaut = filled($data['prix'] ?? null) ? (int) $data['prix'] : null;
                $intervalle = max(0, (int) ($data['intervalle_min'] ?? 10));
                foreach ($zones as $z) {
                    $arrets = array_map(fn ($a) => is_array($a) ? $a : ['nom' => (string) $a, 'prix' => null, 'heure' => null, 'rdv' => null], $z['arrets']);
                    $premiere = \App\Actions\Itineraires\MemoriserItineraire::minutes($arrets[0]['heure'] ?? null);
                    $vus = [];
                    $lignes = collect();
                    foreach ($arrets as $i => $a) {
                        $zone = $import->zone($a['nom'], $a['prix'] ?? $prixDefaut);
                        if (isset($vus[$zone->id])) {
                            continue;
                        }
                        $vus[$zone->id] = true;
                        $m = \App\Actions\Itineraires\MemoriserItineraire::minutes($a['heure'] ?? null);
                        $lignes->push([
                            'zone_id' => $zone->id, 'prix' => (int) ($a['prix'] ?? ($zone->prix_defaut ?: $prixDefaut) ?? 0), 'point_rdv' => $a['rdv'] ?? null,
                            'decalage_min' => $premiere !== null && $m !== null ? ($m - $premiere + 1440) % 1440 : $i * $intervalle,
                            'principal' => $lignes->isEmpty(),
                        ]);
                    }
                    $memo->enregistrer($z['commune'], $lignes);
                }
                $nouveaux = \App\Models\Itineraire::count() - $avant;
                Notification::make()->success()->title($nouveaux.' itinéraire'.($nouveaux > 1 ? 's' : '').' enregistré'.($nouveaux > 1 ? 's' : ''))
                    ->body($zones->count() - $nouveaux > 0 ? ($zones->count() - $nouveaux).' existaient déjà à l’identique.' : null)->send();
            });
    }

    /** Lecteur (dans le navigateur) + champs cachés qu'il remplit : la structure corrigée et le texte lu. */
    private static function lecteur(string $mode, ?Evenement $pour): array
    {
        $itineraires = \App\Models\Itineraire::actifs()->with('arrets.zone')->orderByDesc('dernier_usage_at')->limit(300)->get();

        return [
            ViewField::make('lecteur')->hiddenLabel()->view('filament.import-departs')->dehydrated(false)
                ->viewData(['config' => [
                    'mode' => $mode,
                    'v' => @filemtime(public_path('js/cotatrans-departs.js')) ?: 1,
                    'zones' => \App\Models\Zone::query()->where('actif', true)->orderBy('nom')->get(['nom', 'prix_defaut'])
                        ->map(fn ($z) => ['nom' => $z->nom, 'prix' => (int) $z->prix_defaut ?: null])->values()->all(),
                    'itineraires' => $itineraires->map(fn ($i) => [
                        'id' => $i->id, 'nom' => $i->nom,
                        'arrets' => $i->arrets->map(fn ($a) => $a->zone?->nom)->filter()->values()->all(),
                        'details' => $i->arrets->map(fn ($a) => ['nom' => $a->zone?->nom, 'prix' => $a->prix, 'rdv' => $a->point_rdv])->values()->all(),
                    ])->values()->all(),
                    'evenement' => $pour ? ['titre' => $pour->titre, 'date' => $pour->debut_at?->format('Y-m-d')] : null,
                ]]),
            \Filament\Forms\Components\Hidden::make('structure'),
            \Filament\Forms\Components\Hidden::make('texte'),
        ];
    }

    /** Ce que l'administrateur a validé dans l'aperçu ; à défaut (ancien parcours, tests), le texte lu côté serveur. */
    private static function documents(array $data): array
    {
        $docs = filled($data['structure'] ?? null) ? StructureImport::lire((string) $data['structure']) : [];

        return $docs ?: (filled($data['texte'] ?? null) ? ExtractionDeparts::depuisTexte((string) $data['texte']) : []);
    }

    /** « Zoo, Mairie (+3) » : arrêts sans prix ni prix habituel connu, alors qu'aucun prix par défaut n'est donné. */
    private static function sansPrix(array $docs, array $data): ?string
    {
        if (filled($data['prix'] ?? null)) {
            return null;
        }
        $connus = \App\Models\Zone::query()->where('prix_defaut', '>', 0)->pluck('nom')->map(fn ($n) => ImporterDeparts::cle($n))->flip();
        $manque = collect($docs)->flatMap(fn ($d) => $d['zones'])->flatMap(fn ($z) => $z['arrets'])
            ->map(fn ($a) => is_array($a) ? $a : ['nom' => (string) $a, 'prix' => null])
            ->filter(fn ($a) => $a['prix'] === null && ! isset($connus[ImporterDeparts::cle($a['nom'])]))
            ->pluck('nom')->unique()->values();

        return $manque->isEmpty() ? null : $manque->take(6)->implode(', ').($manque->count() > 6 ? ' (+'.($manque->count() - 6).')' : '');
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
