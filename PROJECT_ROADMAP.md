# PROJECT ROADMAP — Mediva Smart Medicine Platform

**Project:** Mediva — Smart Medicine Platform  
**Version:** 3.3 UPDATED  
**Last Updated:** 3 Desember 2026  
**Status:** Active Development — Verified Against Actual Source Code

> **DOKUMEN INI MENCERMINKAN STATUS IMPLEMENTASI AKTUAL** pada monorepo `Backend/` dan `Web/`. Aplikasi **Mobile Flutter** dikelola pada repository GitHub terpisah.

---

## RINGKASAN STATUS AKTUAL

### DONE (Terimplementasi & Terverifikasi)

**Backend Laravel (`Backend/`):**
- [x] Authentication API (`register`, `verify-otp-register`, `login`, `logout`, `forgot-password`, `verify-otp`, `reset-password`, `change-password`, `user`) dengan Sanctum Bearer token & integrasi WhatsApp OTP (`FonteService` + `OtpService`)
- [x] Global JSON Exception Handler (`bootstrap/app.php`) yang mengamankan `QueryException` & error tak terduga agar tidak membocorkan SQLSTATE/stack trace, serta Rate Limiter (`login`, `otp`, `ai`)
- [x] User Management API (`/api/users`, admin only) — CRUD & toggle status `is_active`
- [x] Product Catalog API — Katalog publik (`/api/katalog/kategoris`, `/api/katalog/obats`, `/api/katalog/obats/{id}`), manajemen obat (`is_active` non-SoftDeletes, Staf write / Admin read-only), manajemen kategori (Staf only), serta upload gambar aman (`SecureImageUploadService`)
- [x] Stock & Batch Management API (`/api/batches`, `/api/batches/{id}/adjust`, `/api/stock/movements`) — diperketat **Staf only** (Admin ditolak `403`), mencatat `PergerakanStok` saat tambah/adjust batch dan mengembalikan `obat_nama` & `batch_number`
- [x] Stock Reservation & FEFO (`StockReservationService`) — kalkulasi stok tersedia per batch, durasi 15 menit Midtrans & 48 jam tunai untuk Mobile Order, `deductDirectForPos()` atomik untuk Offline POS, serta scheduler `ReleaseExpiredStockReservationsCommand` setiap 10 menit (`routes/console.php`)
- [x] Pemisahan aturan **Mobile Order vs Offline POS** (`OrderService`, `OrdersController`, `KasirController`, `CreatePosTransactionRequest`)
- [x] Dashboard & Reports API — `GET /api/dashboard/stats` (Admin & Staf: ringkasan metrik, grafik transaksi, distribusi metode pembayaran, notifikasi stok menipis/kedaluwarsa) dan `GET /api/stock/sales-report` (Admin & Staf: laporan penjualan obat)
- [x] Authorization audit lengkap (`RoleMiddleware` pada route & controller, termasuk `POST /api/resep` khusus `pembeli`, `POST /api/orders/{id}/pay` menolak `admin` dan order POS)
- [x] Automated Tests (`OrderAndAuthorizationRulesTest`, `HealthCheckTest`, `RoleMiddlewareTest`, `OtpTest`, `ChangePasswordTest`, `UserManagementTest`, `ObatCatalogTest`)

**Web React (`Web/`):**
- [x] Tailwind CSS v3 (`3.4.19`) + PostCSS 8 + Autoprefixer + `@heroicons/react` (custom reusable components, tanpa `shadcn/ui` dan tanpa `lucide-react`)
- [x] Shared Components, Context & Utilities (`AppShell`, `Sidebar`, `NavMenu`, `PageHeader`, `Panel`, `StatCard`, `DataTable`, `TableToolbar`, `StatusBadge`, `SearchInput`, `Button`, `FormField`, `Modal`, `ModalPortal`, `ConfirmDialog`, `LogoutConfirmModal`, `Alert`, `Pagination`, `Skeleton`, `TableSkeleton`, `LoadingSpinner`, `EmptyState`, `ErrorState`, `ChartDateFilter`, `DashboardNotifications`, `MedicinePhotoField`, `MedicineThumbnail`, `ToastContext`, `useToast`, `useCountUp`, `errorHelper.js`, `exportUtils.js`, `urlHelper.js`)
- [x] Lazy-loaded Routing (`React.lazy` + `Suspense` di `AppRoutes.jsx`) untuk optimasi performa
- [x] Halaman Data Management & Forms (`DataObat` Admin read-only, `KelolaObat`, `TambahObat`, `EditObat` dengan upload foto, `KelolaKategori`, `KelolaPengguna`, `KelolaStok`, `TambahBatch`, `AdjustStok`, `RiwayatStok`)
- [x] Dashboard Real Data (`DashboardAdmin.jsx` & `DashboardStaf.jsx` terhubung penuh ke `GET /api/dashboard/stats` via `dashboardService.js`, lengkap dengan filter tanggal grafik, donut pembayaran, dan panel notifikasi stok `DashboardNotifications.jsx`)
- [x] Halaman `Pesanan.jsx` (`/pesanan`, Staf only) — 2 tab lengkap: **Daftar Pesanan** (filter sumber/status/pencarian, detail pesanan, update status, konfirmasi pembayaran tunai, pembatalan) & **Validasi Resep** (filter status default `menunggu_validasi`, preview foto resep, tombol muat ulang, setujui/tolak) terintegrasi `orderService.js` & `resepService.js`
- [x] Halaman `Laporan.jsx` (`/laporan`, Admin & Staf) — Laporan Pergerakan Stok untuk Staf (`GET /api/stock/movements`) & Laporan Penjualan Obat untuk Admin (`GET /api/stock/sales-report`) dengan filter tanggal dan ekspor **Excel (`exceljs`)** serta **PDF (`jspdf` + `jspdf-autotable`)**
- [x] Halaman `Kasir.jsx` (`/kasir`, Staf only) — POS satu halaman terintegrasi `cashierService.js` (`/kasir/transaksi`) + `cartService.js`, mendukung Tunai & QRIS Manual, pengingat resep fisik non-blocking untuk obat keras (redirect `/cart` & `/checkout` → `/kasir`)
- [x] Halaman Login (`RoleSelector.jsx`) dengan latar 3D procedural Three.js (`Login3DBackground.jsx` menghormati `prefers-reduced-motion`) dan halaman `403`

