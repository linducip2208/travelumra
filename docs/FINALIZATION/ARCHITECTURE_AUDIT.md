# Architecture Audit — Travel Umrah

Tanggal audit: 2026-12-20
Basis: Laravel 13, PHP 8.3+, Filament 5, MySQL 8 (SQLite untuk test), Tailwind CSS 4, Vite, Sanctum.

## Ringkasan Arsitektur

- **Admin panel**: Filament 5 di `/admin`, 4 role internal (`super_admin`, `admin`, `finance`, `branch_manager`). Agent & muthawif tidak diberi akses panel (kebijakan keamanan), muthawif memakai API Sanctum.
- **Storefront**: route web publik (`/`, `/paket-umrah`, `/blog`, `/faq`, `/s/*`, `/sitemap.xml`, `/robots.txt`).
- **Customer Portal**: `/portal` dengan login registrasi + OTP (session guard khusus `portal_pilgrim_id`) dan data isolation per jamaah.
- **API Mobile**: `/api/*` dan versi kanonik `/api/v1/*` (Sanctum token jamaah & muthawif).
- **Pembayaran**: `PaymentGatewayService` mendukung `simulator`, `redirect_snap` (Midtrans), `redirect_tripay` (Tripay), `redirect_xendit` (Xendit). Format lain tidak ditampilkan di UI/preset.
- **Integritas finansial**: `Payment` observer menyinkronkan invoice/booking; semua perubahan status uang dalam transaksi database + `lockForUpdate`.
- **Audit trail**: `AuditObserver` terpasang pada 21 model inti + event login/logout.
- **Lisensi**: `LicenseClient` v3 (RSA signed payload, lock file AES-256-GCM) + middleware `RequirePair`; bypass hanya di environment `local` + host lokal.

## Perbaikan Struktural yang Dilakukan

1. `User` mengimplementasikan `FilamentUser::canAccessPanel()` sehingga panel dapat diakses di production untuk role internal yang aktif.
2. Pemisahan sumber preset pembayaran dari `storage/` (gitignored) ke `resources/data/payment-presets/`.
3. Penghapusan populasi penjualan source-code dan nomor WA hardcoded dari layout publik.
4. Chart.js dan Alpine.js dibundel lewat Vite (`resources/js/chart.js`, `resources/js/app.js`) — tidak bergantung CDN JS.
5. Format laporan portabel MySQL/SQLite (agregasi periode di PHP, bukan `DATE_FORMAT`).
6. API versioning `/api/v1` dengan alias root untuk kompatibilitas mundur.

## Risiko Tersisa / Catatan

- Live API gateway (Midtrans/Tripay/Xendit) belum diuji dengan kredensial produksi; hanya kontrak signature, nominal, dan idempotensi yang diuji otomatis/mock.
- Multi-tenant SaaS tidak diklaim; aplikasi adalah standalone multi-branch white-label.
- CI workflow GitHub Actions sudah diperbaiki tetapi eksekusi runner GitHub tidak dapat diverifikasi dari lingkungan lokal; langkah-langkahnya divalidasi lokal.
