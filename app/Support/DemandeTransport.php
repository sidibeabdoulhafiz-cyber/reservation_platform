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

    /** Qui réserve les places. « groupe » : pas d'événement sur le site ; « prive » : événement caché, avec un lien pour les invités. */
    public const OUVERTURES = [
        'groupe' => 'Un seul groupe : je réserve pour tout le monde',
        'prive' => 'Sur invitation : chaque invité réserve avec un lien privé',
        'public' => 'Ouvert à tous : chacun réserve sur le site',
    ];

    public const TRAJETS = ['aller_retour' => 'Aller et retour', 'aller_simple' => 'Aller seulement', 'a_definir' => 'À définir'];

    /** Durée de validité du lien envoyé au client. */
    public const JOURS_LIEN = 30;

    /** Trajet privé : un seul groupe, qui paie le véhicule. Sans type connu (anciennes demandes), on se fie au nombre de personnes. */
    public static function estPrive(Message $m): bool
    {
        if ($m->ouverture) {
            return $m->ouverture === 'groupe';
        }

        return $m->type_evenement
            ? self::ouverturePour($m->type_evenement) === 'groupe'
            : $m->participants !== null && $m->participants <= 60;
    }

    /** Réponse la plus probable selon le type d'événement ; le client peut la changer. */
    public static function ouverturePour(string $type): string
    {
        return in_array($type, self::PUBLICS, true) ? 'public' : 'groupe';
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
            'points_ramassage' => self::arretsIncomplets($m)
                ? 'Pour chaque point de ramassage : combien de personnes montent, et à quelle heure passer ?'
                : 'D’où partez-vous, et y a-t-il d’autres points de ramassage en route ? (quartier et repère précis, heure, nombre de personnes)',
            'heure_depart' => 'À quelle heure voulez-vous partir ?',
            'heure_retour' => 'À quelle heure voulez-vous rentrer, et quel jour ?',
            'deroulement' => 'Comment va se dérouler la journée ? (programme, arrêts, attente du chauffeur sur place)',
        ];
        if ($m->cotatrans_gere) {   // CotaTrans propose les points et les heures : seulement de quoi faire la proposition
            unset($questions['points_ramassage'], $questions['heure_depart']);
            $questions += [
                'quartiers' => 'Dans quels quartiers habitent les personnes à prendre ?',
                'heure_arrivee' => 'À quelle heure devez-vous être sur place ?',
            ];
        }
        if ($m->type_trajet === 'aller_simple') {
            unset($questions['heure_retour']);
        }

        return array_filter($questions, fn ($q, $champ) => blank($m->{$champ}) || ($champ === 'points_ramassage' && self::arretsIncomplets($m)), ARRAY_FILTER_USE_BOTH);
    }

    /**
     * Le point de départ, puis les arrêts en route, un par ligne : « Marcory, grand marché à 08h30 : 2 personnes ».
     * L'heure et le nombre sont facultatifs. L'heure de la première ligne est l'heure de départ de la demande.
     *
     * @return list<array{lieu: string, heure: string, nb: string}>
     */
    public static function arrets(?string $texte): array
    {
        return collect(preg_split('/\R/u', (string) $texte))->map(fn ($l) => trim($l))->filter()->values()
            ->map(function (string $l, int $i) {
                preg_match('/^(.+?)(?: à ([01]\d|2[0-3])h([0-5]\d))?(?:\s*:\s*(\d+) personnes?)?$/u', $l, $x, PREG_UNMATCHED_AS_NULL);

                return ['lieu' => $x[1] ?? $l, 'heure' => $i > 0 && isset($x[2]) ? $x[2].':'.$x[3] : '', 'nb' => (string) ($x[4] ?? '')];
            })->all();
    }

    /** @param  list<array{lieu: string, heure: ?string, nb: int|string|null}>  $arrets */
    public static function texteArrets(array $arrets): string
    {
        return collect($arrets)->map(fn (array $a) => $a['lieu'].($a['heure'] ? ' à '.str_replace(':', 'h', $a['heure']) : '')
            .($a['nb'] ? ' : '.(int) $a['nb'].' personne'.((int) $a['nb'] > 1 ? 's' : '') : ''))->implode("\n");
    }

    /** Petit groupe avec des arrêts en route, mais il manque le nombre de personnes ou une heure de passage. */
    private static function arretsIncomplets(Message $m): bool
    {
        $arrets = collect(self::arrets($m->points_ramassage));

        return $arrets->count() > 1 && self::estPrive($m)
            && ($arrets->contains('nb', '') || ($m->heure_depart && $arrets->skip(1)->contains('heure', '')));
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
            .(isset(self::manquants($m)['points_ramassage']) ? "\n\nVous ne savez pas où ni à quelle heure prendre tout le monde ? Choisissez « Je laisse CotaTrans gérer » : nous vous ferons une proposition." : '')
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

        $texte = collect([$m->heure_depart ? 'Départ à '.$h($m->heure_depart) : null, $m->heure_arrivee ? 'sur place à '.$h($m->heure_arrivee) : null, $retour ? 'retour '.$retour : null])->filter()->implode(' · ');

        return $texte === '' ? null : mb_strtoupper(mb_substr($texte, 0, 1)).mb_substr($texte, 1);
    }
}
