<?php

return [
    // Code de vérification envoyé par e-mail à l'inscription et à chaque connexion sur un nouvel appareil.
    // Actif par défaut en production, désactivé par défaut en local (comptes de démo sans vraie boîte mail).
    'code_connexion' => (bool) env('CODE_CONNEXION', env('APP_ENV', 'production') !== 'local'),

    // Durée pendant laquelle un appareil « de confiance » ne redemande pas de code.
    'appareil_confiance_jours' => (int) env('APPAREIL_CONFIANCE_JOURS', 30),

    // Lien marchand Wave Business (utilisé si le lien n'est pas saisi dans Réglages). Le montant est ajouté automatiquement.
    'wave_link' => env('WAVE_LINK', ''),

    // Double authentification des administrateurs : obligatoire seulement quand chaque admin l'a configurée
    // (sinon un admin sans application serait bloqué). À passer à true dans le .env ensuite.
    'admin_2fa_obligatoire' => (bool) env('ADMIN_2FA_OBLIGATOIRE', false),

    // Règle de maintien d'un départ : maintenu si au moins X % des places sont vendues (payées), sinon annulé
    // et les clients sont remboursés. Évaluée N heures avant le départ (à confirmer par le propriétaire).
    'seuil_maintien_pourcent' => (int) env('SEUIL_MAINTIEN_POURCENT', 50),
    'seuil_evaluation_heures' => (int) env('SEUIL_EVALUATION_HEURES', 24),

    // Paiement en ligne SasPay (https://docs.saspay.me). Clés UNIQUEMENT dans le .env. Tant que la clé est vide,
    // le parcours Wave manuel (lien + reçu) reste utilisé. Clé sk_test_… = bac à sable, sk_live_… = production.
    'saspay' => [
        'cle' => env('SASPAY_SECRET_KEY'),
        'secret_webhook' => env('SASPAY_WEBHOOK_SECRET'),
        'pays' => env('SASPAY_PAYS', 'CI'),
        // DEDUCTED : le client paie le prix affiché, les frais sont retirés de ce que CotaTrans reçoit (marge déjà dans le prix).
        // ADD_ON : les frais s'ajoutent au prix payé par le client. Pris en compte par SasPay seulement si l'option
        // « ALLOW_CLIENT_OVERRIDE » est active sur le compte ; sinon c'est le réglage du tableau de bord SasPay qui s'applique.
        'mode_frais' => env('SASPAY_MODE_FRAIS', 'DEDUCTED'),
    ],

    // Frais estimés des opérateurs, affichés à l'administrateur sous les champs de prix (aide au calcul, aucun effet sur les paiements).
    // Taux relevés dans SasPay > Paramètres > Frais et tarifs le 23/12/2026 (Wave, Orange, MTN, Moov ; Djamo un peu moins cher).
    // À ajuster si vos taux réels changent.
    'frais' => [
        'encaissement_taux' => (float) env('FRAIS_ENCAISSEMENT_TAUX', 3.4),   // % sur chaque paiement client
        'encaissement_fixe' => (int) env('FRAIS_ENCAISSEMENT_FIXE', 100),     // F CFA, une fois par paiement (pas par place)
        'retrait_taux' => (float) env('FRAIS_RETRAIT_TAUX', 3.2),             // % au virement vers Wave / Mobile Money
        'retrait_fixe' => (int) env('FRAIS_RETRAIT_FIXE', 100),               // F CFA, une seule fois par retrait groupé
    ],

    'reperes_osm' => (bool) env('REPERES_OSM', true),

    // Web Push : clés VAPID uniquement dans le .env (jamais dans le code ni sur Git).
    'vapid' => ['public' => env('VAPID_PUBLIC_KEY'), 'private' => env('VAPID_PRIVATE_KEY')],

    // Durée de validité d'un code (minutes).
    'code_validite_minutes' => 10,
];
