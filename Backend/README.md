# Mediva Backend — Laravel 12 REST API

REST API untuk **Mediva — Smart Medicine Platform** (Web Admin/Staf dan Mobile Pembeli) berbasis **Laravel 12**, **Laravel Sanctum 4 (Bearer Token)**, dan **PostgreSQL (Supabase + pgvector)**.

> Lihat dokumen utama di root repository: [README.md](../README.md) · [PRD.md](../PRD.md) · [PROJECT_ROADMAP.md](../PROJECT_ROADMAP.md)

## Ringkasan Modul Aktual

- **Controllers (`app/Http/Controllers/`):** `AuthController`, `ForgotPasswordController`, `UserController`, `ObatController`, `KategoriController`, `BatchController`, `StockMovementController`, `OrdersController`, `KasirController`, `ResepController`, `PaymentController`, `HealthController`
- **Services (`app/Services/`):** `AuthService`, `OtpService`, `FonteService`, `UserService`, `ObatService`, `SecureImageUploadService`, `StockService`, `StockReservationService`, `OrderService`, `ResepService`, `PaymentService`
- **Models (`app/Models/`):** `User`, `Kategori`, `Obat`, `Batch`, `Order`, `OrderItem`, `PergerakanStok`, `Resep`, `StockReservation`, `StockReservationItem`, `Notifikasi`, `ObatEmbedding`, `InteraksiPengguna`
- **Middleware (`app/Http/Middleware/`):** `RoleMiddleware` (alias `role` di `bootstrap/app.php`)
- **Console Scheduler (`routes/console.php`):** `ReleaseExpiredStockReservationsCommand` berjalan setiap 10 menit

## Menjalankan Server Lokal

```bash
composer install
cp .env.example .env
php artisan key:generate
# Lengkapi kredensial PostgreSQL, Fonnte, dan Midtrans di .env
php artisan serve
```

> **Peringatan Database Bersama:** Jangan jalankan `php artisan migrate:fresh` atau `db:wipe` pada database Supabase bersama tanpa persetujuan pemilik proyek.

## Pengujian

```bash
# Unit test non-destruktif (aman dijalankan tanpa menyentuh DB bersama)
php artisan test --testsuite=Unit
```

Panduan pengujian manual dan integrasi lainnya:
- [FONNTE_SETUP.md](./FONNTE_SETUP.md) — Konfigurasi OTP WhatsApp Fonnte
- [TESTING_OTP_REGISTRATION.md](./TESTING_OTP_REGISTRATION.md) — Pengujian OTP registrasi
- [TESTING_OTP_CHANGE_PASSWORD.md](./TESTING_OTP_CHANGE_PASSWORD.md) — Pengujian OTP lupa sandi & ganti password
- [TESTING_ORDER_RESEP.md](./TESTING_ORDER_RESEP.md) — Pengujian Order & Resep
