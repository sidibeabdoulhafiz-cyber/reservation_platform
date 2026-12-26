<?php

namespace App\Models;

use App\Enums\BilletStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Billet extends Model
{
    protected $fillable = [
        'reservation_id', 'numero', 'depart_id', 'type_billet_id',
        'siege', 'nom_passager', 'tel_passager', 'statut', 'utilise_at', 'scanne_par',
        'aller_scanne_at', 'aller_scanne_par', 'retour_scanne_at', 'retour_scanne_par', 'entrees',
    ];

    protected function casts(): array
    {
        return [
            'statut' => BilletStatus::class,
            'siege' => 'integer',
            'utilise_at' => 'datetime',
            'aller_scanne_at' => 'datetime',
            'retour_scanne_at' => 'datetime',
            'entrees' => 'array',
        ];
    }

    /** Nom du fichier PDF : « Billet-Yao-Kouassi-TR-ABCD-1234.pdf ». Le numéro évite que deux fichiers se remplacent. */
    public function nomFichier(): string
    {
        $nom = trim(mb_substr(\Illuminate\Support\Str::slug((string) $this->nom_passager, '-', 'fr'), 0, 50), '-');

        return 'Billet-'.($nom !== '' ? \Illuminate\Support\Str::title($nom).'-' : '').$this->numero.'.pdf';
    }

    /** Lien personnel (signé) vers CE billet seulement : il s'ouvre sans compte et ne montre aucun autre billet. */
    public function lienPublic(string $route = 'billet.public'): string
    {
        return url(\Illuminate\Support\Facades\URL::signedRoute($route, ['billet' => $this->getKey()], absolute: false));
    }

    /** Message prêt à envoyer sur WhatsApp, directement au passager si son numéro est connu. */
    public function lienWhatsapp(): string
    {
        return 'https://wa.me/'.self::numeroWhatsapp($this->tel_passager).'?text='.rawurlencode($this->messagePartage()."\n".$this->lienPublic()."\n\nInfos sur vos trajets, chaîne CotaTrans : ".\App\Support\Services::chaine());
    }

    /** Date de présence du passager, celle choisie à la réservation. */
    public function dateVoyage(string $format = 'l j F'): ?string
    {
        return Evenement::dateChoisie($this->depart, $this->typeBillet, $format);
    }

    public function messagePartage(): string
    {
        $evt = $this->depart?->evenement ?? $this->typeBillet?->evenement;
        $prenom = \Illuminate\Support\Str::of((string) $this->nom_passager)->before(' ');

        return 'Bonjour '.$prenom.', voici votre billet CotaTrans'.($evt ? ' pour '.$evt->titre.($evt->surPlusieursJours() ? ', '.$this->dateVoyage() : '') : '').', au nom de '.$this->nom_passager.'. Présentez ce QR code '.($this->depart_id ? 'à la montée dans le car' : 'à l’entrée').'. Il est personnel : ne le transférez pas.';
    }

    /** Numéro au format international pour wa.me (vide si inutilisable : WhatsApp demande alors le contact). */
    public static function numeroWhatsapp(?string $tel): string
    {
        $n = preg_replace('/\D/', '', (string) $tel) ?? '';
        $n = strlen($n) === 10 ? '225'.$n : $n;

        return strlen($n) >= 11 && strlen($n) <= 15 ? $n : '';
    }

    public function reservation(): BelongsTo
    {
        return $this->belongsTo(Reservation::class);
    }

    public function depart(): BelongsTo
    {
        return $this->belongsTo(Depart::class);
    }

    public function typeBillet(): BelongsTo
    {
        return $this->belongsTo(TypeBillet::class);
    }

    public function controleur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'scanne_par');
    }
}
