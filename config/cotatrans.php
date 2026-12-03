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
    ],

    // Lecture automatique des affiches et PDF par l'IA Claude (facultatif, payant à l'usage). Clé UNIQUEMENT dans le .env.
    'ia' => ['cle' => env('ANTHROPIC_API_KEY'), 'modele' => env('ANTHROPIC_MODEL', 'claude-sonnet-5-5')],
    'reperes_osm' => (bool) env('REPERES_OSM', true),

    // Web Push : clés VAPID uniquement dans le .env (jamais dans le code ni sur Git).
    'vapid' => ['public' => env('VAPID_PUBLIC_KEY'), 'private' => env('VAPID_PRIVATE_KEY')],

    // Durée de validité d'un code (minutes).
    'code_validite_minutes' => 10,
];
