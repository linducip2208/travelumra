<?php

namespace App\Filament\Resources\ClusterResource\RelationManagers;

use App\Models\User;
use Filament\Actions;
use Filament\Forms;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables;
use Filament\Tables\Table;

class ClusterChecklistsRelationManager extends RelationManager
{
    protected static string $relationship = 'checklists';
    protected static ?string $title = 'Checklist Operasional';
    protected static ?string $label = 'Checklist';
    protected static ?string $pluralLabel = 'Checklist Operasional';

    public function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\TextInput::make('title')->label('Item Checklist')->required()->maxLength(150),
            Forms\Components\Select::make('category')->label('Kategori')->options([
                'persiapan' => 'Persiapan', 'dokumen' => 'Dokumen', 'visa' => 'Visa',
                'transportasi' => 'Transportasi', 'akomodasi' => 'Akomodasi',
                'konsumsi' => 'Konsumsi', 'ibadah' => 'Ibadah', 'lainnya' => 'Lainnya',
            ])->default('operasional')->required(),
            Forms\Components\Toggle::make('is_done')->label('Selesai')->default(false),
            Forms\Components\DatePicker::make('due_date')->label('Target Selesai'),
            Forms\Components\Select::make('assigned_to')->label('Penanggung Jawab')
                ->options(fn () => User::where('is_active', true)->pluck('name', 'id'))->searchable()->preload(),
            Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('title')->label('Item')->searchable()->limit(40),
                Tables\Columns\TextColumn::make('category')->label('Kategori')->badge(),
                Tables\Columns\IconColumn::make('is_done')->label('Selesai')->boolean(),
                Tables\Columns\TextColumn::make('due_date')->label('Target')->date('d M Y')->placeholder('-'),
                Tables\Columns\TextColumn::make('assignee.name')->label('PJ')->placeholder('-'),
            ])
            ->headerActions([Actions\CreateAction::make()])
            ->actions([
                Actions\Action::make('toggle_done')
                    ->label(fn ($record) => $record->is_done ? 'Buka Lagi' : 'Tandai Selesai')
                    ->icon(fn ($record) => $record->is_done ? 'heroicon-o-arrow-path' : 'heroicon-o-check-circle')
                    ->color(fn ($record) => $record->is_done ? 'warning' : 'success')
                    ->action(fn ($record) => $record->update([
                        'is_done' => ! $record->is_done,
                        'completed_at' => $record->is_done ? null : now(),
                    ])),
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ])
            ->defaultSort('id');
    }
}
