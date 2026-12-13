<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Voyages de groupe et transport régulier : villes desservies, pages de destination (référencement), réglages.
 * Distances et durées sont des ordres de grandeur par la route, affichés avec « environ ».
 */
final class TransportGroupe
{
    /** Durée retenue pour bloquer un véhicule sur un trajet interurbain (trajet + attente + marge), en heures. */
    public const DUREE_OCCUPATION_HEURES = 10;

    /** Pages de destination au départ d'Abidjan : slug => [ville, km, durée, phrase]. */
    public const DESTINATIONS = [
        'abidjan-yamoussoukro' => ['Yamoussoukro', 240, '3 h', 'la capitale politique, sa basilique Notre-Dame-de-la-Paix et ses séminaires, congrès et sorties scolaires'],
        'abidjan-bouake' => ['Bouaké', 350, '5 h', 'la grande ville du centre, pour les mariages, funérailles, rencontres sportives et retours au village'],
        'abidjan-san-pedro' => ['San-Pédro', 340, '5 h 30', 'le port de l’Ouest et ses plages, pour les séminaires d’entreprise et les séjours de groupe'],
        'abidjan-korhogo' => ['Korhogo', 630, '9 h', 'la capitale du Poro, pour les grands déplacements familiaux et associatifs vers le Nord'],
        'abidjan-daloa' => ['Daloa', 380, '6 h', 'la cité des Antilopes, pour les cérémonies, les tournées et les déplacements d’équipes'],
        'abidjan-man' => ['Man', 570, '8 h', 'la ville des 18 montagnes et ses cascades, pour les excursions et voyages d’études'],
        'abidjan-gagnoa' => ['Gagnoa', 270, '4 h', 'au cœur de la région du Gôh, pour les funérailles, mariages et rencontres familiales'],
        'abidjan-abengourou' => ['Abengourou', 210, '3 h 30', 'dans l’Indénié-Djuablin, pour les fêtes traditionnelles et les déplacements de délégations'],
        'abidjan-divo' => ['Divo', 200, '3 h', 'dans le Lôh-Djiboua, pour les cérémonies familiales et les sorties de groupe'],
        'abidjan-grand-bassam' => ['Grand-Bassam', 40, '45 min', 'la ville historique classée à l’UNESCO et ses plages, pour les sorties d’entreprise, d’école ou d’église'],
        'abidjan-assinie' => ['Assinie', 80, '1 h 30', 'les plages et hôtels d’Assinie-Mafia, pour les week-ends, séminaires et fêtes de fin d’année'],
    ];

    /** Villes proposées dans le formulaire (la saisie libre reste possible). */
    public const VILLES = [
        'Abidjan', 'Yamoussoukro', 'Bouaké', 'San-Pédro', 'Korhogo', 'Daloa', 'Man', 'Gagnoa', 'Abengourou', 'Divo',
        'Grand-Bassam', 'Assinie', 'Jacqueville', 'Dabou', 'Agboville', 'Adzopé', 'Aboisso', 'Bondoukou',
        'Séguéla', 'Odienné', 'Ferkessédougou', 'Katiola', 'Dimbokro', 'Toumodi', 'Bouaflé', 'Sinfra', 'Soubré',
        'Sassandra', 'Guiglo', 'Duékoué', 'Tiassalé', 'Grand-Lahou', 'Bingerville', 'Anyama',
    ];

    public const MOTIFS = [
        'famille' => 'Famille, mariage, baptême',
        'funerailles' => 'Funérailles',
        'entreprise' => 'Séminaire ou sortie d’entreprise',
        'eglise' => 'Église, mosquée, association',
        'ecole' => 'Sortie scolaire ou universitaire',
        'sport' => 'Équipe sportive, supporters',
        'tourisme' => 'Excursion, tourisme',
        'autre' => 'Autre',
    ];

    public const TYPES_CLIENT = [
        'ecole' => 'École (primaire, collège, lycée)',
        'universite' => 'Université ou grande école',
        'entreprise' => 'Entreprise ou administration',
    ];

    public const JOURS = ['lun' => 'Lundi', 'mar' => 'Mardi', 'mer' => 'Mercredi', 'jeu' => 'Jeudi', 'ven' => 'Vendredi', 'sam' => 'Samedi', 'dim' => 'Dimanche'];

    public const SERVICES = ['matin_soir' => 'Matin et soir', 'matin' => 'Matin seulement', 'soir' => 'Soir seulement'];

    /** Communes et grands quartiers du District d'Abidjan, pour les zones de ramassage. */
    public const COMMUNES_ABIDJAN = [
        'Abobo', 'Adjamé', 'Attécoubé', 'Cocody', 'Koumassi', 'Marcory', 'Plateau', 'Port-Bouët', 'Treichville', 'Yopougon',
        'Bingerville', 'Anyama', 'Songon', 'Riviera', 'Angré', 'Deux-Plateaux', 'Zone 4',
    ];

    /** @return array{slug:string, ville:string, km:int, duree:string, phrase:string}|null */
    public static function destination(?string $slug): ?array
    {
        if (! $slug || ! isset(self::DESTINATIONS[$slug])) {
            return null;
        }
        [$ville, $km, $duree, $phrase] = self::DESTINATIONS[$slug];

        return compact('slug', 'ville', 'km', 'duree', 'phrase');
    }

    public static function jeton(): string
    {
        return Str::random(40);
    }

    public static function fcfa(int $v): string
    {
        return number_format($v, 0, ',', ' ').' FCFA';
    }
}
