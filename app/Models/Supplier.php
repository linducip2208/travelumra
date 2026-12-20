<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Supplier extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name', 'type', 'contact_person', 'phone', 'email', 'address',
        'bank_name', 'bank_account', 'bank_holder', 'notes', 'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function expenses(): HasMany
    {
        return $this->hasMany(Expense::class);
    }

    public static function typeLabels(): array
    {
        return [
            'airline' => 'Maskapai',
            'hotel' => 'Hotel',
            'transport' => 'Transportasi',
            'visa' => 'Visa & Dokumen',
            'catering' => 'Katering',
            'other' => 'Lainnya',
        ];
    }
}
