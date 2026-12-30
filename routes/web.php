<?php

use App\Http\Controllers\Auth\CodeVerificationController;
use App\Http\Controllers\CalendrierController;
use App\Http\Controllers\CaptureController;
use App\Http\Controllers\ImpressionController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SitemapController;
use App\Livewire\Controle\Scanner;
use App\Livewire\Evenements\Catalogue;
use App\Livewire\Pages\Contact;
use App\Livewire\Pages\Organisateurs;
use App\Livewire\Reservations\Create;
use App\Livewire\Reservations\MyReservations;
use App\Livewire\Reservations\Suivi;
use App\Models\Evenement;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

// Parcours public
Route::get('/', Catalogue::class)->name('home');
// Événement privé : lien d'accès transmis par l'organisateur (jamais listé, jamais indexé).
Route::get('/evenements/acces/{jeton}', Create::class)->middleware('throttle:60,1')->name('evenements.acces');
Route::get('/evenements/{evenement}', Create::class)->name('evenements.show');
Route::get('/organisateurs', Organisateurs::class)->name('organisateurs');
Route::get('/transport-prive', \App\Livewire\Vip\Demande::class)->name('vip.demande');
// Voyages de groupe de ville en ville et transport régulier (scolaire, universitaire, personnel) : pages indexables + suivi par lien secret.
Route::get('/voyage-de-groupe', \App\Livewire\Groupes\Demande::class)->name('groupe.demande');
Route::get('/transport-equipes-sportives', \App\Livewire\Groupes\Demande::class)->name('groupe.equipes');
Route::get('/voyage-de-groupe/suivi/{voyageGroupe}', \App\Livewire\Groupes\Suivi::class)->middleware('throttle:60,1')->name('groupe.suivi');
Route::get('/voyage-de-groupe/{destination}', \App\Livewire\Groupes\Demande::class)->where('destination', 'abidjan-[a-z-]+')->name('groupe.destination');
Route::get('/transport-scolaire', \App\Livewire\Regulier\Demande::class)->name('regulier.scolaire');
Route::get('/transport-du-personnel', \App\Livewire\Regulier\Demande::class)->name('regulier.personnel');
Route::get('/transport-regulier/suivi/{transportRegulier}', \App\Livewire\Regulier\Suivi::class)->middleware('throttle:60,1')->name('regulier.suivi');
// Billet d'une personne, par lien signé envoyé sur WhatsApp ou par e-mail (sans compte).
Route::get('/billet/{billet}', [\App\Http\Controllers\BilletPersonnelController::class, 'page'])->whereNumber('billet')->middleware('throttle:60,1')->name('billet.public');
Route::get('/billet/{billet}/pdf', [\App\Http\Controllers\BilletPersonnelController::class, 'pdf'])->whereNumber('billet')->middleware('throttle:60,1')->name('billet.pdf');
// Avis d'un client après son voyage, par lien signé.
Route::get('/avis/{user}/{evenement:id}', [\App\Http\Controllers\AvisController::class, 'page'])->whereNumber(['user', 'evenement'])->withoutScopedBindings()->middleware('throttle:60,1')->name('avis');
Route::post('/avis/{user}/{evenement:id}', [\App\Http\Controllers\AvisController::class, 'enregistrer'])->whereNumber(['user', 'evenement'])->withoutScopedBindings()->middleware('throttle:10,1');
Route::post('/avis/{user}/{evenement:id}/accord', [\App\Http\Controllers\AvisController::class, 'accord'])->whereNumber(['user', 'evenement'])->withoutScopedBindings()->middleware('throttle:20,1')->name('avis.accord');
// Annulation levée : le client confirme qu'il vient, par lien signé.
Route::get('/reprise/{reservation:id}', [\App\Http\Controllers\RepriseController::class, 'page'])->whereNumber('reservation')->middleware('throttle:60,1')->name('reprise');
Route::post('/reprise/{reservation:id}', [\App\Http\Controllers\RepriseController::class, 'repondre'])->whereNumber('reservation')->middleware('throttle:10,1');
// « Avez-vous été remboursé ? » : lien signé reçu par e-mail. Ouvrir la page ne répond rien, il faut toucher un bouton.
Route::get('/remboursement/{reservation:id}', [\App\Http\Controllers\RemboursementLienController::class, 'page'])->whereNumber('reservation')->middleware('throttle:60,1')->name('remboursement.reponse');
Route::post('/remboursement/{reservation:id}', [\App\Http\Controllers\RemboursementLienController::class, 'repondre'])->whereNumber('reservation')->middleware('throttle:10,1');
// Demande de devis à compléter par le client, par lien signé envoyé par l'équipe.
Route::get('/demande/{message}/completer', \App\Livewire\Pages\CompleterDemande::class)->whereNumber('message')
    ->middleware(['throttle:60,1', \Illuminate\Routing\Middleware\ValidateSignature::relative(['fbclid', 'gclid', 'utm_source', 'utm_medium', 'utm_campaign', '_se'])])->name('demande.completer');
