<?php

namespace App\Models;

use App\Enums\ReservationStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/** Note et commentaire d'un client sur un événement. Un avis par client et par événement. */
class Avis extends Model
{
    protected $table = 'avis';

    protected $fillable = ['user_id', 'evenement_id', 'note', 'texte', 'photo_path', 'accord_public', 'publie_at', 'vu_at'];

    protected function casts(): array
    {
        return ['note' => 'integer', 'accord_public' => 'boolean', 'publie_at' => 'datetime', 'vu_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::deleted(fn (Avis $a) => $a->photo_path && Storage::disk('public')->delete($a->photo_path));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class);
    }

    /** Avis visibles sur le site : accord du client et choix de l'administrateur. */
    public function scopePublics(Builder $query): void
    {
        $query->publies()->clients();
    }

    /** Publiés, essais compris : ce que voit un administrateur connecté sur l'accueil. */
    public function scopePublies(Builder $query): void
    {
        $query->whereNotNull('publie_at')->where('accord_public', true)->whereHas('user', fn ($q) => $q->where('actif', true));
    }

    /** Essais : avis d'un administrateur qui n'a pas voyagé pour cet événement. Même chemin que les autres, mais jamais montrés au public ni comptés. */
    public function scopeEssais(Builder $query): void
    {
        $evt = fn ($q) => $q->whereColumn($q->qualifyColumn('evenement_id'), 'avis.evenement_id');
        $query->whereHas('user', fn ($u) => $u->where('role', 'admin')->whereDoesntHave('reservations', fn ($r) => $r
            ->where('statut', ReservationStatus::Payee->value)->where(fn ($w) => $w->whereHas('depart', $evt)->orWhereHas('typeBillet', $evt))));
    }

    /** Vrais avis de clients. */
    public function scopeClients(Builder $query): void
    {
        $query->whereNot(fn ($q) => $q->essais());
    }

    public function estEssai(): bool
    {
        return $this->user?->role === 'admin' && $this->evenement && ! self::aVoyage($this->user, $this->evenement);
    }

    public function decider(bool $public): void
    {
        $this->update(['publie_at' => $public && $this->accord_public ? ($this->publie_at ?? now()) : null, 'vu_at' => now()]);
    }

    /** « Karim B. » : le nom de famille complet n'est jamais affiché en public. */
    public function nomPublic(): string
    {
        $mots = self::mots($this->user?->name);

        return count($mots) > 1 ? $mots[0].' '.Str::upper(Str::substr(end($mots), 0, 1)).'.' : ($mots[0] ?? 'Client');
    }

    /** « KB » pour Karim Bamba. */
    public function initiales(): string
    {
        $mots = self::mots($this->user?->name);
        $lettres = count($mots) > 1 ? [$mots[0], end($mots)] : array_slice($mots, 0, 1);

        return Str::upper(implode('', array_map(fn ($m) => Str::substr($m, 0, 1), $lettres))) ?: 'C';
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? Storage::disk('public')->url($this->photo_path) : $this->user?->photoUrl();
    }

    /** Lien personnel vers la page d'avis, sans connexion. */
    public static function lien(User $user, Evenement $evenement, string $route = 'avis'): string
    {
        return url(URL::signedRoute($route, ['user' => $user->id, 'evenement' => $evenement->id], absolute: false));
    }

    /** Seuls les clients qui ont payé pour cet événement peuvent donner un avis. */
    public static function aVoyage(User $user, Evenement $evenement): bool
    {
        return $user->reservations()->where('statut', ReservationStatus::Payee->value)
            ->where(fn ($w) => $w->whereHas('depart', fn ($d) => $d->where('evenement_id', $evenement->id))
                ->orWhereHas('typeBillet', fn ($t) => $t->where('evenement_id', $evenement->id)))->exists();
    }

    /** @return list<string> */
    private static function mots(?string $nom): array
    {
        return array_values(preg_split('/\s+/u', trim((string) $nom), -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }
}
