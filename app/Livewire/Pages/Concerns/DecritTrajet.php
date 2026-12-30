<?php

namespace App\Livewire\Pages\Concerns;

use App\Support\DemandeTransport;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Champs communs au formulaire « Demander un devis » et à la page « Compléter ma demande ». */
trait DecritTrajet
{
    public string $type_evenement = '';

    public string $evenement = '';

    /** Qui réserve : voir DemandeTransport::OUVERTURES. Proposé selon le type, modifiable. */
    public string $ouverture = '';

    public string $date_evenement = '';

    public string $heure_arrivee = '';

    /** « Je laisse CotaTrans gérer » les points de ramassage, les arrêts et les heures. */
    public bool $cotatrans_gere = false;

    public string $quartiers = '';

    public string $lieu = '';

    public string $participants = '';

    public string $type_trajet = 'aller_retour';

    public string $heure_depart = '';

    public string $date_retour = '';

    public string $heure_retour = '';

    /** Le client ne connaît pas encore ses horaires : il peut envoyer quand même. */
    public bool $horaires_inconnus = false;

    public const ARRETS_MAX = 15;

    /** Le point de départ (il part à $heure_depart), puis les arrêts en route avec leur heure de passage. */
    public array $arrets = [['lieu' => '', 'heure' => '', 'nb' => '']];

    public string $deroulement = '';

    public string $budget = '';

    public function updatedTypeEvenement(string $type): void
    {
        $this->ouverture = isset(DemandeTransport::TYPES[$type]) ? DemandeTransport::ouverturePour($type) : '';
    }

    public function updatedCotatransGere(): void
    {
        $this->resetErrorBag();
    }

    public function ajouterArret(): void
    {
        if (count($this->arrets) < self::ARRETS_MAX) {
            $this->arrets[] = ['lieu' => '', 'heure' => '', 'nb' => ''];
        }
    }

    public function retirerArret(int $i): void
    {
        if ($i > 0 && isset($this->arrets[$i])) {   // le point de départ reste toujours
            unset($this->arrets[$i]);
            $this->arrets = array_values($this->arrets);
            $this->resetErrorBag();
        }
    }

