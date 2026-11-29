# PROJECT ROADMAP — Mediva Smart Medicine Platform

**Project:** Mediva — Smart Medicine Platform  
**Version:** 3.2 UPDATED  
**Last Updated:** 28 November 2026  
**Status:** Active Development — Verified Against Actual Source Code

> **DOKUMEN INI MENCERMINKAN STATUS IMPLEMENTASI AKTUAL** pada monorepo `Backend/` dan `Web/`. Aplikasi **Mobile Flutter** dikelola pada repository GitHub terpisah.

---

## RINGKASAN STATUS AKTUAL

### DONE (Terimplementasi & Terverifikasi)

**Backend Laravel (`Backend/`):**
- [x] Authentication API (`register`, `verify-otp-register`, `login`, `logout`, `forgot-password`, `verify-otp`, `reset-password`, `change-password`, `user`) dengan Sanctum Bearer token
- [x] User Management API (`/api/users`, admin only) — CRUD & toggle status `is_active`
- [x] Product Catalog API — Katalog publik (`/api/katalog/kategoris`, `/api/katalog/obats`), manajemen obat (`is_active` non-SoftDeletes, Staf write / Admin read-only), manajemen kategori (Staf only)
- [x] Stock & Batch Management API (`/api/batches`, `/api/batches/{id}/adjust`, `/api/stock/movements`) — diperketat **Staf only** (Admin ditolak `403`), mencatat `PergerakanStok` saat tambah/adjust batch dan mengembalikan `obat_nama` & `batch_number`
- [x] Stock Reservation & FEFO (`StockReservationService`) — perbaikan bug iterasi `$reservation->items()->get()`, kalkulasi stok tersedia per batch, durasi 15 menit Midtrans & 48 jam tunai untuk Mobile Order, serta `deductDirectForPos()` atomik untuk Offline POS
- [x] Pemisahan aturan **Mobile Order vs Offline POS** (`OrderService`, `OrdersController`, `KasirController`, `CreatePosTransactionRequest`)
- [x] Authorization audit lengkap (`RoleMiddleware` pada route & controller, termasuk `POST /api/resep` khusus `pembeli`, `POST /api/orders/{id}/pay` menolak `admin` dan order POS)
- [x] Unit & policy tests non-destruktif (`OrderAndAuthorizationRulesTest` — 12/12 PASS)

**Web React (`Web/`):**
- [x] Tailwind CSS v3 + PostCSS 8 + Autoprefixer (plugin Tailwind v4 `@tailwindcss/postcss` dan `lucide-react` telah dihapus bersih)
- [x] Design System Mediva terstandar (`tailwind.config.js`, `index.css`, `@heroicons/react` 100%, custom reusable components tanpa `shadcn/ui`)
- [x] Shared Components & Layout (`AppShell`, `Sidebar`, `NavMenu`, `PageHeader`, `Panel`, `StatCard`, `DataTable`, `TableToolbar`, `StatusBadge`, `SearchInput`, `Button`, `FormField`, `Modal`, `ConfirmDialog`, `LogoutConfirmModal`, `Alert`, `Pagination`, `TableSkeleton`, `LoadingSpinner`, `EmptyState`, `ErrorState`, `ChartDateFilter`)
- [x] Redesign & standarisasi seluruh halaman Data Management & Forms (`DataObat` Admin read-only, `KelolaObat`, `TambahObat`, `EditObat`, `KelolaKategori`, `KelolaPengguna`, `KelolaStok`, `TambahBatch`, `AdjustStok`, `RiwayatStok`)
- [x] Redesign `DashboardAdmin`, `DashboardStaf`, `RoleSelector` (Login + 3D background dengan `prefers-reduced-motion`), dan halaman `403`
- [x] Redesign `Kasir` POS satu halaman (service layer terpisah lewat `cashierService.js` → `/kasir/transaksi` + `cartService.js`, Tunai & QRIS Manual, pengingat resep fisik non-blocking untuk obat keras)
- [x] Penghapusan halaman legacy `Cart.jsx` & `Checkout.jsx` (redirect `/cart` & `/checkout` → `/kasir` dipertahankan)
- [x] Verifikasi build (`vite build`), lint (`eslint .` 0 error), dan responsivitas Playwright (Desktop 1440px, Tablet 768px, Mobile 390px — 59/59 PASS)

---

### PARTIAL (Sebagian Selesai / Menunggu Persetujuan atau Asset)

