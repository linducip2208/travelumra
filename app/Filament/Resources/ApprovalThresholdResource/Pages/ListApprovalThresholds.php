<?php

namespace App\Filament\Resources\ApprovalThresholdResource\Pages;

use App\Filament\Resources\ApprovalThresholdResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListApprovalThresholds extends ListRecords
{
    protected static string $resource = ApprovalThresholdResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
