<?php

namespace App\Livewire\Pages;

use App\Actions\Messages\RemplirTrajet;
use App\Livewire\Pages\Concerns\DecritTrajet;
use App\Mail\NouveauMessage;
use App\Models\Message;
use App\Models\Setting;
use App\Support\DemandeTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** « Compléter ma demande » : lien signé (vérifié par la route) envoyé par l'équipe, sans compte. Le client ajoute ce qui manque pour son devis. */
#[Layout('components.layouts.site')]
class CompleterDemande extends Component
{
    use DecritTrajet;

    #[Locked]
    public int $messageId;

    public bool $envoye = false;

    /** Ouvert par l'équipe depuis un e-mail d'exemple : tout marche, rien n'est enregistré. */
    #[Locked]
    public bool $exemple = false;

    public function mount(Message $message): void
    {
        abort_unless($message->estOrganisateur(), 404);

        $this->messageId = $message->id;
        $this->exemple = request()->boolean('exemple');
        foreach (['type_evenement', 'evenement', 'lieu', 'participants', 'heure_depart', 'heure_arrivee', 'heure_retour', 'quartiers', 'deroulement', 'budget'] as $champ) {
            $this->{$champ} = (string) $message->{$champ};
        }
        $this->ouverture = $message->ouverture ?: ($message->type_evenement ? DemandeTransport::ouverturePour($message->type_evenement) : '');
        $this->cotatrans_gere = (bool) $message->cotatrans_gere;
        $this->arrets = DemandeTransport::arrets($message->points_ramassage) ?: $this->arrets;
        $this->type_trajet = $message->type_trajet ?: 'aller_retour';
        $this->date_evenement = (string) $message->date_evenement?->toDateString();
        $this->date_retour = (string) $message->date_retour?->toDateString();
    }

    public function enregistrer(): void
    {
        $m = $this->demande();
        if (! DemandeTransport::ouverte($m)) {
            return;   // la page affiche « demande fermée »
        }
        $cle = 'completer-demande:'.$m->id;
        if (RateLimiter::tooManyAttempts($cle, 6)) {
            throw ValidationException::withMessages(['evenement' => 'Trop d’envois en peu de temps. Réessayez dans une heure.']);
        }

        $valeurs = $this->valeursTrajet($this->validate($this->reglesTrajet(), $this->messagesTrajet()));
        if ($this->exemple) {
            $this->envoye = true;

            return;
        }
        RateLimiter::hit($cle, 3600);

        $avant = $m->getAttributes();
        $m->fill($valeurs);
        $changes = $this->changements($m, $avant);
        $m->complete_at = now();
        $m->statut = 'nouveau';   // revient en haut de la liste de l'équipe
        $m->reponses = [...($m->reponses ?? []), [
            'le' => now()->toIso8601String(), 'par' => $m->nom, 'sujet' => 'Demande complétée par le client',
            'texte' => $changes ?: 'Aucun changement : le client a confirmé ses réponses.',
        ]];
        $m->save();
        $evt = $m->evenementCree;
        if ($evt?->statut === 'brouillon') {   // brouillon déjà créé, encore sans trajet : il se remplit tout seul
            try {
                app(RemplirTrajet::class)->handle($m, $evt);
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $destinataire = Setting::get('email_reception') ?: config('mail.from.address');
        try {
            Mail::to($destinataire)->send(new NouveauMessage($m, true));
        } catch (\Throwable $e) {
            \App\Support\JournalEmails::echec((string) $destinataire, 'NouveauMessage', $e);
            report($e);
        }

        $this->envoye = true;
    }

    /** Ce que le client a changé, avec l'ancienne valeur : rien n'est perdu. */
    private function changements(Message $m, array $avant): string
    {
        $noms = ['type_evenement' => 'Type', 'evenement' => 'Nom', 'ouverture' => 'Réservations', 'heure_arrivee' => 'Heure d’arrivée', 'cotatrans_gere' => 'Ramassage géré par CotaTrans', 'quartiers' => 'Quartiers', 'date_evenement' => 'Date', 'lieu' => 'Lieu', 'participants' => 'Personnes', 'type_trajet' => 'Trajet',
            'heure_depart' => 'Heure de départ', 'date_retour' => 'Date de retour', 'heure_retour' => 'Heure de retour', 'points_ramassage' => 'Ramassage', 'deroulement' => 'Déroulement', 'budget' => 'Budget'];
        $lisible = fn (string $champ, $v) => match (true) {
            blank($v) => 'vide',
            $champ === 'type_evenement' => DemandeTransport::TYPES[$v] ?? $v,
            $champ === 'ouverture' => DemandeTransport::OUVERTURES[$v] ?? $v,
            $champ === 'cotatrans_gere' => $v ? 'oui' : 'non',
            $champ === 'type_trajet' => DemandeTransport::TRAJETS[$v] ?? $v,
            str_starts_with($champ, 'date_') => Carbon::parse($v)->format('d/m/Y'),
            default => (string) $v,
        };

        return collect($noms)->filter(fn ($nom, $champ) => $m->isDirty($champ))
            ->map(fn ($nom, $champ) => $nom.' : '.$lisible($champ, $m->getAttributes()[$champ] ?? null).(blank($avant[$champ] ?? null) ? '' : ' (avant : '.$lisible($champ, $avant[$champ]).')'))
            ->implode("\n");
    }

    private function demande(): Message
    {
        return Message::where('type', 'organisateur')->findOrFail($this->messageId);
    }

    public function render()
    {
        $m = $this->demande();

        return view('livewire.pages.completer-demande', ['m' => $m, 'ouverte' => DemandeTransport::ouverte($m), 'types' => DemandeTransport::TYPES])
            ->title('Compléter ma demande')
            ->layoutData(['noindex' => true]);
    }
}
