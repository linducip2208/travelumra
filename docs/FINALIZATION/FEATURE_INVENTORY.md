# Feature Inventory — Travel Umrah

| Modul | Status | Implementasi Utama |
|---|---|---|
| Dashboard operasional | Selesai | Stats, Revenue/Status chart, Upcoming Departures, Pending Payments/Approvals, Finance Summary, Agent Commission, Muthawif Cluster, Lead Follow-up, Outstanding Invoices, Branch Performance, Recent Activity |
| Master Data: Jamaah | Selesai | CRUD, dokumen, kontak darurat, mahram, medis, branch scoping |
| Master Data: Cabang & Staff | Selesai | Hierarki cabang, kuota, komisi referral, 6 role |
| Paket Umrah/Haji | Selesai | Harga 4 tier, kuota, hotel, maskapai, itinerary JSON, promo |
| Booking | Selesai | 13 status (termasuk `pending_approval`), kuota concurrency-safe, invoice otomatis, pembatalan/refund |
| Promo Code | Selesai | Berlaku di booking publik, validasi masa berlaku/minimum/kuota, pivot `booking_promo` |
| CRM Lead | Selesai | Capture web/API/manual, follow-up, activity log, konversi ke jamaah + booking |
| Broadcast | Selesai | WhatsApp/email/internal, antrean, klaim atomik, kirim sekarang |
| Loyalty | Selesai | Earn 1 poin/Rp1 juta, redeem ke booking/invoice (diskon) |
| Invoice | Selesai | Auto-number, status unpaid/partial/paid/overdue/cancelled, PDF asli |
| Pembayaran | Selesai | Manual transfer + gateway (Midtrans/Tripay/Xendit/simulator), verifikasi signature, cek nominal & mata uang, idempotent replay, sinkronisasi invoice/booking |
| Approval Threshold | Selesai | Booking, payment, expense; resource pengaturan |
| Expense | Selesai | Kategori, approval workflow, laporan, profitabilitas paket |
| Refund | Selesai | Kalkulator kebijakan pembatalan, workflow approve/complete, update status booking |
| Kloter & Manifest | Selesai | Assignment jamaah, seat/kamar/katering, PDF manifest |
| Visa & Dokumen | Selesai | Workflow status, auto-update booking, dokumen visa terverifikasi |
| Hotel & Kamar | Selesai | CRUD hotel/kamar, relasi |
| Bus & Assignment | Selesai | CRUD bus + assignment kloter/rute |
| Penerbangan | Selesai | CRUD flight terkait kloter |
| Perlengkapan | Selesai | Distribusi & tracking allocated → picked_up → returned |
| Check-in | Selesai | Verifikasi dokumen, berat koper, boarding pass |
| Asuransi & Klaim | Selesai | Polis + workflow klaim submitted → reviewing → approved/rejected → paid |
| Itinerary | Selesai | Itinerary harian per kloter + aktivitas; API fallback itinerary paket |
| Laporan | Selesai | Penjualan (chart, top paket/agen, conversion), Keuangan (P&L ringkas, kategori, AR aging, profitabilitas paket), Operasional + export PDF |
| Public Website & CMS | Selesai | Home, paket, blog (scheduled publish), FAQ, halaman CMS, testimonial, slider, SEO meta/OG/JSON-LD, sitemap, robots |
| Customer Portal | Selesai | OTP login, dashboard, booking, invoice + PDF, upload bukti, notifikasi, profil |
| API Mobile | Selesai | Auth jamaah & muthawif, paket, lead, profil, booking, invoice + PDF, pembayaran, dokumen, itinerary, notifikasi, absensi/laporan/emergency |
| Audit Log | Selesai | Otomatis CRUD + login/logout, resource Filament |
| Supplier Management | Selesai | CRUD supplier (maskapai/hotel/transport/visa/catering), rekening, relasi ke Expense |
| Daftar Tunggu (Waitlist) | Selesai | Resource admin, form publik saat kuota penuh, endpoint API `/packages/{slug}/waitlist`, anti duplikat phone+package |
| Tour Leader & Checklist | Selesai | Tour leader pada kloter + checklist operasional per kloter (relation manager) |
| Kesiapan Keberangkatan | Selesai | `DepartureReadinessService` + widget dashboard (skor %, status, daftar item belum siap) |
| Rooming List PDF | Selesai | PDF per kamar dari assignment kloter + tombol di daftar kloter |
| Security Headers & Password Reset | Selesai | Middleware header keamanan (web+API), password reset Filament, throttle form kontak |
| Notifikasi | Selesai | WhatsApp/email (log mailer default), reminder keberangkatan/kepulangan/invoice, notifikasi portal & API |
| Licensing / White-label | Selesai (dengan catatan) | LicenseClient v3 pairing, branding via Settings, dokumen komersial tersedia |
| Payment Gateway 13 preset | Terbatas sengaja | Hanya 3 gateway terintegrasi nyata + simulator; preset lain tidak ditampilkan agar tidak menyesatkan |
| Multi-tenant SaaS | Tidak diklaim | Arsitektur standalone multi-branch, bukan isolasi tenant SaaS |
| Flutter app | Tidak diklaim | Kontrak API disiapkan di docs/API/API_CONTRACT.md |
