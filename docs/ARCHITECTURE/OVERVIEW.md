# Arsitektur & Instalasi

## Stack
Laravel 13, PHP 8.3+, Filament 5, MySQL 8 (SQLite untuk test), Sanctum, Tailwind 4, Vite 8, Chart.js, Alpine.js, DomPDF.

## Struktur Modul
- `app/Filament/Resources` — CRUD admin & workflow.
- `app/Filament/Pages` — Dashboard, Laporan (Penjualan/Keuangan/Operasional), Loyalty Redemption.
- `app/Filament/Widgets` — metrik operasional & keuangan.
- `app/Services` — PaymentGatewayService, NotificationService, WhatsAppService, ReportPdfService, ApprovalService, RefundCalculator, LicenseClient, PilgrimNotificationService.
- `app/Observers` — BookingObserver, AuditObserver.
- `app/Http/Controllers/Portal` — customer portal (session guard `portal_pilgrim_id`).
- `routes/web.php`, `routes/api.php` (alias `/api/v1`).
- `resources/data/payment-presets/indonesia.json` — preset gateway yang didukung.

## Instalasi Cepat
```bash
composer install
cp .env.example .env
php artisan key:generate
# isi DB_* di .env
php artisan migrate --force
php artisan db:seed --class=DatabaseSeeder   # development saja; diblokir di production
npm ci && npm run build
php artisan optimize
```

## Akun Demo (development)
Lihat README; DatabaseSeeder diblokir otomatis jika `APP_ENV=production`. Halaman publik `/docs` tidak menampilkan password.
