<?php

namespace App\Filament\Resources\BusResource\RelationManagers;

use App\Models\Cluster;
use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Actions;
use Filament\Tables\Table;

class BusAssignmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'assignments';
    protected static ?string $title = 'Assignment Kloter';
    protected static ?string $label = 'Assignment';
    protected static ?string $pluralLabel = 'Assignment Kloter';

    public function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\Select::make('cluster_id')
                ->label('Kloter')
                ->options(fn () => Cluster::pluck('name', 'id'))
                ->searchable()
                ->required(),
            Forms\Components\DatePicker::make('start_date')->label('Mulai')->required(),
            Forms\Components\DatePicker::make('end_date')->label('Selesai')->required(),
            Forms\Components\Textarea::make('route')
                ->label('Rute')
                ->placeholder('Contoh: Bandara Jeddah → Madinah → Makkah (Arafah → Mina)')
                ->columnSpanFull(),
            Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
        ])->columns(2);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('cluster.name')->label('Kloter')->searchable(),
                Tables\Columns\TextColumn::make('route')->label('Rute')->limit(50)->wrap(),
                Tables\Columns\TextColumn::make('start_date')->label('Mulai')->date('d M Y'),
                Tables\Columns\TextColumn::make('end_date')->label('Selesai')->date('d M Y'),
                Tables\Columns\TextColumn::make('notes')->label('Catatan')->limit(40),
            ])
            ->headerActions([Actions\CreateAction::make()])
            ->actions([Actions\EditAction::make(), Actions\DeleteAction::make()]);
    }
}
