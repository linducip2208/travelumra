<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RefundResource\Pages;
use App\Models\Booking;
use App\Models\Refund;
use App\Services\RefundCalculator;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class RefundResource extends Resource
{
    protected static ?string $model = Refund::class;

    public static function getNavigationIcon(): string|null { return 'heroicon-o-arrow-uturn-left'; }
    public static function getNavigationGroup(): string|null { return 'Keuangan'; }
    public static function getNavigationSort(): int { return 4; }
    protected static ?string $navigationLabel = 'Refund';
    protected static ?string $label = 'Refund';
    protected static ?string $pluralLabel = 'Refund';

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin', 'finance'], true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make('Data Refund')->schema([
                Forms\Components\TextInput::make('refund_number')
                    ->label('No. Refund')->required()->maxLength(30)
                    ->default(fn () => Refund::generateRefundNumber())
                    ->unique(ignoreRecord: true),
                Forms\Components\Select::make('booking_id')
                    ->label('Booking')->relationship('booking', 'booking_number')
                    ->searchable()->preload()->required()->reactive()
                    ->afterStateUpdated(function ($state, callable $set) {
                        $booking = Booking::with('package')->find($state);
                        if (! $booking) return;
                        $calc = app(RefundCalculator::class)->calculate($booking);
                        $set('total_paid', $calc['total_paid']);
                        $set('cancellation_fee_pct', $calc['cancellation_fee_pct']);
                        $set('cancellation_fee', $calc['cancellation_fee']);
                        $set('refund_amount', $calc['refund_amount']);
                    }),
                Forms\Components\TextInput::make('total_paid')->label('Total Dibayar')->numeric()->prefix('Rp')->required(),
                Forms\Components\TextInput::make('cancellation_fee_pct')->label('Fee Pembatalan (%)')->numeric()->minValue(0)->maxValue(100)->required(),
                Forms\Components\TextInput::make('cancellation_fee')->label('Nominal Fee')->numeric()->prefix('Rp')->required(),
                Forms\Components\TextInput::make('refund_amount')->label('Nominal Refund')->numeric()->prefix('Rp')->required(),
                Forms\Components\Select::make('status')->label('Status')->options([
                    'pending' => 'Menunggu', 'approved' => 'Disetujui',
                    'completed' => 'Selesai', 'rejected' => 'Ditolak',
                ])->default('pending')->required(),
                Forms\Components\Textarea::make('reason')->label('Alasan Pembatalan')->required()->columnSpanFull(),
                Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('refund_number')->label('No. Refund')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('booking.booking_number')->label('Booking')->searchable(),
                Tables\Columns\TextColumn::make('booking.pilgrim.full_name')->label('Jemaah')->searchable(),
                Tables\Columns\TextColumn::make('total_paid')->label('Dibayar')->money('IDR'),
                Tables\Columns\TextColumn::make('cancellation_fee_pct')->label('Fee %')->suffix('%'),
                Tables\Columns\TextColumn::make('refund_amount')->label('Refund')->money('IDR'),
                Tables\Columns\TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => match ($state) {
                    'pending' => 'warning', 'approved' => 'info', 'completed' => 'success', 'rejected' => 'danger', default => 'gray',
                }),
                Tables\Columns\TextColumn::make('created_at')->label('Dibuat')->date('d M Y'),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                Actions\Action::make('approve')->label('Setujui')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (Refund $record) => $record->status === 'pending')
                    ->requiresConfirmation()
                    ->action(fn (Refund $record) => $record->update([
                        'status' => 'approved',
                        'approved_by' => auth()->id(),
                        'approved_at' => now(),
                    ])),
                Actions\Action::make('complete')->label('Selesaikan')->icon('heroicon-o-banknotes')->color('primary')
                    ->visible(fn (Refund $record) => $record->status === 'approved')
                    ->requiresConfirmation()
                    ->action(function (Refund $record) {
                        $record->update(['status' => 'completed', 'completed_at' => now()]);
                        if ($record->booking && ! in_array($record->booking->status, ['refunded', 'returned'], true)) {
                            $record->booking->update(['status' => 'refunded']);
                        }
                    }),
                Actions\Action::make('reject')->label('Tolak')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (Refund $record) => in_array($record->status, ['pending', 'approved'], true))
                    ->requiresConfirmation()
                    ->action(fn (Refund $record) => $record->update(['status' => 'rejected'])),
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRefunds::route('/'),
            'create' => Pages\CreateRefund::route('/create'),
            'edit' => Pages\EditRefund::route('/{record}/edit'),
        ];
    }
}
