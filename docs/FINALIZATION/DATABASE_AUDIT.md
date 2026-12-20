# Database Audit — Travel Umrah

## Ringkasan Skema

- Database: MySQL 8 (production), SQLite in-memory (testing).
- Total migration: 35 file (termasuk finalisasi `2026_12_19_000001_align_enums_for_new_cases.php` dan `2026_12_20_000001_add_operational_tracking_fields.php`).
- Soft deletes: Booking, Invoice, Payment, Expense, User, Pilgrim, Refund.
- Nomor dokumen memakai generator concurrency-safe (`lockForUpdate` + retry): Booking, Invoice, Payment, Pilgrim registration, Expense, Claim, Refund.

## Perubahan Skema Finalisasi

| Tabel / Enum | Perubahan |
|---|---|
| `bookings.status` | Tambah `pending_approval` |
| `pilgrims.marital_status` | Tambah `divorced` |
| `broadcasts.channel` | Tambah `internal` |
| `equipment_pilgrim` | Tambah status `returned`, kolom `returned_at` |
| `check_ins` | Tambah `documents_verified`, `baggage_weight_kg`, `boarding_pass_number` |
| `itinerary_days`, `itinerary_activities` | Sudah ada, dikelola resource + API |
| `refunds`, `visa_documents`, `flights`, `insurances`, `insurance_claims`, `currency_rates`, `approval_thresholds`, `audit_logs` | Sudah ada dan kini dikelola UI/logic |

Semua migration baru bersifat aditif/reversible; tidak ada operasi destruktif terhadap data produksi.

## Integritas Finansial

- `payments` observer (`Payment::syncInvoiceAndBooking`) menghitung ulang `paid_amount`, `remaining_amount`, `status` invoice dan booking dari pembayaran `confirmed`.
- Perhitungan memakai transaksi + `lockForUpdate`, sehingga dua admin yang mengonfirmasi bersamaan tidak menghasilkan double credit.
- `Refund` menyimpan `total_paid`, `refund_amount`, `cancellation_fee`, `cancellation_fee_pct`, status workflow.
- `expenses` memiliki kategori, cabang, booking opsional, approval (`approved_by`, `approved_at`).
- Semua nominal uang memakai `decimal(15,2)`.

## Index & Constraint

- Unique: `booking_number`, `invoice_number`, `payment_number`, `policy_number`, `claim_number`, `refund_number`, `code` promo/cabang, `slug` paket/halaman, `nik`, dll.
- Index ditambahkan pada status/tanggal/foreign key penting di migration `2026_05_27_000001_add_pending_approval_and_indexes.php`.
- Foreign key cascade/restrict sesuai relasi; jangan jalankan `migrate:fresh` di production.

## Cara Aman Menjalankan Migration

```bash
php artisan migrate --force
```

Jangan gunakan `migrate:fresh`, `db:wipe`, atau seeder demo di production.
