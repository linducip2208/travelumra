<?php

namespace App\Filament\Widgets;

use App\Models\Invoice;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class OutstandingInvoicesWidget extends BaseWidget
{
    protected static ?int $sort = 11;

    public function getHeading(): string|null
    {
        return 'Invoice Belum Lunas';
    }

    public static function canView(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin', 'finance'], true);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Invoice::whereIn('status', ['unpaid', 'partial', 'overdue'])
                    ->with(['pilgrim', 'booking'])
                    ->orderByRaw("CASE WHEN status = 'overdue' THEN 0 ELSE 1 END")
                    ->latest('due_date')
                    ->limit(10)
            )
            ->columns([
                Tables\Columns\TextColumn::make('invoice_number')->label('No. Invoice')->searchable(),
                Tables\Columns\TextColumn::make('booking.booking_number')->label('Booking'),
                Tables\Columns\TextColumn::make('pilgrim.full_name')->label('Jemaah')->searchable(),
                Tables\Columns\TextColumn::make('remaining_amount')->label('Sisa')->money('IDR'),
                Tables\Columns\TextColumn::make('due_date')->label('Jatuh Tempo')->date('d M Y'),
                Tables\Columns\TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => match ($state) {
                    'overdue' => 'danger', 'partial' => 'info', default => 'warning',
                }),
            ])
            ->paginated(false);
    }
}
