<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WaitlistResource\Pages;
use App\Models\BookingWaitlist;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class WaitlistResource extends Resource
{
    protected static ?string $model = BookingWaitlist::class;
    public static function getNavigationIcon(): string|null { return 'heroicon-o-clock'; }
    public static function getNavigationGroup(): string|null { return 'Penjualan'; }
    public static function getNavigationSort(): int { return 5; }
    protected static ?string $navigationLabel = 'Daftar Tunggu';
    protected static ?string $label = 'Daftar Tunggu';
    protected static ?string $pluralLabel = 'Daftar Tunggu';

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin', 'branch_manager'], true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make('Data Daftar Tunggu')->schema([
                Forms\Components\Select::make('package_id')->label('Paket')->relationship('package', 'name')->searchable()->preload()->required(),
                Forms\Components\TextInput::make('name')->label('Nama')->required()->maxLength(100),
                Forms\Components\TextInput::make('phone')->label('Telepon / WA')->required()->maxLength(30),
                Forms\Components\TextInput::make('email')->label('Email')->email()->maxLength(150),
                Forms\Components\Select::make('status')->label('Status')->options(BookingWaitlist::statusLabels())->default('waiting')->required(),
                Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('package.name')->label('Paket')->searchable()->limit(30),
                Tables\Columns\TextColumn::make('name')->label('Nama')->searchable(),
                Tables\Columns\TextColumn::make('phone')->label('Telepon')->searchable(),
                Tables\Columns\TextColumn::make('email')->label('Email')->toggleable(),
                Tables\Columns\TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => BookingWaitlist::statusLabels()[$state] ?? $state)
                    ->color(fn ($state) => match ($state) {
                        'waiting' => 'warning', 'contacted' => 'info', 'converted' => 'success', 'cancelled' => 'danger', default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('created_at')->label('Masuk')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')->label('Status')->options(BookingWaitlist::statusLabels()),
                Tables\Filters\SelectFilter::make('package_id')->label('Paket')->relationship('package', 'name'),
            ])
            ->defaultSort('created_at', 'desc')
            ->actions([
                Actions\Action::make('contact')->label('Hubungi')->icon('heroicon-o-phone')->color('info')
                    ->visible(fn (BookingWaitlist $record) => $record->status === 'waiting')
                    ->action(fn (BookingWaitlist $record) => $record->update(['status' => 'contacted'])),
                Actions\Action::make('convert')->label('Jadi Booking')->icon('heroicon-o-check-circle')->color('success')
                    ->visible(fn (BookingWaitlist $record) => in_array($record->status, ['waiting', 'contacted'], true))
                    ->requiresConfirmation()
                    ->action(fn (BookingWaitlist $record) => $record->update(['status' => 'converted'])),
                Actions\Action::make('cancel')->label('Batalkan')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn (BookingWaitlist $record) => in_array($record->status, ['waiting', 'contacted'], true))
                    ->requiresConfirmation()
                    ->action(fn (BookingWaitlist $record) => $record->update(['status' => 'cancelled'])),
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->bulkActions([Actions\BulkActionGroup::make([Actions\DeleteBulkAction::make()])]);
    }

    public static function getRelations(): array { return []; }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListWaitlists::route('/'),
            'create' => Pages\CreateWaitlist::route('/create'),
            'edit' => Pages\EditWaitlist::route('/{record}/edit'),
        ];
    }
}
