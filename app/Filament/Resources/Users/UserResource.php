<?php

namespace App\Filament\Resources\Users;

use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Models\User;
use BackedEnum;
use App\Actions\Compte\SupprimerDonnees;
use App\Enums\PaiementStatus;
use App\Enums\UserRole;
use App\Models\Paiement;
use App\Support\Audit;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use App\Filament\Support\Dates;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Utilisateurs';

    protected static ?string $modelLabel = 'utilisateur';

    protected static ?string $pluralModelLabel = 'utilisateurs';

    protected static string|\UnitEnum|null $navigationGroup = 'Plateforme';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Nom')->required()->maxLength(255),
            TextInput::make('email')->label('E-mail')->email()->required()->unique(ignoreRecord: true),
            TextInput::make('tel')->label('Téléphone')->tel(),
            Select::make('role')->label('Rôle')
                ->options([
                    'client' => 'Client',
                    'controleur' => 'Contrôleur',
                    'conducteur' => 'Conducteur',
                    'admin' => 'Administrateur',
                ])
                ->default('client')->required()
                ->disabled(fn (?User $record) => $record?->is(auth()->user()) ?? false)
                ->helperText('Vous ne pouvez pas modifier votre propre rôle.'),
            Toggle::make('actif')->label('Compte actif')->default(true),
            TextInput::make('password')->label('Mot de passe')->password()->revealable()
                ->dehydrated(fn ($state) => filled($state))
                ->required(fn (string $operation) => $operation === 'create')
                ->rule(\Illuminate\Validation\Rules\Password::defaults())
                ->helperText('12 caractères au moins, avec des lettres et des chiffres. Laissez vide pour conserver le mot de passe actuel.'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label('Nom')->searchable()->sortable(),
                TextColumn::make('email')->label('E-mail')->searchable(),
                TextColumn::make('tel')->label('Téléphone')->searchable()->toggleable(),
                TextColumn::make('role')->label('Rôle')->badge()
                    ->color(fn (string $state) => match ($state) {
                        'admin' => 'warning',
                        'controleur', 'conducteur' => 'info',
                        default => 'gray',
                    }),
                ...Dates::colonnes(),
                ToggleColumn::make('actif')->label('Actif')
                    ->disabled(fn (User $record) => $record->is(auth()->user())), // pas d'auto-suspension
            ])
            ->filters([
                Dates::filtrePeriode(),
                SelectFilter::make('role')->label('Rôle')->options([
                    'client' => 'Client',
                    'controleur' => 'Contrôleur',
                    'conducteur' => 'Conducteur',
                    'admin' => 'Administrateur',
                ]),
            ])
            ->recordActions([
                Action::make('fiche')
                    ->label('Fiche')
                    ->icon('heroicon-o-identification')
                    ->modalHeading(fn (User $record) => 'Fiche de '.$record->name)
                    ->modalContent(fn (User $record) => view('filament.fiche-utilisateur', [
                        'u' => $record,
                        'nbReservations' => $record->reservations()->count(),
                        'nbTrajets' => $record->reservations()->where('statut', 'payee')->whereNotNull('depart_id')->count(),
                        'totalPaye' => (int) Paiement::query()->where('statut', PaiementStatus::Valide->value)
                            ->whereHas('reservation', fn ($q) => $q->where('user_id', $record->id))->sum('montant_attendu'),
                        'dernieres' => $record->reservations()->latest()->limit(5)->get(),
                    ]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Fermer'),
                EditAction::make(),
                self::actionAnonymiser(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }

    /** Anonymisation (jamais son propre compte, jamais le dernier administrateur, motif obligatoire et journalisé). */
    private static function actionAnonymiser(): Action
    {
        return Action::make('anonymiser')
            ->label('Anonymiser')
            ->icon('heroicon-o-user-minus')
            ->color('danger')
            ->visible(fn (User $record) => ! $record->is(auth()->user()) && ! str_ends_with((string) $record->email, '@anonyme.invalid'))
            ->requiresConfirmation()
            ->modalHeading(fn (User $record) => 'Anonymiser le compte de '.$record->name.' ?')
            ->modalDescription('Son nom, son e-mail, son téléphone et ses captures sont effacés pour toujours. Ses réservations et paiements restent en comptabilité, sans nom. Cette action est irréversible.')
            ->schema([
                TextInput::make('motif')->label('Pourquoi ? (obligatoire, noté dans le journal d’audit)')->required()->maxLength(300),
            ])
            ->action(function (User $record, array $data) {
                abort_unless(auth()->user()?->estAdmin(), 403);

                if ($record->is(auth()->user())) {
                    Notification::make()->title('Vous ne pouvez pas anonymiser votre propre compte ici.')->danger()->send();

                    return;
                }

                $estDernierAdmin = $record->role === UserRole::Admin->value
                    && ! User::where('role', UserRole::Admin->value)->where('actif', true)->whereKeyNot($record->id)->exists();

                if ($estDernierAdmin) {
                    Notification::make()->title('Impossible : c’est le dernier administrateur actif.')->danger()->send();

                    return;
                }

                $ancienEmail = $record->email;
                $id = $record->id;

                try {
                    app(SupprimerDonnees::class)->handle($record);
                } catch (ValidationException $e) {
                    Notification::make()->title('Anonymisation refusée')->body(collect($e->errors())->flatten()->first())->danger()->send();

                    return;
                }

                Audit::noter('utilisateur.anonymise', 'Compte anonymisé (identifiant '.$id.')', $record, ['ancien_domaine' => substr(strrchr($ancienEmail, '@') ?: '', 1)], $data['motif']);
                Notification::make()->title('Compte anonymisé')->success()->send();
            });
    }
}
