# Business Workflow Audit — Travel Umrah

## Alur yang Diuji Otomatis

1. **Lead → Jamaah → Booking**: konversi lead membuat `Pilgrim` (registration number aman, source benar) dan mengarahkan ke form booking; activity tercatat dengan kolom `content/staff_id`.
2. **Paket → Booking**: booking publik memvalidasi kuota dengan lock + decrement bersyarat; booking admin juga mengurangi kuota; promo diterapkan ke diskon, total, invoice, pivot `booking_promo`, dan `used_count`.
3. **Booking → Invoice**: invoice otomatis dibuat dengan total sesuai booking (termasuk diskon promo/poin).
4. **Invoice → Payment → Konfirmasi**: pembayaran pending/confirmed disinkronkan otomatis ke invoice & booking; callback gateway memverifikasi signature, nominal, mata uang, order ref, dan idempotent replay.
5. **Pembayaran → Approval**: threshold `payment` mencegah role yang tidak berwenang mengonfirmasi nominal besar; threshold `booking` memicu `pending_approval` dengan aksi setujui/tolak; threshold `expense` memiliki aksi setujui/tolak.
6. **Booking → Keberangkatan**: command `bookings:escalate-overdue` menandai invoice overdue, membatalkan booking pending >7 hari (mengembalikan kuota), dan memindahkan booking yang sudah lewat keberangkatan ke `departed`.
7. **Kloter → Manifest**: PDF manifest menampilkan data kloter, jamaah, kursi, kamar.
8. **Pembatalan → Refund**: resource Refund menghitung refund berdasarkan hari sebelum keberangkatan, workflow approve/complete, status booking menjadi `refunded`.
9. **Visa**: pengajuan/review/approve/issue/reject + verifikasi dokumen; status booking otomatis mengikuti (`visa_processing`, `visa_approved`, `visa_rejected`).
10. **Portal → Keuangan/Dokumen**: portal hanya melihat data sendiri, bisa unduh invoice PDF, upload bukti bayar, update profil terbatas, dan melihat notifikasi.
11. **Check-in & Perlengkapan**: check-in mencatat verifikasi dokumen/berat koper/boarding pass; distribusi perlengkapan tracking `allocated → picked_up → returned`.
12. **Asuransi**: klaim workflow `submitted → reviewing → approved/rejected → paid`.
13. **Laporan**: penjualan, keuangan (termasuk kategori, AR aging, profitabilitas paket), operasional; semua dari agregasi data nyata dan dapat diekspor PDF.

14. **Kuota penuh → Daftar Tunggu**: halaman booking menampilkan form waitlist saat `available_count = 0`; data unik per paket+telepon tersimpan dan dapat dikelola admin (`waiting → contacted → converted/cancelled`) atau via API.
15. **Supplier → Expense**: biaya supplier (maskapai/hotel/transport/visa/catering) tercatat pada Expense dengan relasi `supplier_id`.
16. **Kesiapan Keberangkatan**: skor kesiapan kloter dihitung dari muthawif, tour leader, jamaah, visa approved, pelunasan, dokumen terverifikasi, checklist operasional, penerbangan, dan bus; widget dashboard menampilkan skor, status, dan item yang belum siap.
17. **Rooming List**: PDF per kamar dari assignment kamar kloter.

## Batasan Bisnis yang Didokumentasikan

- Akuntansi double-entry penuh (jurnal debit/kredit) belum diimplementasikan; laporan memakai agregasi transaksi invoice/payment/expense/refund yang konsisten dengan data sumber.
- Kuota cabang (`quota_haji/quota_umrah/quota_used`) tersedia sebagai data master; enforcement kuota per cabang belum memblokir booking otomatis.
- 2FA wajib admin belum diterapkan; password reset via email sudah aktif.
