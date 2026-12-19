<?php

namespace App\Filament\Resources\PaymentProviderResource\Pages;

use App\Filament\Resources\PaymentProviderResource;
use Filament\Resources\Pages\CreateRecord;

class CreatePaymentProvider extends CreateRecord
{
    protected static string $resource = PaymentProviderResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $extra = [];

        foreach (['private_key', 'callback_token'] as $secret) {
            if (filled($data[$secret] ?? null)) {
                $extra[$secret] = encrypt($data[$secret]);
            }
            unset($data[$secret]);
        }

        $data['extra_config'] = $extra;

        return $data;
    }
}
