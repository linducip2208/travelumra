# Security Model

- Admin auth: Filament login + `User implements FilamentUser`; hanya aktif & role internal.
- Portal auth: registrasi + OTP 6 digit (hash session, exp 5 menit, max 5 percobaan, throttle route).
- API auth: Sanctum token; rate limit login 5/menit per akun+IP; token dihapus saat logout/login ulang.
- Authorization: role checks pada resource, branch scoping untuk branch_manager, policy Portal (`BookingPolicy`, `InvoicePolicy`), ownership check semua endpoint `me/*` dan download file.
- Payment: callback signature verification (Midtrans SHA512, Tripay HMAC SHA256, Xendit callback token), amount & currency check, order-ref prefix check, idempotent replay, DB transaction + lockForUpdate.
- Files: disk `local` private, path traversal guard, MIME & size validation, access logging.
- Audit: AuditObserver pada 21 model + Login/Logout events; field sensitif difilter.
- License: `RequirePair` memblokir route non-marketing sampai paired; dev bypass hanya environment `local` + host lokal (`localhost`, `.test`, `.localhost`, `127.0.0.1`).

Lihat juga `docs/FINALIZATION/SECURITY_AUDIT.md`.
