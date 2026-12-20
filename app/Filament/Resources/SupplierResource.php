<?php

namespace App\Filament\Resources;

use App\Filament\Resources\SupplierResource\Pages;
use App\Models\Supplier;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;
    public static function getNavigationIcon(): string|null { return 'heroicon-o-building-storefront'; }
    public static function getNavigationGroup(): string|null { return 'Operasional'; }
    public static function getNavigationSort(): int { return 12; }
    protected static ?string $navigationLabel = 'Supplier';
    protected static ?string $label = 'Supplier';
    protected static ?string $pluralLabel = 'Supplier';

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin', 'finance', 'branch_manager'], true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make('Informasi Supplier')->schema([
                Forms\Components\TextInput::make('name')->label('Nama Supplier')->required()->maxLength(150),
                Forms\Components\Select::make('type')->label('Jenis')->options(Supplier::typeLabels())->required()->default('other'),
                Forms\Components\TextInput::make('contact_person')->label('Contact Person')->maxLength(100),
                Forms\Components\TextInput::make('phone')->label('Telepon')->maxLength(30),
                Forms\Components\TextInput::make('email')->label('Email')->email()->maxLength(150),
                Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true),
                Forms\Components\Textarea::make('address')->label('Alamat')->columnSpanFull(),
            ])->columns(2),
            Section::make('Rekening Pembayaran')->schema([
                Forms\Components\TextInput::make('bank_name')->label('Nama Bank')->maxLength(100),
                Forms\Components\TextInput::make('bank_account')->label('No. Rekening')->maxLength(50),
                Forms\Components\TextInput::make('bank_holder')->label('Atas Nama')->maxLength(150),
                Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nama')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn ($state) => Supplier::typeLabels()[$state] ?? $state),
                Tables\Columns\TextColumn::make('contact_person')->label('Kontak')->searchable(),
                Tables\Columns\TextColumn::make('phone')->label('Telepon')->searchable(),
                Tables\Columns\TextColumn::make('expenses_count')->counts('expenses')->label('Transaksi'),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')->label('Jenis')->options(Supplier::typeLabels()),
                Tables\Filters\TernaryFilter::make('is_active')->label('Status Aktif'),
            ])
            ->defaultSort('name')
            ->actions([Actions\EditAction::make(), Actions\DeleteAction::make()])
            ->bulkActions([Actions\BulkActionGroup::make([Actions\DeleteBulkAction::make()])]);
    }

    public static function getRelations(): array { return []; }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSuppliers::route('/'),
            'create' => Pages\CreateSupplier::route('/create'),
            'edit' => Pages\EditSupplier::route('/{record}/edit'),
        ];
    }
}
