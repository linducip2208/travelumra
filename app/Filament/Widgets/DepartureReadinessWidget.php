<?php

namespace App\Filament\Widgets;

use App\Models\Cluster;
use App\Services\DepartureReadinessService;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget as BaseWidget;

class DepartureReadinessWidget extends BaseWidget
{
    protected static ?int $sort = 14;

    public function getHeading(): string|null
    {
        return 'Kesiapan Keberangkatan';
    }

    public static function canView(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin', 'branch_manager'], true);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(
                Cluster::query()
                    ->with(['package', 'muthawif', 'tourLeader', 'checklists', 'flights', 'busAssignments', 'bookings.pilgrim.documents', 'bookings.visas'])
                    ->where('status', '!=', 'completed')
                    ->whereHas('package', fn ($q) => $q->whereDate('departure_date', '>=', today()))
                    ->orderBy('id')
            )
            ->columns([
                Tables\Columns\TextColumn::make('code')->label('Kode Kloter')->searchable(),
                Tables\Columns\TextColumn::make('name')->label('Kloter')->limit(25),
                Tables\Columns\TextColumn::make('package.departure_date')->label('Berangkat')->date('d M Y'),
                Tables\Columns\TextColumn::make('muthawif.name')->label('Muthawif')->placeholder('-'),
                Tables\Columns\TextColumn::make('tourLeader.name')->label('Tour Leader')->placeholder('-'),
                Tables\Columns\TextColumn::make('readiness')
                    ->label('Skor')
                    ->state(fn (Cluster $record) => app(DepartureReadinessService::class)->evaluate($record)['score'] . '%'),
                Tables\Columns\TextColumn::make('readiness_status')
                    ->label('Status')
                    ->badge()
                    ->state(fn (Cluster $record) => app(DepartureReadinessService::class)->evaluate($record)['status'])
                    ->color(fn ($state) => match ($state) {
                        'Siap Berangkat' => 'success',
                        'Hampir Siap' => 'warning',
                        default => 'danger',
                    }),
                Tables\Columns\TextColumn::make('missing_items')
                    ->label('Yang Belum Siap')
                    ->wrap()
                    ->state(function (Cluster $record) {
                        $missing = app(DepartureReadinessService::class)->evaluate($record)['missing'];
                        return empty($missing) ? '-' : implode(', ', $missing);
                    }),
            ])
            ->defaultSort('id')
            ->paginated(false);
    }
}
