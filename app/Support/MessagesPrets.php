<?php

namespace App\Support;

use App\Models\Depart;
use App\Models\Evenement;
use Illuminate\Support\Carbon;

/**
 * Messages complets pour chaque circonstance, prêts à envoyer aux clients.
 * Une information qui manque encore est remplacée par « … » : le communiqué ne peut pas partir tant qu'il en reste.
 */
final class MessagesPrets
{
    public const RAISONS = [
        'en raison de problèmes logistiques', 'en raison d’une panne du véhicule', 'en raison des embouteillages', 'en raison de la météo',
        'à la demande de l’organisateur', 'pour votre sécurité',
    ];

    /** Clé => type, nom affiché, informations à compléter, objet, message, bouton (texte, page). */
    private const MESSAGES = [
        'depart_reporte' => ['genre' => 'info', 'nom' => 'Départ reporté à une autre heure', 'champs' => ['ancienne_heure', 'nouvelle_heure', 'raison'],
            'sujet' => '{evenement} : départ de {ancienne_heure} reporté à {nouvelle_heure}',
            'message' => "Le départ de {ancienne_heure} pour {evenement}, {date}, est reporté à {nouvelle_heure} {raison}.\n\nVotre réservation et votre billet restent valables, vous n’avez rien à refaire. Présentez-vous à votre point de ramassage en tenant compte de ce nouvel horaire.\n\nNous vous présentons toutes nos excuses pour ce désagrément et vous remercions de votre compréhension.",
            'bouton' => ['Voir ma réservation', 'reservations.index']],
        'car_en_retard' => ['genre' => 'info', 'nom' => 'Car en retard', 'champs' => ['duree', 'raison'],
            'sujet' => 'Votre car a environ {duree} de retard',
            'message' => "Votre car pour {evenement} a environ {duree} de retard {raison}.\n\nRestez à votre point de ramassage : le car passera bien vous chercher. Vous pouvez le suivre en direct depuis votre réservation.\n\nNous sommes désolés pour cette attente et vous remercions de votre patience.",
            'bouton' => ['Suivre mon car', 'trajet']],
        'arret_deplace' => ['genre' => 'info', 'nom' => 'Point de ramassage déplacé', 'champs' => ['ancien_lieu', 'nouveau_lieu', 'raison'],
            'sujet' => 'Votre point de ramassage change : {nouveau_lieu}',
            'message' => "Pour {evenement}, {date}, le ramassage prévu à {ancien_lieu} se fera à {nouveau_lieu} {raison}.\n\nL’heure de passage et votre billet ne changent pas. Si vous montez à un autre arrêt, rien ne change pour vous.\n\nMerci d’arriver 10 minutes avant l’heure prévue. Nous nous excusons pour ce changement.",
            'bouton' => ['Voir ma réservation', 'reservations.index']],
        'autre_vehicule' => ['genre' => 'info', 'nom' => 'Changement de véhicule', 'champs' => ['raison'],
            'sujet' => '{evenement} : votre véhicule change',
            'message' => "Pour {evenement}, {date}, vous voyagerez dans un autre véhicule que celui prévu {raison}.\n\nVotre arrêt, votre heure de départ et votre billet ne changent pas. Présentez le même QR code à l’agent de bord.\n\nMerci de votre compréhension.",
            'bouton' => ['Voir ma réservation', 'reservations.index']],
        'retour_change' => ['genre' => 'info', 'nom' => 'Heure ou lieu du retour changé', 'champs' => ['nouvelle_heure', 'nouveau_lieu'],
            'sujet' => '{evenement} : retour à {nouvelle_heure}',
            'message' => "Le retour après {evenement} partira à {nouvelle_heure}, depuis : {nouveau_lieu}.\n\nSoyez sur place 10 minutes avant : le car n’attend pas les retardataires. Gardez votre billet, il est contrôlé aussi au retour.\n\nMerci de prévenir les personnes qui voyagent avec vous.",
            'bouton' => ['Voir ma réservation', 'reservations.index']],
        'consignes' => ['genre' => 'info', 'nom' => 'Consignes avant le départ', 'champs' => [],
            'sujet' => '{evenement} : bien préparer votre départ',
            'message' => "Votre voyage pour {evenement} a lieu {date}. Voici comment bien le préparer.\n\nArrivez à votre point de ramassage 10 minutes avant le passage du car : il n’attend pas les retardataires.\n\nPréparez votre QR code, à l’écran ou imprimé. Chaque passager présente le sien.\n\nGardez votre téléphone chargé et vérifiez l’heure du retour sur votre réservation. Bon voyage avec CotaTrans !",
            'bouton' => ['Voir mes billets', 'reservations.index']],
        'evenement_reporte' => ['genre' => 'info', 'nom' => 'Événement reporté à une autre date', 'champs' => ['nouvelle_date'],
            'sujet' => '{evenement} est reporté au {nouvelle_date}',
            'message' => "L’organisateur a reporté {evenement}. La nouvelle date est le {nouvelle_date}.\n\nVotre réservation est conservée pour cette nouvelle date, vous n’avez rien à refaire.\n\nCette date ne vous convient pas ? Écrivez-nous : notre équipe vous répondra pour trouver une solution avec vous.",
            'bouton' => ['Nous écrire', 'contact']],
        'evenement_annule' => ['genre' => 'info', 'nom' => 'Événement annulé', 'champs' => [],
            'sujet' => '{evenement} est annulé',
            'message' => "L’organisateur a annulé {evenement}, prévu {date}. Nos cars ne partiront donc pas.\n\nSi vous avez déjà payé votre transport, notre équipe vous contactera pour votre remboursement. Si vous n’avez pas encore payé, vous n’avez rien à faire.\n\nNous sommes désolés pour cette mauvaise nouvelle et espérons vous revoir bientôt à bord.",
            'bouton' => ['Voir ma réservation', 'reservations.index']],
        'voeux' => ['genre' => 'info', 'nom' => 'Vœux de fin d’année', 'champs' => [], 'cible' => 'tous',
            'sujet' => 'Toute l’équipe CotaTrans vous souhaite de belles fêtes',
            'message' => "Merci d’avoir voyagé avec nous cette année. Votre confiance nous fait avancer.\n\nNous vous souhaitons, à vous et à vos proches, de joyeuses fêtes et une très bonne année.\n\nÀ très bientôt à bord !",
            'bouton' => ['Voir les prochains événements', 'home']],

        'excuses_retard' => ['genre' => 'excuses', 'nom' => 'Après un retard', 'champs' => ['raison'],
            'sujet' => 'Toutes nos excuses pour le retard',
            'message' => "Votre car pour {evenement} a eu du retard {raison}. Nous savons que cette attente a été pénible et nous vous présentons toutes nos excuses.\n\nNotre équipe revoit l’organisation de ce trajet pour que cela ne se reproduise pas.\n\nMerci de votre patience et de votre confiance.",
            'bouton' => ['Nous écrire', 'contact']],
        'excuses_panne' => ['genre' => 'excuses', 'nom' => 'Après une panne', 'champs' => [],
            'sujet' => 'Toutes nos excuses pour la panne de votre car',
            'message' => "Votre car pour {evenement} est tombé en panne pendant votre voyage. Nous sommes sincèrement désolés pour l’attente et l’inquiétude que cela vous a causées.\n\nLe véhicule sera contrôlé avant de reprendre la route.\n\nSi vous avez une question ou une remarque sur ce voyage, écrivez-nous. Merci de votre compréhension.",
            'bouton' => ['Nous écrire', 'contact']],
        'excuses_service' => ['genre' => 'excuses', 'nom' => 'Après un voyage décevant', 'champs' => [],
            'sujet' => 'Votre voyage n’a pas été à la hauteur, nous en sommes désolés',
            'message' => "Votre voyage pour {evenement} ne s’est pas passé comme il aurait dû. Nous en sommes sincèrement désolés.\n\nNous avons bien pris note de ce qui n’a pas marché et nous en parlons avec l’équipe présente ce jour-là.\n\nVotre avis compte : racontez-nous ce que nous devons améliorer.",
            'bouton' => ['Donner mon avis', 'contact']],
        'excuses_site' => ['genre' => 'excuses', 'nom' => 'Après un problème sur le site ou le paiement', 'champs' => [], 'cible' => 'tous',
            'sujet' => 'Le site CotaTrans fonctionne de nouveau',
            'message' => "Notre site a rencontré un problème technique et certains d’entre vous n’ont pas pu réserver ou payer. Nous vous présentons toutes nos excuses.\n\nTout fonctionne de nouveau. Vos réservations et vos billets sont bien enregistrés.\n\nVous avez payé sans recevoir votre billet ? Écrivez-nous avec l’identifiant de la transaction : nous vérifions et nous vous répondons.",
            'bouton' => ['Nous écrire', 'contact']],
        'excuses_erreur' => ['genre' => 'excuses', 'nom' => 'Après un message envoyé par erreur', 'champs' => [],
            'sujet' => 'Notre dernier message était une erreur',
            'message' => "Vous avez reçu de notre part un message envoyé par erreur. Merci de ne pas en tenir compte.\n\nVotre réservation et votre billet n’ont pas changé.\n\nNous nous excusons pour cette confusion.",
            'bouton' => ['Voir ma réservation', 'reservations.index']],

        'fonctionnalites' => ['genre' => 'nouveaute', 'nom' => 'Les nouvelles fonctionnalités', 'champs' => [], 'cible' => 'tous',
            'sujet' => 'Vos nouvelles fonctionnalités CotaTrans',
            'message' => "Voici ce que vous pouvez faire maintenant depuis votre réservation.\n\n• Changer de point de ramassage\nVous préférez monter à un autre arrêt de votre car ? Faites votre demande au plus tard la veille du départ. Notre équipe la valide et vous prévient.\n\n• Écrire à l’agent de bord\nPosez vos questions directement à l’agent de votre car, dans la messagerie du site.\n\n• Suivre votre car en direct\nLe jour du départ, voyez où se trouve votre car et la distance jusqu’à votre arrêt.\n\nPour les utiliser, connectez-vous et ouvrez votre réservation.",
            'bouton' => ['Ouvrir mes réservations', 'reservations.index']],
        'chaine' => ['genre' => 'nouveaute', 'nom' => 'La chaîne WhatsApp', 'champs' => [], 'cible' => 'tous',
            'sujet' => 'Suivez CotaTrans sur WhatsApp',
            'message' => "CotaTrans a maintenant sa chaîne WhatsApp. Vous y trouverez les informations sur vos trajets : horaires, changements de dernière minute, prochains événements et nouveautés.\n\nPour la suivre, touchez le bouton ci-dessous, puis « Suivre » dans WhatsApp. Activez aussi la cloche pour être prévenu à chaque message.\n\nC’est gratuit, et les autres abonnés ne voient pas votre numéro.\n\nVos billets et vos rappels de départ continuent d’arriver par e-mail.",
            'bouton' => ['Suivre la chaîne', 'chaine']],
        'services' => ['genre' => 'nouveaute', 'nom' => 'Nos services de transport', 'champs' => [], 'cible' => 'tous',
            'sujet' => 'CotaTrans vous transporte aussi au quotidien',
            'message' => "Vous nous connaissez pour les concerts, les matchs et les fêtes. CotaTrans transporte aussi le personnel des entreprises, les élèves et les étudiants, toute l’année.\n\nVous partez en famille, avec votre église, votre mosquée ou votre association ? Nous vous emmenons aussi de ville en ville, en car avec chauffeur.\n\nLe devis est gratuit et sans engagement.",
            'bouton' => ['Découvrir nos services', 'services']],
    ];