- **Fase 2 — Order & Prescription (Web):** Backend order, resep, validasi resep, dan reservasi stok sudah berjalan; halaman Web `Pesanan` & `Validasi Resep` (`/pesanan`) belum dibangun (menu sidebar tetap dipertahankan sesuai keputusan pemilik proyek).
- **Fase 5 — Offline POS Kasir (QRIS DB Schema & Asset):**
  - Backend & Frontend sudah mendukung **Tunai** dan **QRIS Manual**.
  - Migration penambahan `'qris'` pada CHECK constraint `orders.metode_pembayaran` sudah disiapkan di `Backend/database/migrations/2026_11_28_000001_add_qris_to_orders_metode_pembayaran.php`, **belum dijalankan ke Supabase bersama** menunggu persetujuan pemilik proyek.
  - Asset gambar QRIS statis resmi apotek **belum tersedia** di repository (UI Kasir menyediakan slot placeholder jujur tanpa QR palsu).
  - Fitur cetak struk PDF belum diimplementasikan.
- **Fase 6 — Payment Integration (Mobile Midtrans):** `midtrans/midtrans-php ^2.6`, `PaymentService`, dan `PaymentController` (mobile only) sudah tersedia dan signature verification lulus uji unit; menunggu kredensial Sandbox aktif dan uji E2E webhook.

---

### NOT STARTED (Belum Dimulai)

- **Fase 7 — AI Assistant & Smart Product Recommendation:** Tabel `obat_embeddings` (pgvector) & `interaksi_penggunas` sudah ada di database; `AIService`, `RecommendationService`, seeding embedding, dan endpoint `/api/ai/*` & `/api/recommendations/*` belum dibuat.
- **Fase 8 — Notifications:** Tabel `notifikasis` sudah ada; `NotificationService`, trigger notifikasi, dan UI notifikasi belum dibuat.
- **Fase 9 — Dashboard Real Data & Laporan PDF/Excel:** UI Dashboard Admin & Staf sudah diredesign namun masih menggunakan data simulasi; halaman Web `Laporan` (`/laporan`), `LaporanController`, dan ekspor PDF/Excel belum dibuat.

---

### SEPARATE REPOSITORY

- **Fase 10 — Mobile Flutter (Pembeli):** Aplikasi mobile pembeli dikembangkan pada **repository GitHub terpisah**, bukan di dalam monorepo ini.

---

## DETAIL PER FASE

### FASE 1: FOUNDATION & AUTH — DONE
- [x] Laravel 12 + PostgreSQL/Supabase + Sanctum Bearer token
- [x] Auth API (register, OTP, login, logout, forgot/reset/change password)
- [x] User Management API (admin only) + Web `KelolaPengguna.jsx` (CRUD + toggle status aktif)
- [x] Web Login (`RoleSelector.jsx`), `ProtectedRoute`, `AppShell` responsif

### FASE 2: ORDER & PRESCRIPTION — PARTIAL (~70%)
- [x] Backend: `OrderService`, `OrdersController`, `ResepService`, `ResepController`, `StockReservationService`
- [x] Backend: Status order kanonis (`diproses`, `siap_diambil`, `selesai`, `dibatalkan`) & status resep (`menunggu_validasi`, `disetujui`, `ditolak`)
- [x] Backend: Reservasi mobile 15 menit (Midtrans) / 48 jam (tunai), `confirmPayment` FEFO idempotent, `cancelOrder` tanpa double release
- [x] Backend: RBAC diperketat (`POST /resep` khusus `pembeli`, validasi resep & update status khusus `staf`)
- [ ] Web: Halaman `Pesanan` & panel `Validasi Resep` (`/pesanan`) — belum dibuat (menu sidebar dipertahankan)

### FASE 3: PRODUCT CATALOG — DONE (100% Web & Backend)
- [x] Backend: `ObatService`, `ObatController`, `KategoriController`, katalog publik, nonaktifkan via `is_active`
- [x] Web Staf: `KelolaObat.jsx` (status badge + row coloring + konfirmasi nonaktifkan), `TambahObat.jsx`, `EditObat.jsx`, `KelolaKategori.jsx`
- [x] Web Admin: `DataObat.jsx` (`/obat/data`, strictly read-only)

### FASE 4: STOCK & BATCH MANAGEMENT — DONE (100% Web & Backend)
- [x] Backend: `StockService`, `BatchController`, `StockMovementController` — **Staf only** (Admin ditolak `403`)
- [x] Backend: Pencatatan `PergerakanStok` saat tambah batch & adjust batch, respon `obat_nama` & `batch_number`
- [x] Web Staf: `KelolaStok.jsx` (status `Kedaluwarsa`/`Habis`/`Menipis`/`Aman` + row coloring), `TambahBatch.jsx`, `AdjustStok.jsx`, `RiwayatStok.jsx` (filter tipe + pagination)

