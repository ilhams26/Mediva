# PROJECT ROADMAP — Mediva Smart Medicine Platform

**Project:** Mediva — Smart Medicine Platform  
**Version:** 3.4 UPDATED  
**Last Updated:** 6 Desember 2026  
**Status:** Active Development — Verified Against Actual Source Code

> **DOKUMEN INI MENCERMINKAN STATUS IMPLEMENTASI AKTUAL** pada monorepo `Backend/` dan `Web/`. Aplikasi **Mobile Flutter** dikelola pada repository GitHub terpisah.

---

## RINGKASAN STATUS AKTUAL

### DONE (Terimplementasi & Terverifikasi)

**Backend Laravel (`Backend/`):**
- [x] Authentication & Profile API (`register`, `verify-otp-register`, `login`, `logout`, `forgot-password`, `verify-otp`, `reset-password`, `change-password`, `user`, serta `GET /api/profile` & `PUT /api/profile` via `ProfileController`, `UpdateProfileRequest`, `UserService` untuk seluruh role login `pembeli`/`staf`/`admin` tanpa mengizinkan perubahan `role` atau `is_active`) dengan Sanctum Bearer token & integrasi WhatsApp OTP (`FonteService` + `OtpService`)
- [x] Global JSON Exception Handler (`bootstrap/app.php`) yang mengamankan `QueryException` & error tak terduga agar tidak membocorkan SQLSTATE/stack trace, serta Rate Limiter (`login`, `otp`, `ai`)
- [x] User Management API (`/api/users`, admin only) — CRUD & toggle status `is_active`
- [x] Product Catalog API — Katalog publik (`/api/katalog/kategoris`, `/api/katalog/obats`, `/api/katalog/obats/{id}`), manajemen obat (`is_active` non-SoftDeletes, Staf write / Admin read-only), manajemen kategori (Staf only), serta upload gambar aman (`SecureImageUploadService`)
- [x] Stock & Batch Management API (`/api/batches`, `/api/batches/{id}/adjust`, `/api/stock/movements`) — diperketat **Staf only** (Admin ditolak `403`), mencatat `PergerakanStok` saat tambah/adjust batch dan mengembalikan `obat_nama` & `batch_number`
- [x] Stock Reservation & FEFO (`StockReservationService`) — kalkulasi stok tersedia per batch, durasi 15 menit Midtrans & 48 jam tunai untuk Mobile Order, `deductDirectForPos()` atomik untuk Offline POS, serta scheduler `ReleaseExpiredStockReservationsCommand` setiap 10 menit (`routes/console.php`)
- [x] Pemisahan aturan **Mobile Order vs Offline POS** (`OrderService`, `OrdersController`, `KasirController`, `CreatePosTransactionRequest`)
- [x] Dashboard & Reports API — `GET /api/dashboard/stats` (Admin & Staf: ringkasan metrik, grafik transaksi, distribusi metode pembayaran, notifikasi stok menipis/kedaluwarsa) dan `GET /api/stock/sales-report` (Admin & Staf: laporan penjualan obat)
- [x] Fase 8 Notifications Backend (`NotifikasiService`, `NotifikasiController`, `NotifikasiResource`) — endpoint `GET /api/notifications`, `GET /api/notifications/unread-count`, `PATCH /api/notifications/{id}/read` (serta alias `PATCH /api/notifications/{id}`) dan trigger notifikasi otomatis pada `ResepService` & `OrderService`
- [x] Fase 7 AI Assistant & Smart Product Recommendation Backend — `POST /api/ai/chat` (`AiAssistantController`, `AiAssistantService`, `AiChatRequest`, rate limit `throttle:20,1`, guard medis & domain obat aktif via Gemini API) dan `GET /api/katalog/rekomendasi` (`RecommendationController`, `RecommendationService`, berbasis interaksi pengguna, produk populer, dan fallback aman)
- [x] Authorization audit lengkap (`RoleMiddleware` pada route & controller, termasuk `POST /api/resep` khusus `pembeli`, `POST /api/orders/{id}/pay` menolak `admin` dan order POS)
- [x] Automated Tests (`HealthCheckTest`, `RoleMiddlewareTest`, `OtpTest`, `ChangePasswordTest`, `UserManagementTest`, `ObatCatalogTest`, serta `ProfileTest`, `NotifikasiTest`, `AiAssistantTest`, `RecommendationTest` — 24 tests / 118 assertions lulus pada SQLite `:memory:` terisolasi via `UsesIsolatedTestDatabase`)

