<?php

namespace App\Filament\Resources\Remerciements\Pages;

use App\Filament\Resources\Remerciements\RemerciementResource;
use App\Filament\Widgets\QuotaDesEmails;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;

class EditRemerciement extends EditRecord
{
    use EnvoieUnEssai;

    protected static string $resource = RemerciementResource::class;

    public function getTitle(): string|Htmlable
    {
        return 'Remerciement : '.$this->getRecord()->evenement?->titre;
    }

    public function getSubheading(): ?string
    {
        $c = $this->getRecord();
        $partis = $c->envois()->whereNotNull('envoye_at')->count();

        return match ($c->etat()) {
            'programme' => 'Programmé pour le '.$c->programmee_at?->format('d/m/Y à H:i').'. La liste des clients sera faite à ce moment-là.',
            'pause' => 'En pause : rien ne part tout seul. Envoyez client par client dans la liste ci-dessous.',
            'encours' => 'En cours d’envoi. Une correction du message s’applique aux messages pas encore partis.',
            'arrete' => 'Arrêté.',
            default => 'Terminé.',
        }.($c->preparee_at ? ' '.$partis.' sur '.$c->envois()->count().' partis.' : '');
    }

    protected function getHeaderActions(): array
    {
        return RemerciementResource::commandes();
    }

    protected function getHeaderWidgets(): array
    {
        return [QuotaDesEmails::class];
    }

    protected function getFormActions(): array
    {
        return in_array($this->getRecord()->etat(), ['termine', 'arrete'], true) ? [] : [$this->getSaveFormAction()->label('Enregistrer le message'), $this->essai()];
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $c = $this->getRecord()->refresh();
        if ($c->preparee_at) {
            unset($data['programmee_at'], $data['cible'], $data['clients'], $data['canal']);
        } elseif (isset($data['programmee_at'])) {
            $e = $c->evenement;
            $fin = $e->fin_at ?? $e->debut_at->copy()->addHours(4);
            $date = Carbon::parse($data['programmee_at']);
            if ($date->isPast() || $date->lt($fin)) {
                Notification::make()->warning()->title('Choisissez une date plus tardive')->body('Elle doit être à venir, et après la fin de l’événement ('.$fin->format('d/m/Y à H:i').').')->send();
                $this->halt();
            }
        }

        return $data;
    }
}
