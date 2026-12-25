<?php

namespace App\Actions\Comptabilite;

use App\Actions\Reservations\MarquerRembourse;
use App\Models\Reservation;
use App\Models\SortieArgent;
use App\Models\User;
use App\Support\Audit;
use App\Support\FraisPaiement;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** L'administrateur dit à quoi a servi une sortie d'argent. Aucun argent n'est déplacé ici. */
class ClasserSortie
{
    /** Clients à rembourser, ou remboursés depuis moins de 60 jours sans être déjà reliés à une sortie. */
    public static function clients(): Collection
    {
        $relies = SortieArgent::whereNotNull('reservation_ids')->pluck('reservation_ids')->flatten()->all();

        return Reservation::with('user')->whereNotIn('id', $relies)
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('remboursement_a_faire', true)->whereNull('rembourse_at'))->orWhere('rembourse_at', '>=', now()->subDays(60)))
            ->orderBy('id')->get();
    }

    /** @param array{categorie?: ?string, montant?: mixed, note?: ?string, clients?: array<int, mixed>, parts?: array<array-key, array{categorie?: ?string, montant?: mixed, note?: ?string, clients?: array<int, mixed>}>} $data */
    public function handle(SortieArgent $sortie, array $data, User $admin): SortieArgent
    {
        abort_unless($admin->estAdmin(), 403);

        return DB::transaction(function () use ($sortie, $data, $admin) {
            $s = SortieArgent::whereKey($sortie->getKey())->lockForUpdate()->firstOrFail();
            $categorie = (string) ($data['categorie'] ?? '');
            $note = trim((string) ($data['note'] ?? '')) ?: null;
            $avant = $s->categorie;
            // Le montant donné par SasPay ne se modifie pas.
            $montant = $s->reference && $s->montant ? $s->montant : (int) (($data['montant'] ?? null) ?: $s->montant);
            // Une ligne par usage : une seule d'habitude, plusieurs pour un retrait partagé.
            $partage = $categorie === 'partage';
            $lignes = collect($partage ? array_values((array) ($data['parts'] ?? [])) : [['montant' => $montant] + $data])->map(fn ($l) => [
                'categorie' => (string) ($l['categorie'] ?? ''), 'montant' => (int) ($l['montant'] ?? 0), 'note' => mb_substr(trim((string) ($l['note'] ?? '')), 0, 200) ?: null,
                'clients' => ($l['categorie'] ?? '') === 'remboursement' ? array_values(array_unique(array_map('intval', $l['clients'] ?? []))) : [],
            ]);
            $ids = $lignes->pluck('clients')->flatten()->all();
            $clients = $ids ? self::clients()->whereIn('id', $ids) : collect();

            $this->refuser(match (true) {
                ! isset(SortieArgent::CATEGORIES[$categorie]) => 'Choisissez à quoi a servi cet argent.',
                $avant === 'remboursement' || $s->reservation_ids => 'Cette sortie est déjà reliée à des clients remboursés : elle ne peut plus changer.',
                $categorie !== 'ignore' && ($montant <= 0 || $montant >= 1_000_000_000) => 'Indiquez le montant.',
                $partage && $lignes->count() < 2 => 'Ajoutez au moins deux usages, ou choisissez un seul usage.',
                $partage && $lignes->contains(fn ($l) => ! isset(SortieArgent::usages()[$l['categorie']])) => 'Choisissez l’usage de chaque ligne.',
                $partage && $lignes->contains(fn ($l) => $l['montant'] <= 0) => 'Indiquez le montant de chaque ligne.',
                $partage && $lignes->contains(fn ($l) => $l['categorie'] === 'autre' && ! $l['note']) => 'Ajoutez une petite note à la ligne « Autre dépense ».',
                $partage && $lignes->sum('montant') !== $montant => 'Le total des lignes fait '.FraisPaiement::f((int) $lignes->sum('montant')).', mais '.FraisPaiement::f($montant).' sont sortis. Les deux doivent être égaux.',
                in_array($categorie, ['autre', 'ignore'], true) && ! $note => 'Ajoutez une petite note pour vous en souvenir.',
                $lignes->contains(fn ($l) => $l['categorie'] === 'remboursement' && ! $l['clients']) => 'Cochez les clients remboursés.',
                count($ids) !== count(array_unique($ids)) => 'Le même client est coché dans deux lignes.',
                $clients->count() !== count($ids) => 'Un de ces clients est déjà relié à une autre sortie. Recommencez.',
                ($trop = $lignes->first(fn ($l) => $clients->whereIn('id', $l['clients'])->sum('montant') > $l['montant'])) !== null => 'Ces clients représentent '.FraisPaiement::f((int) $clients->whereIn('id', $trop['clients'])->sum('montant')).', plus que les '.FraisPaiement::f($trop['montant']).' '.($partage ? 'de cette ligne.' : 'sortis.'),
                default => null,
            });

            $clients->filter(fn (Reservation $r) => $r->rembourse_at === null)->each(fn (Reservation $r) => app(MarquerRembourse::class)->handle($r, $admin));
            $s->update(['categorie' => $categorie, 'montant' => $montant ?: null, 'note' => $note ? mb_substr($note, 0, 500) : null, 'reservation_ids' => $ids ?: null, 'classe_par' => $admin->id, 'classe_at' => now()]
                + ($partage || $s->parts ? ['parts' => $partage ? $lignes->map(fn ($l) => collect($l)->except('clients')->all())->all() : null] : []));
            Audit::noter('argent.classe', 'Sortie de '.FraisPaiement::f((int) $s->montant).' : '.SortieArgent::CATEGORIES[$categorie].($avant ? ' (avant : '.SortieArgent::CATEGORIES[$avant].')' : ''), $s,
                ['montant' => $s->montant, 'categorie' => $categorie, 'avant' => $avant, 'reservations' => $ids] + ($partage ? ['parts' => $s->parts] : []), $note, $admin);

            return $s;
        }, 3);
    }

    /** Sortie notée à la main : retrait SasPay non signalé, ou dépense payée en espèces. */
    public function noter(array $data, User $admin): SortieArgent
    {
        abort_unless($admin->estAdmin(), 403);

        return DB::transaction(function () use ($data, $admin) {
            $quand = Carbon::parse($data['fait_at'] ?? now());
            $this->refuser($quand->isAfter(now()->endOfDay()) ? 'La date est dans le futur.' : null);
            $caisse = ($data['source'] ?? '') === 'caisse';

            return $this->handle(SortieArgent::create(['source' => $caisse ? 'caisse' : 'manuel', 'montant' => max(0, (int) ($data['montant'] ?? 0)), 'fait_at' => $quand, 'constate_at' => $caisse ? now() : null]), $data, $admin);
        }, 3);
    }

    private function refuser(?string $motif): void
    {
        if ($motif) {
            throw ValidationException::withMessages(['sortie' => $motif]);
        }
    }
}