**Web React (`Web/`):**
- [x] Tailwind CSS v3 (`3.4.19`) + PostCSS 8 + Autoprefixer + `@heroicons/react` (custom reusable components, tanpa `shadcn/ui` dan tanpa `lucide-react`)
- [x] Shared Components, Context & Utilities (`AppShell`, `Sidebar`, `NavMenu`, `PageHeader`, `Panel`, `StatCard`, `DataTable`, `TableToolbar`, `StatusBadge`, `SearchInput`, `Button`, `FormField`, `Modal`, `ModalPortal`, `ConfirmDialog`, `LogoutConfirmModal`, `Alert`, `Pagination`, `Skeleton`, `TableSkeleton`, `LoadingSpinner`, `EmptyState`, `ErrorState`, `ChartDateFilter`, `DashboardNotifications`, `MedicinePhotoField`, `MedicineThumbnail`, `ToastContext`, `useToast`, `useCountUp`, `errorHelper.js`, `exportUtils.js`, `urlHelper.js`)
- [x] Lazy-loaded Routing (`React.lazy` + `Suspense` di `AppRoutes.jsx`) untuk optimasi performa
- [x] Halaman Data Management & Forms (`DataObat` Admin read-only, `KelolaObat`, `TambahObat`, `EditObat` dengan upload foto, `KelolaKategori`, `KelolaPengguna`, `KelolaStok`, `TambahBatch`, `AdjustStok`, `RiwayatStok`)
- [x] Dashboard Real Data (`DashboardAdmin.jsx` & `DashboardStaf.jsx` terhubung penuh ke `GET /api/dashboard/stats` via `dashboardService.js`, lengkap dengan filter tanggal grafik, donut pembayaran, dan panel notifikasi stok `DashboardNotifications.jsx`)
- [x] Halaman `Pesanan.jsx` (`/pesanan`, Staf only) — 2 tab lengkap: **Daftar Pesanan** (filter sumber/status/pencarian, detail pesanan, update status, konfirmasi pembayaran tunai, pembatalan) & **Validasi Resep** (filter status default `menunggu_validasi`, preview foto resep, tombol muat ulang, setujui/tolak) terintegrasi `orderService.js` & `resepService.js`
- [x] Halaman `Laporan.jsx` (`/laporan`, Admin & Staf) — Laporan Pergerakan Stok untuk Staf (`GET /api/stock/movements`) & Laporan Penjualan Obat untuk Admin (`GET /api/stock/sales-report`) dengan filter tanggal dan ekspor **Excel (`exceljs`)** serta **PDF (`jspdf` + `jspdf-autotable`)**
- [x] Halaman `Kasir.jsx` (`/kasir`, Staf only) — POS satu halaman terintegrasi `cashierService.js` (`/kasir/transaksi`) + `cartService.js`, mendukung Tunai & QRIS Manual, pengingat resep fisik non-blocking untuk obat keras; file legacy `Cart.jsx` & `Checkout.jsx` sudah dihapus dengan redirect `/cart` & `/checkout` → `/kasir`
- [x] Halaman Login (`RoleSelector.jsx`) dengan latar 3D procedural Three.js (`Login3DBackground.jsx` menghormati `prefers-reduced-motion`), optimasi performa login (`React.lazy` route code-splitting, deferred 3D loading, dan kompresi lossless `logo.png`), serta halaman `403`

---

### PARTIAL (Sebagian Selesai / Menunggu Persetujuan atau Asset)

- **Fase 5 — Offline POS Kasir (QRIS DB Schema & Asset):**
  - Backend & Frontend sudah mendukung **Tunai** dan **QRIS Manual**.
  - Migration penambahan `'qris'` pada CHECK constraint `orders.metode_pembayaran` sudah disiapkan di `Backend/database/migrations/2026_11_28_000001_add_qris_to_orders_metode_pembayaran.php`, **belum dijalankan ke Supabase bersama** menunggu persetujuan pemilik proyek.
  - Asset gambar QRIS statis resmi apotek belum tersedia di repository.
  - Fitur cetak struk PDF kasir bersifat opsional dan belum diimplementasikan.
- **Fase 6 — Payment Integration (Mobile Midtrans):** `midtrans/midtrans-php ^2.6`, `config/midtrans.php`, `PaymentService`, dan `PaymentController` (mobile only) sudah tersedia dan signature verification lulus uji unit; menunggu kredensial Sandbox aktif dan uji E2E webhook.
- **Fase 7 — AI Assistant & Smart Product Recommendation:** Backend `POST /api/ai/chat`, `GET /api/katalog/rekomendasi`, `AiAssistantService`, `RecommendationService`, dan feature tests (`AiAssistantTest`, `RecommendationTest`) sudah selesai; menunggu konfigurasi `GEMINI_API_KEY` aktif, seeding embedding `obat_embeddings` (`pgvector`) untuk pencarian semantik, serta integrasi UI Mobile Flutter (repository terpisah).

---

### DONE (Baru Selesai di Fase 8)

- **Fase 8 — Notifications:** Backend API (`/api/notifications`, `/api/notifications/unread-count`, `PATCH /api/notifications/{id}/read`, trigger otomatis `ResepService` & `OrderService`) dan panel notifikasi stok Web (`DashboardNotifications.jsx` melalui `GET /api/dashboard/stats`) sudah selesai. Tampilan inbox notifikasi pembeli berada pada repository Mobile Flutter terpisah.

---

### NOT STARTED (Belum Dimulai di Monorepo)

- Tidak ada fase monorepo `Backend/` maupun `Web/` yang berstatus `NOT STARTED` (Fase 10 Mobile Flutter berada pada repository terpisah).

---

### SEPARATE REPOSITORY

