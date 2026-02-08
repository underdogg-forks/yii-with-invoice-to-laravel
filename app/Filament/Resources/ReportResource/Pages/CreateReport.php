<?php

namespace App\Filament\Resources\ReportResource\Pages;

use App\Filament\Resources\ReportResource;
use Filament\Resources\Pages\CreateRecord;

class CreateReport extends CreateRecord
{
    protected static string $resource = ReportResource::class;

    #[\Override]
    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }

    #[\Override]
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['generated_by'] = auth()->id() ?? throw new \RuntimeException('User must be authenticated to create reports');
        $data['generated_at'] = now();
        
        return $data;
    }
}
