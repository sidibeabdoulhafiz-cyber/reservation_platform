<?php

namespace App\Filament\Resources\Communiques\Pages;

use App\Filament\Resources\Communiques\CommuniqueResource;
use App\Mail\CommuniqueClient;
use App\Models\Communique;
use App\Support\Audit;
use App\Support\MessagesPrets;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Mail;

class CreateCommunique extends CreateRecord
{
    use MontreApercu;

    protected static string $resource = CommuniqueResource::class;

    protected static bool $canCreateAnother = false;

    public function getTitle(): string|Htmlable
    {
        return ($this->data['genre'] ?? null) === 'nouveaute' ? 'Annoncer une nouveauté' : 'Nouveau communiqué';
    }

    protected function fillForm(): void
    {
        $this->callHook('beforeFill');
        $this->form->fill(CommuniqueResource::defauts(is_string($g = request()->query('genre')) && ($g === 'nouveaute' || MessagesPrets::existe($g)) ? $g : 'info'));
        $this->callHook('afterFill');
    }

    protected function getFormActions(): array
    {
        return [$this->envoyer(), $this->apercu(), $this->essai(), $this->getCancelFormAction()];
    }

    protected function envoyer(): Action
    {
        return Action::make('envoyer')->label('Envoyer aux clients')->icon('heroicon-o-paper-airplane')
            // Le formulaire est vérifié avant la question : la confirmation montre le vrai nombre de clients.
            ->mountUsing(fn () => $this->form->getState())
            ->requiresConfirmation()->modalHeading('Envoyer ce message ?')
            ->modalDescription(fn () => CommuniqueResource::compte(CommuniqueResource::brouillon($this->data ?? [])).' Un e-mail parti ne peut pas être rappelé.')
            ->modalSubmitActionLabel('Oui, envoyer')
            ->action(fn () => $this->create());
    }

    protected function apercu(): Action
    {
        return Action::make('apercu')->label('Voir l’e-mail')->icon('heroicon-o-eye')->color('gray')
            ->modalHeading('E-mail reçu par le client')->modalSubmitAction(false)->modalCancelActionLabel('Fermer')
            ->mountUsing(fn () => $this->preparerApercu(CommuniqueResource::brouillon($this->data ?? [])))
            ->modalContent(fn () => view('filament.apercu-communique', ['html' => $this->apercuHtml]));
    }

    protected function essai(): Action
    {
        return Action::make('essai')->label('M’envoyer un exemple')->icon('heroicon-o-envelope')->color('gray')->action(function () {
            $c = CommuniqueResource::brouillon($this->form->getState());
            $moi = auth()->user();
            try {
                Mail::to($moi->email)->send(new CommuniqueClient($c, $moi));
                Notification::make()->success()->title('Essai envoyé à '.$moi->email)->send();
            } catch (\Throwable $e) {
                report($e);
                Notification::make()->danger()->title('L’essai n’est pas parti')->body('La cause est dans le Suivi des e-mails.')->send();
            }
        });
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $c = CommuniqueResource::brouillon($data);
        if (! $c->destinataires()->exists()) {
            Notification::make()->warning()->title('Aucun client à prévenir')->body('Choisissez d’autres destinataires.')->send();
            $this->halt();
        }

        return [...$c->attributesToArray(), 'cree_par' => auth()->id()];
    }

    protected function afterCreate(): void
    {
        /** @var Communique $c */
        $c = $this->getRecord();
        $n = $c->preparer();
        Audit::noter('communique.envoi', 'Communiqué envoyé : '.$c->sujet, $c, ['destinataires' => $n, 'cible' => $c->cible]);
    }

    protected function getRedirectUrl(): string
    {
        return CommuniqueResource::getUrl('index');
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Envoi lancé : les premiers e-mails partent dans quelques minutes';
    }
}