- **Fase 10 — Mobile Flutter (Pembeli):** Aplikasi mobile pembeli dikembangkan pada **repository GitHub terpisah**, bukan di dalam monorepo ini.

---

## DETAIL PER FASE

### FASE 1: FOUNDATION & AUTH — DONE (100%)
- [x] Laravel 12 + PostgreSQL/Supabase + Sanctum Bearer token
- [x] Auth API (register, OTP WhatsApp via Fonnte, login, logout, forgot/reset/change password)
- [x] Profile API (`GET /api/profile` & `PUT /api/profile` untuk `pembeli`/`staf`/`admin` tanpa mengizinkan perubahan `role` atau `is_active`)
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

### FASE 5: OFFLINE POS KASIR — PARTIAL (~92%)
- [x] Backend: `POST /api/kasir/transaksi` (Staf only, `order_source='pos'`, `user_id=NULL`, `created_by=staf`, tanpa upload resep, FEFO langsung tanpa reservasi mobile)
- [x] Backend: Dukungan pembayaran `cash` (validasi uang diterima & kembalian) dan `qris` manual (`payment_confirmed` wajib `true`, tanpa Midtrans)
- [x] Web: `Kasir.jsx` satu halaman terintegrasi `cashierService.js` & `cartService.js`, file legacy `Cart.jsx` & `Checkout.jsx` sudah dihapus dengan redirect `/cart` & `/checkout` → `/kasir`
- [ ] Database: Eksekusi migration `2026_11_28_000001_add_qris_to_orders_metode_pembayaran.php` pada Supabase bersama (menunggu persetujuan pemilik proyek)
- [ ] Asset: Gambar QRIS statis resmi milik apotek (menunggu file dari pemilik proyek)
- [ ] Opsional: Cetak struk PDF

### FASE 6: PAYMENT INTEGRATION (MOBILE MIDTRANS) — PARTIAL (~55%)
- [x] `midtrans/midtrans-php ^2.6`, `config/midtrans.php`, `PaymentService`, `PaymentController`
- [x] Pembatasan ketat: `POST /api/orders/{id}/pay` hanya untuk Mobile Order dengan metode `midtrans` (menolak POS & Admin)
- [x] Unit test verifikasi SHA512 signature PASS
- [ ] Konfigurasi kredensial Midtrans Sandbox & uji E2E webhook

### FASE 7: AI ASSISTANT & RECOMMENDATIONS — PARTIAL (~75%)
- [x] Tabel `obat_embeddings` (`vector(768)`) & `interaksi_penggunas`
- [x] Backend AI Assistant: `AiAssistantService`, `AiAssistantController`, `AiChatRequest` (`POST /api/ai/chat`, rate limit `throttle:20,1`, domain informasi obat aktif & guard keamanan medis via Gemini API)
- [x] Backend Smart Product Recommendation: `RecommendationService`, `RecommendationController` (`GET /api/katalog/rekomendasi`, berbasis interaksi pengguna, produk populer, & fallback aman)
- [x] Isolated Feature Tests (`AiAssistantTest`, `RecommendationTest`) PASS
- [ ] Konfigurasi `GEMINI_API_KEY` aktif pada environment & seeding/populasi `obat_embeddings` (`pgvector`) untuk pencarian semantik

### FASE 8: NOTIFICATIONS — DONE (100% Web & Backend)
- [x] Tabel `notifikasis`
- [x] Panel notifikasi stok di Web Dashboard Staf (`DashboardNotifications.jsx`: low_stock, expiring_soon, expired) via `GET /api/dashboard/stats`
- [x] Backend Notifications: `NotifikasiService`, `NotifikasiController`, `NotifikasiResource`
- [x] Endpoint: `GET /api/notifications`, `GET /api/notifications/unread-count`, `PATCH /api/notifications/{id}/read` (serta alias `PATCH /api/notifications/{id}`)
- [x] Trigger notifikasi otomatis pada event `ResepService` & `OrderService` + `NotifikasiTest` PASS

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
| 3.3 | 3 Desember 2026 | **Sinkronisasi dengan Kode Aktual:** Fase 2 Web (`Pesanan.jsx` + Validasi Resep + preview foto) selesai; Fase 9 (`DashboardAdmin` & `DashboardStaf` real data + `Laporan.jsx` dengan ekspor Excel/PDF + `GET /api/stock/sales-report`) selesai; upload foto obat aman (`SecureImageUploadService` + `MedicinePhotoField`); optimasi performa (lazy routes, `ToastContext`, `Skeleton`, `ModalPortal`); notifikasi stok dashboard (`DashboardNotifications.jsx`). |
| **3.4** | **6 Desember 2026** | **Profile API, Fase 7 Backend (AI & Rekomendasi), Fase 8 Backend (Notifikasi) & Pembersihan Legacy Web:** Penambahan `GET/PUT /api/profile`, `POST /api/ai/chat` (Gemini), `GET /api/katalog/rekomendasi`, sistem notifikasi (`/api/notifications/*` + trigger `ResepService`/`OrderService`) beserta 24 isolated feature tests; penghapusan halaman legacy `Checkout.jsx` dan alias `createCashierTransaction`; optimasi performa halaman login Web. |
