<?php

namespace App\Support;

use App\Models\Message;
use Illuminate\Support\Facades\URL;

/** Demande de devis pour un événement : ce qu'il faut savoir pour fixer un prix, et ce qui manque encore. */
final class DemandeTransport
{
    public const TYPES = [
        'concert' => 'Concert, spectacle',
        'festival' => 'Festival',
        'match' => 'Match, compétition',
        'soiree' => 'Soirée, gala',
        'sortie' => 'Sortie entre amis ou en famille',
        'anniversaire' => 'Anniversaire',
        'ceremonie' => 'Mariage, baptême, funérailles',
        'entreprise' => 'Sortie ou séminaire d’entreprise',
        'religieux' => 'Événement religieux',
        'autre' => 'Autre',
    ];

    /** Événements ouverts au public : chacun réserve sa place sur le site. Les autres sont des trajets privés, avec un prix pour le groupe. */
    private const PUBLICS = ['concert', 'festival', 'match', 'soiree'];

    public const TRAJETS = ['aller_retour' => 'Aller et retour', 'aller_simple' => 'Aller seulement', 'a_definir' => 'À définir'];

    /** Durée de validité du lien envoyé au client. */
    public const JOURS_LIEN = 30;

    /** Trajet privé : un seul groupe, qui paie le véhicule. Sans type connu (anciennes demandes), on se fie au nombre de personnes. */
    public static function estPrive(Message $m): bool
    {
        return $m->type_evenement
            ? ! in_array($m->type_evenement, self::PUBLICS, true)
            : $m->participants !== null && $m->participants <= 60;
    }

    /** @return array<string, string> champ => question à poser au client */
    public static function manquants(Message $m): array
    {
        if (! $m->estOrganisateur()) {
            return [];
        }
        $questions = [
            'type_evenement' => 'De quel événement s’agit-il ? (anniversaire, sortie entre amis, concert…)',
            'date_evenement' => 'Quelle est la date ?',
            'lieu' => 'Où allez-vous exactement ?',
            'participants' => 'Combien de personnes voyagent ?',
            'points_ramassage' => self::nombresManquants($m)
                ? 'Combien de personnes montent à chaque point de ramassage ?'
                : 'Quels sont les points de ramassage, et combien de personnes montent à chacun ? (quartier et repère précis)',
            'heure_depart' => 'À quelle heure voulez-vous partir ?',
            'heure_retour' => 'À quelle heure voulez-vous rentrer, et quel jour ?',
            'deroulement' => 'Comment va se dérouler la journée ? (programme, arrêts, attente du chauffeur sur place)',
        ];
        if ($m->type_trajet === 'aller_simple') {
            unset($questions['heure_retour']);
        }

        return array_filter($questions, fn ($q, $champ) => blank($m->{$champ}) || ($champ === 'points_ramassage' && self::nombresManquants($m)), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Points de ramassage, un par ligne : « Cocody, pharmacie Saint-Jean : 2 personnes ». Le nombre est facultatif.
     *
     * @return list<array{lieu: string, nb: string}>
     */
    public static function arrets(?string $texte): array
    {
        return collect(preg_split('/\R/u', (string) $texte))->map(fn ($l) => trim($l))->filter()
            ->map(fn ($l) => preg_match('/^(.+?)\s*:\s*(\d+) personnes?$/u', $l, $x) ? ['lieu' => $x[1], 'nb' => $x[2]] : ['lieu' => $l, 'nb' => ''])
            ->values()->all();
    }

    /** @param  list<array{lieu: string, nb: int|string|null}>  $arrets */
    public static function texteArrets(array $arrets): string
    {
        return collect($arrets)->map(fn (array $a) => $a['lieu'].($a['nb'] ? ' : '.(int) $a['nb'].' personne'.((int) $a['nb'] > 1 ? 's' : '') : ''))->implode("\n");
    }

    /** Petit groupe, plusieurs points, mais on ne sait pas combien de personnes montent à chacun. */
    private static function nombresManquants(Message $m): bool
    {
        $arrets = self::arrets($m->points_ramassage);

        return count($arrets) > 1 && self::estPrive($m) && collect($arrets)->contains('nb', '');
    }

    /** Le client peut encore compléter : demande ouverte et date non passée. */
    public static function ouverte(Message $m): bool
    {
        return $m->estOrganisateur() && ! in_array($m->statut, ['traite', 'refuse'], true)
            && ! ($m->date_evenement && $m->date_evenement->lt(today()));
    }

    /** Lien personnel du client, sans compte. Il n'affiche ni son e-mail ni son téléphone. */
    public static function lien(Message $m, bool $exemple = false): string
    {
        return url(URL::temporarySignedRoute('demande.completer', now()->addDays(self::JOURS_LIEN), ['message' => $m->id, ...($exemple ? ['exemple' => 1] : [])], absolute: false));
    }

    /** Message prêt à envoyer pour demander ce qui manque. $lien : pour WhatsApp ; dans l'e-mail, c'est un bouton. */
    public static function texteInfos(Message $m, ?string $lien = null): string
    {
        $prenom = (string) str($m->nom)->trim()->before(' ');
        $date = $m->date_evenement ? ' du '.self::jour($m) : '';
        $proche = $m->date_evenement && $m->date_evenement->lte(today()->addDays(3));

        return "Bonjour {$prenom},\n\n"
            ."Merci pour votre demande de transport « {$m->objet()} »{$date}.\n\n"
            ."Pour vérifier le véhicule disponible et vous donner un prix juste, il nous manque :\n"
            .collect(self::manquants($m))->map(fn ($q) => '- '.$q)->implode("\n")."\n\n"
            .($lien
                ? "Le plus simple est de compléter votre demande ici, en 2 minutes et sans compte :\n{$lien}\n\nVous pouvez aussi répondre à ce message."
                : 'Le plus simple est de compléter votre demande avec le bouton ci-dessous, en 2 minutes et sans compte.')
            .($proche ? "\n\nVotre départ approche : merci de nous répondre dès aujourd’hui." : '')
            ."\n\nBien cordialement,\nL’équipe CotaTrans";
    }

    public static function whatsapp(Message $m): ?string
    {
        $n = \App\Models\Billet::numeroWhatsapp($m->tel);

        return $n === '' ? null : 'https://wa.me/'.$n.'?text='.rawurlencode(self::texteInfos($m, self::lien($m)));
    }

    /** « vendredi 1er janvier » */
    public static function jour(Message $m): string
    {
        $d = $m->date_evenement->locale('fr');

        return $d->translatedFormat('l ').($d->day === 1 ? '1er' : $d->day).$d->translatedFormat(' F');
    }

    /** Horaires lisibles : « Départ à 08h00 · retour le 02/01/2027 à 03h00 ». */
    public static function horaires(Message $m): ?string
    {
        $h = fn (?string $v) => $v ? str_replace(':', 'h', $v) : null;
        $retour = $m->type_trajet === 'aller_simple' ? null : trim(($m->date_retour ? 'le '.$m->date_retour->format('d/m/Y').' ' : '').($m->heure_retour ? 'à '.$h($m->heure_retour) : ''));

        return collect([$m->heure_depart ? 'Départ à '.$h($m->heure_depart) : null, $retour ? 'retour '.$retour : null])->filter()->implode(' · ') ?: null;
    }
}
