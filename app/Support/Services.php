<?php

namespace App\Support;

/** Les services CotaTrans, au même endroit pour la page « Nos services », l'accueil et les e-mails de remerciement. */
final class Services
{
    /** Présentation de CotaTrans, reprise telle quelle dans tous les e-mails et messages. */
    public const DESCRIPTION = 'Votre transport en car avec chauffeur, à Abidjan et vers les autres villes de Côte d’Ivoire : personnel, élèves, équipes et clubs, voyages de groupe, trajets privés et événements.';

    public const MISSION = 'Notre mission : vous emmener et vous ramener simplement, pour vos événements comme au quotidien.';

    /** Chaîne WhatsApp officielle, utilisée tant qu'aucune autre chaîne n'est réglée dans le back-office. */
    public const CHAINE = 'https://whatsapp.com/channel/0029VbEXAGr8kyyJXKjKPJ2n';

    /** Lien de la chaîne : celui des Réglages si c'est bien une chaîne (pas un groupe ni un numéro). */
    public static function chaine(): string
    {
        $lien = trim((string) \App\Models\Setting::get('reseau_whatsapp'));

        return preg_match('#^https://(www\.)?whatsapp\.com/channel/[A-Za-z0-9]+/?$#', $lien) ? $lien : self::CHAINE;
    }

    /** Services cités en bas des e-mails : nom => page. */
    public static function liens(): array
    {
        return ['Cars pour les événements' => route('home')]
            + collect(self::tous())->except('organisateur')->mapWithKeys(fn ($s) => [$s['titre'] => $s['url']])->all();
    }

    /** @return array<string, array{titre: string, court: string, pour: string, points: list<string>, ico: string, url: string, devis: string, bouton: string}> */
    public static function tous(): array
    {
        $services = [
            'personnel' => [
                'titre' => 'Transport du personnel',
                'court' => 'Vos équipes à l’heure chaque jour, en car avec chauffeur, au forfait mensuel.',
                'pour' => 'Entreprises, usines, administrations, hôtels, cliniques',
                'points' => ['Ramassage matin et soir près de chez vos employés', 'Un véhicule et un chauffeur attitrés par circuit', 'Une seule facture par mois'],
                'ico' => 'users', 'url' => route('regulier.personnel'), 'devis' => route('regulier.personnel').'#demande', 'bouton' => 'Demander un devis',
            ],
            'scolaire' => [
                'titre' => 'Transport des élèves',
                'court' => 'Le ramassage scolaire, de la maison à l’école et retour, dans toutes les communes d’Abidjan.',
                'pour' => 'Écoles, collèges, lycées, associations de parents',
                'points' => ['Points de ramassage proches des familles', 'Arrivée avant la sonnerie, retour après les cours', 'Liste des élèves de chaque circuit'],
                'ico' => 'bus', 'url' => route('regulier.scolaire'), 'devis' => route('regulier.scolaire').'#demande', 'bouton' => 'Demander un devis',
            ],
            'universitaire' => [
                'titre' => 'Transport des étudiants',
                'court' => 'Des navettes entre les quartiers, les cités et votre campus.',
                'pour' => 'Universités, grandes écoles, associations d’étudiants',
                'points' => ['Navettes calées sur vos horaires de cours', 'Au mois, au trimestre ou à l’année', 'Vacances exclues sur demande'],
                'ico' => 'flag', 'url' => route('regulier.scolaire', ['pour' => 'universite']), 'devis' => route('regulier.scolaire', ['pour' => 'universite']).'#demande', 'bouton' => 'Demander un devis',
            ],
            'equipes' => [
                'titre' => 'Transport des équipes et des clubs',
                'court' => 'Votre équipe au stade ou au gymnase, à l’heure, et tous ensemble au retour.',
                'pour' => 'Clubs, équipes, académies, fédérations, supporters',
                'points' => ['Matchs à domicile, à l’extérieur et tournois', 'De la place pour les joueurs, le staff et les sacs', 'Aller et retour avec le même véhicule'],
                'ico' => 'ball', 'url' => route('groupe.equipes'), 'devis' => route('groupe.equipes').'#demande', 'bouton' => 'Demander un devis',
            ],
            'groupe' => [
                'titre' => 'Voyage de groupe',
                'court' => 'Un car avec chauffeur pour aller de ville en ville : Yamoussoukro, Bouaké, San-Pédro…',
                'pour' => 'Familles, associations, églises, mosquées, clubs',
                'points' => ['Aller simple ou aller-retour', 'Mariages, funérailles, pèlerinages, sorties', 'Devis gratuit, sans engagement'],
                'ico' => 'route', 'url' => route('groupe.demande'), 'devis' => route('groupe.demande'), 'bouton' => 'Demander un devis',
            ],
            'vip' => [
                'titre' => 'Transport privé',
                'court' => 'Un véhicule avec chauffeur rien que pour vous et vos proches.',
                'pour' => 'Couples, familles, invités, déplacements professionnels',
                'points' => ['Vous choisissez l’heure et le lieu de départ', 'Chauffeur dédié', 'Pour un événement ou toute autre sortie'],
                'ico' => 'crown', 'url' => route('vip.demande'), 'devis' => route('vip.demande'), 'bouton' => 'Réserver un véhicule',
            ],
            'organisateur' => [
                'titre' => 'Transport de votre événement',
                'court' => 'Vous organisez un concert, un match ou une fête ? Nous amenons et ramenons votre public.',
                'pour' => 'Promoteurs, clubs, entreprises, mairies',
                'points' => ['Des départs depuis plusieurs communes', 'Réservation et billets QR sur CotaTrans', 'Le retour organisé après l’événement'],
                'ico' => 'ticket', 'url' => route('organisateurs'), 'devis' => route('organisateurs'), 'bouton' => 'Parler de mon événement',
            ],
        ];
        if (! TransportVip::actif()) {
            unset($services['vip']);
        }

        return $services;
    }

    /** Lien WhatsApp de l'équipe avec un message déjà écrit, ou null si le numéro n'est pas réglé. */
    public static function whatsapp(string $message = 'Bonjour CotaTrans, je souhaite des informations sur vos services de transport.'): ?string
    {
        $n = \App\Models\Billet::numeroWhatsapp((string) \App\Models\Setting::get('whatsapp_numero'));

        return $n === '' ? null : 'https://wa.me/'.$n.'?text='.rawurlencode($message);
    }
}
