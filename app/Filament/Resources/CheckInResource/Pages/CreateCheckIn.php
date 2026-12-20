<?php

namespace App\Filament\Resources\CheckInResource\Pages;

use App\Filament\Resources\CheckInResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCheckIn extends CreateRecord
{
    protected static string $resource = CheckInResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (empty($data['checked_in_by'])) {
            $data['checked_in_by'] = auth()->id();
        }
        if (empty($data['checked_in_at'])) {
            $data['checked_in_at'] = now();
        }
        return $data;
    }
}
