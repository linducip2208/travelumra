<?php

namespace App\Filament\Pages;

use App\Models\Booking;
use App\Models\Invoice;
use App\Models\LoyaltyPoint;
use App\Models\Pilgrim;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Schemas\Schema;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;

class LoyaltyRedemption extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.pages.loyalty-redemption';

    protected static string | \UnitEnum | null $navigationGroup = 'CRM';
    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-gift';
    protected static ?int $navigationSort = 31;
    protected static ?string $title = 'Tukar Poin Loyalitas';
    protected static ?string $navigationLabel = 'Tukar Poin';

    public ?array $data = [];

    public static function canAccess(): bool
    {
        return in_array(auth()->user()?->role, ['super_admin', 'admin'], true);
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Select::make('pilgrim_id')
                    ->label('Jamaah')
                    ->options(fn () => Pilgrim::where('is_active', true)->pluck('full_name', 'id'))
                    ->searchable()
                    ->required()
                    ->reactive()
                    ->afterStateUpdated(function ($state, callable $set) {
                        if ($state) {
                            $total = LoyaltyPoint::where('pilgrim_id', $state)
                                ->where('transaction_type', 'earned')
                                ->sum('points');
                            $used = LoyaltyPoint::where('pilgrim_id', $state)
                                ->where('transaction_type', 'redeemed')
                                ->sum('points');
                            $set('available_points', max(0, $total - $used));
                            $set('booking_id', null);
                        }
                    }),
                Select::make('booking_id')
                    ->label('Terapkan ke Booking (opsional)')
                    ->options(function (callable $get) {
                        $pilgrimId = $get('pilgrim_id');
                        if (! $pilgrimId) {
                            return [];
                        }
                        return Booking::with('package')
                            ->where('pilgrim_id', $pilgrimId)
                            ->whereNotIn('status', ['cancelled', 'refunded'])
                            ->orderByDesc('created_at')
                            ->get()
                            ->mapWithKeys(fn (Booking $b) => [
                                $b->id => $b->booking_number . ' - ' . ($b->package?->name ?? '-') . ' (sisa Rp ' . number_format((float) $b->remaining_amount, 0, ',', '.') . ')',
                            ])
                            ->toArray();
                    })
                    ->searchable(),
                TextInput::make('available_points')
                    ->label('Poin Tersedia')
                    ->disabled()
                    ->dehydrated(false),
                TextInput::make('points')
                    ->label('Poin Ditukar')
                    ->numeric()
                    ->minValue(1)
                    ->required()
                    ->reactive()
                    ->afterStateUpdated(fn ($state, callable $set) => $set('value_rupiah', max(0, (int) $state) * 1000)),
                TextInput::make('value_rupiah')
                    ->label('Nilai (Rp)')
                    ->numeric()
                    ->prefix('Rp')
                    ->helperText('1 poin = Rp 1.000 (dihitung otomatis)')
                    ->readOnly()
                    ->required(),
                TextInput::make('description')
                    ->label('Keterangan')
                    ->maxLength(255)
                    ->required(),
            ])
            ->columns(2)
            ->statePath('data');
    }

    public function redeem(): void
    {
        $state = $this->form->getState();

        $total = LoyaltyPoint::where('pilgrim_id', $state['pilgrim_id'])
            ->where('transaction_type', 'earned')
            ->sum('points');
        $used = LoyaltyPoint::where('pilgrim_id', $state['pilgrim_id'])
            ->where('transaction_type', 'redeemed')
            ->sum('points');
        $available = $total - $used;

        $points = (int) $state['points'];
        if ($points > $available) {
            Notification::make()->danger()->title('Poin tidak mencukupi')->send();
            return;
        }

        $value = $points * 1000;
        $bookingId = $state['booking_id'] ?? null;

        if ($bookingId) {
            $booking = Booking::where('pilgrim_id', $state['pilgrim_id'])->find($bookingId);
            if (! $booking) {
                Notification::make()->danger()->title('Booking tidak ditemukan untuk jamaah ini')->send();
                return;
            }
            $discount = min($value, (float) $booking->remaining_amount);
            if ($discount <= 0) {
                Notification::make()->danger()->title('Booking ini sudah lunas / tidak memiliki sisa tagihan')->send();
                return;
            }

            DB::transaction(function () use ($state, $points, $value, $booking, $discount) {
                LoyaltyPoint::create([
                    'pilgrim_id' => $state['pilgrim_id'],
                    'booking_id' => $booking->id,
                    'points' => $points,
                    'transaction_type' => 'redeemed',
                    'description' => $state['description'] . ' | Booking ' . $booking->booking_number,
                    'value_rupiah' => $value,
                ]);

                $booking->update([
                    'discount' => (float) $booking->discount + $discount,
                    'total_price' => max(0, (float) $booking->total_price - $discount),
                    'remaining_amount' => max(0, (float) $booking->remaining_amount - $discount),
                ]);

                $invoice = Invoice::where('booking_id', $booking->id)
                    ->whereIn('status', ['unpaid', 'partial', 'overdue'])
                    ->latest()
                    ->lockForUpdate()
                    ->first();

                if ($invoice) {
                    $newTotal = max(0, (float) $invoice->total_amount - $discount);
                    $newRemaining = max(0, $newTotal - (float) $invoice->paid_amount);
                    $invoice->update([
                        'total_amount' => $newTotal,
                        'remaining_amount' => $newRemaining,
                        'status' => $newRemaining <= 0 ? 'paid' : ((float) $invoice->paid_amount > 0 ? 'partial' : $invoice->status),
                    ]);
                }
            });

            Notification::make()->success()->title('Poin berhasil ditukar & diskon diterapkan ke booking')->send();
        } else {
            DB::transaction(function () use ($state, $points, $value) {
                LoyaltyPoint::create([
                    'pilgrim_id' => $state['pilgrim_id'],
                    'booking_id' => null,
                    'points' => $points,
                    'transaction_type' => 'redeemed',
                    'description' => $state['description'],
                    'value_rupiah' => $value,
                ]);
            });

            Notification::make()->success()->title('Poin berhasil ditukar')->send();
        }

        $this->form->fill();
    }
}
