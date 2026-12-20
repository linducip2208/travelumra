# Production Checklist

- [ ] `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://...`
- [ ] `APP_KEY` tergenerate dan disimpan aman
- [ ] HTTPS aktif; `SESSION_SECURE_COOKIE=true`; cookie HttpOnly/SameSite
- [ ] `DB_*` production; user DB minimal privilege (bukan root)
- [ ] `php artisan migrate --force` sukses (backup sebelum migrate)
- [ ] `php artisan optimize` (config/route/view cache)
- [ ] `storage/` & `bootstrap/cache/` writable, private storage tidak terekspos web
- [ ] Queue worker berjalan (Supervisor/systemd) + `queue:restart` setelah deploy
- [ ] Scheduler cron `* * * * * cd /path && php artisan schedule:run`
- [ ] WhatsApp API terkonfigurasi atau OTP/notifikasi WA tidak terkirim (dicek)
- [ ] Payment provider aktif dengan kredensial sandbox/live terenkripsi; callback URL test
- [ ] Branding (site_brand_name, kontak, rekening) diatur di `/admin/settings`
- [ ] Email terkonfigurasi (SMTP) untuk notifikasi
- [ ] Backup otomatis + salinan offsite + uji restore
- [ ] License pairing `/__pair` untuk domain produksi
- [ ] Log rotation & monitoring error (storage/logs)
- [ ] `php artisan test` di staging lulus sebelum rilis
