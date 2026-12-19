<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use Filament\Resources\Pages\EditRecord;

class EditInvoice extends EditRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $total = (float) ($data['total_amount'] ?? $this->record->total_amount);
        $paid = (float) $this->record->paid_amount;
        $data['remaining_amount'] = max(0, $total - $paid);

        return $data;
    }
}
