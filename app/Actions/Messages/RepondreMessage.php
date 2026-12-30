<?php

namespace App\Actions\Messages;

use App\Mail\ReponseMessage;
use App\Models\Message;
use App\Models\User;
use App\Support\DemandeTransport;
use Illuminate\Support\Facades\Mail;

/** Envoie la réponse de l'équipe par e-mail et la garde dans l'historique du message. */
class RepondreMessage
{
    public function handle(Message $message, string $sujet, string $texte, ?string $statut = null, ?User $par = null, bool $completer = false): void
    {
        try {
            Mail::to($message->email, $message->nom)->send(new ReponseMessage($message, $sujet, $texte, $completer));
        } catch (\Throwable $e) {
            \App\Support\JournalEmails::echec((string) $message->email, 'ReponseMessage', $e);
            throw $e;
        }

        $message->ajouterReponse($sujet, $texte, $par?->name);

        if ($statut && $statut !== $message->statut) {
            $message->update(['statut' => $statut]);
        }
    }

    /** Texte proposé par défaut dans la fenêtre « Répondre ». */
    public static function modele(Message $m): string
    {
        $prenom = (string) str($m->nom)->before(' ');

        if ($m->estOrganisateur() && DemandeTransport::estPrive($m)) {
            $arrets = preg_split('/\s*\R\s*/u', (string) $m->points_ramassage, -1, PREG_SPLIT_NO_EMPTY);
            $quand = $m->date_evenement ? ' le '.DemandeTransport::jour($m) : '';

            return "Bonjour {$prenom},\n\n"
                ."Merci pour votre demande de transport pour « {$m->evenement} »{$quand}. Voici notre proposition, pour votre groupe uniquement :\n"
                .'- Trajet : '.match (count($arrets)) {
                    0 => $m->quartiers ?: '…', 1 => $arrets[0], default => DemandeTransport::arrets($m->points_ramassage)[0]['lieu']
                }.' vers '.($m->lieu ?: '…').(count($arrets) > 1 ? ', avec '.(count($arrets) - 1).' arrêt'.(count($arrets) > 2 ? 's' : '').' en route' : '')."\n"
                .(count($arrets) > 1 ? '- Ramassage : '.implode(' ; ', $arrets)."\n" : '')
                .($m->cotatrans_gere ? "- Points de ramassage et heures de passage que nous vous proposons : …\n" : '')
                .'- Horaires : '.(DemandeTransport::horaires($m) ?? '…')."\n"
                .'- Nombre de personnes : '.($m->participants ?: '…')."\n"
                ."- Véhicule avec chauffeur : …\n"
                ."- Prix total : … FCFA\n\n"
                ."Si cela vous convient, confirmez-nous votre accord et nous vous indiquerons comment payer.\n\n"
                ."Bien cordialement,";
        }

        if ($m->estOrganisateur()) {
            return "Bonjour {$prenom},\n\n"
                ."Merci pour votre demande de transport pour « {$m->evenement} ».\n\n"
                ."Nous pouvons organiser l’aller-retour de votre public avec les éléments suivants :\n"
                .'- '.($m->cotatrans_gere ? 'Points de ramassage et heures que nous vous proposons ('.$m->quartiers.') : …' : 'Lignes et arrêts proposés : '.(implode(' ; ', preg_split('/\s*\R\s*/u', (string) $m->points_ramassage, -1, PREG_SPLIT_NO_EMPTY)) ?: '…'))."\n"
                ."- Nombre de cars / places : …\n"
                ."- Tarif aller-retour par passager : … FCFA\n\n"
                ."Dès votre accord, nous publions la page de réservation et vous envoyons le lien à partager avec votre public.\n\n"
                ."Bien cordialement,";
        }

        return "Bonjour {$prenom},\n\nMerci pour votre message.\n\n…\n\nBien cordialement,";
    }
}
