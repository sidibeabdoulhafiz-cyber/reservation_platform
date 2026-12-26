<?php

namespace App\Support;

use App\Models\Depart;
use App\Models\User;
use Illuminate\Support\Str;

/** Messages prêts pour l'agent de bord : il choisit, relit, puis envoie. Seules les informations connues sont proposées. */
final class MessagesAgent
{
    /**
     * @param  string|null  $lieu  arrêt du client ; null : message à tous les clients du départ
     * @return array<string, array<string, string>> moment => [nom court => message]
     */
    public static function pour(Depart $d, User $agent, ?string $lieu = null, bool $aTous = false): array
    {
        $evt = $d->evenement ? ' pour « '.trim($d->evenement->titre).' »' : '';
        $prenom = Str::before(trim($agent->name), ' ');
        $v = $d->vehicule;
        $car = $v ? collect([$v->couleurNom() ? mb_strtolower($v->couleurNom()) : null, $v->immatriculation ? 'plaque '.$v->immatriculation : null])->filter()->implode(', ') : '';
        $retour = $d->retour_at ? $d->retour_at->locale('fr')->translatedFormat('l j F à H\hi') : null;
        $sur = $d->evenement?->lieu;

        return array_filter(array_map('array_filter', [
            'Avant le départ' => [
                'Je me présente' => 'Bonjour, je suis '.$prenom.', votre agent de bord'.$evt.'. Écrivez-moi ici pour toute question sur le voyage.',
                'Rappel du rendez-vous' => $lieu ? 'Bonjour, votre rendez-vous : '.$lieu.'. Merci d’arriver 10 minutes avant, le car ne pourra pas attendre.'
                    : 'Bonjour, merci d’être à votre point de ramassage 10 minutes avant l’heure de passage. Le car ne pourra pas attendre.',
                'Préparer le QR code' => 'Pensez à préparer votre QR code, à l’écran ou imprimé. Chaque passager présente le sien à la montée.',
                'Reconnaître le car' => $car !== '' ? 'Pour reconnaître votre car : '.$car.'.' : null,
            ],
            'Au point de ramassage' => [
                'Nous arrivons' => 'Nous arrivons dans environ 10 minutes. Merci de vous tenir prêt au point de ramassage.',
                'Le car est là' => $aTous ? 'Le car est arrivé au point de ramassage. Si c’est votre arrêt, vous pouvez monter avec votre QR code.' : 'Le car est arrivé à votre point de ramassage. Vous pouvez monter, avec votre QR code.',
                'Départ dans 5 minutes' => 'Le car repart dans 5 minutes. Merci de nous rejoindre tout de suite.',
                'Où êtes-vous ?' => $aTous ? null : 'Je suis au point de ramassage et je ne vous vois pas. Où êtes-vous ?',
                'Dernier appel' => $aTous ? null : 'Dernier appel : le car doit repartir, les autres passagers nous attendent. Répondez-moi vite si vous êtes tout près.',
            ],
            'En cas de problème' => [
                'Retard, embouteillages' => 'Nous avons du retard à cause des embouteillages. Restez à votre point de ramassage, nous passons bien vous chercher. Toutes nos excuses pour cette attente.',
                'Panne du car' => 'Notre car a un problème technique. L’équipe CotaTrans s’en occupe et je vous tiens informé ici. Toutes nos excuses pour cette attente.',
                'Le car est parti' => $aTous ? null : 'Le car a dû partir à l’heure pour les autres passagers. Nous sommes désolés que vous l’ayez manqué. Écrivez à l’équipe CotaTrans depuis la page « Nous contacter » du site.',
            ],
            'Pour le retour' => [
                'Heure du retour' => $retour ? 'Le car du retour part '.$retour.($sur ? ' (lieu : '.$sur.')' : '').'. Soyez là 10 minutes avant, avec votre billet.' : null,
                'Rejoindre le car' => 'Le car est prêt pour le retour. Merci de nous rejoindre maintenant, avec votre billet.',
                'Départ du retour dans 10 minutes' => 'Le car du retour part dans 10 minutes. Il ne pourra pas attendre les retardataires.',
                'Objet oublié' => 'Avez-vous oublié quelque chose dans le car ? Vérifiez vos affaires et écrivez-moi ici si un objet vous manque.',
                'Merci et au revoir' => 'Merci d’avoir voyagé avec CotaTrans. Bon retour chez vous et à bientôt à bord !',
            ],
            'Réponses' => $aTous ? [] : [
                'Bien reçu' => 'Merci, c’est bien noté.',
                'Je vérifie' => 'Je vérifie et je vous réponds dans quelques minutes.',
                'Changer d’arrêt' => 'Le point de ramassage se change au plus tard la veille du départ, depuis votre réservation. L’équipe CotaTrans valide ensuite votre demande.',
                'Payer à la montée' => 'Si vous avez choisi de payer à la montée, préparez le montant exact, en espèces ou par mobile money.',
            ],
        ]));
    }
}
