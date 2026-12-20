# Deployment & Instalasi Produksi

## Requirement
PHP 8.3+ (ext: mbstring, pdo_mysql, openssl, fileinfo, gd, dom, xml, zip, curl), MySQL 8+, Node 22 (build), Composer 2, queue worker + scheduler.

## Langkah
1. Clone repository, `composer install --no-dev --optimize-autoloader --no-interaction`.
2. `cp .env.example .env`; set:
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://domain`.
   - `APP_KEY` via `php artisan key:generate`.
   - `DB_*`, `MAIL_*`, `SESSION_SECURE_COOKIE=true`, `SESSION_DOMAIN`.
   - `LICENSE_SERVER_URL`, `LICENSE_DEV_BYPASS=false` (production tidak akan bypass karena environment bukan `local`).
   - `WHATSAPP_API_URL`, `WHATSAPP_API_KEY`, `WHATSAPP_SENDER`.
3. `mkdir -p bootstrap/cache storage/framework/{cache/data,sessions,views,testing} storage/logs storage/app/private storage/app/public`; pastikan writable oleh web user.
4. `php artisan migrate --force` (JANGAN `migrate:fresh`).
5. `php artisan storage:link` bila perlu file publik (logo/slider).
6. `npm ci && npm run build`.
7. `php artisan optimize` / `config:cache route:cache view:cache`.
8. Jalankan worker: `php artisan queue:work --tries=3 --timeout=90` (Supervisor) dan scheduler: `php artisan schedule:work` via cron `* * * * * php artisan schedule:run`.
9. Health check: `GET /up`.
10. Pairing lisensi: buka `/__pair` dan masukkan activation key untuk domain produksi.

Lihat `deploy/nginx.conf`, `deploy/supervisor.conf`, `docs/DEPLOYMENT/PRODUCTION_CHECKLIST.md`, `BACKUP_RESTORE.md`, `TROUBLESHOOTING.md`.

## CI
Workflow `.github/workflows/tests.yml` menyiapkan direktori writable, Composer cache, `composer install --no-scripts` + `php artisan package:discover`, build Vite, lalu `php artisan test`.
