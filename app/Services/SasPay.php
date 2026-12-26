<?php

namespace App\Services;

use App\Actions\Reservations\ValidatePayment;
use App\Enums\ControlePaiement;
use App\Enums\PaiementStatus;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\Setting;
use App\Support\Audit;
use App\Support\Notifier;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Paiement en ligne SasPay (https://docs.saspay.me) : page de paiement hébergée (Wave, Orange Money, MTN, Moov, carte).
 * Adapté du site Mondialito (qui l'utilise déjà). Règles :
 *  - la clé secrète ne quitte jamais le serveur ;
 *  - un paiement n'est jamais validé sur la foi du retour du client ni d'une notification : on redemande TOUJOURS le statut
 *    à SasPay (session PAID + transaction SUCCESS) avant de délivrer les billets ;
 *  - la notification (webhook) est signée HMAC-SHA256 sur le corps brut, horodatage contrôlé (5 min) ;
 *  - idempotent : retour client et notification peuvent arriver ensemble, un seul paiement est créé.
 */
class SasPay
{
    public static function estConfigure(): bool
    {
        return filled(config('cotatrans.saspay.cle'));
    }

    /** Actif seulement si configuré ET non basculé sur Wave manuel par l'administrateur (Réglages). */
    public static function actif(): bool
    {
        return self::estConfigure() && Setting::get('mode_paiement', 'saspay') === 'saspay';
    }

    public static function estTest(): bool
    {
        return str_starts_with((string) config('cotatrans.saspay.cle'), 'sk_test_');
    }

    public static function urlApi(): string
    {
        return self::estTest() ? 'https://sandbox-api.saspay.me/api/v1' : 'https://api.saspay.me/api/v1';
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(self::urlApi())->withToken((string) config('cotatrans.saspay.cle'))->acceptJson()->asJson()->timeout(30)
            // On ne relance que les coupures réseau : jamais une erreur 401, 403, 422 ou 429.
            ->retry(2, 500, fn ($e) => $e instanceof ConnectionException, throw: false);
    }

    private function donnees(Response $r): array
    {
        $j = $r->json() ?? [];

        return is_array($j['data'] ?? null) ? $j['data'] : $j;
    }

    /** Crée (ou reprend) la page de paiement d'une réservation « à payer » et renvoie son adresse. */
    public function creerSession(Reservation $r): string
    {
        if ($r->statut !== ReservationStatus::APayer) {
            throw new RuntimeException('Cette réservation n’attend plus de paiement.');
        }

        if ($r->checkout_url && $r->saspay_session_id) {
            $this->verifier($r);
            $r->refresh();
            if ($r->statut !== ReservationStatus::APayer) {
                throw new RuntimeException('Ce paiement est déjà confirmé.');
            }
            // Même après un essai refusé (solde insuffisant…), la page SasPay reste payable (bouton « Réessayer ») :
            // on la réutilise. Une nouvelle page n'est créée que si l'ancienne est expirée ou annulée (verifier() l'a alors oubliée).
            if ($r->checkout_url && $r->saspay_session_id) {
                return $r->checkout_url;
            }
        }

        // La page SasPay se ferme en même temps que la réservation : personne ne peut payer une place déjà libérée.
        // Au moins 15 minutes pour payer ; la réservation est prolongée d'autant si besoin.
        $fin = $r->expire_at && $r->expire_at->gt(now()->addMinutes(15)) ? $r->expire_at : now()->addMinutes(15);
        if ($r->jour_j_at) {
            // Réservation à payer le jour J : ses places sont gardées jusqu'au voyage, la page de paiement reste courte.
            $fin = now()->addMinutes(30);
        } elseif (! $r->expire_at || $r->expire_at->lt($fin)) {
            $r->forceFill(['expire_at' => $fin])->save();
        }

        $u = $r->user;
        $corps = array_filter([
            'amount' => (int) $r->montant,           // montant exact en FCFA (entier), calculé côté serveur
            'currency' => 'XOF',
            'country' => config('cotatrans.saspay.pays'),
            'description' => Str::limit('Cotatrans · '.$r->ref, 120, ''),
            'customer_email' => $u?->email,
            'customer_name' => $u?->name,
            'customer_phone' => $u?->tel,
            'return_url' => route('paiement.retour', $r),
            'metadata' => ['reference' => $r->ref, 'reservation_id' => $r->id],
            'expires_at' => $fin->copy()->utc()->toIso8601String(),
            'fee_charge_mode' => in_array($m = strtoupper((string) config('cotatrans.saspay.mode_frais')), ['DEDUCTED', 'ADD_ON'], true) ? $m : null,
        ], fn ($v) => $v !== null && $v !== '');

        $rep = $this->http()->post('/checkout-sessions/', $corps);
        $d = $this->donnees($rep);
        if (! $rep->successful() || blank($d['checkout_url'] ?? null) || blank($d['id'] ?? null)) {
            $code = $rep->status();
            // Jamais la clé ni le corps complet dans les journaux.
            Log::{in_array($code, [401, 403], true) ? 'critical' : 'warning'}('SasPay : création de la page de paiement impossible', [
                'statut' => $code, 'code' => $rep->json('error.code'),
            ]);
            throw new RuntimeException(match (true) {
                in_array($code, [401, 403], true) => 'Le paiement en ligne est momentanément indisponible. L’équipe est prévenue.',
                $code === 429 => 'Beaucoup de paiements en même temps : réessayez dans une minute.',
                default => 'Le paiement en ligne ne répond pas pour le moment. Réessayez dans un instant.',
            });
        }

        $r->forceFill(['saspay_session_id' => $d['id'], 'checkout_url' => $d['checkout_url']])->save();

        return $d['checkout_url'];
    }

    /** Redemande le statut à SasPay ; valide la réservation si (et seulement si) c'est réellement payé. */
    public function verifier(Reservation $r): ?string
    {
        if (! $r->saspay_session_id || ! self::estConfigure()) {
            return null;
        }
        $rep = $this->http()->get('/checkout-sessions/'.$r->saspay_session_id.'/status/');
        if (! $rep->successful()) {
            return null;
        }
        $d = $this->donnees($rep);
        $statut = strtoupper((string) ($d['status'] ?? '')) ?: null;
        $transaction = (string) ($d['transaction_id'] ?? '');

        if ($statut === 'PAID' && $transaction !== '') {
            $infos = $this->transaction($transaction);
            if (strtoupper((string) ($infos['status'] ?? '')) !== 'SUCCESS') {
                return 'PENDING';
            }

            if ($this->confirmer($r, $transaction, $infos)) {
                return 'PAID';
            }

            return $r->fresh()->remboursement_a_faire ? 'A_VERIFIER' : 'PENDING';
        }

        // Un essai refusé (transaction FAILED : solde insuffisant, refus de l'opérateur) ne ferme PAS la page : le client peut
        // réessayer dessus. On ne l'oublie que si la page elle-même est expirée ou annulée, sinon un paiement réussi au
        // second essai ne serait jamais vu (billets jamais délivrés).
        if (in_array($statut, ['EXPIRED', 'CANCELLED'], true)) {
            $r->forceFill(['saspay_session_id' => null, 'checkout_url' => null])->save();
        }

        return $statut;
    }

    /** @return bool true si la réservation est (ou vient d'être) payée */
    public function confirmer(Reservation $reservation, string $transactionId, array $infos = []): bool
    {
        $idTransaction = Str::limit('SP_'.$transactionId, 40, '');

        $reseau = rescue(fn () => $this->codeReseau($infos['network'] ?? null), null, false);

        $livre = DB::transaction(function () use ($reservation, $idTransaction, $infos, $reseau) {
            $r = Reservation::whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

            if ($r->statut === ReservationStatus::Payee || $r->paiements()->where('transaction_id', $idTransaction)->exists()) {
                return false;   // déjà traité : un seul paiement, jamais deux
            }

            // Montant : si SasPay indique le montant demandé, il doit être EXACTEMENT celui de la réservation, en francs CFA.
            $demande = $infos['requested_amount'] ?? $infos['amount'] ?? null;
            $devise = strtoupper((string) ($infos['currency'] ?? 'XOF'));
            $ecart = ($demande !== null && (int) round((float) $demande) !== (int) $r->montant) || $devise !== 'XOF';

            // Payé trop tard (réservation expirée/annulée) ou montant différent : on ne livre rien automatiquement,
            // l'équipe doit vérifier et rembourser si besoin (jamais de billet sans contrôle).
            if (! in_array($r->statut, [ReservationStatus::APayer, ReservationStatus::EnVerification], true) || $ecart) {
                Log::critical('SasPay : paiement reçu à vérifier à la main', ['reservation' => $r->ref, 'ecart_montant' => $ecart, 'statut' => $r->statut->value]);
                Audit::noter('paiement.en_ligne_a_verifier', 'Paiement SasPay reçu mais non délivré automatiquement : '.$r->ref, $r, [
                    'ecart_montant' => $ecart, 'statut_reservation' => $r->statut->value, 'transaction' => $idTransaction,
                    'montant_saspay' => $demande, 'devise' => $devise,
                ]);
                // Signalé une seule fois : la réservation passe dans « Remboursement à faire » (Réservations > filtre),
                // et la page SasPay est oubliée pour ne pas répéter l'alerte toutes les 5 minutes.
                $r->forceFill(['remboursement_a_faire' => true, 'saspay_session_id' => null, 'checkout_url' => null])->save();

                return false;
            }

            $p = $r->paiements()->create([
                'transaction_id' => $idTransaction,
                'montant_declare' => (int) $r->montant,
                'montant_attendu' => (int) $r->montant,
                'quantite_deduite' => (int) $r->quantite,
                'controle' => ControlePaiement::Conforme,
                'capture_path' => 'saspay',
                'capture_hash' => hash('sha256', 'saspay:'.$idTransaction),
                'statut' => PaiementStatus::EnVerification,
                'fournisseur' => 'saspay',
                'reseau' => $reseau,
            ]);
            $r->update(['statut' => ReservationStatus::EnVerification, 'expire_at' => null]);

            app(ValidatePayment::class)->valider($p, null);
            Audit::noter('paiement.valide_en_ligne', 'Paiement SasPay confirmé : '.$r->ref, $p, ['montant' => (int) $r->montant]);

            return true;
        });

        if ($livre) {
            Notifier::billetsConfirmes($reservation->fresh(['user', 'billets']));
        }

        return $livre || $reservation->fresh()->statut === ReservationStatus::Payee;
    }

    private function transaction(string $id): array
    {
        $rep = $this->http()->get('/payments/'.$id.'/verify/');

        return $rep->successful() ? $this->donnees($rep) : [];
    }

    /** SasPay donne le réseau sous forme de code (notification) ou d'identifiant (vérification) : on garde le code, ex. « wave_ci ». */
    private function codeReseau(mixed $valeur): ?string
    {
        if (! is_string($valeur) || $valeur === '') {
            return null;
        }
        if (! Str::isUuid($valeur)) {
            return preg_match('/^[a-z0-9_]{2,40}$/i', $valeur) ? strtolower($valeur) : null;
        }
        $liste = Cache::get('saspay-reseaux');
        if (! is_array($liste) || ! isset($liste[$valeur])) {
            if (! Cache::add('saspay-reseaux-essai', 1, 300)) {
                return null;   // liste demandée il y a moins de 5 minutes
            }
            $rep = $this->http()->timeout(12)->get('/networks/', ['page_size' => 100]);
            $lignes = $rep->json('data.results') ?? $rep->json('results') ?? $rep->json('data');
            if (! $rep->successful() || ! is_array($lignes)) {
                return null;
            }
            $liste = collect($lignes)->filter(fn ($l) => is_array($l) && is_string($l['id'] ?? null) && is_string($l['code'] ?? null))->mapWithKeys(fn ($l) => [$l['id'] => strtolower($l['code'])])->all();
            Cache::put('saspay-reseaux', $liste, now()->addWeek());
        }

        return isset($liste[$valeur]) ? mb_substr($liste[$valeur], 0, 40) : null;
    }

    /** Anciens paiements à rembourser dont on ne connaît pas le réseau : redemandé à SasPay, quelques-uns à la fois. */
    public function completerMoyens(int $max = 5): int
    {
        $n = 0;
        \App\Models\Paiement::where('fournisseur', 'saspay')->whereNull('reseau')->where('statut', PaiementStatus::Valide->value)
            ->whereHas('reservation', fn ($q) => $q->where(fn ($w) => $w->where('remboursement_a_faire', true)->whereNull('rembourse_at'))
                ->orWhere(fn ($w) => $w->reclamees()->whereNull('reclamation_close_at'))->orWhere(fn ($w) => $w->where('absence_client', 'non')->whereNull('absence_reglee_at')))
            ->orderBy('id')->limit(50)->get()
            ->filter(fn ($p) => Cache::add('saspay-moyen:'.$p->id, 1, now()->addHours(6)))->take($max)
            ->each(function ($p) use (&$n) {
                $code = $this->codeReseau($this->transaction(substr((string) $p->transaction_id, 3))['network'] ?? null);
                if ($code) {
                    $p->update(['reseau' => $code]);
                    $n++;
                }
            });

        return $n;
    }

    /**
     * Argent sur le compte SasPay, en francs CFA (tous pays confondus). LECTURE SEULE : CotaTrans ne sait ni retirer ni envoyer d'argent.
     *
     * @return array{disponible: int, attente: int, bloque: bool}|null null si SasPay ne répond pas correctement
     */
    public function soldes(): ?array
    {
        if (! self::estConfigure()) {
            return null;
        }
        try {
            $rep = $this->http()->timeout(12)->get('/merchant-balances/', ['page_size' => 100]);
        } catch (\Throwable $e) {
            Log::warning('SasPay : solde illisible', ['erreur' => class_basename($e)]);

            return null;
        }
        $lignes = $rep->json('data.results') ?? $rep->json('results') ?? $rep->json('data');
        if (! $rep->successful() || ! is_array($lignes) || ! array_is_list($lignes)) {
            Log::warning('SasPay : solde illisible', ['statut' => $rep->status(), 'code' => $rep->json('error.code')]);

            return null;
        }
        $cfa = collect($lignes)->filter(fn ($l) => is_array($l) && strtoupper((string) ($l['currency'] ?? '')) === 'XOF');
        if ($cfa->contains(fn ($l) => ! is_numeric($l['available_amount'] ?? null) || ! is_numeric($l['pending_amount'] ?? 0))) {
            return null;   // réponse inattendue : ne jamais afficher un faux solde
        }

        return [
            'disponible' => (int) floor($cfa->sum(fn ($l) => (float) $l['available_amount'])),
            'attente' => (int) floor($cfa->sum(fn ($l) => (float) ($l['pending_amount'] ?? 0))),
            'bloque' => $cfa->contains(fn ($l) => (bool) ($l['is_frozen'] ?? false)),
        ];
    }

    /** Notification signée : HMAC-SHA256 de « horodatage.corps brut », 5 minutes de tolérance. */
    public static function signatureValide(string $corps, ?string $signature, ?string $horodatage): bool
    {
        $secret = (string) config('cotatrans.saspay.secret_webhook');
        if ($secret === '' || ! $signature || ! ctype_digit((string) $horodatage) || abs(time() - (int) $horodatage) > 300) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $horodatage.'.'.$corps, $secret), strtolower($signature));
    }

    public function traiterNotification(array $evenement): void
    {
        rescue(fn () => app(\App\Actions\Comptabilite\SuivreArgent::class)->notification($evenement));
        if (! in_array($evenement['event'] ?? '', ['transaction.success', 'transaction.failed'], true)) {
            return;
        }
        $this->verifierEnAttente(48);
        rescue(fn () => $this->noterMoyen(is_array($evenement['data'] ?? null) ? $evenement['data'] : []));
    }

    /** Réseau et numéro débité, lus dans la notification signée : servent seulement à rembourser au bon endroit. */
    private function noterMoyen(array $d): void
    {
        if (! is_string($d['id'] ?? null) || strtoupper((string) ($d['type'] ?? '')) !== 'PAIEMENT') {
            return;
        }
        $numero = preg_replace('/\D/', '', is_scalar($d['msisdn'] ?? null) ? (string) $d['msisdn'] : '') ?? '';
        $plus = array_filter(['reseau' => $this->codeReseau($d['network'] ?? null), 'numero_payeur' => strlen($numero) >= 8 && strlen($numero) <= 15 ? $numero : null]);
        if ($plus) {
            \App\Models\Paiement::where('fournisseur', 'saspay')->where('transaction_id', Str::limit('SP_'.$d['id'], 40, ''))->update($plus);
        }
    }

    /** Vérifie les réservations en attente d'un paiement SasPay (filet de sécurité, aussi lancé régulièrement). */
    public function verifierEnAttente(int $heures = 48): int
    {
        $n = 0;
        // Expirées ou annulées comprises : un client a pu payer sur une page encore ouverte (paiement à rembourser).
        Reservation::whereIn('statut', [ReservationStatus::APayer->value, ReservationStatus::Expiree->value, ReservationStatus::Annulee->value])
            ->whereNotNull('saspay_session_id')
            ->where('updated_at', '>=', now()->subHours($heures))->orderByDesc('id')->limit(100)->get()
            ->each(function (Reservation $r) use (&$n) {
                if ($this->verifier($r) === 'PAID') {
                    $n++;
                }
            });

        return $n;
    }
}