Route::view('/email-exemple', 'pages.email-exemple')->name('email.exemple');
Route::view('/nos-services', 'pages.services')->name('services');
Route::get('/offres/{user}', [\App\Http\Controllers\OffresController::class, 'page'])->whereNumber('user')->middleware('throttle:30,1')->name('offres.refuser');
Route::post('/offres/{user}', [\App\Http\Controllers\OffresController::class, 'changer'])->whereNumber('user')->middleware('throttle:30,1');
Route::get('/contact', Contact::class)->name('contact');
Route::view('/confidentialite', 'pages.confidentialite')->name('confidentialite');
Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
Route::get('/robots.txt', fn () => response(implode("\n", [
    'User-agent: *',
    'Allow: /',
    'Disallow: /admin',
    'Disallow: /evenements/acces/',
    'Disallow: /controle',
    'Disallow: /conducteur',
    'Disallow: /alertes',
    'Disallow: /mon-trajet',
    'Disallow: /discussion/',
    'Disallow: /reservations/',
    'Disallow: /billet/',
    'Disallow: /offres/',
    'Disallow: /avis/',
    'Disallow: /reprise/',
    'Disallow: /remboursement/',
    'Disallow: /demande/',
    'Disallow: /mes-reservations',
    'Disallow: /profile',
    'Disallow: /captures/',
    'Disallow: /voyage-de-groupe/suivi/',
    'Disallow: /transport-regulier/suivi/',
    '',
    'Sitemap: '.route('sitemap'),
]), 200, ['Content-Type' => 'text/plain; charset=UTF-8']))->name('robots');

// Code reçu par e-mail (inscription et connexion sur un nouvel appareil)
Route::middleware('auth')->group(function () {
    Route::get('/verification', [CodeVerificationController::class, 'show'])->name('code.show');
    Route::post('/verification', [CodeVerificationController::class, 'store'])->middleware('throttle:20,1')->name('code.store');
    Route::post('/verification/renvoyer', [CodeVerificationController::class, 'renvoyer'])->middleware('throttle:6,1')->name('code.renvoyer');
});