---

### PARTIAL (Sebagian Selesai / Menunggu Persetujuan atau Asset)

- **Fase 5 — Offline POS Kasir (QRIS DB Schema & Asset):**
  - Backend & Frontend sudah mendukung **Tunai** dan **QRIS Manual**.
  - Migration penambahan `'qris'` pada CHECK constraint `orders.metode_pembayaran` sudah disiapkan di `Backend/database/migrations/2026_11_28_000001_add_qris_to_orders_metode_pembayaran.php`, **belum dijalankan ke Supabase bersama** menunggu persetujuan pemilik proyek.
  - Asset gambar QRIS statis resmi apotek belum tersedia di repository.
  - Fitur cetak struk PDF kasir bersifat opsional dan belum diimplementasikan.
- **Fase 6 — Payment Integration (Mobile Midtrans):** `midtrans/midtrans-php ^2.6`, `config/midtrans.php`, `PaymentService`, dan `PaymentController` (mobile only) sudah tersedia dan signature verification lulus uji unit; menunggu kredensial Sandbox aktif dan uji E2E webhook.
- **Fase 8 — Notifications:**
  - Notifikasi stok real-time di Web Dashboard Staf (`DashboardNotifications.jsx`: stok menipis, mendekati kedaluwarsa, kedaluwarsa) sudah berjalan melalui `GET /api/dashboard/stats`.
  - Tabel `notifikasis` sudah ada di database, namun `NotificationService`, endpoint `/api/notifications/*`, dan trigger notifikasi pembeli (order/resep) belum dibangun.

---

### NOT STARTED (Belum Dimulai)

- **Fase 7 — AI Assistant & Smart Product Recommendation:** Tabel `obat_embeddings` (`vector(768)`, pgvector) & `interaksi_penggunas` sudah ada di database; `AIService`, `RecommendationService`, seeding embedding, dan endpoint `/api/ai/*` & `/api/recommendations/*` belum dibuat.

---

### SEPARATE REPOSITORY

- **Fase 10 — Mobile Flutter (Pembeli):** Aplikasi mobile pembeli dikembangkan pada **repository GitHub terpisah**, bukan di dalam monorepo ini.

---

## DETAIL PER FASE

### FASE 1: FOUNDATION & AUTH — DONE (100%)
- [x] Laravel 12 + PostgreSQL/Supabase + Sanctum Bearer token
- [x] Auth API (register, OTP WhatsApp via Fonnte, login, logout, forgot/reset/change password)
- [x] User Management API (admin only) + Web `KelolaPengguna.jsx` (CRUD + toggle status aktif)
- [x] Web Login (`RoleSelector.jsx`), `ProtectedRoute`, `AppShell` responsif, `ToastContext`

### FASE 2: ORDER & PRESCRIPTION — DONE (100% Web & Backend)
- [x] Backend: `OrderService`, `OrdersController`, `ResepService`, `ResepController`, `StockReservationService`
- [x] Backend: Status order kanonis (`diproses`, `siap_diambil`, `selesai`, `dibatalkan`) & status resep (`menunggu_validasi`, `disetujui`, `ditolak`)
- [x] Backend: Reservasi mobile 15 menit (Midtrans) / 48 jam (tunai), scheduler 10 menit `ReleaseExpiredStockReservationsCommand`, `confirmPayment` FEFO idempotent, `cancelOrder` tanpa double release
- [x] Backend: RBAC diperketat (`POST /resep` khusus `pembeli`, validasi resep & update status khusus `staf`)
- [x] Web: Halaman `Pesanan.jsx` (`/pesanan`) dengan tab Daftar Pesanan & tab Validasi Resep (preview foto resep, tombol muat ulang, konfirmasi bayar, ubah status, batal, setujui/tolak resep)

