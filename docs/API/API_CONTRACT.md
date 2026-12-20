# API Contract (v1) — Mobile Flutter

Base URL: `https://<domain>/api/v1` (alias `/api` tetap didukung).
Auth: header `Authorization: Bearer <token>`. JSON accept.

## Auth
- `POST /pilgrim/login` body `{registration_number, passport_or_phone}` → `{data:{token, pilgrim}}`
- `POST /muthawif/login` body `{email, password}` → `{data:{token, user}}`
- `POST /pilgrim/logout` (auth)

## Publik
- `GET /packages?type=&category=&departure_airport=&month=&year=&search=&per_page=`
- `GET /packages/featured`
- `GET /packages/{slug}`
- `POST /leads` `{name, phone, email?, source, interested_package_id?, notes?}`
- `POST /packages/{slug}/waitlist` `{name, phone, email?, notes?}` → daftar tunggu saat kuota penuh (201, unik per paket+telepon)

## Jamaah (auth)
- `GET /me` → profil + branch/agent
- `PATCH /me/profile` field yang diizinkan: title, full_name, phone, email, address, city, province, postal_code, emergency_*, allergies, medications, medical_notes
- `GET /me/notifications` → array `{type,title,message,date}`
- `GET /me/bookings` (paginated)
- `GET /me/invoices` (paginated)
- `GET /me/invoices/{invoice}/pdf` → file PDF (ownership check)
- `GET /me/itinerary/{booking}` → `{booking, itinerary, source}`
- `POST /me/payments/upload` multipart: `invoice_id, booking_id, amount, bank_name, bank_account, bank_holder, payment_date, proof_file?`
- `GET /me/payments/{payment}/download`
- `GET /me/documents`, `POST /me/documents/upload` multipart `type, file`, `GET /me/documents/{document}/download`

## Muthawif (auth + is_muthawif)
- `GET /muthawif/cluster`
- `GET /muthawif/pilgrims`
- `POST /muthawif/attendance` `{cluster_id, pilgrim_id, date, status, notes?}`
- `POST /muthawif/reports` `{cluster_id, date, title, description, activity_type, photo?}`
- `POST /muthawif/emergency` `{cluster_id, pilgrim_id, type, description, location?, priority}`

## Status Codes
200/201 sukses; 401 unauthorized; 403 role; 404 kepemilikan/tidak ditemukan; 422 validasi; 429 rate limit.
