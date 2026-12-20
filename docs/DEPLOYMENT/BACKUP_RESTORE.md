# Backup & Restore

## Otomatis
Scheduler aktif: `db:backup` setiap hari 02:00 (lihat `routes/console.php`).

```bash
php artisan db:backup
```
Perintah memakai `mysqldump` dari koneksi `mysql` dan menyimpan file `storage/backups/backup-YYYY-MM-DD_HHmmss.sql`.

## Rekomendasi Produksi
1. Pastikan `mysqldump` tersedia di PATH dan user PHP punya akses menulis `storage/backups` (di luar webroot).
2. Salin backup ke object storage / server lain (retensi minimal 14–30 hari).
3. Backup file upload privat: `storage/app/private` dan `storage/app/public` + `.env` (terenkripsi, akses terbatas).
4. Backup tidak boleh berada di dalam `public/`.

## Restore
```bash
mysql -u <user> -p <database> < storage/backups/backup-YYYY-MM-DD_HHmmss.sql
# lalu restore folder storage/app/private & public
php artisan optimize:clear
```
Uji restore secara berkala di staging. Jangan pernah menjalankan restore di produksi tanpa persetujuan dan backup terkini.
