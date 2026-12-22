<?php

namespace App\Console\Commands;

use App\Models\JournalEmail;
use App\Support\QuotaEmails;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Demande à Brevo ce que sont devenus les e-mails des derniers jours : reçu, ouvert, adresse refusée…
 * Un seul appel par passage (Brevo en accepte 5 par minute). La boîte LWS ne donne pas cette information.
 */
class SuivreEmails extends Command
{
    /** Événement Brevo => [suivi, force]. Le plus fort l'emporte : « reçu » après un premier retard, par exemple. */
    private const EVENEMENTS = [
        'deferred' => ['retarde', 1], 'softBounces' => ['retarde', 1],
        'delivered' => ['recu', 2], 'loadedByProxy' => ['recu', 2], 'unsubscribed' => ['recu', 2],
        'opened' => ['ouvert', 3], 'clicks' => ['ouvert', 3],
        'hardBounces' => ['refuse', 4], 'invalid' => ['refuse', 4], 'blocked' => ['refuse', 4], 'error' => ['refuse', 4],
        'spam' => ['spam', 5],
    ];

    private const RAISONS = [
        'hardBounces' => 'Adresse inexistante ou refusée', 'invalid' => 'Adresse mal écrite',
        'blocked' => 'Adresse bloquée par Brevo (déjà refusée ou signalée)', 'error' => 'Erreur chez Brevo',
        'softBounces' => 'Boîte pleine ou momentanément indisponible', 'deferred' => 'Brevo réessaie',
    ];

    protected $signature = 'emails:suivre';

    protected $description = 'Vérifie auprès de Brevo si les e-mails récents sont bien arrivés';

    public function handle(): int
    {
        $cle = QuotaEmails::cleBrevo();
        $emails = JournalEmail::where('statut', 'remis')->where('service', 'brevo')->where('created_at', '>=', now()->subDays(2)->startOfDay())->orderBy('id')->get();
        if ($cle === '' || $emails->isEmpty()) {
            return self::SUCCESS;
        }

        try {
            $reponse = Http::withHeaders(['api-key' => $cle, 'accept' => 'application/json'])->timeout(20)
                ->get('https://api.brevo.com/v3/smtp/statistics/events', ['days' => 3, 'limit' => 2500, 'sort' => 'desc']);
            if (! $reponse->successful()) {
                $this->warn('Brevo n’a pas répondu (HTTP '.$reponse->status().').');

                return self::SUCCESS;
            }
        } catch (Throwable $e) {
            $this->warn('Brevo est injoignable.');

            return self::SUCCESS;
        }

        $parId = $emails->filter(fn ($e) => $e->message_id)->keyBy(fn ($e) => trim($e->message_id, '<>'));
        $parAdresse = $emails->groupBy(fn ($e) => $this->cle($e->destinataire, $e->sujet));
        $forces = collect(self::EVENEMENTS)->values()->mapWithKeys(fn ($v) => [$v[0] => $v[1]]);

        foreach ((array) $reponse->json('events') as $ev) {
            [$suivi, $force] = self::EVENEMENTS[$ev['event'] ?? ''] ?? [null, 0];
            if (! $suivi) {
                continue;
            }
            $date = Carbon::parse($ev['date'])->setTimezone(config('app.timezone'));
            $email = $parId->get(trim((string) ($ev['messageId'] ?? ''), '<>'))
                // Envoi par SMTP : Brevo donne son propre identifiant. On retrouve l'e-mail par adresse, sujet et heure.
                ?? $parAdresse->get($this->cle((string) ($ev['email'] ?? ''), (string) ($ev['subject'] ?? '')), collect())
                    ->filter(fn ($e) => $e->created_at->lte($date->copy()->addMinutes(2)))->last();
            if (! $email || $force <= ($forces[$email->suivi] ?? 0)) {
                continue;
            }
            $email->forceFill([
                'suivi' => $suivi, 'suivi_at' => $date,
                'suivi_raison' => self::RAISONS[$ev['event']] ?? null,
            ])->save();
        }

        return self::SUCCESS;
    }

    private function cle(string $adresse, ?string $sujet): string
    {
        return Str::lower(trim($adresse)).'|'.trim((string) $sujet);
    }
}
