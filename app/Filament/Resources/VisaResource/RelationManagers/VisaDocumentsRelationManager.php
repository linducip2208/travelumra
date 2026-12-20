<?php

namespace App\Filament\Resources\VisaResource\RelationManagers;

use Filament\Forms;
use Filament\Schemas\Schema;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Actions;
use Filament\Tables\Table;

class VisaDocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';
    protected static ?string $title = 'Dokumen Visa';
    protected static ?string $label = 'Dokumen';
    protected static ?string $pluralLabel = 'Dokumen Visa';

    public function form(Schema $schema): Schema
    {
        return $schema->schema([
            Forms\Components\TextInput::make('document_type')->label('Jenis Dokumen')->required()->maxLength(100),
            Forms\Components\FileUpload::make('file_path')->label('File')
                ->acceptedFileTypes(['application/pdf', 'image/jpeg', 'image/png'])
                ->maxSize(10240)
                ->directory('visa-documents')->disk('local')->visibility('private')->required(),
            Forms\Components\Select::make('status')->label('Status')->options(['pending' => 'Menunggu', 'verified' => 'Terverifikasi', 'rejected' => 'Ditolak'])->default('pending')->required(),
            Forms\Components\Textarea::make('notes')->label('Catatan')->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('document_type')->label('Jenis')->searchable(),
                Tables\Columns\TextColumn::make('file_path')->label('File')->limit(30),
                Tables\Columns\TextColumn::make('status')->label('Status')->badge(),
                Tables\Columns\TextColumn::make('verifier.name')->label('Diverifikasi Oleh'),
                Tables\Columns\TextColumn::make('verified_at')->label('Waktu Verifikasi')->dateTime('d M Y H:i'),
            ])
            ->headerActions([Actions\CreateAction::make()])
            ->actions([
                Actions\Action::make('verify')
                    ->label('Verifikasi')->icon('heroicon-o-check-badge')->color('success')
                    ->visible(fn ($record) => $record->status === 'pending')
                    ->action(fn ($record) => $record->update(['status' => 'verified', 'verified_by' => auth()->id(), 'verified_at' => now()])),
                Actions\Action::make('reject')
                    ->label('Tolak')->icon('heroicon-o-x-circle')->color('danger')
                    ->visible(fn ($record) => $record->status === 'pending')
                    ->form([Forms\Components\Textarea::make('notes')->label('Alasan Penolakan')->required()])
                    ->action(fn ($record, array $data) => $record->update(['status' => 'rejected', 'notes' => $data['notes'], 'verified_by' => auth()->id(), 'verified_at' => now()])),
                Actions\EditAction::make(),
                Actions\DeleteAction::make(),
            ]);
    }
}
