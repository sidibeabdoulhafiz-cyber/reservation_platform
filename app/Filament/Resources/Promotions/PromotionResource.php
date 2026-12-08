<?php

namespace App\Filament\Resources\Promotions;

use App\Filament\Resources\Promotions\Pages\CreatePromotion;
use App\Filament\Resources\Promotions\Pages\EditPromotion;
use App\Filament\Resources\Promotions\Pages\ListPromotions;
use App\Models\DepartZone;
use App\Models\Evenement;
use App\Models\Itineraire;
use App\Models\Promotion;
use App\Models\Zone;
use App\Support\Audit;
use App\Support\Tarification;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;

/**
 * Campagnes de réduction. Les prix de base des arrêts ne sont jamais modifiés : la réduction est calculée
 * à l'affichage et au moment de réserver (App\Support\Tarification), et disparaît seule à la fin de la période.
 */
class PromotionResource extends Resource
{
    protected static ?string $model = Promotion::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-receipt-percent';

    protected static ?string $navigationLabel = 'Promotions';

    protected static ?string $modelLabel = 'promotion';

    protected static ?string $pluralModelLabel = 'promotions';

    protected static string|\UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?int $navigationSort = 3;

    public static function getNavigationBadge(): ?string
    {
        $n = Promotion::query()->enCours()->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Promotions actives en ce moment';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Section::make('Campagne')->columns(2)->columnSpan(['default' => 'full', 'lg' => 2])->schema([
                TextInput::make('nom')->label('Nom de la promotion')->required()->maxLength(120)
                    ->placeholder('Ex. Fêtes de fin d’année')->columnSpanFull(),
                Textarea::make('description')->label('Description (facultatif, usage interne)')->rows(2)->maxLength(500)->columnSpanFull(),
                ToggleButtons::make('type_reduction')->label('Type de réduction')->options(Promotion::TYPES)
                    ->default('montant')->inline()->required()->live(),
                TextInput::make('valeur')->label('Valeur')->required()->integer()->minValue(1)
                    ->maxValue(fn (Get $get) => $get('type_reduction') === 'pourcentage' ? Promotion::POURCENTAGE_MAX : 100000)
                    ->suffix(fn (Get $get) => $get('type_reduction') === 'pourcentage' ? '%' : 'FCFA')
                    ->helperText(fn (Get $get) => $get('type_reduction') === 'pourcentage'
                        ? 'Résultat arrondi à la dizaine de francs inférieure. '.Promotion::POURCENTAGE_MAX.' % au maximum.'
                        : 'Soustrait du prix de chaque arrêt visé. Un prix ne descend jamais sous '.Promotion::PRIX_PLANCHER.' F.')
                    ->live(onBlur: true),
            ]),
            Section::make('Période et état')->columnSpan(['default' => 'full', 'lg' => 1])->schema([
                DateTimePicker::make('debut_at')->label('Début')->required()->seconds(false)->default(now()->startOfHour())->live(onBlur: true),
                DateTimePicker::make('fin_at')->label('Fin')->required()->seconds(false)->after('debut_at')
                    ->default(now()->addDays(7)->endOfDay()->startOfMinute())
                    ->validationMessages(['after' => 'La fin doit être après le début.'])->live(onBlur: true),
                ToggleButtons::make('etat')->label('État')->required()->default('brouillon')->live()
                    ->options(['brouillon' => 'Brouillon', 'publiee' => 'Publiée', 'desactivee' => 'Désactivée'])
                    ->colors(['brouillon' => 'gray', 'publiee' => 'success', 'desactivee' => 'danger'])
                    ->helperText('« Publiée » : appliquée automatiquement pendant la période, puis les prix normaux reviennent seuls.'),
                TextInput::make('priorite')->label('Priorité')->integer()->minValue(0)->maxValue(100)->default(0)
                    ->helperText('Si deux promotions visent le même arrêt, elles ne se cumulent pas : la priorité la plus haute s’applique (à égalité, la plus avantageuse pour le client).'),
            ]),
            Section::make('À quels tarifs ?')->columns(2)->columnSpanFull()->schema([
                ToggleButtons::make('portee')->label('Portée')->options(Promotion::PORTEES)->default('itineraire')
                    ->inline()->required()->live()->columnSpanFull()
                    ->helperText('Itinéraire : tous les arrêts du trajet. Commune : tous les départs de cette commune. Arrêts précis : seulement les arrêts choisis.'),
                Select::make('itineraire_ids')->label('Itinéraires')->multiple()->searchable()
                    ->options(fn () => Itineraire::query()->actifs()->with('arrets.zone')->orderBy('nom')->get()->mapWithKeys(fn (Itineraire $i) => [$i->id => $i->libelle()])->all())
                    ->visible(fn (Get $get) => $get('portee') === 'itineraire')->required(fn (Get $get) => $get('portee') === 'itineraire')
                    ->live()->columnSpanFull(),
                Select::make('communes')->label('Communes')->multiple()->searchable()
                    ->options(fn () => Promotion::communesConnues())
                    ->visible(fn (Get $get) => $get('portee') === 'commune')->required(fn (Get $get) => $get('portee') === 'commune')
                    ->helperText('Commune de départ des cars (ex. Abobo).')
                    ->live()->columnSpanFull(),
                Select::make('zone_ids')->label('Arrêts')->multiple()->searchable()
                    ->options(fn () => Zone::query()->orderBy('nom')->pluck('nom', 'id')->all())
                    ->visible(fn (Get $get) => $get('portee') === 'arrets')->required(fn (Get $get) => $get('portee') === 'arrets')
                    ->live()->columnSpanFull(),
                Select::make('evenement_id')->label('Limiter à un événement (facultatif)')->placeholder('Tous les événements')
                    ->options(fn () => Evenement::query()->whereIn('statut', ['publie', 'brouillon'])->orderByDesc('debut_at')->pluck('titre', 'id')->all())
                    ->searchable()->live()->columnSpanFull(),
            ]),
            Section::make('Aperçu des tarifs')->columnSpanFull()
                ->description('Départs ouverts à venir. Le prix normal reste enregistré ; le client voit l’ancien prix barré.')
                ->schema([
                    Placeholder::make('apercu')->hiddenLabel()
                        ->content(fn (Get $get, ?Promotion $record) => static::apercu(static::brouillon($get, $record), $record?->id)),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('debut_at', 'desc')
            ->columns([
                TextColumn::make('nom')->searchable()->sortable()
                    ->description(fn (Promotion $r) => $r->libelleReduction().' · '.static::resumeCibles($r)),
                TextColumn::make('statut')->label('Statut')->badge()
                    ->state(fn (Promotion $r) => $r->statutLibelle())
                    ->color(fn (Promotion $r) => match ($r->statut()) {
                        'active' => 'success', 'programmee' => 'info', 'brouillon' => 'gray', default => 'danger',
                    }),
                TextColumn::make('debut_at')->label('Début')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('fin_at')->label('Fin')->dateTime('d/m/Y H:i')->sortable(),
                TextColumn::make('priorite')->label('Priorité')->alignCenter()->toggleable(),
                TextColumn::make('reservations_count')->label('Réservations')->counts('reservations')->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('etat')->label('État')->options(['brouillon' => 'Brouillon', 'publiee' => 'Publiée', 'desactivee' => 'Désactivée']),
            ])
            ->recordActions([
                Action::make('tarifs')->label('Tarifs concernés')->icon('heroicon-o-eye')->color('gray')
                    ->modalHeading(fn (Promotion $r) => 'Tarifs concernés : '.$r->nom)
                    ->modalContent(fn (Promotion $r) => static::apercu($r, $r->id))
                    ->modalSubmitAction(false)->modalCancelActionLabel('Fermer'),
                Action::make('activer')->label('Activer')->icon('heroicon-o-play')->color('success')
                    ->visible(fn (Promotion $r) => $r->etat !== 'publiee' && $r->fin_at->isFuture())
                    ->requiresConfirmation()
                    ->modalDescription(fn (Promotion $r) => 'La réduction '.$r->libelleReduction().' s’appliquera '.($r->debut_at->isFuture() ? 'à partir du '.$r->debut_at->format('d/m/Y à H:i') : 'immédiatement').' et jusqu’au '.$r->fin_at->format('d/m/Y à H:i').'.')
                    ->action(fn (Promotion $r) => static::changerEtat($r, 'publiee')),
                Action::make('desactiver')->label('Désactiver')->icon('heroicon-o-pause')->color('danger')
                    ->visible(fn (Promotion $r) => $r->etat === 'publiee' && $r->fin_at->isFuture())
                    ->requiresConfirmation()
                    ->modalDescription('Les prix normaux reviennent immédiatement. Les réservations déjà faites gardent leur prix.')
                    ->action(fn (Promotion $r) => static::changerEtat($r, 'desactivee')),
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (Promotion $r) => ! $r->reservations()->exists())
                    ->modalDescription('Supprimer cette promotion ? Elle n’a servi à aucune réservation.'),
            ]);
    }

    public static function changerEtat(Promotion $promotion, string $etat): void
    {
        $promotion->update(['etat' => $etat]);
        Audit::noter('promotion.'.($etat === 'publiee' ? 'activee' : 'desactivee'), 'Promotion '.($etat === 'publiee' ? 'activée' : 'désactivée').' : '.$promotion->nom, $promotion, [
            'reduction' => $promotion->libelleReduction(),
        ]);
        Notification::make()->success()->title($etat === 'publiee' ? 'Promotion activée' : 'Promotion désactivée')->send();
    }

    public static function resumeCibles(Promotion $r): string
    {
        $liste = match ($r->portee) {
            'itineraire' => Itineraire::whereIn('id', $r->itineraire_ids ?? [])->pluck('nom'),
            'commune' => collect($r->communes ?? []),
            'arrets' => Zone::whereIn('id', $r->zone_ids ?? [])->pluck('nom'),
            default => collect(),
        };
        $texte = $liste->take(3)->implode(', ').($liste->count() > 3 ? ' +'.($liste->count() - 3) : '');

        return (Promotion::PORTEES[$r->portee] ?? '').' : '.($texte ?: '—').($r->evenement_id ? ' · '.$r->evenement?->titre : '');
    }

    /** Promotion non enregistrée construite depuis le formulaire, pour l'aperçu. */
    private static function brouillon(Get $get, ?Promotion $record): Promotion
    {
        $p = new Promotion;
        $p->forceFill([
            'nom' => (string) $get('nom'),
            'type_reduction' => $get('type_reduction') ?: 'montant',
            'valeur' => (int) $get('valeur'),
            'portee' => $get('portee') ?: 'itineraire',
            'itineraire_ids' => (array) $get('itineraire_ids'),
            'communes' => (array) $get('communes'),
            'zone_ids' => (array) $get('zone_ids'),
            'evenement_id' => $get('evenement_id') ?: null,
            'priorite' => (int) $get('priorite'),
            'etat' => $get('etat') ?: 'brouillon',
            'debut_at' => $get('debut_at') ?: now(),
            'fin_at' => $get('fin_at') ?: now()->addWeek(),
        ]);

        return $p;
    }

    /** Tarifs d'arrêts des départs ouverts à venir visés par la promotion. */
    public static function tarifsVises(Promotion $promotion): Collection
    {
        return DepartZone::query()
            ->where('actif', true)
            ->whereHas('depart', fn ($q) => $q->where('statut', 'ouvert')->where('depart_at', '>', now()))
            ->with(['zone', 'depart.evenement', 'depart.itineraire', 'depart.tarifs.zone'])
            ->get()
            ->filter(fn (DepartZone $t) => $promotion->cible($t, $t->depart))
            ->sortBy(fn (DepartZone $t) => [$t->depart->depart_at->timestamp, $t->depart_id, $t->ordre])
            ->values();
    }

    public static function apercu(Promotion $promotion, ?int $ignorerId = null): HtmlString
    {
        if ($promotion->valeur < 1) {
            return new HtmlString('<p style="color:#6b7280;margin:0">Indiquez la valeur de la réduction pour voir les nouveaux prix.</p>');
        }

        $tarifs = static::tarifsVises($promotion);
        if ($tarifs->isEmpty()) {
            return new HtmlString('<p style="color:#6b7280;margin:0">Aucun arrêt de départ ouvert à venir n’est visé pour le moment. La promotion s’appliquera aussi aux départs créés plus tard qui correspondent.</p>');
        }

        // Autres promotions publiées dont la période chevauche celle-ci : pas de cumul, on signale qui l'emporte.
        $autres = Promotion::query()->where('etat', 'publiee')
            ->when($ignorerId, fn ($q) => $q->whereKeyNot($ignorerId))
            ->where('debut_at', '<', $promotion->fin_at)->where('fin_at', '>', $promotion->debut_at)
            ->get();

        $f = fn (int $v) => number_format($v, 0, ',', ' ').' F';
        $lignes = '';
        $plancher = 0;
        foreach ($tarifs->take(40) as $t) {
            $apres = $promotion->appliquer((int) $t->prix);
            if ($apres === Promotion::PRIX_PLANCHER && (int) $t->prix > Promotion::PRIX_PLANCHER) {
                $plancher++;
            }
            $conflit = $autres->filter(fn (Promotion $a) => $a->cible($t, $t->depart));
            $note = '';
            if ($conflit->isNotEmpty()) {
                $toutes = $conflit->push($promotion);
                $gagnante = $toutes->sortBy([['priorite', 'desc'], fn ($a, $b) => $a->appliquer((int) $t->prix) <=> $b->appliquer((int) $t->prix)])->first();
                $note = '<br><small style="color:#b45309">Aussi visé par « '.e($conflit->reject(fn ($a) => $a === $promotion)->pluck('nom')->implode(' », « ')).' » : '
                    .($gagnante === $promotion ? 'cette promotion l’emporte' : '« '.e($gagnante->nom).' » l’emporte').' (pas de cumul).</small>';
            }
            $lignes .= '<tr style="border-top:1px solid #e5e7eb">'
                .'<td style="padding:6px 8px">'.e($t->depart->evenement?->titre).'<br><small style="color:#6b7280">'.e($t->depart->nom).' · '.$t->depart->depart_at->format('d/m H:i').'</small></td>'
                .'<td style="padding:6px 8px">'.e($t->zone?->nom).$note.'</td>'
                .'<td style="padding:6px 8px;text-align:right;color:#6b7280"><s>'.$f((int) $t->prix).'</s></td>'
                .'<td style="padding:6px 8px;text-align:right;font-weight:700;color:#12805c">'.$f($apres).'</td></tr>';
        }

        $html = '<p style="margin:0 0 8px"><strong>'.$tarifs->count().' tarif'.($tarifs->count() > 1 ? 's' : '').'</strong> sur '
            .$tarifs->pluck('depart_id')->unique()->count().' départ(s) · réduction '.e($promotion->libelleReduction()).'</p>';
        if ($plancher > 0) {
            $html .= '<p style="margin:0 0 8px;color:#b91c1c">'.$plancher.' prix atteignent le minimum de '.Promotion::PRIX_PLANCHER.' F : la réduction est peut-être trop forte.</p>';
        }
        $html .= '<div style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:14px">'
            .'<thead><tr style="text-align:left;color:#6b7280"><th style="padding:6px 8px">Événement · départ</th><th style="padding:6px 8px">Arrêt</th><th style="padding:6px 8px;text-align:right">Prix normal</th><th style="padding:6px 8px;text-align:right">Prix promo</th></tr></thead>'
            .'<tbody>'.$lignes.'</tbody></table></div>';
        if ($tarifs->count() > 40) {
            $html .= '<p style="margin:8px 0 0;color:#6b7280">… et '.($tarifs->count() - 40).' autres tarifs.</p>';
        }

        return new HtmlString($html);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPromotions::route('/'),
            'create' => CreatePromotion::route('/create'),
            'edit' => EditPromotion::route('/{record}/edit'),
        ];
    }
}
