<?php

namespace App\Filament\Resources\InvoiceResource\Pages;

use App\Filament\Resources\InvoiceResource;
use Filament\Resources\Pages\CreateRecord;

class CreateInvoice extends CreateRecord
{
    protected static string $resource = InvoiceResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $total = (float) ($data['total_amount'] ?? 0);
        $data['paid_amount'] = 0;
        $data['remaining_amount'] = $total;

        return $data;
    }
}