### FASE 5: OFFLINE POS KASIR — PARTIAL (~90%)
- [x] Backend: `POST /api/kasir/transaksi` (Staf only, `order_source='pos'`, `user_id=NULL`, `created_by=staf`, tanpa upload resep, FEFO langsung tanpa reservasi mobile)
- [x] Backend: Dukungan pembayaran `cash` (validasi uang diterima & kembalian) dan `qris` manual (`payment_confirmed` wajib `true`, tanpa Midtrans)
- [x] Web: `Kasir.jsx` satu halaman terintegrasi `cashierService.js` & `cartService.js`, legacy `Cart.jsx` & `Checkout.jsx` dihapus
- [ ] Database: Eksekusi migration `2026_11_28_000001_add_qris_to_orders_metode_pembayaran.php` pada Supabase bersama (menunggu persetujuan pemilik proyek)
- [ ] Asset: Gambar QRIS statis resmi milik apotek (menunggu file dari pemilik proyek)
- [ ] Opsional: Cetak struk PDF

### FASE 6: PAYMENT INTEGRATION (MOBILE MIDTRANS) — PARTIAL (~55%)
- [x] `midtrans/midtrans-php ^2.6`, `config/midtrans.php`, `PaymentService`, `PaymentController`
- [x] Pembatasan ketat: `POST /api/orders/{id}/pay` hanya untuk Mobile Order dengan metode `midtrans` (menolak POS & Admin)
- [x] Unit test verifikasi SHA512 signature PASS
- [ ] Konfigurasi kredensial Midtrans Sandbox & uji E2E webhook

### FASE 7: AI ASSISTANT & RECOMMENDATIONS — NOT STARTED (~5%)
- [x] Tabel `obat_embeddings` (`vector(768)`) & `interaksi_penggunas`
- [ ] `AIService`, `RecommendationService`, embedding seeder, dan API endpoints

### FASE 8: NOTIFICATIONS — NOT STARTED (~5%)
- [x] Tabel `notifikasis`
- [ ] `NotificationService`, trigger event, dan UI notifikasi

### FASE 9: DASHBOARD & REPORTS — NOT STARTED (~20%)
- [x] Desain UI `DashboardAdmin.jsx` & `DashboardStaf.jsx` terstandar (masih data simulasi)
- [x] Endpoint awal `GET /api/dashboard/stats` diperbaiki query/import-nya
- [ ] Agregasi penuh grafik/donut real data, `LaporanController`, halaman Web `Laporan.jsx` (`/laporan`), dan ekspor PDF/Excel

### FASE 10: MOBILE FLUTTER — SEPARATE REPO
- Dikembangkan pada repository GitHub terpisah (di luar cakupan monorepo ini).

---

## DEPENDENCIES & ITEM MENUNGGU KEPUTUSAN PEMILIK PROYEK

1. **Persetujuan Migration QRIS pada Supabase Bersama:** Menjalankan `php artisan migrate` untuk file `Backend/database/migrations/2026_11_28_000001_add_qris_to_orders_metode_pembayaran.php` agar kolom `orders.metode_pembayaran` menerima nilai `'qris'`.
2. **Asset Gambar QRIS Resmi Apotek:** File PNG/JPG/SVG QRIS statis apotek untuk dipasang pada `OFFICIAL_QRIS_ASSET_URL` di `Web/src/pages/Kasir.jsx`.
3. **Database Testing Terisolasi (PostgreSQL lokal/test DB):** Diperlukan untuk menjalankan seluruh `Feature` tests (`RefreshDatabase`) tanpa risiko menyentuh database Supabase bersama.
4. **Kredensial Sandbox & API Key:** Midtrans Sandbox (Fase 6) dan Gemini API (Fase 7) saat memasuki tahap integrasi masing-masing.

---

## VERSION HISTORY

| Version | Date | Changes |
|---|---|---|
| 1.0 | Oktober 2026 | Initial planning |
| 2.0 | 22 November 2026 (pagi) | Restrukturisasi awal |
| 3.0 | 22 November 2026 (sore) | Audit source code pertama |
| 3.1 | 23 November 2026 | Fase 2 fixes, Fase 3 Catalog, Fase 4 Stock & Batch, Fase 5 POS awal, Fase 6 Midtrans SDK |
| **3.2** | **28 November 2026** | **Full-Stack Revamp & Alignment:** Pembersihan Tailwind v4 (`@tailwindcss/postcss`) & `lucide-react` → 100% Tailwind v3 + Heroicons; standarisasi 22 shared components & layout responsif; redesign menyeluruh seluruh halaman Web (Admin, Staf, Dashboard, Login, 403, Kasir POS Tunai + QRIS Manual); penghapusan legacy `Cart.jsx`/`Checkout.jsx`; perbaikan service layer `cashierService.js`; pengetatan RBAC stok & batch (Staf only di Frontend & Backend); perbaikan bug kritis FEFO `confirmPayment` & pemisahan penuh alur Mobile Order vs Offline POS; penyiapan migration QRIS (belum dieksekusi); verifikasi `vite build`, `eslint`, PHP syntax + 12 unit tests, dan 59/59 Playwright responsive checks. |
