<?php

namespace App\Livewire\Pages\Concerns;

use App\Support\DemandeTransport;
use Illuminate\Validation\ValidationException;

/** Champs communs au formulaire « Demander un devis » et à la page « Compléter ma demande ». */
trait DecritTrajet
{
    public string $type_evenement = '';

    public string $evenement = '';

    public string $date_evenement = '';

    public string $lieu = '';

    public string $participants = '';

    public string $type_trajet = 'aller_retour';

    public string $heure_depart = '';

    public string $date_retour = '';

    public string $heure_retour = '';

    /** Le client ne connaît pas encore ses horaires : il peut envoyer quand même. */
    public bool $horaires_inconnus = false;

    public const ARRETS_MAX = 15;

    /** Un point de ramassage par ligne, avec le nombre de personnes qui y montent. */
    public array $arrets = [['lieu' => '', 'nb' => '']];

    public string $deroulement = '';

    public string $budget = '';

    public function ajouterArret(): void
    {
        if (count($this->arrets) < self::ARRETS_MAX) {
            $this->arrets[] = ['lieu' => '', 'nb' => ''];
        }
    }

    public function retirerArret(int $i): void
    {
        if (count($this->arrets) > 1) {
            unset($this->arrets[$i]);
            $this->arrets = array_values($this->arrets);
            $this->resetErrorBag();
        }
    }

    protected function reglesTrajet(): array
    {
        $horaire = $this->horaires_inconnus ? 'nullable' : 'required';
        $retour = $this->type_trajet === 'aller_retour' ? $horaire : 'nullable';

        return [
            'type_evenement' => ['required', 'in:'.implode(',', array_keys(DemandeTransport::TYPES))],
            'evenement' => ['required', 'string', 'max:150'],
            'date_evenement' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'lieu' => ['required', 'string', 'max:150'],
            'participants' => ['required', 'integer', 'min:1', 'max:1000000'],
            'type_trajet' => ['required', 'in:'.implode(',', array_keys(DemandeTransport::TRAJETS))],
            'heure_depart' => [$horaire, 'date_format:H:i'],
            'date_retour' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_evenement'],
            'heure_retour' => [$retour, 'date_format:H:i'],
            'arrets' => ['required', 'array', 'list', 'min:1', 'max:'.self::ARRETS_MAX],
            'arrets.*' => ['array:lieu,nb'],
            'arrets.*.lieu' => ['required', 'string', 'max:200'],
            'arrets.*.nb' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'deroulement' => ['nullable', 'string', 'max:3000'],
            'budget' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    protected function messagesTrajet(): array
    {
        return [
            'type_evenement.required' => 'Choisissez le type d’événement.',
            'evenement.required' => 'Donnez un nom à votre événement ou à votre sortie.',
            'date_evenement.required' => 'Indiquez la date.',
            'date_evenement.after_or_equal' => 'La date doit être aujourd’hui ou plus tard.',
            'lieu.required' => 'Indiquez où vous allez.',
            'participants.required' => 'Indiquez le nombre de personnes, même approximatif.',
            'heure_depart.required' => 'Indiquez l’heure de départ, ou cochez la case en dessous.',
            'heure_retour.required' => 'Indiquez l’heure de retour, ou cochez la case en dessous.',
            'date_retour.after_or_equal' => 'Le retour ne peut pas être avant l’aller.',
            'arrets.*.lieu.required' => 'Indiquez le quartier, ou retirez cette ligne.',
            'arrets.*.lieu.max' => 'Trop long : mettez seulement le quartier et un repère.',
            'arrets.*.nb.*' => 'Nombre invalide.',
        ];
    }

    /** Valeurs validées, prêtes à enregistrer. */
    protected function valeursTrajet(array $d): array
    {
        $texte = fn (string $c) => trim(strip_tags((string) ($d[$c] ?? ''))) ?: null;
        $avecRetour = $d['type_trajet'] !== 'aller_simple';
        $retourAutreJour = $avecRetour && $d['date_retour'] && $d['date_retour'] !== $d['date_evenement'];

        if ($avecRetour && ! $retourAutreJour && $d['heure_depart'] && $d['heure_retour'] && $d['heure_retour'] <= $d['heure_depart']) {
            throw ValidationException::withMessages(['heure_retour' => 'Le retour est avant le départ. Si vous rentrez après minuit, mettez la date du lendemain.']);
        }

        $arrets = collect($d['arrets'])->map(fn (array $a) => ['lieu' => trim(preg_replace('/\s+/u', ' ', strip_tags($a['lieu']))), 'nb' => (int) ($a['nb'] ?? 0)])->filter(fn (array $a) => $a['lieu'] !== '')->values();
        if ($arrets->isEmpty()) {
            throw ValidationException::withMessages(['arrets.0.lieu' => 'Indiquez au moins un quartier de départ.']);
        }
        if ($arrets->count() === 1) {
            $arrets = $arrets->map(fn (array $a) => [...$a, 'nb' => 0]);   // tout le monde monte au même endroit
        }
        $total = $arrets->sum('nb');
        $complets = $arrets->every(fn (array $a) => $a['nb'] > 0);
        if ($arrets->count() > 1 && ($total > (int) $d['participants'] || ($complets && $total !== (int) $d['participants']))) {
            throw ValidationException::withMessages(['arrets' => 'Vous avez indiqué '.$d['participants'].' personne'.($d['participants'] > 1 ? 's' : '').' au total, mais '.$total.' sur les points de ramassage. Corrigez l’un des deux.']);
        }

        return [
            'type_evenement' => $d['type_evenement'],
            'evenement' => $texte('evenement'),
            'date_evenement' => $d['date_evenement'],
            'lieu' => $texte('lieu'),
            'participants' => (int) $d['participants'],
            'type_trajet' => $d['type_trajet'],
            'heure_depart' => $d['heure_depart'] ?: null,
            'date_retour' => $retourAutreJour ? $d['date_retour'] : null,
            'heure_retour' => $avecRetour ? ($d['heure_retour'] ?: null) : null,
            'points_ramassage' => DemandeTransport::texteArrets($arrets->all()),
            'deroulement' => $texte('deroulement'),
            'budget' => $d['budget'] !== '' && $d['budget'] !== null ? (int) $d['budget'] : null,
        ];
    }
}
