<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CurrencyRateResource\Pages;
use App\Models\CurrencyRate;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class CurrencyRateResource extends Resource
{
    protected static ?string $model = CurrencyRate::class;
    public static function getNavigationIcon(): string|null { return 'heroicon-o-currency-dollar'; }
    public static function getNavigationGroup(): string|null { return 'Pengaturan'; }
    public static function getNavigationSort(): int { return 3; }
    protected static ?string $navigationLabel = 'Kurs Mata Uang';
    protected static ?string $label = 'Kurs Mata Uang';
    protected static ?string $pluralLabel = 'Kurs Mata Uang';

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin', 'finance'], true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\TextInput::make('currency')->label('Mata Uang (kode 3 huruf)')->required()->maxLength(5)
                ->dehydrateStateUsing(fn ($state) => strtoupper((string) $state)),
            Forms\Components\TextInput::make('rate')->label('Kurs ke IDR')->numeric()->required(),
            Forms\Components\DatePicker::make('effective_date')->label('Berlaku Mulai')->required()->default(now()),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('currency')->label('Mata Uang')->badge(),
                Tables\Columns\TextColumn::make('rate')->label('Kurs')->numeric(decimalPlaces: 4)->sortable(),
                Tables\Columns\TextColumn::make('effective_date')->label('Berlaku')->date('d M Y')->sortable(),
            ])
            ->defaultSort('effective_date', 'desc')
            ->actions([Actions\EditAction::make(), Actions\DeleteAction::make()]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCurrencyRates::route('/'),
            'create' => Pages\CreateCurrencyRate::route('/create'),
            'edit' => Pages\EditCurrencyRate::route('/{record}/edit'),
        ];
    }
}
