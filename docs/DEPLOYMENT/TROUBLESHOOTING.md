# Troubleshooting

## Admin 403 setelah login
Pastikan user `is_active=1` dan role salah satu `super_admin/admin/finance/branch_manager`; `User` mengimplementasikan `FilamentUser`. Jalankan `php artisan optimize:clear`.

## Composer: bootstrap/cache must be present and writable
Buat direktori writable: `mkdir -p bootstrap/cache storage/framework/{cache/data,sessions,views} storage/logs`. Di Windows, pastikan atribut Read-Only direktori dihapus.

## `package:discover` gagal saat composer install
Jalankan `composer install --no-scripts`, siapkan direktori writable, lalu `php artisan package:discover`.

## Aset CSS/JS tidak berubah
`npm ci && npm run build`, lalu `php artisan view:clear` dan hard refresh browser.

## PDF gagal generate
Pastikan ext `gd`, `dom`, `xml`, `mbstring` aktif dan `storage/app/private` writable. Package: `barryvdh/laravel-dompdf`.

## Callback pembayaran ditolak (400)
Cek: signature header sesuai (Midtrans signature_key / Tripay X-Callback-Signature / Xendit x-callback-token), nominal & mata uang IDR sesuai payment, order ref diawali nomor invoice, kredensial provider aktif terisi lengkap.

## OTP portal / notifikasi WA tidak terkirim
Isi `WHATSAPP_API_URL`, `WHATSAPP_API_KEY`, `WHATSAPP_SENDER`; cek queue worker dan log `storage/logs`. Tanpa gateway, OTP hanya di-log di environment local/testing.

## Route tertutup / redirect ke /__pair
Aplikasi belum pairing lisensi. Buka `/__pair` dengan activation key valid untuk domain. Bypass hanya untuk environment local + host lokal.

## Scheduler tidak jalan
Pastikan cron `* * * * * php artisan schedule:run` atau `php artisan schedule:work` di development; cek log `storage/logs`.
