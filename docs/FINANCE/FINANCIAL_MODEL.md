# Financial Model

## Sumber Kebenaran
- **Invoice**: `total_amount`, `paid_amount`, `remaining_amount`, `status` (unpaid/partial/paid/overdue/cancelled).
- **Payment**: hanya `status=confirmed` yang dihitung sebagai pelunasan; `pending` menunggu verifikasi; `rejected`/`refunded` tidak dihitung.
- **Booking**: `package_price + additional_cost - discount = total_price`; `paid_amount` = akumulasi payment confirmed; `remaining_amount = total_price - paid_amount`.
- **Expense**: hanya `status=approved` dihitung biaya.
- **Refund**: dihitung `RefundCalculator` berdasarkan hari sebelum keberangkatan (≥30 hari fee 25%, ≥14 hari 50%, ≥7 hari 75%, <7 hari 100%); workflow approve → complete mengubah booking ke `refunded`.

## Sinkronisasi
`Payment::syncInvoiceAndBooking()` berjalan pada saved/deleted Payment (transaksi + lock) untuk menghitung ulang paid/remaining/status invoice & booking. Callback gateway idempotent dan memverifikasi nominal + mata uang.

## Laporan
- Penjualan: total booking, pendapatan confirmed, rata-rata/booking, booking selesai, chart per periode (harian/mingguan/bulanan/tahunan), top paket, top agen, conversion rate lead.
- Keuangan: total invoice/revenue/collected/outstanding/expense, tren pendapatan vs tertagih, pengeluaran per kategori, AR aging (belum jatuh tempo, 1-30, 31-60, >60), profitabilitas paket (nilai booking - biaya langsung via `expenses.booking_id`), rincian metode pembayaran.
- Operasional: jamaah berangkat, kloter aktif, visa approved, perlengkapan dibagikan, distribusi status booking, keberangkatan mendatang.

## Keterbatasan
- Belum double-entry general ledger; laporan adalah agregasi langsung dari transaksi sumber (auditable).
- Biaya supplier dimasukkan lewat modul Expense (kategori bebas).
