<?php

namespace App\Filament\Resources\JournalEmails\Pages;

use App\Filament\Resources\JournalEmails\JournalEmailResource;
use Filament\Resources\Pages\ManageRecords;

class ManageJournalEmails extends ManageRecords
{
    protected static string $resource = JournalEmailResource::class;

    protected function getHeaderWidgets(): array
    {
        return [\App\Filament\Widgets\QuotaDesEmails::class, \App\Filament\Resources\JournalEmails\Widgets\BilanEmails::class];
    }
}
