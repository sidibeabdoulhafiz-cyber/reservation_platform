<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Diapositive du carrousel de l'accueil.
 * - « libre » : image, titre, texte et bouton saisis dans l'administration.
 * - « evenement » : reprend l'affiche, le titre, la date, le lieu et le prix de l'événement (chaque champ peut être remplacé).
 *   Elle disparaît toute seule quand l'événement n'est plus publié ou qu'il est passé.
 */
class Diapositive extends Model
{
    protected $fillable = ['type', 'evenement_id', 'titre', 'sous_titre', 'image_path', 'bouton_texte', 'bouton_lien', 'ordre', 'actif', 'debut_at', 'fin_at'];

    protected static function booted(): void
    {
        // Une nouvelle diapositive va à la fin du carrousel (on la remonte ensuite en glissant).
        static::creating(function (Diapositive $d) {
            if (! $d->ordre) {
                $d->ordre = (int) static::max('ordre') + 1;
            }
        });
    }

    protected function casts(): array
    {
        return ['actif' => 'boolean', 'ordre' => 'integer', 'debut_at' => 'datetime', 'fin_at' => 'datetime'];
    }

    public function evenement(): BelongsTo
    {
        return $this->belongsTo(Evenement::class);
    }

    /** Diapositives à montrer maintenant, dans l'ordre choisi. */
    public function scopeVisibles(Builder $q): Builder
    {
        return $q->where('actif', true)
            ->where(fn ($w) => $w->whereNull('debut_at')->orWhere('debut_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('fin_at')->orWhere('fin_at', '>=', now()))
            ->where(fn ($w) => $w->where('type', 'libre')->orWhereHas('evenement', fn ($e) => $e->publies()
                ->where(fn ($d) => $d->whereNull('fin_at')->where('debut_at', '>=', now()->subHours(6))->orWhere('fin_at', '>=', now()))))
            ->orderBy('ordre')->orderBy('id');
    }

    public function estEvenement(): bool
    {
        return $this->type === 'evenement' && $this->evenement !== null;
    }

    public function titreAffiche(): string
    {
        return (string) ($this->titre ?: $this->evenement?->titre ?: '');
    }

    public function imageUrl(): ?string
    {
        if ($this->image_path) {
            return Storage::disk('public')->url($this->image_path);
        }

        return $this->evenement?->imageUrl();
    }

    /** Lien du bouton : celui saisi, sinon la page de l'événement. Seuls les liens du site ou en https sont acceptés. */
    public function lien(): ?string
    {
        $l = trim((string) $this->bouton_lien);
        if ($l !== '' && (str_starts_with($l, '/') && ! str_starts_with($l, '//') || str_starts_with($l, 'https://') || str_starts_with($l, '#'))) {
            return $l;
        }

        return $this->evenement ? route('evenements.show', $this->evenement) : null;
    }

    public function texteBouton(): string
    {
        return $this->bouton_texte ?: ($this->estEvenement() ? 'Réserver mon transport' : 'Découvrir');
    }
}
