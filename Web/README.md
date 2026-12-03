# Mediva Web — Admin & Staf Portal (React 19 + Vite 8)

Aplikasi web internal **Mediva — Smart Medicine Platform** untuk peran **Admin** (pemantauan, pengguna, data obat read-only, laporan penjualan) dan **Staf** (operasional obat, kategori, stok & batch FEFO, kasir POS, pesanan online & validasi resep, laporan pergerakan stok).

> Lihat dokumen utama di root repository: [README.md](../README.md) · [design.md](../design.md) · [PROJECT_ROADMAP.md](../PROJECT_ROADMAP.md)

## Tech Stack Aktual

- **Framework:** React 19 + Vite 8 + React Router 7 (lazy-loaded routes)
- **Styling & Icons:** Tailwind CSS v3 (`3.4.19`), PostCSS 8, Autoprefixer, `@heroicons/react`
- **HTTP & Auth:** Axios (`src/services/api.js`) dengan Sanctum Bearer Token di `sessionStorage`
- **Visualisasi & Ekspor:** Recharts, Three.js (`Login3DBackground.jsx`), ExcelJS, jsPDF (`jspdf-autotable`)

## Setup & Scripts

```bash
npm install
cp .env.example .env
# Atur VITE_API_URL=http://localhost:8000/api
npm run dev
```

| Script | Fungsi |
|---|---|
| `npm run dev` | Menjalankan dev server Vite |
| `npm run build` | Build production |
| `npm run lint` | Menjalankan ESLint |
| `npm run preview` | Preview hasil production build |

## Rute Utama (`src/routes/AppRoutes.jsx`)

- **Umum:** `/login`, `/`, `/403`
- **Admin Only:** `/pengguna`, `/obat/data` (read-only)
- **Staf Only:** `/obat`, `/obat/tambah`, `/obat/edit/:id`, `/kategori`, `/stok`, `/stok/tambah`, `/stok/adjust/:id`, `/stok/riwayat`, `/kasir`, `/pesanan`
- **Admin & Staf:** `/laporan` (Admin: Laporan Penjualan, Staf: Laporan Pergerakan Stok; ekspor Excel & PDF)