    protected function reglesTrajet(): array
    {
        $horaire = $this->horaires_inconnus || $this->cotatrans_gere ? 'nullable' : 'required';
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
            'ouverture' => ['nullable', 'in:'.implode(',', array_keys(DemandeTransport::OUVERTURES))],
            'heure_arrivee' => ['nullable', 'date_format:H:i'],
            'cotatrans_gere' => ['boolean'],
            ...($this->cotatrans_gere ? ['quartiers' => ['required', 'string', 'max:1000']] : $this->reglesArrets($horaire)),
            'deroulement' => ['nullable', 'string', 'max:3000'],
            'budget' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
        ];
    }

    private function reglesArrets(string $horaire): array
    {
        return [
            'arrets' => ['required', 'array', 'list', 'min:1', 'max:'.self::ARRETS_MAX],
            'arrets.*' => ['array:lieu,heure,nb'],
            'arrets.*.lieu' => ['required', 'string', 'max:200'],
            'arrets.*.heure' => ['nullable', 'date_format:H:i'],
            // Un arrêt en route a toujours son heure, sauf si le client ne connaît pas encore ses horaires.
            ...collect($this->arrets)->keys()->filter(fn ($i) => is_int($i) && $i > 0)->mapWithKeys(fn ($i) => ['arrets.'.$i.'.heure' => [$horaire, 'date_format:H:i']])->all(),
            'arrets.*.nb' => ['nullable', 'integer', 'min:1', 'max:1000000'],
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
            'heure_arrivee.date_format' => 'Heure invalide.',
            'quartiers.required' => 'Indiquez au moins un quartier : c’est ce qui nous permet de vous faire une proposition.',
            'arrets.0.lieu.required' => 'Indiquez votre point de départ.',
            'arrets.*.heure.*' => 'Indiquez l’heure de passage.',
            'arrets.*.lieu.required' => 'Indiquez le quartier, ou retirez cet arrêt.',
            'arrets.*.lieu.max' => 'Trop long : mettez seulement le quartier et un repère.',
            'arrets.*.nb.*' => 'Nombre invalide.',
        ];
    }

    /** Minutes entre le départ et une heure, même quand le trajet passe minuit. */
    private static function minutesDepuis(string $depart, string $heure): int
    {
        [$h, $m] = array_map('intval', explode(':', $heure));
        [$dh, $dm] = array_map('intval', explode(':', $depart));

        return ($h * 60 + $m - $dh * 60 - $dm + 1440) % 1440;
    }

    /** Le départ, puis les arrêts dans l'ordre de passage. Un arrêt ne peut pas être avant le départ, même quand le trajet passe minuit. */
    private function dansLOrdre(Collection $arrets, ?string $depart, ?string $arrivee): Collection
    {
        $route = $arrets->skip(1);
        if ($depart) {
            foreach ($route as $i => $a) {
                if ($a['heure'] && self::minutesDepuis($depart, $a['heure']) > 720) {
                    throw ValidationException::withMessages(["arrets.$i.heure" => 'Cette heure est avant le départ ('.str_replace(':', 'h', $depart).').']);
                }
                if ($a['heure'] && $arrivee && self::minutesDepuis($depart, $a['heure']) > self::minutesDepuis($depart, $arrivee)) {
                    throw ValidationException::withMessages(["arrets.$i.heure" => 'Cette heure est après votre arrivée sur place ('.str_replace(':', 'h', $arrivee).').']);
                }
            }
            if ($route->every(fn (array $a) => (bool) $a['heure'])) {
                $route = $route->sortBy(fn (array $a) => self::minutesDepuis($depart, $a['heure']));
            }
        }

        return collect([[...$arrets[0], 'heure' => $depart]])->concat($route)->values();
    }

    /** Valeurs validées, prêtes à enregistrer. */
    protected function valeursTrajet(array $d): array
    {
        if ($this->cotatrans_gere) {
            $d['heure_depart'] = null;   // champ masqué : une ancienne valeur ne doit pas bloquer l'envoi
        }
        $texte = fn (string $c) => trim(strip_tags((string) ($d[$c] ?? ''))) ?: null;
        $avecRetour = $d['type_trajet'] !== 'aller_simple';
        $retourAutreJour = $avecRetour && $d['date_retour'] && $d['date_retour'] !== $d['date_evenement'];

        if ($avecRetour && ! $retourAutreJour && $d['heure_depart'] && $d['heure_retour'] && $d['heure_retour'] <= $d['heure_depart']) {
            throw ValidationException::withMessages(['heure_retour' => 'Le retour est avant le départ. Si vous rentrez après minuit, mettez la date du lendemain.']);
        }

        if ($d['heure_depart'] && $d['heure_arrivee'] && ! $this->cotatrans_gere && self::minutesDepuis($d['heure_depart'], $d['heure_arrivee']) > 1080) {
            throw ValidationException::withMessages(['heure_arrivee' => 'Cette heure est avant le départ ('.str_replace(':', 'h', $d['heure_depart']).').']);
        }
        $quartiers = $texte('quartiers');
        if ($this->cotatrans_gere && ! $quartiers) {
            throw ValidationException::withMessages(['quartiers' => $this->messagesTrajet()['quartiers.required']]);
        }

        $arrets = $this->cotatrans_gere ? [] : $this->arretsValides($d);

        return [
            'type_evenement' => $d['type_evenement'],
            'evenement' => $texte('evenement'),
            'date_evenement' => $d['date_evenement'],
            'lieu' => $texte('lieu'),
            'participants' => (int) $d['participants'],
            'type_trajet' => $d['type_trajet'],
            'ouverture' => ($d['ouverture'] ?? null) ?: DemandeTransport::ouverturePour($d['type_evenement']),
            'heure_arrivee' => $d['heure_arrivee'] ?: null,
            'cotatrans_gere' => $this->cotatrans_gere,
            'quartiers' => $this->cotatrans_gere ? $quartiers : null,
            'heure_depart' => $this->cotatrans_gere ? null : ($d['heure_depart'] ?: null),
            'date_retour' => $retourAutreJour ? $d['date_retour'] : null,
            'heure_retour' => $avecRetour ? ($d['heure_retour'] ?: null) : null,
            'points_ramassage' => DemandeTransport::texteArrets($arrets) ?: null,
            'deroulement' => $texte('deroulement'),
            'budget' => $d['budget'] !== '' && $d['budget'] !== null ? (int) $d['budget'] : null,
        ];
    }

    /** @return list<array{lieu: string, heure: ?string, nb: int}> */
    private function arretsValides(array $d): array
    {
        $arrets = collect($d['arrets'])->sortKeys()->map(fn (array $a) => ['lieu' => trim(preg_replace('/\s+/u', ' ', strip_tags($a['lieu']))), 'heure' => ($a['heure'] ?? null) ?: null, 'nb' => (int) ($a['nb'] ?? 0)])->filter(fn (array $a) => $a['lieu'] !== '')->values();
        if ($arrets->isEmpty()) {
            throw ValidationException::withMessages(['arrets.0.lieu' => 'Indiquez votre point de départ.']);
        }
        if ($arrets->count() === 1) {
            $arrets = $arrets->map(fn (array $a) => [...$a, 'heure' => null, 'nb' => 0]);   // tout le monde monte au même endroit
        } else {
            $arrets = $this->dansLOrdre($arrets, $d['heure_depart'] ?: null, $d['heure_arrivee'] ?: null);
        }
        $total = $arrets->sum('nb');
        $complets = $arrets->every(fn (array $a) => $a['nb'] > 0);
        if ($arrets->count() > 1 && ($total > (int) $d['participants'] || ($complets && $total !== (int) $d['participants']))) {
            throw ValidationException::withMessages(['arrets' => 'Vous avez indiqué '.$d['participants'].' personne'.($d['participants'] > 1 ? 's' : '').' au total, mais '.$total.' sur les points de ramassage. Corrigez l’un des deux.']);
        }

        return $arrets->all();
    }
}
