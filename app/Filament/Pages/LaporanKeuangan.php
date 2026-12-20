<?php

namespace App\Filament\Pages;

use App\Models\Booking;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Payment;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Schemas\Schema;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class LaporanKeuangan extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.pages.laporan-keuangan';

    protected static string | \UnitEnum | null $navigationGroup = 'Laporan';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-currency-dollar';
    protected static ?int $navigationSort = 2;
    protected static ?string $title = 'Laporan Keuangan';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin', 'finance'], true);
    }

    public function mount(): void
    {
        $this->form->fill([
            'date_from' => request()->get('date_from', now()->startOfMonth()->toDateString()),
            'date_to' => request()->get('date_to', now()->endOfMonth()->toDateString()),
            'group_by' => request()->get('group_by', 'bulanan'),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                DatePicker::make('date_from')
                    ->label('Dari Tanggal')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->closeOnDateSelection(),
                DatePicker::make('date_to')
                    ->label('Sampai Tanggal')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->closeOnDateSelection(),
                Select::make('group_by')
                    ->label('Kelompokkan')
                    ->options([
                        'harian' => 'Harian',
                        'mingguan' => 'Mingguan',
                        'bulanan' => 'Bulanan',
                        'tahunan' => 'Tahunan',
                    ])
                    ->default('bulanan')
                    ->native(false),
            ])
            ->columns(3)
            ->statePath('data');
    }

    public function applyFilters(): void
    {
        $this->validate();
    }

    public function getSummaryCardsProperty(): array
    {
        $state = $this->form->getState();
        $dateFrom = $state['date_from'] ?? null;
        $dateTo = $state['date_to'] ?? null;

        $invoiceQuery = Invoice::query();
        $paymentQuery = Payment::query()->where('status', 'confirmed');

        if ($dateFrom) {
            $invoiceQuery->whereDate('created_at', '>=', $dateFrom);
            $paymentQuery->whereDate('payment_date', '>=', $dateFrom);
        }
        if ($dateTo) {
            $invoiceQuery->whereDate('created_at', '<=', $dateTo);
            $paymentQuery->whereDate('payment_date', '<=', $dateTo);
        }

        $totalRevenue = (float) (clone $invoiceQuery)->sum('total_amount');
        $totalCollected = (float) (clone $paymentQuery)->sum('amount');
        $outstanding = (float) Invoice::query()
            ->where('status', '!=', 'paid')
            ->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->sum('remaining_amount');
        $expenses = (float) Expense::query()
            ->where('status', 'approved')
            ->when($dateFrom, fn ($q) => $q->whereDate('expense_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('expense_date', '<=', $dateTo))
            ->sum('amount');

        return [
            [
                'label' => 'Total Pendapatan',
                'value' => 'Rp ' . number_format($totalRevenue, 0, ',', '.'),
                'icon' => 'heroicon-o-banknotes',
                'color' => 'indigo',
            ],
            [
                'label' => 'Total Tertagih',
                'value' => 'Rp ' . number_format($totalCollected, 0, ',', '.'),
                'icon' => 'heroicon-o-check-circle',
                'color' => 'emerald',
            ],
            [
                'label' => 'Piutang Belum Lunas',
                'value' => 'Rp ' . number_format($outstanding, 0, ',', '.'),
                'icon' => 'heroicon-o-exclamation-triangle',
                'color' => 'amber',
            ],
            [
                'label' => 'Total Pengeluaran',
                'value' => 'Rp ' . number_format($expenses, 0, ',', '.'),
                'icon' => 'heroicon-o-arrow-trending-down',
                'color' => 'rose',
            ],
        ];
    }

    public function getChartDataProperty(): array
    {
        $state = $this->form->getState();
        $dateFrom = $state['date_from'] ?? now()->startOfMonth()->toDateString();
        $dateTo = $state['date_to'] ?? now()->endOfMonth()->toDateString();
        $groupBy = $state['group_by'] ?? 'bulanan';

        $labels = [];
        $revenueData = [];
        $collectedData = [];

        $periodOf = fn ($date) => match ($groupBy) {
            'harian' => \Carbon\Carbon::parse($date)->format('Y-m-d'),
            'mingguan' => \Carbon\Carbon::parse($date)->format('o-\\WW'),
            'tahunan' => \Carbon\Carbon::parse($date)->format('Y'),
            default => \Carbon\Carbon::parse($date)->format('Y-m'),
        };

        $payments = Payment::query()
            ->where('status', 'confirmed')
            ->whereDate('payment_date', '>=', $dateFrom)
            ->whereDate('payment_date', '<=', $dateTo)
            ->get(['payment_date', 'amount']);

        $collected = $payments
            ->groupBy(fn ($p) => $periodOf($p->payment_date))
            ->map(fn ($rows) => (float) $rows->sum('amount'));

        $invoices = Invoice::query()
            ->whereDate('created_at', '>=', $dateFrom)
            ->whereDate('created_at', '<=', $dateTo)
            ->get(['created_at', 'total_amount']);

        $revenue = $invoices
            ->groupBy(fn ($i) => $periodOf($i->created_at))
            ->map(fn ($rows) => (float) $rows->sum('total_amount'));

        $periods = $collected->keys()->merge($revenue->keys())->unique()->sort()->values();

        foreach ($periods as $period) {
            $labels[] = match ($groupBy) {
                'harian' => date('d/m', strtotime($period)),
                'mingguan' => 'Mgg ' . (int) substr($period, -2),
                'tahunan' => (string) $period,
                default => date('M Y', strtotime($period . '-01')),
            };
            $revenueData[] = (float) ($revenue[$period] ?? 0);
            $collectedData[] = (float) ($collected[$period] ?? 0);
        }

        return [
            'labels' => $labels,
            'datasets' => [
                [
                    'label' => 'Total Pendapatan',
                    'data' => $revenueData,
                    'borderColor' => '#6366f1',
                    'backgroundColor' => 'rgba(99, 102, 241, 0.1)',
                    'borderWidth' => 2,
                    'tension' => 0.3,
                    'fill' => true,
                    'pointBackgroundColor' => '#6366f1',
                    'pointRadius' => 4,
                ],
                [
                    'label' => 'Total Tertagih',
                    'data' => $collectedData,
                    'borderColor' => '#10b981',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.1)',
                    'borderWidth' => 2,
                    'tension' => 0.3,
                    'fill' => true,
                    'pointBackgroundColor' => '#10b981',
                    'pointRadius' => 4,
                ],
            ],
        ];
    }

    public function getPaymentMethodsProperty(): array
    {
        $state = $this->form->getState();
        $dateFrom = $state['date_from'] ?? now()->startOfMonth()->toDateString();
        $dateTo = $state['date_to'] ?? now()->endOfMonth()->toDateString();

        return Payment::query()
            ->where('status', 'confirmed')
            ->whereDate('payment_date', '>=', $dateFrom)
            ->whereDate('payment_date', '<=', $dateTo)
            ->select('payment_method', DB::raw('COUNT(*) as count'), DB::raw('SUM(amount) as total'))
            ->groupBy('payment_method')
            ->orderByDesc('total')
            ->get()
            ->toArray();
    }

    public function getExpenseByCategoryProperty(): array
    {
        $state = $this->form->getState();
        $dateFrom = $state['date_from'] ?? null;
        $dateTo = $state['date_to'] ?? null;

        return Expense::query()
            ->where('status', 'approved')
            ->when($dateFrom, fn ($q) => $q->whereDate('expense_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('expense_date', '<=', $dateTo))
            ->with('category')
            ->get()
            ->groupBy(fn ($e) => $e->category?->name ?? 'Lainnya')
            ->map(fn ($rows, $name) => [
                'category' => $name,
                'count' => $rows->count(),
                'total' => (float) $rows->sum('amount'),
            ])
            ->sortByDesc('total')
            ->values()
            ->toArray();
    }

    public function getReceivableAgingProperty(): array
    {
        $invoices = Invoice::whereIn('status', ['unpaid', 'partial', 'overdue'])->get();
        $buckets = [
            'Belum Jatuh Tempo' => 0.0,
            '1-30 Hari' => 0.0,
            '31-60 Hari' => 0.0,
            '> 60 Hari' => 0.0,
        ];

        foreach ($invoices as $invoice) {
            $remaining = (float) $invoice->remaining_amount;
            if (! $invoice->due_date || $invoice->due_date->isFuture()) {
                $buckets['Belum Jatuh Tempo'] += $remaining;
                continue;
            }
            $days = $invoice->due_date->diffInDays(now());
            if ($days <= 30) {
                $buckets['1-30 Hari'] += $remaining;
            } elseif ($days <= 60) {
                $buckets['31-60 Hari'] += $remaining;
            } else {
                $buckets['> 60 Hari'] += $remaining;
            }
        }

        return collect($buckets)->map(fn ($total, $label) => ['bucket' => $label, 'total' => $total])->values()->toArray();
    }

    public function getPackageProfitabilityProperty(): array
    {
        $state = $this->form->getState();
        $dateFrom = $state['date_from'] ?? null;
        $dateTo = $state['date_to'] ?? null;

        $bookings = Booking::query()
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo))
            ->with('package:id,name')
            ->get(['package_id', 'total_price']);

        $expenses = Expense::query()
            ->where('status', 'approved')
            ->whereNotNull('booking_id')
            ->when($dateFrom, fn ($q) => $q->whereDate('expense_date', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('expense_date', '<=', $dateTo))
            ->with('booking:id,package_id')
            ->get(['booking_id', 'amount']);

        $expenseByPackage = $expenses
            ->groupBy(fn ($e) => $e->booking?->package_id)
            ->map(fn ($rows) => (float) $rows->sum('amount'));

        return $bookings
            ->groupBy('package_id')
            ->map(function ($rows, $packageId) use ($expenseByPackage) {
                $revenue = (float) $rows->sum('total_price');
                $expense = (float) ($expenseByPackage[$packageId] ?? 0);
                return [
                    'package_name' => $rows->first()->package?->name ?? 'Tanpa Paket',
                    'bookings' => $rows->count(),
                    'revenue' => $revenue,
                    'expense' => $expense,
                    'margin' => $revenue - $expense,
                ];
            })
            ->sortByDesc('margin')
            ->values()
            ->toArray();
    }

    public static function getNavigationLabel(): string
    {
        return 'Laporan Keuangan';
    }
}
