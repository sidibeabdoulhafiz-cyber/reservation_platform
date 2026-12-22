<?php

namespace App\Filament\Resources\Remerciements\Pages;

use App\Filament\Resources\Remerciements\RemerciementResource;
use App\Models\Campagne;
use App\Models\Evenement;
use App\Support\Audit;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Carbon;

class CreateRemerciement extends CreateRecord
{
    use EnvoieUnEssai;

    protected static string $resource = RemerciementResource::class;

    protected static ?string $title = 'Nouveau remerciement';

    protected static bool $canCreateAnother = false;

    private string $quand = 'maintenant';

    protected function fillForm(): void
    {
        $this->callHook('beforeFill');
        $this->form->fill(RemerciementResource::defauts(Evenement::whereIn('statut', ['publie', 'termine'])->find((int) request()->query('evenement'))));
        $this->callHook('afterFill');
    }

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->label(fn () => match ($this->data['quand'] ?? null) {
            'programmer' => 'Programmer l’envoi', 'manuel' => 'Préparer la liste', default => 'Envoyer aux clients',
        });
    }

    protected function getFormActions(): array
    {
        return [$this->getCreateFormAction(), $this->essai(), $this->getCancelFormAction()];
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $this->quand = $data['quand'];
        unset($data['quand']);
        $e = Evenement::findOrFail($data['evenement_id']);
        // Champs masqués selon le canal choisi (pas d'objet pour une notification seule) : texte par défaut.
        $data += \Illuminate\Support\Arr::only(RemerciementResource::defauts($e), ['sujet', 'message', 'push_texte', 'services', 'evenements_a_venir']);
        $fin = $e->fin_at ?? $e->debut_at->copy()->addHours(4);

        if ($this->quand === 'programmer') {
            $date = Carbon::parse($data['programmee_at']);
            if ($date->isPast() || $date->lt($fin)) {
                $this->refuser('Choisissez une date plus tardive', $date->isPast() ? 'Cette date est déjà passée.' : 'L’événement se termine le '.$fin->format('d/m/Y à H:i').'.');
            }
        } else {
            $data['programmee_at'] = null;
            if (! $e->estTermine()) {
                $this->refuser('Événement pas encore terminé', 'Programmez l’envoi pour après la fin.');
            }
            if (! (new Campagne($data))->aRemercier()->exists()) {
                $this->refuser('Aucun client à remercier', $data['canal'] === 'push' ? 'Aucun client à remercier n’a activé les notifications. Choisissez « Notification, sinon e-mail ».' : 'Ils ont déjà reçu un remerciement pour cet événement, ou ne souhaitent plus ces messages.');
            }
        }

        return [...$data, 'cree_par' => auth()->id(), 'pausee_at' => $this->quand === 'manuel' ? now() : null];
    }

    private function refuser(string $titre, string $texte): never
    {
        Notification::make()->warning()->title($titre)->body($texte)->send();
        $this->halt();
        throw new \LogicException;   // halt() interrompt toujours avant
    }

    protected function afterCreate(): void
    {
        $c = $this->getRecord();
        $n = $this->quand === 'programmer' ? 0 : $c->preparer();
        Audit::noter('campagne.remerciement', ($this->quand === 'programmer' ? 'Remerciement programmé : ' : 'Remerciement créé : ').$c->evenement->titre, $c->evenement, ['destinataires' => $n]);
    }

    protected function getRedirectUrl(): string
    {
        return RemerciementResource::getUrl('edit', ['record' => $this->getRecord()]);
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return match ($this->quand) {
            'programmer' => 'Envoi programmé pour le '.$this->getRecord()->programmee_at->format('d/m/Y à H:i'),
            'manuel' => 'Liste prête : cliquez « Envoyer » en face de chaque client',
            default => 'Envoi lancé : les premiers messages partent dans les 5 minutes',
        };
    }
}