    public static function existe(?string $cle): bool
    {
        return isset(self::MESSAGES[$cle]);
    }

    public static function genre(string $cle): string
    {
        return self::MESSAGES[$cle]['genre'];
    }

    /** Destinataires proposés : ceux d'un événement, sauf pour les messages qui concernent tout le monde. */
    public static function cible(string $cle): string
    {
        return self::MESSAGES[$cle]['cible'] ?? 'evenement';
    }

    /** @return array<string, string> clé => nom */
    public static function noms(?string $genre = null): array
    {
        return array_map(fn (array $m) => $m['nom'], array_filter(self::MESSAGES, fn (array $m) => $genre === null || $m['genre'] === $genre));
    }

    public static function demande(?string $cle, string $champ): bool
    {
        return in_array($champ, self::MESSAGES[$cle]['champs'] ?? [], true);
    }

    /**
     * Message rédigé avec les informations déjà connues.
     *
     * @param  array<string, mixed>  $infos  champs du formulaire
     * @return array{sujet: string, message: string, bouton_texte: string, bouton_url: string}
     */
    public static function rediger(string $cle, array $infos = []): array
    {
        $m = self::MESSAGES[$cle];
        $depart = filled($infos['depart_id'] ?? null) ? Depart::find($infos['depart_id']) : null;
        $evenement = $depart?->evenement ?? (filled($infos['evenement_id'] ?? null) ? Evenement::find($infos['evenement_id']) : null);
        $quand = $depart?->depart_at ?? $evenement?->debut_at;
        $valeurs = [
            '{evenement}' => $evenement ? '« '.trim($evenement->titre).' »' : null,
            '{date}' => $quand ? 'le '.$quand->locale('fr')->translatedFormat('l j F') : null,
            '{ancienne_heure}' => self::heure($infos['ancienne_heure'] ?? null) ?? $depart?->depart_at->format('H\hi'),
            '{nouvelle_heure}' => self::heure($infos['nouvelle_heure'] ?? null),
            '{nouvelle_date}' => filled($infos['nouvelle_date'] ?? null) ? rescue(fn () => Carbon::parse($infos['nouvelle_date'])->locale('fr')->translatedFormat('l j F Y'), null, false) : null,
            '{duree}' => $infos['duree'] ?? null, '{raison}' => $infos['raison'] ?? null,
            '{ancien_lieu}' => $infos['ancien_lieu'] ?? null, '{nouveau_lieu}' => $infos['nouveau_lieu'] ?? null,
        ];
        $remplir = fn (string $texte) => strtr($texte, array_map(fn ($v) => trim((string) $v) === '' ? '…' : trim((string) $v), $valeurs));
        [$bouton, $page] = $m['bouton'];

        return ['sujet' => mb_substr($remplir($m['sujet']), 0, 150), 'message' => $remplir($m['message']),
            'bouton_texte' => $bouton, 'bouton_url' => $page === 'chaine' ? Services::chaine() : route($page)];
    }

    /** « 12:00:00 » → « 12h00 ». */
    private static function heure(mixed $heure): ?string
    {
        return preg_match('/^(\d{1,2}):(\d{2})/', (string) $heure, $m) ? str_pad($m[1], 2, '0', STR_PAD_LEFT).'h'.$m[2] : null;
    }
}
