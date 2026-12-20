# API Audit — Travel Umrah

## Versi & Kompatibilitas

- Canonical mobile API: `/api/v1/*`
- Alias kompatibilitas mundur: `/api/*` (route identik)
- Autentikasi: Laravel Sanctum Bearer token.
- Rate limit: 60/menit per user/IP, login 5/menit, lead 10/menit.

## Endpoint Publik

| Method | Path | Deskripsi |
|---|---|---|
| GET | `/api/v1/packages` | Daftar paket aktif + filter `type/category/departure_airport/month/year/search/per_page` |
| GET | `/api/v1/packages/featured` | Paket unggulan |
| GET | `/api/v1/packages/{slug}` | Detail paket |
| POST | `/api/v1/leads` | Submit lead |
| POST | `/api/v1/pilgrim/login` | Login jamaah (registrasi + paspor/HP) → token |
| POST | `/api/v1/muthawif/login` | Login muthawif (email + password) → token |

## Endpoint Jamaah (`auth:sanctum`)

`POST /pilgrim/logout`, `GET/PATCH /me`, `GET /me/notifications`, `GET /me/bookings`, `GET /me/invoices`, `GET /me/invoices/{invoice}/pdf`, `GET /me/itinerary/{booking}`, `POST /me/payments/upload`, `GET /me/payments/{payment}/download`, `GET/POST /me/documents`, `GET /me/documents/{document}/download`.

## Endpoint Muthawif (`auth:sanctum` + role muthawif)

`GET /muthawif/cluster`, `GET /muthawif/pilgrims`, `POST /muthawif/attendance`, `POST /muthawif/reports`, `POST /muthawif/emergency`.

## Format Response

Sukses: `{ "success": true, "data": ... }` (paginated memakai struktur Laravel paginator di dalam `data`).
Error validasi: 422; unauthorized: 401; kepemilikan salah: 404; rate limit: 429.

## Keamanan

- Semua endpoint `me/*` memvalidasi kepemilikan record terhadap `Pilgrim` dari token.
- Download dokumen/payment memakai storage privat + cek pemilik + log akses.
- Login throttle per akun+IP.

## Catatan Mobile Readiness

Kontrak siap untuk Flutter (lihat `docs/API/API_CONTRACT.md`), tetapi aplikasi Flutter itu sendiri **belum** ada di repositori ini.
