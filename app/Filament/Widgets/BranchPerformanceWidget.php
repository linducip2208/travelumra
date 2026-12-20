<?php

namespace App\Filament\Widgets;

use App\Models\Branch;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class BranchPerformanceWidget extends BaseWidget
{
    protected static ?int $sort = 13;

    public function getHeading(): string|null
    {
        return 'Performa Cabang';
    }

    public static function canView(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin', 'finance'], true);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Branch::query()
                    ->withCount('bookings')
                    ->withSum('bookings', 'total_price')
                    ->withSum(['expenses as approved_expenses_sum' => fn ($q) => $q->where('status', 'approved')], 'amount')
                    ->orderByDesc('bookings_sum_total_price')
            )
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Cabang')->searchable(),
                Tables\Columns\TextColumn::make('code')->label('Kode')->fontFamily('mono'),
                Tables\Columns\TextColumn::make('bookings_count')->label('Booking')->numeric(),
                Tables\Columns\TextColumn::make('bookings_sum_total_price')->label('Nilai Booking')->money('IDR'),
                Tables\Columns\TextColumn::make('approved_expenses_sum')->label('Pengeluaran')->money('IDR')->placeholder('Rp 0'),
                Tables\Columns\TextColumn::make('margin')->label('Estimasi Margin')
                    ->state(fn (Branch $record) => 'Rp ' . number_format(
                        (float) ($record->bookings_sum_total_price ?? 0) - (float) ($record->approved_expenses_sum ?? 0),
                        0, ',', '.'
                    )),
            ])
            ->paginated(false)
            ->defaultSort('bookings_sum_total_price', 'desc');
    }
}
