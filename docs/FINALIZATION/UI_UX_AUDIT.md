# UI/UX Audit — Travel Umrah

## Design System

- **Palet**: Deep Emerald (`#047857`/`#059669`) + Gold accents (`#b8860b`/`#d4a017`) + slate netral; latar putih bersih.
- **Admin Filament**: primary Emerald, gray Slate, warning Amber; sidebar group label gold; card radius 14px, shadow halus; mendukung dark mode, reduced motion, print.
- **Portal**: token `primary-*` diarahkan ke emerald; navigasi desktop & mobile; halaman baru Profil & Notifikasi.
- **Storefront**: font Inter lokal via Vite (bunny fonts), warna brand emerald/teal + gold; Alpine.js & Chart.js dibundel (tanpa CDN JS); popup penjualan source code dan nomor WA pribadi dihapus.
- **PDF**: header identitas brand mengikuti `Setting` (`site_brand_name`) pada invoice; laporan berformat A4 landscape/portrait.

## Aksesibilitas & Responsivitas

- `aria-label` pada kontrol ikon, `prefers-reduced-motion`, fokus terlihat, kontras teks.
- Layout responsif diverifikasi lewat struktur Tailwind breakpoint dan view cache; screenshot nyata dapat diambil dengan `node scripts/screenshot.cjs` saat aplikasi berjalan (tidak ada screenshot palsu di repo).

## Catatan

- Tema marketing masih memakai beberapa kelas Tailwind lama (indigo/violet) pada elemen sekunder; fungsional dan tidak memblokir, cocok untuk penyempurnaan visual lanjutan.
- QA visual otomatis (Playwright) membutuhkan aplikasi + database berjalan; tidak dijalankan di CI tanpa server.
