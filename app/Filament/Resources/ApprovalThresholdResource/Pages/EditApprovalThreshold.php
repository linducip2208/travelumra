<?php

namespace App\Filament\Resources\ApprovalThresholdResource\Pages;

use App\Filament\Resources\ApprovalThresholdResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditApprovalThreshold extends EditRecord
{
    protected static string $resource = ApprovalThresholdResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\DeleteAction::make()];
    }
}