Route::middleware(['auth', 'code'])->group(function () {
    // Après connexion / inscription : on renvoie là où le passager en était.
    Route::get('/dashboard', function () {
        $user = auth()->user();

        if ($user->estAdmin()) {
            return redirect('/admin');
        }

        if ($user->estConducteur()) {
            return redirect()->route('conducteur.index');
        }

        if ($user->peutScanner()) {
            return redirect()->route('controle.scanner');
        }

        // Demande de transport privé commencée avant la connexion : on y revient.
        if (is_array(session('vip_draft'))) {
            return redirect()->route('vip.demande');
        }

        $draft = session('reservation_draft');
        if (is_array($draft) && ($evt = Evenement::find($draft['evenement_id'] ?? 0))) {
            return redirect()->to($evt->urlPublique());
        }

        return redirect()->route('reservations.index');
    })->name('dashboard');

    Route::get('/mes-reservations', MyReservations::class)->name('reservations.index');
    Route::get('/transport-prive/{reservationVip}', \App\Livewire\Vip\Suivi::class)->name('vip.suivi');
    Route::get('/reservations/{reservation}', Suivi::class)->name('reservations.show');
    Route::post('/reservations/{reservation}/remboursement', [\App\Http\Controllers\RemboursementClientController::class, 'repondre'])->middleware('throttle:20,1')->name('remboursement.repondre');
    Route::post('/reservations/{reservation}/remboursement/vue', [\App\Http\Controllers\RemboursementClientController::class, 'vue'])->middleware('throttle:20,1')->name('remboursement.vue');
    Route::post('/reservations/{reservation}/absence', [\App\Http\Controllers\RemboursementClientController::class, 'absence'])->middleware('throttle:20,1')->name('absence.repondre');
    Route::post('/reservations/{reservation}/avis', [\App\Http\Controllers\RemboursementClientController::class, 'avis'])->middleware('throttle:20,1')->name('avis.fenetre');
    Route::post('/reservations/{reservation}/avis/vue', [\App\Http\Controllers\RemboursementClientController::class, 'avisVue'])->middleware('throttle:20,1')->name('avis.fenetre.vue');
    Route::post('/reservations/{reservation}/absence/vue', [\App\Http\Controllers\RemboursementClientController::class, 'absenceVue'])->middleware('throttle:20,1')->name('absence.vue');
    Route::get('/reservations/{reservation}/imprimer', ImpressionController::class)->name('reservations.imprimer');
    Route::get('/reservations/{reservation}/agenda.ics', CalendrierController::class)->name('reservations.agenda');

    Route::get('/controle', Scanner::class)->name('controle.scanner');
    Route::get('/controle/passagers', \App\Livewire\Controle\MesPassagers::class)->name('controle.passagers');
    // Discussion entre l'agent de bord et chaque client. Compteurs de limite à part : la lecture se répète toutes les 2 secondes.
    Route::get('/controle/discussions', \App\Livewire\Controle\Discussions::class)->name('controle.discussions');
    Route::get('/controle/discussions/{depart}/{client}', [\App\Http\Controllers\DiscussionController::class, 'agent'])->whereNumber(['depart', 'client'])->name('controle.discussion');
    Route::get('/discussion/{depart}', [\App\Http\Controllers\DiscussionController::class, 'client'])->whereNumber('depart')->name('discussion');
    Route::get('/discussion/{depart}/{client}/messages', [\App\Http\Controllers\DiscussionController::class, 'messages'])->whereNumber(['depart', 'client'])->middleware('throttle:150,1,chat-lire')->name('discussion.messages');
    Route::post('/discussion/{depart}/{client}/messages', [\App\Http\Controllers\DiscussionController::class, 'envoyer'])->whereNumber(['depart', 'client'])->middleware('throttle:40,1,chat-ecrire');
    // Signe de vie des écrans ouverts : « En ligne » dans les discussions.
    Route::get('/presence', function (\Illuminate\Http\Request $request) {
        $request->boolean('fin') ? \App\Support\Presence::partir($request->user(), (string) $request->query('e')) : \App\Support\Presence::ici($request->user(), (string) $request->query('e'));

        return response()->noContent();
    })->middleware('throttle:30,1,presence')->name('presence');
    Route::get('/remboursements/liste/{depart?}', \App\Http\Controllers\ListeRemboursementsController::class)->name('remboursements.liste');
    Route::get('/evenements/{evenement:id}/participants', \App\Http\Controllers\ListeParticipantsController::class)->whereNumber('evenement')->name('evenements.participants');
    Route::get('/departs/{depart}/liste', \App\Http\Controllers\ListePassagersController::class)->name('departs.liste');
    // Retour de la page SasPay : on redemande TOUJOURS le statut à SasPay avant d'afficher « payé ».
    Route::get('/reservations/{reservation}/retour-paiement', function (\App\Models\Reservation $reservation, \App\Services\SasPay $saspay) {
        abort_unless(auth()->user()?->can('view', $reservation), 404);
        $statut = $saspay->verifier($reservation);
        [$type, $message] = match ($statut) {
            'PAID' => ['succes', 'Paiement reçu, merci ! Vos billets sont prêts.'],
            'A_VERIFIER' => ['info', 'Nous avons bien reçu votre paiement, mais votre réservation n’était plus active. Notre équipe vous contacte pour le remboursement.'],
            default => ['info', 'Nous attendons encore la confirmation de votre paiement. Cette page se met à jour toute seule.'],
        };
        session()->flash($type, $message);

        return redirect()->route('reservations.show', $reservation);
    })->name('paiement.retour');
    Route::get('/mon-trajet', \App\Livewire\Trajet\MonTrajet::class)->name('trajet');
    Route::get('/alertes', \App\Livewire\Alertes\Liste::class)->name('alertes');
    Route::post('/push/abonner', [\App\Http\Controllers\PushController::class, 'abonner'])->middleware('throttle:20,1')->name('push.abonner');
    Route::post('/push/desabonner', [\App\Http\Controllers\PushController::class, 'desabonner'])->middleware('throttle:20,1')->name('push.desabonner');
    Route::get('/conducteur', \App\Livewire\Conducteur\Index::class)->name('conducteur.index');
    Route::get('/conducteur/profil', \App\Livewire\Conducteur\Profil::class)->name('conducteur.profil');
    Route::get('/conducteur/departs/{depart}', \App\Livewire\Conducteur\Trajet::class)->name('conducteur.trajet');

    Route::get('/captures/{paiement}', [CaptureController::class, 'show'])->name('captures.show');
    Route::get('/captures/remboursement/{reservation}', [CaptureController::class, 'preuve'])->name('captures.remboursement');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/profile/mes-donnees', [ProfileController::class, 'export'])->name('profile.export');
});

