<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingWaitlist extends Model
{
    use HasFactory;

    protected $fillable = [
        'package_id', 'name', 'phone', 'email', 'notes', 'status',
    ];

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }

    public static function statusLabels(): array
    {
        return [
            'waiting' => 'Menunggu',
            'contacted' => 'Dihubungi',
            'converted' => 'Jadi Booking',
            'cancelled' => 'Batal',
        ];
    }
}
