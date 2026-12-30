<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Enums\ReservationType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reservation extends Model
{
    protected $fillable = [
        'ref', 'user_id', 'type', 'depart_id', 'zone_id', 'type_billet_id',
        'quantite', 'passagers', 'prix_unitaire', 'prix_initial', 'promotion_id', 'montant', 'statut', 'expire_at',
        'remboursement_a_faire', 'rembourse_at', 'saspay_session_id', 'checkout_url', 'reservation_vip_id', 'nature_paiement', 'voyage_groupe_id', 'jour_j_at', 'renfort_at',
        'pour_tiers', 'passagers_tel', 'proches_masques_at', 'reprise_proposee_at', 'reprise_reponse', 'reprise_reponse_at', 'reprise_classee_at', 'annulee_client_at',
        'rembourse_reference', 'rembourse_preuve', 'reclamation_close_at',
        'preuve_envoi_at', 'preuve_envoyee_at', 'rembourse_mail_demande_at', 'rembourse_mail_at',
        'absence_question_at', 'absence_client', 'absence_client_at', 'absence_reglee_at',
        'a_rembourser_at', 'rembourse_question_at', 'rembourse_client', 'rembourse_client_at',
    ];

    protected static function booted(): void
    {
        // Dès qu'une réservation devient « à rembourser » : date gardée, et le client pourra être interrogé (une fois) plus tard.
        static::saving(function (self $r) {
            if ($r->remboursement_a_faire && $r->isDirty('remboursement_a_faire')) {
                $r->forceFill(['a_rembourser_at' => now(), 'rembourse_question_at' => null, 'rembourse_client' => null, 'rembourse_client_at' => null]);
            }
        });
        // Client changé de car (fusion, véhicule supplémentaire) : sa discussion le suit chez le nouvel agent.
        static::updated(function (self $r) {
            $avant = $r->getOriginal('depart_id');
            if ($r->wasChanged('depart_id') && $avant && $r->depart_id && $r->user_id
                && ! self::where('depart_id', $avant)->where('user_id', $r->user_id)->attendues()->exists()) {
                MessageVoyage::where('depart_id', $avant)->where('client_id', $r->user_id)->update(['depart_id' => $r->depart_id]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'remboursement_a_faire' => 'boolean',
            'rembourse_at' => 'datetime',
            'a_rembourser_at' => 'datetime',
            'rembourse_question_at' => 'datetime',
            'rembourse_client_at' => 'datetime',
            'type' => ReservationType::class,
            'statut' => ReservationStatus::class,
            'quantite' => 'integer',
            'passagers' => 'array',
            'prix_unitaire' => 'integer',
            'prix_initial' => 'integer',
            'montant' => 'integer',
            'expire_at' => 'datetime',
            'jour_j_at' => 'datetime',
            'renfort_at' => 'datetime',
            'reprise_proposee_at' => 'datetime',
            'reprise_reponse_at' => 'datetime',
            'reprise_classee_at' => 'datetime',
            'annulee_client_at' => 'datetime',
            'reclamation_close_at' => 'datetime',
            'preuve_envoi_at' => 'datetime',
            'preuve_envoyee_at' => 'datetime',
            'rembourse_mail_demande_at' => 'datetime',
            'rembourse_mail_at' => 'datetime',
            'absence_question_at' => 'datetime',
            'absence_client_at' => 'datetime',
            'absence_reglee_at' => 'datetime',
            'pour_tiers' => 'boolean',
            'passagers_tel' => 'array',
            'proches_masques_at' => 'datetime',
        ];
    }

    /**
     * Noms des passagers, un par place. Les noms manquants sont complétés par le nom du payeur
     * (passager 1) ou « Passager N ».
     *
     * @return list<string>
     */
    public function nomsPassagers(): array
    {
        $noms = array_values(array_map(fn ($n) => trim((string) $n), (array) ($this->passagers ?? [])));
        $payeur = $this->user?->name ?? 'Passager 1';

        $liste = [];
        for ($i = 0; $i < (int) $this->quantite; $i++) {
            $liste[] = ($noms[$i] ?? '') !== '' ? $noms[$i] : ($i === 0 ? $payeur : 'Passager '.($i + 1));
        }

        return $liste;
    }

    /** Billets utilisables, dans l'ordre des passagers. */
    public function billetsActifs(): \Illuminate\Support\Collection
    {
        return $this->billets->where('statut', '!=', \App\Enums\BilletStatus::Annule)->sortBy('id')->values();
    }

    /** Billet de la personne qui a réservé : le premier, sauf si la réservation est entièrement pour quelqu'un d'autre. */
    public function billetDuPayeur(): ?Billet
    {
        return $this->pour_tiers ? null : $this->billetsActifs()->first();
    }

    /** Billets achetés pour d'autres personnes : ceux que le client doit transmettre. */
    public function billetsProches(): \Illuminate\Support\Collection
    {
        return $this->pour_tiers ? $this->billetsActifs() : $this->billetsActifs()->slice(1)->values();
    }

    /** Le client paiera à la montée et rien n'est encore encaissé. */
    public function aEncaisser(): bool
    {
        return $this->jour_j_at !== null && $this->statut === ReservationStatus::APayer;
    }

    /** Numéro du client, ou du contact d'un groupe ou d'un transport privé. */
    public function telContact(): string
    {
        return trim((string) ($this->user?->tel ?: ($this->reservationVip ?? $this->voyageGroupe)?->contact_tel));
    }

    /** Le paiement qui a compté : validé, sinon le dernier envoyé. */
    public function paiementPrincipal(): ?Paiement
    {
        return $this->paiements->firstWhere('statut', \App\Enums\PaiementStatus::Valide) ?? $this->paiements->sortByDesc('id')->first();
    }

    /** « Rembourser par Wave au 07… » : le même moyen que celui du paiement. */
    public function consigneRemboursement(): string
    {
        return $this->paiementPrincipal()?->consigneRemboursement() ?? 'Moyen de paiement inconnu : demandez au client';
    }

    /** Remboursé selon l'équipe, mais le client a répondu ensuite « Non, je n'ai rien reçu ». */
    public function scopeReclamees(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereNotNull($query->qualifyColumn('rembourse_at'))->where($query->qualifyColumn('rembourse_client'), 'non')
            ->whereColumn($query->qualifyColumn('rembourse_client_at'), '>=', $query->qualifyColumn('rembourse_at'));
    }

    public function reclame(): bool
    {
        return $this->rembourse_at && $this->rembourse_client === 'non' && $this->rembourse_client_at?->gte($this->rembourse_at) && ! $this->reclamation_close_at;
    }

    /** Réponse du client : « J'ai continué avec CotaTrans » (la colonne accepte 5 lettres). */
    public const RESTE = 'reste';

    /** Un voyage existe : la réponse « J'ai continué avec CotaTrans » a un sens. */
    public function peutAvoirContinue(): bool
    {
        return $this->type === ReservationType::Transport && $this->depart !== null;
    }

    /** Le client peut dire s'il a reçu l'argent : remboursement attendu, ou noté par l'équipe et pas encore confirmé. */
    public function remboursementAConfirmer(): bool
    {
        return $this->rembourse_at ? ! in_array($this->rembourse_client, ['oui', self::RESTE], true) && ! $this->reclamation_close_at : (bool) $this->remboursement_a_faire;
    }

    /** Il a répondu « Oui, j'ai reçu l'argent » : il peut encore dire qu'il s'est trompé, tant que l'équipe n'a pas clos le dossier. */
    public function peutCorrigerReponse(): bool
    {
        return $this->rembourse_client === 'oui' && $this->rembourse_at !== null && ! $this->reclamation_close_at;
    }

    /** Le client qui paie à la montée peut annuler lui-même, tant que son car n'est pas parti et qu'il n'est pas monté. */
    public function annulableParClient(): bool
    {
        return $this->aEncaisser() && (! $this->depart || (! $this->depart->parti_at && $this->depart->depart_at->isFuture()))
            && ! $this->billets->contains(fn ($b) => $b->aller_scanne_at !== null);
    }

    /** Billets utilisables : réservation payée, ou à payer le jour J. */
    public function billetsDisponibles(): bool
    {
        return $this->statut === ReservationStatus::Payee || $this->aEncaisser();
    }

    /** Passagers attendus dans le car : réservations payées et réservations à payer le jour J. */
    public function scopeAttendues(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where(fn ($q) => $q->where($q->qualifyColumn('statut'), ReservationStatus::Payee->value)
            ->orWhere(fn ($w) => $w->whereNotNull($w->qualifyColumn('jour_j_at'))
                ->whereIn($w->qualifyColumn('statut'), [ReservationStatus::APayer->value, ReservationStatus::EnVerification->value])));
    }

    /** Annulation levée, places gardées, en attente de la confirmation du client (voir LeverAnnulation). */
    public function scopeEnReprise(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->where($query->qualifyColumn('statut'), ReservationStatus::Annulee->value)->whereNotNull($query->qualifyColumn('reprise_proposee_at'))
            ->whereNull($query->qualifyColumn('reprise_reponse'))->whereNull($query->qualifyColumn('rembourse_at'));
    }

    public function enReprise(): bool
    {
        return $this->statut === ReservationStatus::Annulee && $this->reprise_proposee_at && ! $this->reprise_reponse && ! $this->rembourse_at;
    }

    /** Page de confirmation du client, sans connexion. */
    public function lienReprise(): string
    {
        return url(\Illuminate\Support\Facades\URL::signedRoute('reprise', ['reservation' => $this->id], absolute: false));
    }

    /** Page « Avez-vous été remboursé ? », sans connexion. Lien signé, propre à cette réservation, valable 60 jours. */
    public function lienRemboursement(): string
    {
        return url(\Illuminate\Support\Facades\URL::temporarySignedRoute('remboursement.reponse', now()->addDays(60), ['reservation' => $this->id], absolute: false));
    }

    /** Passagers qui ont leur place dans le véhicule du départ (sans les groupes qui attendent un véhicule supplémentaire). */
    public function scopeDansLeVehicule(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('renfort_at'));
    }

    /** Fin du contrôle du départ : après, une réservation jamais encaissée expire. */
    public function limiteJourJ(): ?\Illuminate\Support\Carbon
    {
        $d = $this->depart;

        return $d ? ($d->retour_at ?? $d->depart_at)->copy()->addHours(24) : null;
    }

    public function getRouteKeyName(): string
    {
        return 'ref';
    }

    public function evenement(): ?Evenement
    {
        return $this->depart?->evenement ?? $this->typeBillet?->evenement ?? $this->reservationVip?->evenement;
    }

    /** Date choisie par le client (voir Evenement::dateChoisie). Transport privé ou de groupe : la date du trajet. */
    public function dateVoyage(string $format = 'l j F'): ?string
    {
        $dossier = $this->reservationVip?->depart_at ?? $this->voyageGroupe?->aller_at;

        return $dossier ? $dossier->locale('fr')->translatedFormat($format.' à H\hi') : Evenement::dateChoisie($this->depart, $this->typeBillet, $format);
    }

    /** Titre de l'événement, avec le jour choisi quand il y en a plusieurs : « Festival, samedi 26 décembre ». */
    public function titreAvecDate(): string
    {
        $evt = $this->evenement();

        return (string) $evt?->titre.($evt?->surPlusieursJours() && ($d = $this->dateVoyage()) ? ', '.$d : '');
    }

    /** Pour un paiement de transport privé : la réservation VIP payée. */
    public function reservationVip(): BelongsTo
    {
        return $this->belongsTo(ReservationVip::class);
    }

    /** Pour un paiement de voyage de groupe : le voyage payé. */
    public function voyageGroupe(): BelongsTo
    {
        return $this->belongsTo(VoyageGroupe::class);
    }

    /** Paiement d'un transport sur devis (privé ou groupe) : ni place de car, ni billet QR. */
    public function estPaiementDeDossier(): bool
    {
        return in_array($this->type, [ReservationType::Vip, ReservationType::Groupe], true);
    }

    /** Page du dossier payé (transport privé ou voyage de groupe). */
    public function lienDossier(): ?string
    {
        return match ($this->type) {
            ReservationType::Vip => $this->reservationVip ? route('vip.suivi', $this->reservationVip) : null,
            ReservationType::Groupe => $this->voyageGroupe?->urlSuivi(),
            default => null,
        };
    }

    /** Référence et trajet du dossier payé. */
    public function resumeDossier(): ?string
    {
        $d = $this->type === ReservationType::Groupe ? $this->voyageGroupe : $this->reservationVip;

        return $d ? $d->ref.' · '.$d->trajet() : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function depart(): BelongsTo
    {
        return $this->belongsTo(Depart::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function typeBillet(): BelongsTo
    {
        return $this->belongsTo(TypeBillet::class);
    }

    /** Promotion appliquée au moment de la réservation (le prix payé reste celui enregistré ici). */
    public function promotion(): BelongsTo
    {
        return $this->belongsTo(Promotion::class);
    }

    /** Réduction obtenue par place (0 sans promotion). */
    public function remiseUnitaire(): int
    {
        return $this->prix_initial ? max(0, (int) $this->prix_initial - (int) $this->prix_unitaire) : 0;
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    public function changementsArret(): HasMany
    {
        return $this->hasMany(ChangementArret::class);
    }

    /** Dernier changement de point de ramassage validé par l'équipe. */
    public function dernierChangementArret(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ChangementArret::class)->ofMany(['id' => 'max'], fn ($q) => $q->where('statut', ChangementArret::ACCEPTE));
    }

    /** Commune où le client montait avant, si l'équipe a validé un autre point. */
    public function arretAvant(): ?string
    {
        $c = $this->dernierChangementArret;

        return $c && (int) $c->nouvelle_zone_id === (int) $this->zone_id ? $c->ancienneZone?->nom : null;
    }

    public function billets(): HasMany
    {
        return $this->hasMany(Billet::class);
    }

    public function maxParCommande(): int
    {
        if ($this->type === ReservationType::Transport) {
            return (int) $this->depart?->max_par_commande ?: 8;
        }

        if ($this->estPaiementDeDossier()) {
            return 1;
        }

        return (int) $this->typeBillet?->max_par_commande ?: 2;
    }

    public function libelleOffre(): string
    {
        if ($this->type === ReservationType::Vip) {
            $vip = $this->reservationVip;

            return 'Transport privé'.($vip?->categorie ? ' '.$vip->categorie->nom : '').' · '
                .match ($this->nature_paiement) { 'acompte' => 'acompte', 'solde' => 'solde', default => 'paiement' }
                .($vip?->evenement ? ' · '.$vip->evenement->titre : '');
        }

        if ($this->type === ReservationType::Groupe) {
            $g = $this->voyageGroupe;
            $nature = match ($this->nature_paiement) {
                'acompte' => 'acompte',
                'solde' => 'solde',
                default => 'paiement',
            };

            return 'Voyage de groupe'.($g ? ' '.$g->ville_depart.' → '.$g->ville_arrivee : '').' · '.$nature;
        }

        if ($this->type === ReservationType::Transport) {
            return ($this->depart?->evenement?->titre ?? 'Départ')
                .' · '.($this->zone?->nom ?? 'Zone');
        }

        return ($this->typeBillet?->evenement?->titre ?? 'Événement')
            .' · '.($this->typeBillet?->nom ?? 'Billet');
    }
}
