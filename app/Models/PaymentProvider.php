<?php

namespace App\Models;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

class PaymentProvider extends Model
{
    protected $fillable = [
        'name', 'code', 'api_format', 'base_url',
        'api_key_encrypted', 'server_key_encrypted', 'client_key_encrypted',
        'merchant_id', 'extra_config',
        'is_active', 'is_default', 'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'is_default' => 'boolean',
            'extra_config' => 'array',
        ];
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeDefault($query)
    {
        return $query->where('is_default', true);
    }

    protected function decryptSecret(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return decrypt($value);
        } catch (DecryptException) {
            // Data lama/plaintext (mis. hasil import manual): tetap bisa dipakai.
            return $value;
        }
    }

    public function getDecryptedApiKey(): ?string
    {
        return $this->decryptSecret($this->api_key_encrypted);
    }

    public function getDecryptedServerKey(): ?string
    {
        return $this->decryptSecret($this->server_key_encrypted);
    }

    public function getDecryptedClientKey(): ?string
    {
        return $this->decryptSecret($this->client_key_encrypted);
    }

    public function getDecryptedPrivateKey(): ?string
    {
        $config = $this->extra_config ?? [];
        return $this->decryptSecret($config['private_key'] ?? null);
    }

    public function getDecryptedCallbackToken(): ?string
    {
        $config = $this->extra_config ?? [];
        return $this->decryptSecret($config['callback_token'] ?? null);
    }

    public function getDecryptedMerchantCode(): ?string
    {
        $config = $this->extra_config ?? [];
        return $config['merchant_code'] ?? $this->merchant_id;
    }
}
