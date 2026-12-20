<?php

namespace App\Filament\Widgets;

use App\Models\AuditLog;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class RecentActivityWidget extends BaseWidget
{
    protected static ?int $sort = 12;

    public function getHeading(): string|null
    {
        return 'Aktivitas Terbaru';
    }

    public static function canView(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin'], true);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                AuditLog::with('user')
                    ->latest()
                    ->limit(10)
            )
            ->columns([
                Tables\Columns\TextColumn::make('user.name')->label('Pengguna')->placeholder('Sistem'),
                Tables\Columns\TextColumn::make('action')->label('Aksi')->badge()->color(fn ($state) => match ($state) {
                    'created', 'login' => 'success',
                    'updated' => 'info',
                    'deleted', 'logout' => 'danger',
                    default => 'gray',
                }),
                Tables\Columns\TextColumn::make('entity_type')->label('Modul'),
                Tables\Columns\TextColumn::make('entity_id')->label('ID'),
                Tables\Columns\TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i'),
            ])
            ->paginated(false);
    }
}
