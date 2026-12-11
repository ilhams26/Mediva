# Mediva — Smart Medicine Platform

[![Status](https://img.shields.io/badge/Status-Active%20Development-blue)](https://github.com/ilhams26/Mediva)
[![Laravel](https://img.shields.io/badge/Laravel-12-red)](https://laravel.com)
[![React](https://img.shields.io/badge/React-19-blue)](https://react.dev)
[![Tailwind](https://img.shields.io/badge/Tailwind%20CSS-3.4-38bdf8)](https://tailwindcss.com)
[![PostgreSQL](https://img.shields.io/badge/PostgreSQL-Supabase-336791)](https://postgresql.org)

Platform manajemen apotek hybrid (online & offline) dengan dukungan **Mobile Order** (repository Flutter terpisah) dan **Offline POS Kasir** (Web Staf), serta integrasi Backend **Mediva AI Assistant** (Gemini API) dan **Smart Product Recommendation** (PostgreSQL + pgvector).

## Konsep Utama

Mediva memisahkan dua jalur transaksi secara tegas:

1. **Mobile Order (`order_source = 'mobile'`)** — Pembeli memesan obat melalui aplikasi mobile Flutter (repository terpisah), membayar via Midtrans atau tunai saat pengambilan, mengunggah resep untuk obat keras (divalidasi staf), dengan reservasi stok FEFO (15 menit Midtrans / 48 jam tunai).
2. **Offline POS / Kasir (`order_source = 'pos'`)** — Staf melayani pembeli walk-in langsung di apotek melalui Web Kasir satu halaman, mendukung **Tunai** dan **QRIS Manual** (statis apotek, tanpa Midtrans), pemeriksaan resep fisik langsung oleh staf tanpa upload foto resep, dan pengurangan stok fisik langsung via FEFO dalam transaksi atomik.

## Dokumentasi

| Dokumen | Deskripsi |
|---|---|
| **[PRD.md](./PRD.md)** | Product Requirements Document — sumber kebenaran scope, arsitektur, dan aturan bisnis |
| **[PROJECT_ROADMAP.md](./PROJECT_ROADMAP.md)** | Status implementasi aktual per fase berbasis audit source code |
| **[design.md](./design.md)** | Spesifikasi Design System Mediva (Tailwind CSS v3 & Heroicons) |
| **[workflow.md](./workflow.md)** | Aturan kerja AI agent saat development |
| **[agent.md](./agent.md)** | Standar coding dan konvensi proyek |

## Arsitektur & Cakupan Repository

Repository ini adalah monorepo untuk **Backend API** dan **Web Application (Admin & Staf)**. Aplikasi **Mobile Flutter (Pembeli)** berada pada repository GitHub terpisah.

```text
Mediva/
├── Backend/                 # Laravel 12 REST API (PHP, Sanctum, PostgreSQL/Supabase)
│   ├── app/
│   │   ├── Console/Commands/ # ReleaseExpiredStockReservationsCommand
│   │   ├── Http/
│   │   │   ├── Controllers/ # AiAssistant, Auth, Batch, ForgotPassword, Health, Kasir,
│   │   │   │                # Kategori, Notifikasi, Obat, Orders, Payment, Profile,
│   │   │   │                # Recommendation, Resep, StockMovement, User
│   │   │   ├── Middleware/  # RoleMiddleware
│   │   │   ├── Requests/    # 22 Form Requests (Auth, Profile, Obat, Kategori, Batch,
│   │   │   │                # Order, POS, Resep, User, AI)
│   │   │   └── Resources/   # Batch, Notifikasi, Obat, Order, Resep, User
│   │   ├── Models/          # 13 Eloquent Models
│   │   ├── Services/        # 14 Services (AiAssistant, Auth, Fonte, Notifikasi, Obat, Order,
│   │   │                    # Otp, Payment, Recommendation, Resep, SecureImageUpload,
│   │   │                    # Stock, StockReservation, User)
│   │   └── Traits/          # ApiResponse
│   ├── database/
│   │   ├── migrations/      # 19 migrations (Core tables, pgvector, RLS, OTP, stock_reservations, QRIS pending)
│   │   └── seeders/
│   └── routes/
│       ├── api.php
│       └── console.php      # Scheduler reservasi stok tiap 10 menit
├── Web/                     # React 19 + Vite 8 + Tailwind CSS v3 (Admin & Staf)
│   ├── public/              # favicon.svg, icons.svg, logo.png
│   ├── src/
│   │   ├── assets/          # logo.png, logoBase64.js
│   │   ├── components/      # 31 Reusable custom components (Heroicons React only)
│   │   ├── config/nav.js    # Navigasi role-based (Admin & Staf)
│   │   ├── context/         # AuthContext (sessionStorage Bearer token), ToastContext
│   │   ├── hooks/           # useAuth, useToast, useCountUp
│   │   ├── layouts/         # AppShell (Desktop Sidebar + Responsive Drawer)
│   │   ├── pages/           # RoleSelector (Login), Dashboard Admin/Staf, DataObat, KelolaObat,
│   │   │                    # Tambah/EditObat, KelolaKategori, KelolaPengguna, KelolaStok,
│   │   │                    # TambahBatch, AdjustStok, RiwayatStok, Kasir, Pesanan, Laporan
│   │   ├── routes/          # AppRoutes (React.lazy + Suspense), ProtectedRoute
│   │   ├── services/        # api, auth, batch, cart, cashier, dashboard, kategori,
│   │   │                    # medicine, order, report, resep, user
│   │   └── utils/           # format.js, errorHelper.js, exportUtils.js, urlHelper.js
│   ├── tailwind.config.js
│   ├── postcss.config.js
│   └── package.json
├── PRD.md
├── PROJECT_ROADMAP.md
├── design.md
├── workflow.md
└── agent.md
```

## Technology Stack Aktual

| Layer | Teknologi |
|---|---|
| **Backend** | Laravel 12, PHP ≥ 8.2, Laravel Sanctum 4 (Bearer Token), Midtrans PHP SDK 2.6, Fonnte WhatsApp OTP |
| **Frontend Web** | React 19, Vite 8, React Router 7, Axios, Recharts, Three.js, ExcelJS, jsPDF (`jspdf-autotable`) |
| **Styling & Icons** | Tailwind CSS v3 (`3.4.19`), PostCSS 8, Autoprefixer, **@heroicons/react** (custom components, tanpa shadcn/ui) |
| **Database** | PostgreSQL (Supabase) dengan extension `pgvector` dan RLS aktif |
| **Mobile** | Flutter / Dart (repository terpisah) |

## Status Implementasi Aktual

| Fase | Status | Catatan |
|---|---|---|
| Fase 1: Foundation & Auth | DONE | Auth API (register/OTP Fonnte/login/logout/reset/change password), Profile API (`/api/profile`), User Management Admin, Web Login & ProtectedRoute |
| Fase 2: Order & Prescription | DONE | Backend order, resep, FEFO reservation (15m/48j) & RBAC; Web halaman `Pesanan.jsx` (Daftar Pesanan & Validasi Resep + preview foto) |
| Fase 3: Product Catalog | DONE | Backend CRUD Obat & Kategori + upload foto aman (`SecureImageUploadService`) + katalog publik; Web Kelola Obat, Kelola Kategori, Data Obat (Admin read-only) |
| Fase 4: Stock & Batch Management | DONE | Backend Batch CRUD, FEFO, Stock Movement audit (Staf only); Web Kelola Stok, Tambah Batch, Adjust Stok, Riwayat Stok |
| Fase 5: Offline POS Kasir | PARTIAL | Backend `/api/kasir/transaksi` & Web Kasir satu halaman (Tunai + QRIS Manual), legacy `Checkout.jsx` & `Cart.jsx` dihapus; menunggu persetujuan migration `qris` & asset gambar QRIS resmi |
| Fase 6: Payment Integration (Mobile) | PARTIAL | Midtrans SDK, `PaymentService`, `PaymentController` (mobile only) siap; perlu kredensial Sandbox & uji E2E |
| Fase 7: AI Assistant & Recommendation | PARTIAL | Backend `POST /api/ai/chat` & `GET /api/katalog/rekomendasi` + isolated feature tests selesai; menunggu konfigurasi `GEMINI_API_KEY` & seeding `obat_embeddings` |
| Fase 8: Notifications | DONE | Backend `NotifikasiService`, `/api/notifications/*`, trigger otomatis `ResepService`/`OrderService` & panel notifikasi stok Web (`DashboardNotifications.jsx`) selesai |
| Fase 9: Dashboard & Reports | DONE | `DashboardAdmin` & `DashboardStaf` terhubung ke real data (`GET /api/dashboard/stats`); `Laporan.jsx` (Staf: Pergerakan Stok, Admin: Penjualan Obat) + ekspor Excel & PDF |
| Fase 10: Mobile Flutter | SEPARATE REPO | Dikembangkan di repository GitHub terpisah |

Lihat **[PROJECT_ROADMAP.md](./PROJECT_ROADMAP.md)** untuk rincian lengkap tiap fase.

## Menu & Kewenangan Role Web

| Role | Menu / Halaman Tersedia | Catatan Hak Akses |
|---|---|---|
| **Admin** | Beranda (`/`) · Kelola Pengguna (`/pengguna`) · Data Obat (`/obat/data`, read-only) · Laporan (`/laporan` — Laporan Penjualan) | Ditolak (`403`) di Frontend & Backend untuk seluruh fitur stok, batch, riwayat stok, kasir, CRUD obat/kategori, pesanan, dan validasi resep |
| **Staf** | Beranda (`/`) · Kelola Obat (`/obat`, `/obat/tambah`, `/obat/edit/:id`, `/kategori`) · Kelola Stok (`/stok`, `/stok/tambah`, `/stok/adjust/:id`, `/stok/riwayat`) · Laporan (`/laporan` — Laporan Pergerakan Stok) · Kasir POS (`/kasir`) · Pesanan & Validasi Resep (`/pesanan`) | Mengelola seluruh operasional apotek; ditolak (`403`) pada `/pengguna` dan `/obat/data` |
| **Pembeli** | Aplikasi Mobile (repository terpisah) | Diblokir dari portal Web Admin & Staf |

## Ringkasan Endpoint API Utama

- **Public:** `GET /api/health`, `GET /api/katalog/kategoris`, `GET /api/katalog/obats`, `GET /api/katalog/obats/{id}`, `GET /api/katalog/rekomendasi`
- **Auth & Profile:** `POST /api/register`, `POST /api/verify-otp-register`, `POST /api/login`, `POST /api/logout`, `POST /api/forgot-password`, `POST /api/verify-otp`, `POST /api/reset-password`, `POST /api/change-password`, `GET /api/user`, `GET /api/profile`, `PUT /api/profile`
- **Notifications (`auth:sanctum`):** `GET /api/notifications`, `GET /api/notifications/unread-count`, `PATCH /api/notifications/{id}/read` (alias `PATCH /api/notifications/{id}`)
- **AI Assistant (`auth:sanctum`, `throttle:20,1`):** `POST /api/ai/chat`
- **Admin Only:** `GET /api/obat/count`, CRUD & toggle status `/api/users` (`PATCH /api/users/{id}/status`)
- **Staf & Admin (Read-Only / Monitoring):** `GET /api/obat`, `GET /api/obat/{id}`, `GET /api/dashboard/stats`, `GET /api/stock/sales-report`
- **Staf Only (Operasional):**
  - Obat & Kategori: `POST/PUT/DELETE /api/obat`, `POST/PUT/DELETE /api/kategoris`
  - Stok & Batch: `GET/POST /api/batches`, `GET /api/batches/{id}`, `PUT /api/batches/{id}/adjust`, `GET /api/stock/movements`
  - POS Kasir: `POST /api/kasir/transaksi` (Tunai & QRIS Manual)
  - Order & Resep Operasional: `PATCH /api/orders/{id}/status`, `POST /api/orders/{id}/confirm-payment`, `POST /api/resep/{id}/validate`
- **Pembeli / Mobile:** `POST /api/resep`, `GET /api/resep`, `GET /api/resep/{id}`, `GET /api/orders`, `POST /api/orders`, `GET /api/orders/{id}`, `POST /api/orders/{id}/pay` (Midtrans Mobile), `POST /api/orders/{id}/cancel`
- **Webhook:** `POST /api/payment/midtrans/callback`

## Design System

Spesifikasi lengkap ada di **[design.md](./design.md)** dan **[Web/tailwind.config.js](./Web/tailwind.config.js)**:

- **Primary:** `#1565c0` (`mediva-primary`), **Accent:** `#42a5f5` (`mediva-accent`)
- **Surface & Background:** `#eaf5ff` (`mediva-page`), `#dceeff` (`mediva-sidebar`), `#ffffff` (`mediva-surface`)
- **Typography:** Inter
- **Icons:** `@heroicons/react` (tanpa mencampur library ikon lain)
- **CSS Framework:** Tailwind CSS v3 + PostCSS 8 (custom reusable components, tanpa shadcn/ui)

## Setup Development

### Prerequisites
- PHP ≥ 8.2 & Composer
- Node.js ≥ 20 & npm
- PostgreSQL 16 (atau koneksi Supabase PostgreSQL)

### Backend Setup

```bash
cd Backend
composer install
cp .env.example .env
php artisan key:generate
# Konfigurasi DB PostgreSQL di .env (jangan pernah commit .env)
php artisan serve
```

> **Catatan Database Bersama:** Jangan menjalankan `migrate:fresh`, `db:wipe`, atau migration baru pada database Supabase bersama tanpa persetujuan pemilik proyek.

### Web Setup

```bash
cd Web
npm install
cp .env.example .env
# Atur VITE_API_URL=http://localhost:8000/api (tanpa trailing slash)
npm run dev
```

### Script Web Tersedia (`Web/package.json`)

```bash
npm run dev       # Jalankan server development Vite
npm run build     # Build production
npm run lint      # Jalankan ESLint
npm run preview   # Preview hasil production build
```

## License

Academic project — Rekayasa Perangkat Lunak (Project 3 — Mediva Smart Medicine Platform).
