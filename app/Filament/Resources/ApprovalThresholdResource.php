<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ApprovalThresholdResource\Pages;
use App\Models\ApprovalThreshold;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class ApprovalThresholdResource extends Resource
{
    protected static ?string $model = ApprovalThreshold::class;
    public static function getNavigationIcon(): string|null { return 'heroicon-o-shield-check'; }
    public static function getNavigationGroup(): string|null { return 'Pengaturan'; }
    public static function getNavigationSort(): int { return 2; }
    protected static ?string $navigationLabel = 'Approval Threshold';
    protected static ?string $label = 'Approval Threshold';
    protected static ?string $pluralLabel = 'Approval Threshold';

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin'], true);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\Select::make('entity_type')->label('Entitas')->options([
                'booking' => 'Booking',
                'payment' => 'Pembayaran',
            ])->default('booking')->required(),
            Forms\Components\TextInput::make('min_amount')->label('Minimal Nominal')->numeric()->prefix('Rp')->required()->default(0),
            Forms\Components\TextInput::make('max_amount')->label('Maksimal Nominal (kosong = tanpa batas)')->numeric()->prefix('Rp'),
            Forms\Components\Select::make('approver_role')->label('Role Approver')->options([
                'super_admin' => 'Super Admin', 'admin' => 'Admin', 'finance' => 'Finance',
                'branch_manager' => 'Branch Manager',
            ])->required()->default('admin'),
            Forms\Components\Toggle::make('is_active')->label('Aktif')->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('entity_type')->label('Entitas')->badge(),
                Tables\Columns\TextColumn::make('min_amount')->label('Min')->money('IDR'),
                Tables\Columns\TextColumn::make('max_amount')->label('Max')->money('IDR')->placeholder('Tanpa batas'),
                Tables\Columns\TextColumn::make('approver_role')->label('Approver')->badge(),
                Tables\Columns\IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->actions([Actions\EditAction::make(), Actions\DeleteAction::make()]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListApprovalThresholds::route('/'),
            'create' => Pages\CreateApprovalThreshold::route('/create'),
            'edit' => Pages\EditApprovalThreshold::route('/{record}/edit'),
        ];
    }
}
