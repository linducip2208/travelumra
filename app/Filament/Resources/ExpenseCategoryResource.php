<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ExpenseCategoryResource\Pages;
use App\Models\ExpenseCategory;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class ExpenseCategoryResource extends Resource
{
    protected static ?string $model = ExpenseCategory::class;
    public static function getNavigationIcon(): string|null { return 'heroicon-o-tag'; }
    public static function getNavigationGroup(): string|null { return 'Keuangan'; }
    public static function getNavigationSort(): int { return 5; }
    protected static ?string $navigationLabel = 'Kategori Pengeluaran';
    protected static ?string $label = 'Kategori Pengeluaran';
    protected static ?string $pluralLabel = 'Kategori Pengeluaran';

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin', 'finance'], true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\TextInput::make('name')->label('Nama')->required()->maxLength(100)
                ->live(onBlur: true)
                ->afterStateUpdated(fn ($state, callable $set) => $set('slug', Str::slug((string) $state))),
            Forms\Components\TextInput::make('slug')->label('Slug')->required()->maxLength(100)->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('sort_order')->label('Urutan')->numeric()->default(0),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('slug')->label('Slug')->fontFamily('mono'),
                Tables\Columns\TextColumn::make('sort_order')->label('Urutan')->sortable(),
                Tables\Columns\TextColumn::make('expenses_count')->counts('expenses')->label('Jumlah'),
            ])
            ->defaultSort('sort_order')
            ->actions([Actions\EditAction::make(), Actions\DeleteAction::make()]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListExpenseCategories::route('/'),
            'create' => Pages\CreateExpenseCategory::route('/create'),
            'edit' => Pages\EditExpenseCategory::route('/{record}/edit'),
        ];
    }
}
