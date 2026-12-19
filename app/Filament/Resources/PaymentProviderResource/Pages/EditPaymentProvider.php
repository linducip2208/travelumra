<?php

namespace App\Filament\Resources\PaymentProviderResource\Pages;

use App\Filament\Resources\PaymentProviderResource;
use Filament\Resources\Pages\EditRecord;

class EditPaymentProvider extends EditRecord
{
    protected static string $resource = PaymentProviderResource::class;

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $extra = $data['extra_config'] ?? [];

        $data['private_key'] = ! empty($extra['private_key'])
            ? rescue(fn () => decrypt($extra['private_key']), $extra['private_key'])
            : null;
        $data['callback_token'] = ! empty($extra['callback_token'])
            ? rescue(fn () => decrypt($extra['callback_token']), $extra['callback_token'])
            : null;

        return $data;
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $extra = $this->record?->extra_config ?? [];

        foreach (['private_key', 'callback_token'] as $secret) {
            if (filled($data[$secret] ?? null)) {
                $extra[$secret] = encrypt($data[$secret]);
            } else {
                unset($extra[$secret]);
            }
            unset($data[$secret]);
        }

        $data['extra_config'] = $extra;

        return $data;
    }
}