// Ancienne URL : redirection permanente.
Route::redirect('/my-reservations', '/mes-reservations', 301);
Route::redirect('/mes-billets', '/mes-reservations', 301);

if (! app()->environment('production')) {
    Route::get('/dev/payer', function () {
        return view('dev.payer', [
            'montant' => (int) request('amount', 0),
            'tx' => 'T_'.strtoupper(Str::random(10)),
        ]);
    })->name('dev.payer');
}

require __DIR__.'/auth.php';

// Notifications de paiement SasPay (signées) : à déclarer dans le tableau de bord SasPay : https://cotatrans.com/webhooks/saspay
// Ouverte dans un navigateur (GET), l'adresse affiche un état simple : route en place, clé et secret présents ou non (jamais leur valeur).
Route::get('/webhooks/saspay', fn () => response()->json([
    'ok' => true,
    'service' => 'Notifications SasPay CotaTrans',
    'cle_saspay' => \App\Services\SasPay::estConfigure() ? 'présente' : 'absente',
    'secret_notifications' => filled(config('cotatrans.saspay.secret_webhook')) ? 'présent' : 'absent',
]))->middleware('throttle:30,1');

// Une notification n'est JAMAIS crue sur parole : seule la signature valide déclenche une action, et cette action
// consiste à redemander le statut à SasPay. Une notification non signée (essai de SasPay à l'enregistrement, secret
// pas encore réglé) reçoit une réponse 200 pour que l'adresse puisse être enregistrée, mais n'entraîne rien.
Route::post('/webhooks/saspay', function (\Illuminate\Http\Request $request, \App\Services\SasPay $saspay) {
    $corps = $request->getContent();
    $evenement = json_decode($corps, true) ?: [];
    if (! \App\Services\SasPay::signatureValide($corps, $request->header('X-Webhook-Signature'), $request->header('X-Webhook-Timestamp'))) {
        \Illuminate\Support\Facades\Log::warning('SasPay : notification non signée ou signature invalide, ignorée', [
            'evenement' => is_string($evenement['event'] ?? null) ? mb_substr($evenement['event'], 0, 60) : null,
            'secret_configure' => filled(config('cotatrans.saspay.secret_webhook')),
        ]);

        return response()->json(['ok' => true, 'traite' => false]);
    }
    app()->terminating(fn () => $saspay->traiterNotification($evenement));

    return response()->json(['ok' => true, 'traite' => true]);
})->middleware('throttle:120,1')->name('webhooks.saspay');