### FASE 3: PRODUCT CATALOG — DONE (100% Web & Backend)
- [x] Backend: `ObatService`, `ObatController`, `KategoriController`, `SecureImageUploadService`, katalog publik (`/api/katalog/*`), nonaktifkan via `is_active`
- [x] Web Staf: `KelolaObat.jsx` (status badge + row coloring + konfirmasi nonaktifkan), `TambahObat.jsx`, `EditObat.jsx` (upload & preview foto obat), `KelolaKategori.jsx`
- [x] Web Admin: `DataObat.jsx` (`/obat/data`, strictly read-only)

### FASE 4: STOCK & BATCH MANAGEMENT — DONE (100% Web & Backend)
- [x] Backend: `StockService`, `BatchController`, `StockMovementController` — **Staf only** (Admin ditolak `403`)
- [x] Backend: Pencatatan `PergerakanStok` saat tambah batch & adjust batch, respon `obat_nama` & `batch_number`
- [x] Web Staf: `KelolaStok.jsx` (status `Kedaluwarsa`/`Habis`/`Menipis`/`Aman` + row coloring), `TambahBatch.jsx`, `AdjustStok.jsx`, `RiwayatStok.jsx` (filter tipe + pagination)

### FASE 5: OFFLINE POS KASIR — PARTIAL (~90%)
- [x] Backend: `POST /api/kasir/transaksi` (Staf only, `order_source='pos'`, `user_id=NULL`, `created_by=staf`, tanpa upload resep, FEFO langsung tanpa reservasi mobile)
- [x] Backend: Dukungan pembayaran `cash` (validasi uang diterima & kembalian) dan `qris` manual (`payment_confirmed` wajib `true`, tanpa Midtrans)
- [x] Web: `Kasir.jsx` satu halaman terintegrasi `cashierService.js` & `cartService.js`, redirect `/cart` & `/checkout` → `/kasir` *(file legacy `Checkout.jsx` masih tersisa di disk namun tidak di-route)*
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
- [ ] `AIService`, `RecommendationService`, embedding seeder, dan API endpoints (`/api/ai/*`, `/api/recommendations/*`)

### FASE 8: NOTIFICATIONS — PARTIAL (~25%)
- [x] Tabel `notifikasis`
- [x] Panel notifikasi stok di Web Dashboard Staf (`DashboardNotifications.jsx`: low_stock, expiring_soon, expired)
- [ ] `NotificationService`, trigger event order/resep, dan endpoint `/api/notifications/*`

### FASE 9: DASHBOARD & REPORTS — DONE (100% Web & Backend)
- [x] Backend: `GET /api/dashboard/stats` (agregasi metrik Admin & Staf, grafik transaksi filter tanggal, metode pembayaran, notifikasi stok)
- [x] Backend: `GET /api/stock/sales-report` (laporan penjualan obat untuk Admin & Staf) & `GET /api/stock/movements` (laporan pergerakan stok untuk Staf)
- [x] Web: `DashboardAdmin.jsx` & `DashboardStaf.jsx` terhubung penuh ke data real via `dashboardService.js`
- [x] Web: `Laporan.jsx` (`/laporan`) dengan dual mode (Admin: Laporan Penjualan, Staf: Laporan Pergerakan Stok), filter rentang tanggal, dan ekspor **Excel (`exceljs`)** + **PDF (`jspdf` + `jspdf-autotable`)**

### FASE 10: MOBILE FLUTTER — SEPARATE REPO
- Dikembangkan pada repository GitHub terpisah (di luar cakupan monorepo ini).

---

## DEPENDENCIES & ITEM MENUNGGU KEPUTUSAN PEMILIK PROYEK

1. **Persetujuan Migration QRIS pada Supabase Bersama:** Menjalankan `php artisan migrate` untuk file `Backend/database/migrations/2026_11_28_000001_add_qris_to_orders_metode_pembayaran.php` agar kolom `orders.metode_pembayaran` menerima nilai `'qris'`.
2. **Asset Gambar QRIS Resmi Apotek:** File PNG/JPG/SVG QRIS statis apotek untuk dipasang pada UI `Web/src/pages/Kasir.jsx`.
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
| 3.2 | 28 November 2026 | Full-Stack Revamp & Alignment: Tailwind v3 + Heroicons, shared components, redesign halaman Web, Kasir POS Tunai + QRIS Manual, RBAC stok & batch, FEFO fixes |
| **3.3** | **3 Desember 2026** | **Sinkronisasi dengan Kode Aktual:** Fase 2 Web (`Pesanan.jsx` + Validasi Resep + preview foto) selesai; Fase 9 (`DashboardAdmin` & `DashboardStaf` real data + `Laporan.jsx` dengan ekspor Excel/PDF + `GET /api/stock/sales-report`) selesai; upload foto obat aman (`SecureImageUploadService` + `MedicinePhotoField`); optimasi performa (lazy routes, `ToastContext`, `Skeleton`, `ModalPortal`); notifikasi stok dashboard (`DashboardNotifications.jsx`). |
