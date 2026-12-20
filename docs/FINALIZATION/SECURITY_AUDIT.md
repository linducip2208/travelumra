# Security Audit — Travel Umrah

## A. Autentikasi & Session

- Admin: Filament auth, hanya user aktif dengan role `super_admin/admin/finance/branch_manager` (`User implements FilamentUser`). Rate limiting login Filament aktif.
- Portal jamaah: 2 langkah — registrasi + paspor/telepon, lalu OTP 6 digit (hash tersimpan di session, kedaluwarsa 5 menit, maks 5 percobaan). Di production, kegagalan kirim OTP menampilkan error, bukan melanjutkan tanpa verifikasi.
- API: Sanctum token terpisah untuk jamaah (`pilgrim-app`) dan muthawif (`muthawif-app`), login dibatasi rate limiter per akun+IP (5 percobaan/15 menit).
- Logout menghapus token (API) / menginvalidate session (portal).

## B. Otorisasi & IDOR

- Portal: setiap query invoice/booking/dokumen dibatasi `portal_pilgrim_id`; policy `viewPilgrim` digunakan sebagai lapisan kedua.
- API: `me/*` memvalidasi kepemilikan `Pilgrim`; download dokumen/payment memeriksa pemilik; itinerary memvalidasi booking.
- Admin Filament: resource memakai `canAccess()` role; branch_manager dibatasi query cabang untuk Booking, Jamaah, Invoice, Payment, Expense, Dokumen, Visa, Check-in.
- Download PDF invoice/manifest/laporan memeriksa role dan/atau kepemilikan cabang.
- Route download publik invoice jamaah menggunakan signed URL/session; success page booking tidak dapat dienumerasi tanpa signed URL/session/staf.

## C. Keamanan Pembayaran

- Browser redirect (`/payment/{invoice}/finish`) tidak pernah menandai lunas tanpa verifikasi server-side ke gateway.
- Callback:
  - Midtrans: verifikasi `signature_key` SHA512(order_id+status_code+gross_amount+serverKey), cek `gross_amount` terhadap payment, cek currency IDR.
  - Tripay: verifikasi `X-Callback-Signature` HMAC SHA256 raw body + private key, cek `amount` dan currency.
  - Xendit: verifikasi header `x-callback-token`, cek `amount` dan currency.
- Replay callback: idempotent (tidak membuat pembayaran ganda / tidak double-credit); transaksi dibungkus `DB::transaction` + `lockForUpdate`.
- Order reference wajib memiliki prefix nomor invoice yang benar.
- Nominal manual di Filament dibatasi `maxValue` sisa tagihan invoice.
- Kredensial gateway terenkripsi (`encrypt`), tidak ditampilkan di response/log.

## D. File Security

- Semua dokumen/paspor/bukti bayar disimpan di disk `local` (private, bukan `public`).
- Download melalui `SecureFileController` dengan cek kepemilikan, validasi path traversal (`..`, `/`, `\\`), dan log akses.
- Validasi upload: tipe MIME (pdf/jpg/png), ukuran maksimum (5–10 MB), direktori terpisah.

## E. Umum

- CSRF aktif kecuali callback payment yang terverifikasi signature.
- Mass assignment dibatasi `$fillable`; field sensitif (password, NIK, paspor) tidak di-log oleh `AuditObserver`.
- Tidak ada kredensial hardcoded di kode aplikasi; secret melalui `.env`.
- `APP_DEBUG=false` disarankan di production (lihat checklist deployment).
- Sales popup / nomor WA pribadi yang sebelumnya hardcoded di layout publik telah dihapus.

## Temuan yang Sudah Diperbaiki

1. Admin panel 403 di production (User belum implement `FilamentUser`).
2. Callback payment tidak memeriksa nominal/mata uang & replay.
3. Success page booking dapat dienumerasi.
4. OTP portal bocor ke log / silent fail saat WA tidak terkonfigurasi.
5. Upload dokumen Filament tanpa validasi MIME/ukuran.
6. IDOR download invoice/laporan/manifest.
7. Password demo di halaman `/docs` publik.
8. XSS/HTML berita tidak menjadi isu baru (konten CMS hanya admin; Blade escape default).

## Dependency Security Audit

- Framework & admin dinaikkan ke patch terbaru kompatibel: Laravel `13.48.0`, Filament `5.12.7` (memperbaiki advisory Filament 5.6 seperti bypass mounted action authorization, hidden pivot exposure, login email disclosure, XSS tenant tooltip, MFA bypass multi-panel), Sanctum `4.5.0`, PHPUnit `12.5.50`.
- `composer audit`: **0 security advisories**.
- `npm audit`: **0 vulnerabilities** (Vite/PostCSS/nanoid/shell-quote/source-map-js di-upgrade via `npm audit fix`).
- `npm audit --omit=dev`: 0 vulnerabilities.

## Hardening Tambahan

- Security headers global: `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `X-XSS-Protection: 0`, HSTS saat HTTPS.
- Filament password reset aktif (`->passwordReset()`) dengan broker bawaan Laravel.
- Throttle form kontak publik (`5/menit`) dan waitlist (`10/menit`).
- Waitlist dedup unik per `package_id + phone`.

## Known Limitations

- Belum ada 2FA wajib untuk admin (opsional pengembangan berikutnya).
- Live gateway credentials belum diuji produksi.
