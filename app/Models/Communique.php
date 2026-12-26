<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/** Message de l'équipe aux clients, par e-mail : information, excuses ou nouveauté. */
class Communique extends Model
{
    public const GENRES = ['info' => 'Information', 'excuses' => 'Excuses', 'nouveaute' => 'Nouveauté'];

    public const CIBLES = [
        'evenement' => 'Les voyageurs d’un événement', 'depart' => 'Les voyageurs d’un seul car',
        'choix' => 'Des clients que je choisis', 'tous' => 'Tous les clients de CotaTrans',
    ];

    protected $fillable = ['cree_par', 'genre', 'cible', 'evenement_id', 'depart_id', 'clients', 'sujet', 'message', 'bouton_texte', 'bouton_url', 'notification', 'arrete_at'];

    protected function casts(): array
    {
        return ['clients' => 'array', 'notification' => 'boolean', 'arrete_at' => 'datetime'];
    }

    public function envois(): HasMany
    {
        return $this->hasMany(CommuniqueEnvoi::class);
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class);
    }

    public function depart(): BelongsTo
    {
        return $this->belongsTo(Depart::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cree_par');
    }

    /** Message général : le client peut se désinscrire. Un message sur son propre voyage lui arrive toujours. */
    public function general(): bool
    {
        return $this->cible === 'tous' || $this->genre === 'nouveaute';
    }

    /** Clients visés, un seul e-mail par compte. */
    public function destinataires(): Builder
    {
        $q = User::query()->where('actif', true)->whereNotNull('email')->when($this->general(), fn ($q) => $q->whereNull('offres_refusees_at'));

        return match ($this->cible) {
            'evenement' => $this->evenement_id ? $q->whereHas('reservations', fn ($r) => $this->concernees($r)
                ->where(fn ($w) => $w->whereHas('depart', fn ($d) => $d->where('evenement_id', $this->evenement_id))
                    ->orWhereHas('typeBillet', fn ($t) => $t->where('evenement_id', $this->evenement_id)))) : $q->whereRaw('1 = 0'),
            'depart' => $this->depart_id ? $q->whereHas('reservations', fn ($r) => $this->concernees($r)->where('depart_id', $this->depart_id)) : $q->whereRaw('1 = 0'),
            'choix' => $q->whereKey(array_map('intval', (array) $this->clients)),
            // Tout le monde sauf l'équipe : d'anciens comptes clients ont le rôle « user ».
            // Adresse confirmée, ou client qui a déjà réservé : pas d'e-mail vers des adresses inventées.
            'tous' => $q->whereNotIn('role', [UserRole::Admin->value, UserRole::Controleur->value, UserRole::Conducteur->value])->where(fn ($w) => $w->whereNotNull('email_verified_at')->orWhereHas('reservations')),
            default => $q->whereRaw('1 = 0'),
        };
    }

    /** Payées, à payer le jour J, en vérification, ou annulées alors qu'elles étaient payées : on doit pouvoir s'excuser auprès d'elles aussi. */
    private function concernees(Builder $r): Builder
    {
        return $r->where(fn ($q) => $q->where(fn ($a) => $a->attendues())->orWhere('statut', ReservationStatus::EnVerification->value)
            ->orWhere(fn ($a) => $a->where('statut', ReservationStatus::Annulee->value)->where(fn ($x) => $x->where('remboursement_a_faire', true)->orWhereNotNull('rembourse_at'))));
    }

    /** Fixe la liste des clients. @return int nombre de clients */
    public function preparer(): int
    {
        return DB::transaction(function () {
            $ids = $this->destinataires()->pluck('id');
            foreach ($ids->chunk(500) as $lot) {
                CommuniqueEnvoi::insertOrIgnore($lot->map(fn ($id) => ['communique_id' => $this->id, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()])->all());
            }

            return $ids->count();
        });
    }

    /** encours | termine | arrete */
    public function etat(): string
    {
        return match (true) {
            (bool) $this->arrete_at => 'arrete',
            $this->envois()->whereNull('envoye_at')->where('tentatives', '<', CommuniqueEnvoi::MAX_TENTATIVES)->exists() => 'encours',
            default => 'termine',
        };
    }
}
