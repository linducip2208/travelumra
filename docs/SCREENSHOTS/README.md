# Screenshots

Tidak ada screenshot palsu yang dibuat manual di repositori ini.

Screenshot harus diambil dari aplikasi yang benar-benar berjalan (staging/local) menggunakan Playwright:

```bash
# jalankan aplikasi + database + seeder demo di local
php artisan serve
node scripts/screenshot.cjs
```

Lihat `scripts/screenshot.cjs` untuk daftar halaman yang diambil. Simpan hasil di folder ini hanya jika berasal dari aplikasi nyata.
