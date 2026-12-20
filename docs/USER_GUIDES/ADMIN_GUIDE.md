# Panduan Admin

## Login
`/admin` dengan role internal. Muthawif memakai API mobile login; jamaah memakai `/portal`.

## Alur Kerja Utama
1. **Master Data**: atur Cabang (rekening, komisi referral), Staff, Jamaah.
2. **Paket**: buat paket, harga 4 tier, kuota, hotel, maskapai, itinerary.
3. **Booking**: dari menu Booking atau dari Prospek → "Jadikan Booking". Booking otomatis membuat invoice. Kuota berkurang.
4. **Keuangan**: konfirmasi/tolak pembayaran di widget "Pembayaran Menunggu Konfirmasi" atau menu Pembayaran. Invoice & booking tersinkron otomatis. Approval threshold diatur di Pengaturan → Approval Threshold.
5. **Operasional**: kloter + assignment jamaah/kursi/kamar/katering, visa + dokumen, check-in (dokumen/berat koper/boarding pass), perlengkapan (distribusi & retur), bus assignment, flight, asuransi & klaim, itinerary harian.
6. **Laporan**: Penjualan, Keuangan, Operasional — filter tanggal & export PDF.
7. **Konten**: blog (bisa dijadwalkan via `published_at`), testimonial, FAQ, slider, halaman CMS, SEO.
8. **Pengaturan**: identitas brand, kontak, rekening, payment gateway, kurs mata uang, audit log.

## Role
- Super Admin: semua termasuk Settings, Payment Gateway, Audit Log, Approval Threshold.
- Admin: operasional + konten + approval.
- Finance: invoice, pembayaran, pengeluaran, refund, laporan keuangan.
- Branch Manager: data cabangnya (booking, jamaah, invoice, pembayaran, dokumen, visa, check-in, kloter, laporan operasional).
