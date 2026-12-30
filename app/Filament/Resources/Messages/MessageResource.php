<?php

namespace App\Filament\Resources\Messages;

use App\Actions\Messages\CreerEvenementBrouillon;
use App\Actions\Messages\RepondreMessage;
use App\Filament\Resources\Evenements\EvenementResource;
use App\Filament\Resources\Messages\Pages\ManageMessages;
use App\Mail\ReponseMessage;
use App\Models\Message;
use App\Support\DemandeTransport;
use App\Support\ExempleEmail;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use App\Filament\Support\Dates;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class MessageResource extends Resource
{
    protected static ?string $model = Message::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-inbox';

    protected static ?string $navigationLabel = 'Messages & demandes';

    protected static ?string $modelLabel = 'message';

    protected static ?string $pluralModelLabel = 'messages';

    protected static string|\UnitEnum|null $navigationGroup = 'Plateforme';

    protected static ?int $navigationSort = 1;

    public const STATUTS = [
        'nouveau' => 'Nouveau',
        'en_cours' => 'En cours',
        'traite' => 'Traité',
        'refuse' => 'Refusé',
    ];

    public static function getNavigationBadge(): ?string
    {
        $n = Message::where('statut', 'nouveau')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Message reçu')
                ->columns(2)
                ->schema([
                    TextEntry::make('type')->label('Type')->formatStateUsing(fn ($state) => $state === 'organisateur' ? 'Demande organisateur' : 'Contact'),
                    TextEntry::make('created_at')->label('Reçu le')->dateTime('d/m/Y H:i'),
                    TextEntry::make('a_demander')->label('Il manque pour le devis')->columnSpanFull()->color('warning')->listWithLineBreaks()->bulleted()
                        ->state(fn (?Message $record) => $record ? array_values(DemandeTransport::manquants($record)) : [])
                        ->helperText('Fermez cette fenêtre, puis touchez « Demander les infos » : le message est déjà écrit.')
                        ->visible(fn (?Message $record) => $record && DemandeTransport::ouverte($record) && DemandeTransport::manquants($record)),
                    TextEntry::make('nom'),
                    TextEntry::make('organisation')->placeholder('—'),
                    TextEntry::make('email')->label('E-mail')->copyable(),
                    TextEntry::make('tel')->label('Téléphone')->placeholder('—')->copyable(),
                    TextEntry::make('evenement')->label('Événement')->placeholder('—')->visible(fn (?Message $record) => $record?->estOrganisateur()),
                    TextEntry::make('type_evenement')->label('Type d’événement')->formatStateUsing(fn (?string $state) => DemandeTransport::TYPES[$state] ?? $state)->placeholder('—')->visible(fn (?Message $record) => $record?->estOrganisateur()),
                    TextEntry::make('date_evenement')->label('Date')->date('d/m/Y')->placeholder('—')->visible(fn (?Message $record) => $record?->estOrganisateur()),
                    TextEntry::make('lieu')->placeholder('—')->visible(fn (?Message $record) => $record?->estOrganisateur()),
                    TextEntry::make('type_trajet')->label('Type de trajet')->formatStateUsing(fn (?string $state) => ['aller_retour' => 'Aller et retour', 'aller_simple' => 'Aller seulement', 'a_definir' => 'À définir'][$state] ?? '—')->visible(fn (?Message $record) => $record?->estOrganisateur()),
                    TextEntry::make('horaires')->label('Horaires')->state(fn (?Message $record) => $record ? DemandeTransport::horaires($record) : null)->placeholder('—')->visible(fn (?Message $record) => $record?->estOrganisateur()),
                    TextEntry::make('points_ramassage')->label('Points de ramassage')->placeholder('—')->extraAttributes(['style' => 'white-space:pre-line'])->visible(fn (?Message $record) => $record?->estOrganisateur() && ! $record->cotatrans_gere),
                    TextEntry::make('quartiers')->label('Ramassage : le client laisse CotaTrans gérer')->color('warning')->extraAttributes(['style' => 'white-space:pre-line'])
                        ->helperText('Proposez-lui les points, les arrêts et les heures dans votre réponse.')->visible(fn (?Message $record) => (bool) $record?->cotatrans_gere),
                    TextEntry::make('budget')->label('Budget indicatif')->formatStateUsing(fn ($state) => $state ? number_format((int) $state, 0, ',', ' ').' FCFA' : '—')->visible(fn (?Message $record) => $record?->estOrganisateur()),
                    TextEntry::make('participants')->label('Participants')->placeholder('—')->visible(fn (?Message $record) => $record?->estOrganisateur()),
                    TextEntry::make('sujet')->placeholder('—')->visible(fn (?Message $record) => ! $record?->estOrganisateur()),
                    TextEntry::make('deroulement')->label('Déroulement')->placeholder('—')->columnSpanFull()->extraAttributes(['style' => 'white-space:pre-line'])->visible(fn (?Message $record) => $record?->estOrganisateur()),
                    TextEntry::make('message')->placeholder('—')->columnSpanFull(),
                ])
                ->columnSpanFull(),
            Section::make('Échanges')
                ->visible(fn (?Message $record) => filled($record?->reponses))
                ->schema([
                    TextEntry::make('historique')->hiddenLabel()->html()
                        ->state(fn (?Message $record) => collect($record?->reponses ?? [])->reverse()->map(fn ($r) => '<div style="padding:10px 0;border-bottom:1px solid rgba(0,0,0,.07)"><b>'.e($r['sujet']).'</b><br><small style="opacity:.7">'.e(\Illuminate\Support\Carbon::parse($r['le'])->format('d/m/Y H:i')).($r['par'] ? ' · '.e($r['par']) : '').'</small><div style="margin-top:6px;white-space:pre-line">'.e($r['texte']).'</div></div>')->implode('')),
                ])
                ->columnSpanFull(),
            Section::make('Suivi')
                ->schema([
                    Select::make('statut')->options(self::STATUTS)->required(),
                    Select::make('ouverture')->label('Qui réserve les places ?')->options(DemandeTransport::OUVERTURES)->placeholder('Selon le type d’événement')
                        ->helperText('« Un seul groupe » : pas d’événement à créer, répondez avec un prix. Les autres choix affichent « Créer l’événement ».')->visible(fn (?Message $record) => $record?->estOrganisateur()),
                    Textarea::make('note_interne')->label('Note interne')->rows(3)
                        ->helperText('Visible uniquement par l’équipe (négociation, prix proposé…).'),
                ])
                ->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('statut')->badge()
                    ->formatStateUsing(fn (string $state) => self::STATUTS[$state] ?? $state)
                    ->color(fn (string $state) => match ($state) {
                        'nouveau' => 'warning', 'en_cours' => 'info', 'traite' => 'success', default => 'gray'
                    })
                    ->description(fn (Message $record) => $record->complete_at ? 'Complétée par le client' : (DemandeTransport::ouverte($record) && DemandeTransport::manquants($record) ? 'Infos à demander' : null)),
                TextColumn::make('type')->badge()
                    ->formatStateUsing(fn (string $state) => $state === 'organisateur' ? 'Organisateur' : 'Contact')
                    ->color(fn (string $state) => $state === 'organisateur' ? 'primary' : 'gray'),
                TextColumn::make('nom')->searchable()->description(fn (Message $record) => $record->email),
                TextColumn::make('objet')->label('Objet')
                    ->state(fn (Message $record) => $record->estOrganisateur() ? $record->evenement : $record->sujet)
                    ->description(fn (Message $record) => $record->estOrganisateur()
                        ? trim(($record->date_evenement?->format('d/m/Y') ?? '').' '.($record->lieu ?? ''))
                        : null)
                    ->wrap(),
                TextColumn::make('repondu_at')->label('Réponse')->since()->placeholder('Pas encore')
                    ->color(fn ($state) => $state ? 'success' : 'warning'),
                TextColumn::make('created_at')->label('Reçu')->since()->sortable(),
            ])
            ->recordUrl(null)
            ->filters([
                Dates::filtrePeriode(),
                SelectFilter::make('type')->options(['organisateur' => 'Organisateurs', 'contact' => 'Contact']),
                SelectFilter::make('statut')->options(self::STATUTS),
            ])
            ->recordActions([
                self::actionInfos(),
                self::actionRepondre(),
                self::actionBrouillon(),
                ActionGroup::make([
                    EditAction::make()->label('Ouvrir / statut')
                        ->mutateRecordDataUsing(function (array $data, Message $record) {
                            if ($record->statut === 'nouveau') {
                                $record->update(['statut' => 'en_cours']);
                                $data['statut'] = 'en_cours';
                            }

                            return $data;
                        }),
                    Action::make('infosWhatsapp')->label('Demander sur WhatsApp')->icon('heroicon-o-chat-bubble-left-right')->color('success')
                        ->visible(fn (Message $record) => DemandeTransport::ouverte($record) && DemandeTransport::manquants($record) && DemandeTransport::whatsapp($record))
                        ->url(fn (Message $record) => DemandeTransport::whatsapp($record), shouldOpenInNewTab: true),
                    DeleteAction::make(),
                ])->tooltip('Plus d’actions'),
            ]);
    }

    /** Demande au client ce qui manque pour le devis : e-mail déjà écrit, avec son lien « Compléter ma demande ». */
    public static function actionInfos(): Action
    {
        return Action::make('infos')->label('Demander les infos')->icon('heroicon-o-question-mark-circle')->color('warning')
            ->visible(fn (Message $record) => DemandeTransport::ouverte($record) && DemandeTransport::manquants($record) !== [])
            ->modalHeading(fn (Message $record) => 'Demander les infos à '.$record->nom)
            ->modalDescription(fn (Message $record) => 'Part à '.$record->email.', avec un bouton « Compléter ma demande ». Ses réponses arrivent ici, et vous êtes prévenu par e-mail.')
            ->modalSubmitActionLabel('Envoyer l’e-mail')
            ->modalWidth('2xl')
            ->fillForm(fn (Message $record) => ['sujet' => 'Votre transport « '.str($record->objet())->limit(80).' » : il nous manque quelques infos', 'texte' => DemandeTransport::texteInfos($record)])
            ->schema([
                TextInput::make('sujet')->label('Objet')->required()->maxLength(150),
                Textarea::make('texte')->label('Message')->required()->rows(16)->maxLength(5000),
            ])
            ->extraModalFooterActions(ExempleEmail::bouton())
            ->action(function (array $data, Message $record, RepondreMessage $repondre, Action $action, array $arguments) {
                if ($arguments['exemple'] ?? false) {
                    return ExempleEmail::ou($action, $arguments, fn () => new ReponseMessage($record, $data['sujet'], $data['texte'], true), fn () => null);
                }
                try {
                    $repondre->handle($record, $data['sujet'], $data['texte'], 'en_cours', Auth::user(), completer: true);
                    Notification::make()->title('Questions envoyées à '.$record->email)->success()->send();
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()->title('L’e-mail n’a pas pu partir')->body('Envoyez les questions par WhatsApp avec le menu « … », ou vérifiez les réglages e-mail.')->danger()->send();
                }
            });
    }

    public static function actionRepondre(): Action
    {
        return Action::make('repondre')->label('Répondre')->icon('heroicon-o-paper-airplane')->color('primary')
            ->modalHeading(fn (Message $record) => 'Répondre à '.$record->nom)
            ->modalDescription(fn (Message $record) => $record->email.' · la réponse part par e-mail et reste dans l’historique.')
            ->modalSubmitActionLabel('Envoyer la réponse')
            ->modalWidth('2xl')
            ->fillForm(fn (Message $record) => [
                'sujet' => 'Re : '.$record->objet(),
                'texte' => RepondreMessage::modele($record),
                'statut' => $record->statut === 'nouveau' ? 'en_cours' : $record->statut,
            ])
            ->schema([
                TextInput::make('sujet')->label('Objet')->required()->maxLength(150),
                Textarea::make('texte')->label('Message')->required()->rows(12)->maxLength(5000),
                Select::make('statut')->label('Statut après envoi')->options(self::STATUTS)->required(),
            ])
            ->extraModalFooterActions(ExempleEmail::bouton())
            ->action(function (array $data, Message $record, RepondreMessage $repondre, Action $action, array $arguments) {
                if ($arguments['exemple'] ?? false) {
                    return ExempleEmail::ou($action, $arguments, fn () => new ReponseMessage($record, $data['sujet'], $data['texte']), fn () => null);
                }
                try {
                    $repondre->handle($record, $data['sujet'], $data['texte'], $data['statut'], Auth::user());
                    Notification::make()->title('Réponse envoyée à '.$record->email)->success()->send();
                } catch (\Throwable $e) {
                    report($e);
                    Notification::make()->title('L’e-mail n’a pas pu partir')->body('Vérifie les réglages e-mail puis réessaie.')->danger()->send();
                }
            });
    }

    public static function actionBrouillon(): Action
    {
        return Action::make('brouillon')
            ->label(fn (Message $record) => $record->evenement_id ? 'Voir l’événement' : 'Créer l’événement')
            ->icon(fn (Message $record) => $record->evenement_id ? 'heroicon-o-arrow-top-right-on-square' : 'heroicon-o-document-plus')
            ->color('info')
            // Sortie privée d'un seul groupe : un prix suffit, pas d'événement.
            ->visible(fn (Message $record) => $record->evenement_id || ! $record->estOrganisateur() || ! DemandeTransport::estPrive($record))
            ->requiresConfirmation(fn (Message $record) => ! $record->evenement_id)
            ->modalHeading('Créer l’événement en brouillon ?')
            ->modalDescription(fn (Message $record) => 'Un brouillon '.($record->ouverture === 'prive' ? 'privé (réservation avec un lien) ' : '').'est rempli avec la demande : nom, date, lieu, description'.($record->points_ramassage || $record->cotatrans_gere ? ', départ, arrêts et heures' : '').'. Il vous reste l’affiche, les prix et la publication. Rien n’est visible sur le site avant.')
            ->modalSubmitActionLabel('Créer le brouillon')
            ->action(function (Message $record, CreerEvenementBrouillon $creer, Component $livewire) {
                $existait = (bool) $record->evenement_id;
                $evt = $creer->handle($record);
                if (! $existait) {
                    Notification::make()->title('Brouillon créé : '.$evt->titre)->body(self::resteAFaire($record->fresh(), $evt))->success()->persistent()->send();
                }
                $livewire->redirect(EvenementResource::getUrl('edit', ['record' => $evt]));
            });
    }

    /** Ce que l'équipe doit encore faire sur le brouillon, d'après ce qui a pu être rempli. */
    private static function resteAFaire(Message $m, \App\Models\Evenement $evt): string
    {
        $depart = $evt->departs()->withCount('tarifs')->first();
        if (! $depart) {
            return 'Aucun point de ramassage reconnu dans la demande : ajoutez un départ, puis publiez.';
        }

        return 'Départ rempli avec '.$depart->tarifs_count.' point'.($depart->tarifs_count > 1 ? 's' : '').' de ramassage'.($m->cotatrans_gere ? ', à vérifier : c’est une proposition d’après les quartiers du client' : '').'. '
            .($m->participants > $depart->places_total ? $m->participants.' personnes attendues : prévoyez plusieurs véhicules. ' : '')
            .'Mettez les prix, passez le départ à « Ouvert », puis publiez.';
    }

    public static function getPages(): array
    {
        return ['index' => ManageMessages::route('/')];
    }
}
