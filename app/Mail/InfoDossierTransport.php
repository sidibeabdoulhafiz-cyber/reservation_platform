<?php

namespace App\Mail;

use App\Filament\Resources\TransportsReguliers\TransportRegulierResource;
use App\Filament\Resources\VoyagesGroupe\VoyageGroupeResource;
use App\Models\TransportRegulier;
use App\Models\VoyageGroupe;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** E-mail d'un voyage de groupe ou d'un contrat de transport régulier : au contact (étapes, lien de suivi) ou à l'équipe. */
class InfoDossierTransport extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public VoyageGroupe|TransportRegulier $dossier, public string $titre, public string $texte, public bool $pourEquipe = false) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->titre.' ('.$this->dossier->ref.')');
    }

    public function content(): Content
    {
        $d = $this->dossier;
        $estGroupe = $d instanceof VoyageGroupe;
        $f = fn (int $v) => number_format($v, 0, ',', ' ').' FCFA';

        $lignes = $estGroupe
            ? [
                $d->trajet().' · '.$d->nb_personnes.' personnes',
                'Aller : '.$d->aller_at->locale('fr')->translatedFormat('l j F Y à H\hi').($d->retour_at ? ' · Retour : '.$d->retour_at->locale('fr')->translatedFormat('l j F Y à H\hi') : ''),
                $d->prix_final ? 'Tarif : **'.$f($d->prix_final).'**' : null,
            ]
            : [
                $d->etablissement.' ('.$d->commune_etablissement.') · '.$d->effectif.' personnes',
                $d->libelleService().', '.$d->libelleJours().', '.$d->libellePeriode(),
                $d->prix_mensuel ? 'Tarif : **'.$f($d->prix_mensuel).' par mois**' : null,
            ];

        $url = $this->pourEquipe
            ? ($estGroupe
                ? VoyageGroupeResource::getUrl('index', panel: 'admin')
                : TransportRegulierResource::getUrl('index', panel: 'admin'))
            : $d->urlSuivi();

        return new Content(markdown: 'mail.info-dossier-transport', with: [
            'd' => $d,
            'titre' => $this->titre,
            'texte' => $this->texte,
            'lignes' => array_values(array_filter($lignes)),
            'url' => $url,
            'bouton' => $this->pourEquipe ? 'Ouvrir dans l’administration' : 'Suivre ma demande',
            'pourEquipe' => $this->pourEquipe,
        ]);
    }
}
