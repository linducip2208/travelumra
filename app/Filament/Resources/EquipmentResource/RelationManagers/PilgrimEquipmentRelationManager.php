<?php

namespace App\Filament\Resources\EquipmentResource\RelationManagers;

use App\Enums\EquipmentStatus;
use App\Models\Booking;
use App\Models\Pilgrim;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Actions;
use Filament\Tables\Table;

class PilgrimEquipmentRelationManager extends RelationManager
{
    protected static string $relationship = 'pilgrims';
    protected static ?string $title = 'Distribusi Perlengkapan';
    protected static ?string $label = 'Penerima';
    protected static ?string $pluralLabel = 'Penerima';

    public function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\Select::make('booking_id')
                ->label('Booking')
                ->options(fn () => Booking::with('pilgrim')->get()->mapWithKeys(fn ($b) => [$b->id => $b->booking_number . ' - ' . ($b->pilgrim->full_name ?? '-')])->toArray())
                ->searchable()
                ->required(),
            Forms\Components\TextInput::make('quantity')->label('Jumlah')->numeric()->minValue(1)->default(1)->required(),
            Forms\Components\Select::make('status')->label('Status')->options(EquipmentStatus::class)->default('allocated')->required(),
            Forms\Components\DatePicker::make('pickup_date')->label('Tanggal Ambil'),
            Forms\Components\DateTimePicker::make('returned_at')->label('Tanggal Kembali'),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('full_name')->label('Jamaah')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('pivot.quantity')->label('Jumlah'),
                Tables\Columns\TextColumn::make('pivot.status')->label('Status')->badge()->color(fn ($state) => match ($state) {
                    'returned' => 'success', 'picked_up' => 'info', default => 'warning',
                }),
                Tables\Columns\TextColumn::make('pivot.pickup_date')->label('Tanggal Ambil')->placeholder('-'),
                Tables\Columns\TextColumn::make('pivot.returned_at')->label('Tanggal Kembali')->dateTime('d M Y H:i')->placeholder('-'),
            ])
            ->headerActions([
                Actions\AttachAction::make()
                    ->form(fn (Actions\AttachAction $action): array => [
                        $action->getRecordSelect()->label('Jamaah'),
                        Forms\Components\Select::make('booking_id')
                            ->label('Booking')
                            ->options(fn () => Booking::with('pilgrim')->get()->mapWithKeys(fn ($b) => [$b->id => $b->booking_number . ' - ' . ($b->pilgrim->full_name ?? '-')])->toArray())
                            ->searchable()
                            ->required(),
                        Forms\Components\TextInput::make('quantity')->label('Jumlah')->numeric()->minValue(1)->default(1)->required(),
                        Forms\Components\Select::make('status')->label('Status')->options(EquipmentStatus::class)->default('allocated')->required(),
                        Forms\Components\DatePicker::make('pickup_date')->label('Tanggal Ambil'),
                        Forms\Components\DateTimePicker::make('returned_at')->label('Tanggal Kembali'),
                    ]),
            ])
            ->actions([
                Actions\Action::make('update_status')
                    ->label('Update Status')
                    ->icon('heroicon-o-check-circle')
                    ->form([
                        Forms\Components\Select::make('status')->label('Status')->options(EquipmentStatus::class)->required(),
                        Forms\Components\DatePicker::make('pickup_date')->label('Tanggal Ambil'),
                        Forms\Components\DateTimePicker::make('returned_at')->label('Tanggal Kembali'),
                    ])
                    ->fillForm(fn (Pilgrim $record): array => [
                        'status' => $record->pivot->status,
                        'pickup_date' => $record->pivot->pickup_date,
                        'returned_at' => $record->pivot->returned_at,
                    ])
                    ->action(function (Pilgrim $record, array $data): void {
                        $update = [
                            'status' => $data['status'],
                            'pickup_date' => $data['pickup_date'] ?? null,
                            'returned_at' => $data['returned_at'] ?? ($data['status'] === 'returned' ? now() : null),
                        ];
                        $this->getRelationship()->updateExistingPivot($record->getKey(), $update);
                    }),
                Actions\DetachAction::make(),
            ])
            ->bulkActions([
                Actions\BulkActionGroup::make([Actions\DetachBulkAction::make()]),
            ]);
    }
}
