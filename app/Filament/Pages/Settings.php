<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Support\Wave;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\HtmlString;
use Throwable;

class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static ?string $navigationLabel = 'Réglages';

    protected static ?string $title = 'Réglages du site';

    protected static string|\UnitEnum|null $navigationGroup = 'Plateforme';

    protected static ?int $navigationSort = 99;

    protected string $view = 'filament.pages.settings';

    public ?array $data = [];

    /** Diagnostic lisible de la configuration d'envoi des e-mails. */
    public static function etatMail(): HtmlString
    {
        $mailer = (string) config('mail.default');
        $de = (string) config('mail.from.address');
        $ok = fn (string $t) => '<span style="color:#12805c;font-weight:600">✓ '.e($t).'</span>';
        $ko = fn (string $t) => '<span style="color:#b45309;font-weight:600">⚠ '.e($t).'</span>';

        $lignes = match ($mailer) {
            'brevo' => [config('mail.mailers.brevo.key') ? $ok('Brevo (API) actif') : $ko('MAIL_MAILER=brevo mais BREVO_API_KEY est vide dans .env')],
            'smtp' => [str_contains((string) config('mail.mailers.smtp.host'), 'brevo')
                ? (config('mail.mailers.smtp.password') ? $ok('Brevo (SMTP) actif') : $ko('SMTP Brevo sans mot de passe (MAIL_PASSWORD = clé SMTP Brevo)'))
                : $ok('SMTP : '.config('mail.mailers.smtp.host'))],
            'log' => [$ko('Mode test : les e-mails sont écrits dans storage/logs/laravel.log, rien n’est envoyé. Mettez MAIL_MAILER=brevo et BREVO_API_KEY dans .env.')],
            default => [$ko('Transport : '.$mailer)],
        };
        $lignes[] = 'Expéditeur : <strong>'.e($de).'</strong>'.(str_ends_with($de, '@gmail.com') ? ' '.$ko('une adresse Gmail est souvent refusée ou classée en spam : utilisez une adresse de votre domaine validée dans Brevo') : '');
        $lignes[] = 'Envoi : '.(config('mail.en_file') ? 'en file d’attente (php artisan queue:work requis)' : 'immédiat');

        return new HtmlString(implode('<br>', $lignes));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('testMail')
                ->label('Envoyer un e-mail de test')
                ->icon('heroicon-o-envelope')
                ->color('gray')
                ->schema([
                    TextInput::make('destinataire')->label('Destinataire')->email()->required()
                        ->default(fn () => auth()->user()?->email),
                ])
                ->action(function (array $data) {
                    try {
                        Mail::raw(
                            'Ceci est un e-mail de test CotaTrans. Si vous le lisez, l’envoi ('.config('mail.default').') fonctionne.',
                            fn ($m) => $m->to($data['destinataire'])->subject('Test CotaTrans · e-mails'),
                        );
                        Notification::make()->title('E-mail envoyé via « '.config('mail.default').' »')
                            ->body(config('mail.default') === 'log' ? 'Mode log : voir storage/logs/laravel.log. Passez MAIL_MAILER=brevo pour un vrai envoi.' : null)
                            ->success()->send();
                    } catch (Throwable $e) {
                        Notification::make()->title('Échec de l’envoi')->body($e->getMessage())->danger()->persistent()->send();
                    }
                }),
        ];
    }

    public function mount(): void
    {
        $this->form->fill([
            'wave_link' => Setting::get('wave_link', '') ?: config('cotatrans.wave_link', ''),
            'wave_amount' => Wave::montantActif(),
            'delai_paiement_min' => (int) Setting::get('delai_paiement_min', 30),
            'max_reservations_a_payer' => (int) Setting::get('max_reservations_a_payer', 10),
            'message_global' => Setting::get('message_global', ''),
            'site_ouvert' => (string) Setting::get('site_ouvert', '1') === '1',
            'hero_image' => Setting::get('hero_image') ?: null,
            'tri_evenements' => Setting::get('tri_evenements', 'creation') === 'date' ? 'date' : 'creation',
            'carrousel_presentation' => (string) Setting::get('carrousel_presentation', '1') === '1',
            'carrousel_delai' => (int) Setting::get('carrousel_delai', 6),
            ...collect([...array_keys(self::RESEAUX), ...self::TEXTES])->mapWithKeys(fn ($k) => [$k => Setting::get($k, '')])->all(),
            'mode_paiement' => Setting::get('mode_paiement', 'saspay'),
            'jour_j_actif' => \App\Support\PaiementJourJ::actif(),
            'jour_j_places_max' => \App\Support\PaiementJourJ::placesMax(),
            'suivi_automatique' => \App\Support\SuiviAutomatique::actif(),
            'discussion_active' => \App\Support\Discussion::active(),
            'remboursement_preuve_minutes' => \App\Support\EnvoiRemboursements::delaiPreuve(),
            'avis_fenetre' => \App\Support\QuestionAvis::active(),
            'remboursement_question_jours' => \App\Support\QuestionRemboursement::jours(),
            'jour_j_compte_seuil' => \App\Support\PaiementJourJ::compteDansSeuil(),
            'renfort_actif' => \App\Support\Renfort::actif(),
            'renfort_heures_min' => \App\Support\Renfort::heuresMin(),
            'email_limite_jour' => \App\Support\QuotaEmails::limite(),
            'email_reserve' => \App\Support\QuotaEmails::reserve(),
            'decor_noel' => \App\Support\Fetes::mode('decor_noel'),
            'decor_nouvel_an' => \App\Support\Fetes::mode('decor_nouvel_an'),
            ...collect(\App\Support\Fetes::BANDES)->mapWithKeys(fn ($b, $f) => [($k = \App\Support\Fetes::reglage($f)) => \App\Support\Fetes::mode($k)])->all(),
            ...collect(\App\Support\Fetes::LUNAIRES)->mapWithKeys(fn ($lib, $f) => ['date_'.$f => Setting::get('date_'.$f) ?: null])->all(),
            'decor_mails' => (string) Setting::get('decor_mails', '1') === '1',
            'vip_actif' => (string) Setting::get('vip_actif', '1') === '1',
            'vip_validation_requise' => (string) Setting::get('vip_validation_requise', '1') === '1',
            'vip_acompte_pct' => (int) Setting::get('vip_acompte_pct', 0),
            'vip_delai_paiement_h' => (int) Setting::get('vip_delai_paiement_h', 24),
            'vip_solde_avant_h' => (int) Setting::get('vip_solde_avant_h', 24),
            'vip_conditions' => Setting::get('vip_conditions', ''),
            ...collect(self::MAILS_FACULTATIFS)->mapWithKeys(fn ($lib, $k) => [$k => (string) Setting::get($k, '1') === '1'])->all(),
        ]);
    }

    /** E-mails qu'on peut couper pour économiser le quota d'envoi (clé => libellé). */
    public const MAILS_FACULTATIFS = [
        'mail_reservation_creee' => 'Réservation enregistrée (lien pour payer)',
        'mail_paiement_recu' => 'Preuve de paiement reçue',
        'mail_rappel_veille' => 'Rappel la veille du départ',
        'mail_rappel_depart' => 'Rappel 2 h avant le départ',
        'mail_accuse_reception' => 'Accusé de réception des formulaires',
        'alertes_actives' => 'Alertes dans le site et notifications Web Push (cloche)',
    ];

    /** Réglages texte simples enregistrés tels quels (clé => libellé). */
    public const RESEAUX = [
        'reseau_facebook' => 'Facebook',
        'reseau_instagram' => 'Instagram',
        'reseau_tiktok' => 'TikTok',
        'reseau_whatsapp' => 'WhatsApp (chaîne, groupe ou wa.me)',
        'reseau_youtube' => 'YouTube',
        'reseau_x' => 'X (Twitter)',
        'reseau_linkedin' => 'LinkedIn',
    ];

    public const TEXTES = ['email_reception', 'ga4_id', 'meta_pixel_id', 'google_site_verification', 'contact_tel', 'whatsapp_numero', 'whatsapp_message', 'message_global_style', 'message_global_lien'];

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Paiement et réservations')->columns(2)->schema([
                    TextInput::make('wave_link')->label('Lien de paiement Wave Business')->required()->columnSpanFull()
                        ->placeholder('https://pay.wave.com/m/M_ci_…/c/ci/')
                        ->helperText('Collez votre lien marchand Wave. Si vous le copiez avec « ?amount=… », ce montant est retiré : chaque client voit automatiquement le prix exact de sa réservation.'),
                    Toggle::make('wave_amount')->label('Pré-remplir le montant dans Wave')
                        ->helperText('Recommandé : le client ouvre Wave avec le bon montant déjà saisi.'),
                    Toggle::make('site_ouvert')->label('Réservations ouvertes'),
                    TextInput::make('delai_paiement_min')->label('Délai de paiement (minutes)')
                        ->numeric()->minValue(5)->maxValue(180)->required(),
                    TextInput::make('max_reservations_a_payer')->label('Réservations non payées en même temps (par client)')
                        ->helperText('Les réservations payées sont illimitées. Cette limite évite qu’une personne bloque trop de places sans payer.')
                        ->numeric()->minValue(1)->maxValue(50)->default(10)->required(),
                ])->columnSpanFull(),

                Section::make('Site')->schema([
                    TextInput::make('message_global')->label('Bandeau d’annonce')
                        ->helperText('Facultatif. Bandeau en haut de toutes les pages. Le visiteur peut le fermer ; il réapparaît si tu changes le texte.')->maxLength(180)
                        ->placeholder('Ex. Réservations ouvertes pour le Festival des Grillades ! Places limitées.'),
                    Select::make('message_global_style')->label('Style du bandeau')->options([
                        'info' => 'Information (bleu)',
                        'promo' => 'Bonne nouvelle / promo (orange)',
                        'alerte' => 'Important (rouge)',
                    ])->default('info'),
                    TextInput::make('message_global_lien')->label('Lien du bandeau (facultatif)')->url()
                        ->placeholder('https://cotatrans.ci/evenements/…')->helperText('Ajoute un bouton « En savoir plus ».'),
                    FileUpload::make('hero_image')->label('Photo de la bannière d’accueil')
                        ->helperText('Photo paysage (ex. car de participants devant un stade ou une salle). 1920×1080 conseillé, 5 Mo max. Un dégradé bleu est ajouté à gauche pour la lisibilité du texte.')
                        ->image()->disk('public')->directory('site')->visibility('public')
                        ->maxSize(5120)->imagePreviewHeight('140')->imageEditor()->imageEditorAspectRatioOptions(['16:9'])->imageCropAspectRatio('16:9')->imageResizeMode('cover')->imageResizeTargetWidth('1920')->imageResizeTargetHeight('1080')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp']),
                    \Filament\Forms\Components\Radio::make('tri_evenements')->label('Ordre des événements sur le site')
                        ->options(['creation' => 'Les plus récemment créés en haut', 'date' => 'Les plus proches dans le temps en haut'])
                        ->helperText('Les événements « À la une » passent toujours avant, dans l’ordre de leur position.')->default('creation'),
                    Toggle::make('carrousel_presentation')->label('Carrousel : garder la présentation CotaTrans en première diapositive')
                        ->helperText('Recommandé : le visiteur comprend tout de suite ce que fait CotaTrans. Les diapositives se gèrent dans Catalogue → Carrousel d’accueil.'),
                    TextInput::make('carrousel_delai')->label('Carrousel : secondes par diapositive')->numeric()->minValue(3)->maxValue(20)->default(6)->suffix('s'),
                ])->columnSpanFull(),

                Section::make('E-mails (Brevo) et contact')->columns(2)->schema([
                    Placeholder::make('etat_mail')->label('État de l’envoi')
                        ->content(fn () => static::etatMail())
                        ->columnSpanFull(),
                    TextInput::make('email_limite_jour')->label('E-mails autorisés par jour')->numeric()->minValue(1)->maxValue(100000)->required()
                        ->helperText('Offre gratuite Brevo : 300. À changer si vous passez à une offre supérieure.'),
                    TextInput::make('email_reserve')->label('E-mails gardés pour les billets')->numeric()->minValue(0)->maxValue(100000)->required()
                        ->helperText('Les remerciements s’arrêtent seuls quand il ne reste que ce nombre, et reprennent le lendemain.'),
                    TextInput::make('email_reception')->label('E-mail qui reçoit les messages du site')->email()
                        ->placeholder(config('mail.from.address'))
                        ->helperText('Demandes d’organisateurs et formulaire « Nous contacter ». Vide = adresse d’expédition.'),
                    TextInput::make('contact_tel')->label('Téléphone affiché (pied de page)')->tel()->placeholder('+225 07 00 00 00 00'),
                    TextInput::make('whatsapp_numero')->label('Numéro WhatsApp de contact')->tel()
                        ->placeholder('+225 07 00 00 00 00')
                        ->regex('/^\+?[\d\s.-]{8,20}$/')
                        ->helperText('Affiche le bouton WhatsApp flottant en bas à droite du site. Indicatif pays obligatoire (+225).'),
                    TextInput::make('whatsapp_message')->label('Message pré-rempli WhatsApp')
                        ->placeholder('Bonjour CotaTrans, j’ai une question…')->maxLength(200),
                ])->columnSpanFull(),

                Section::make('Mode de paiement')
                    ->description('SasPay (paiement en ligne automatique) est utilisé seulement si sa clé est dans le fichier .env du serveur. En cas de problème avec SasPay, choisissez « Wave manuel » : les clients paient par lien Wave et envoient leur reçu, comme avant.')
                    ->schema([
                        \Filament\Forms\Components\Radio::make('mode_paiement')->label('Mode actif')
                            ->options(['saspay' => 'SasPay (automatique, si configuré)', 'wave' => 'Wave manuel (lien + reçu à valider)'])
                            ->default('saspay'),
                    ])->columnSpanFull(),

                Section::make('Payer le jour J')->columns(2)
                    ->description('Le client garde ses places sans payer, reçoit ses billets QR et paie à la montée. L’agent voit le montant à encaisser quand il scanne le billet. Ces réservations ne comptent dans les ventes qu’une fois encaissées.')
                    ->schema([
                        Toggle::make('jour_j_actif')->label('Proposer « Payer le jour J »'),
                        Toggle::make('jour_j_compte_seuil')->label('Compter ces places dans le remplissage du départ')
                            ->helperText('Désactivé : seules les places déjà payées comptent, et un départ réservé surtout « jour J » vous est signalé comme peu rempli. Rien n’est annulé automatiquement.'),
                        TextInput::make('jour_j_places_max')->label('Places maximum par client et par départ')->numeric()->minValue(1)->maxValue(100)->required()
                            ->helperText('Évite qu’une personne bloque un car entier sans payer.'),
                    ])->columnSpanFull(),

                Section::make('Discussions')->schema([
                    Toggle::make('discussion_active')->label('Discussion entre l’agent de bord et ses clients')
                        ->helperText('Chaque client du départ peut écrire à l’agent de bord. Sans agent désigné, les messages arrivent aux administrateurs.'),
                ])->columnSpanFull(),
                Section::make('Vérifications automatiques')->schema([
                    Toggle::make('suivi_automatique')->label('Vérifier les dossiers et relancer les clients')
                        ->helperText('Entre 9 h et 20 h : une notification à ceux qui n’ont pas répondu sur leur remboursement ou leur absence. Une seule relance par réservation, un message au plus tous les 3 jours par client. L’équipe est prévenue si un départ a eu lieu sans aucun QR code scanné. Aucun e-mail, aucun remboursement automatique.'),
                    Toggle::make('avis_fenetre')->label('Demander un avis dans une fenêtre après le voyage')
                        ->helperText('Une fois par événement, aux clients dont le QR code a été scanné. Les réponses arrivent dans « Avis des clients ».'),
                ])->columnSpanFull(),
                Section::make('Remboursements')->schema([
                    TextInput::make('remboursement_question_jours')->label('Demander au client s’il a été remboursé après')->numeric()->minValue(0)->maxValue(90)->required()->suffix('jours')
                        ->helperText('Une fenêtre s’affiche une seule fois, à sa prochaine visite, tant que vous n’avez pas coché « Remboursé ». Quand vous le cochez, on lui demande une fois de confirmer qu’il a reçu l’argent.'),
                    Select::make('remboursement_preuve_minutes')->label('Envoyer la preuve de remboursement au client')->options(\App\Support\EnvoiRemboursements::DELAIS)->required()->selectablePlaceholder(false)
                        ->helperText('Seulement quand un client dit n’avoir rien reçu et que vous ajoutez une preuve. Elle part par e-mail, avec un lien pour confirmer.'),
                ])->columnSpanFull(),
                Section::make('Véhicule supplémentaire')->columns(2)
                    ->description('Une commande plus grande que les places restantes est acceptée au lieu d’être refusée : le client paie, et le tableau de bord vous demande d’ajouter un véhicule. Sans véhicule, vous annulez et remboursez.')
                    ->schema([
                        Toggle::make('renfort_actif')->label('Accepter les commandes au-delà des places restantes'),
                        TextInput::make('renfort_heures_min')->label('Jusqu’à combien d’heures avant le départ')->numeric()->minValue(0)->maxValue(720)->required()->suffix('h')
                            ->helperText('Plus près du départ, un véhicule complet n’accepte plus personne : vous n’auriez pas le temps d’en trouver un autre.'),
                    ])->columnSpanFull(),

                Section::make('Décors de fête')->columns(2)
                    ->description('Affichés sur la page d’accueil, et en bannière dans certains e-mails. « Automatique » : le décor apparaît et disparaît tout seul aux dates indiquées. « Activé » l’affiche tout de suite, à la place des autres : pensez à remettre « Automatique » après un essai.')
                    ->schema([
                        Select::make('decor_noel')->label('Noël : neige et rennes qui défilent')->selectablePlaceholder(false)->required()
                            ->options(['auto' => 'Automatique (du 15 au 31 décembre)', 'oui' => 'Activé', 'non' => 'Désactivé']),
                        Select::make('decor_nouvel_an')->label('Nouvel An : écran « Bonne année » et animations')->selectablePlaceholder(false)->required()
                            ->options(['auto' => 'Automatique (du 1er au 7 janvier)', 'oui' => 'Activé', 'non' => 'Désactivé'])
                            ->helperText('S’il est affiché, il remplace le décor de Noël.'),
                        ...collect(\App\Support\Fetes::BANDES)->map(fn (array $b, string $f) => Select::make(\App\Support\Fetes::reglage($f))->label($b['nom'])->selectablePlaceholder(false)
                            ->options(['auto' => 'Automatique ('.\App\Support\Fetes::prochaine($f).')', 'oui' => 'Activé', 'non' => 'Désactivé']))->values()->all(),
                        ...collect(\App\Support\Fetes::LUNAIRES)->map(fn (string $lib, string $f) => \Filament\Forms\Components\DatePicker::make('date_'.$f)->label('Date officielle : '.$lib)
                            ->native(false)->displayFormat('d/m/Y')->closeOnDateSelection()->helperText('Facultatif. À remplir si la date annoncée diffère de la date calculée.'))->values()->all(),
                        Toggle::make('decor_mails')->label('Ajouter la bannière animée aux e-mails')->columnSpanFull()
                            ->helperText('Pour Noël et le Nouvel An, aux mêmes dates que le site, dans les e-mails de réservation, de billets et de rappel. Jamais dans les annulations, les reçus refusés ni les codes.'),
                    ])->columnSpanFull(),

                Section::make('Transport privé (VIP)')->columns(2)
                    ->description('Catégories, tarifs et réservations : menu « Transport VIP ». L’encart « Besoin de plus de confort ? » n’apparaît que si une catégorie est disponible.')
                    ->schema([
                        Toggle::make('vip_actif')->label('Proposer le transport privé sur le site'),
                        Toggle::make('vip_validation_requise')->label('Valider chaque demande avant le paiement')
                            ->helperText('Recommandé. Désactivé : quand le tarif est connu et un véhicule libre, le client paie tout de suite.'),
                        TextInput::make('vip_acompte_pct')->label('Acompte proposé')->numeric()->minValue(0)->maxValue(90)->suffix('%')
                            ->helperText('0 = paiement en une fois. Sinon le client peut verser cet acompte puis le solde.'),
                        TextInput::make('vip_solde_avant_h')->label('Solde à régler au plus tard')->numeric()->minValue(0)->maxValue(168)->suffix('h avant le départ'),
                        TextInput::make('vip_delai_paiement_h')->label('Délai pour payer une fois la demande acceptée')->numeric()->minValue(1)->maxValue(168)->suffix('heures'),
                        \Filament\Forms\Components\Textarea::make('vip_conditions')->label('Conditions générales du transport privé (affichées au client)')->rows(3)->maxLength(1500)->columnSpanFull(),
                    ])->columnSpanFull(),

                Section::make('E-mails envoyés aux clients')
                    ->description('Toujours envoyés : code de vérification, billets, reçu refusé, mot de passe oublié. Les autres peuvent être coupés pour économiser le quota journalier de Brevo (300 e-mails/jour en offre gratuite).')
                    ->columns(2)
                    ->schema(collect(self::MAILS_FACULTATIFS)->map(fn ($lib, $k) => Toggle::make($k)->label($lib))->values()->all())
                    ->columnSpanFull(),

                Section::make('Réseaux sociaux')
                    ->description('Les icônes apparaissent dans le pied de page pour chaque lien renseigné.')
                    ->columns(2)
                    ->schema(collect(self::RESEAUX)->map(fn ($lib, $cle) => TextInput::make($cle)->label($lib)->url()->placeholder('https://…')
                        ->helperText($cle === 'reseau_whatsapp' ? 'La chaîne CotaTrans est déjà en bas de tous les e-mails. Pour la remplacer, collez ici le lien d’une autre chaîne (whatsapp.com/channel/…).' : null))->values()->all())
                    ->columnSpanFull(),

                Section::make('Cookies et mesure d’audience')
                    ->description('Les outils de mesure ne sont chargés qu’après l’accord du visiteur (bannière cookies). Laisser vide pour ne rien charger.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('ga4_id')->label('Google Analytics 4 (ID de mesure)')->placeholder('G-XXXXXXXXXX')
                            ->regex('/^G-[A-Z0-9]{4,15}$/')->helperText('Statistiques de visites et de réservations.'),
                        TextInput::make('meta_pixel_id')->label('Meta Pixel (Facebook / Instagram)')->placeholder('123456789012345')
                            ->regex('/^\d{8,20}$/')->helperText('Mesure et ciblage de vos publicités Facebook / Instagram.'),
                        TextInput::make('google_site_verification')->label('Google Search Console (code de vérification)')
                            ->helperText('Contenu de la balise « google-site-verification » (sans cookie, pour le référencement).')
                            ->columnSpanFull(),
                    ])->columnSpanFull(),
            ])
            ->statePath('data');
    }

    public function save(): void
    {
        $data = $this->form->getState();

        $lien = Wave::nettoyer((string) $data['wave_link']);
        if (! Wave::lienAccepte($lien)) {
            Notification::make()
                ->title(app()->environment('production')
                    ? 'Le lien Wave doit commencer par https://'
                    : 'Utilisez un lien https://, ou http://localhost en local.')
                ->danger()
                ->send();

            return;
        }

        Setting::set('mode_paiement', ($data['mode_paiement'] ?? 'saspay') === 'wave' ? 'wave' : 'saspay');
        Setting::set('wave_link', $lien);
        Setting::set('wave_amount', $data['wave_amount'] ? '1' : '0');
        Setting::set('delai_paiement_min', (string) $data['delai_paiement_min']);
        Setting::set('max_reservations_a_payer', (string) $data['max_reservations_a_payer']);
        Setting::set('message_global', $data['message_global'] ?? '');
        Setting::set('site_ouvert', $data['site_ouvert'] ? '1' : '0');
        Setting::set('hero_image', $data['hero_image'] ?? '');
        Setting::set('tri_evenements', ($data['tri_evenements'] ?? 'creation') === 'date' ? 'date' : 'creation');
        Setting::set('carrousel_presentation', ! empty($data['carrousel_presentation']) ? '1' : '0');
        Setting::set('carrousel_delai', (string) max(3, min(20, (int) ($data['carrousel_delai'] ?? 6))));
        foreach ([...array_keys(self::RESEAUX), ...self::TEXTES] as $cle) {
            Setting::set($cle, trim((string) ($data[$cle] ?? '')));
        }
        Setting::set('jour_j_actif', ! empty($data['jour_j_actif']) ? '1' : '0');
        Setting::set('suivi_automatique', ($data['suivi_automatique'] ?? true) ? '1' : '0');
        Setting::set('avis_fenetre', ($data['avis_fenetre'] ?? true) ? '1' : '0');
        Setting::set('discussion_active', ($data['discussion_active'] ?? true) ? '1' : '0');
        Setting::set('remboursement_preuve_minutes', (string) (int) ($data['remboursement_preuve_minutes'] ?? 2));
        Setting::set('remboursement_question_jours', (string) (int) ($data['remboursement_question_jours'] ?? \App\Support\QuestionRemboursement::JOURS));
        Setting::set('jour_j_compte_seuil', ! empty($data['jour_j_compte_seuil']) ? '1' : '0');
        Setting::set('jour_j_places_max', (string) max(1, min(100, (int) ($data['jour_j_places_max'] ?? 10))));
        Setting::set('renfort_actif', ! empty($data['renfort_actif']) ? '1' : '0');
        Setting::set('renfort_heures_min', (string) max(0, min(720, (int) ($data['renfort_heures_min'] ?? 24))));
        foreach (array_keys(\App\Support\Fetes::LUNAIRES) as $f) {
            Setting::set('date_'.$f, filled($data['date_'.$f] ?? null) ? \Illuminate\Support\Carbon::parse($data['date_'.$f])->toDateString() : '');
        }
        foreach (['decor_noel', 'decor_nouvel_an', ...array_map(\App\Support\Fetes::reglage(...), array_keys(\App\Support\Fetes::BANDES))] as $cle) {
            Setting::set($cle, in_array($data[$cle] ?? null, ['oui', 'non'], true) ? $data[$cle] : 'auto');
        }
        Setting::set('email_limite_jour', (string) max(1, (int) ($data['email_limite_jour'] ?? 300)));
        Setting::set('email_reserve', (string) max(0, (int) ($data['email_reserve'] ?? 100)));
        Setting::set('decor_mails', ! empty($data['decor_mails']) ? '1' : '0');
        Setting::set('vip_actif', ! empty($data['vip_actif']) ? '1' : '0');
        Setting::set('vip_validation_requise', ! empty($data['vip_validation_requise']) ? '1' : '0');
        Setting::set('vip_acompte_pct', (string) max(0, min(90, (int) ($data['vip_acompte_pct'] ?? 0))));
        Setting::set('vip_delai_paiement_h', (string) max(1, min(168, (int) ($data['vip_delai_paiement_h'] ?? 24))));
        Setting::set('vip_solde_avant_h', (string) max(0, min(168, (int) ($data['vip_solde_avant_h'] ?? 24))));
        Setting::set('vip_conditions', trim((string) ($data['vip_conditions'] ?? '')));
        foreach (array_keys(self::MAILS_FACULTATIFS) as $cle) {
            Setting::set($cle, ! empty($data[$cle]) ? '1' : '0');
        }

        Notification::make()->title('Réglages enregistrés')->success()->send();
    }
}
