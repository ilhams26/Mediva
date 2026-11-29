import { Routes, Route, Navigate, Link } from 'react-router-dom';
import { ShieldExclamationIcon } from '@heroicons/react/24/outline';
import { AppShell } from '../layouts/AppShell';
import { ProtectedRoute } from './ProtectedRoute';
import { RoleSelector } from '../pages/RoleSelector';
import { Dashboard } from '../pages/Dashboard';
import { KelolaObat } from '../pages/KelolaObat';
import TambahObat from '../pages/TambahObat';
import EditObat from '../pages/EditObat';
import KelolaKategori from '../pages/KelolaKategori';
import DataObat from '../pages/DataObat';
import KelolaPengguna from '../pages/KelolaPengguna';
import Kasir from '../pages/Kasir';
import KelolaStok from '../pages/KelolaStok';
import TambahBatch from '../pages/TambahBatch';
import AdjustStok from '../pages/AdjustStok';
import RiwayatStok from '../pages/RiwayatStok';

function ForbiddenPage() {
  return (
    <div className="flex min-h-screen items-center justify-center bg-mediva-page p-5">
      <div className="w-full max-w-md rounded-mediva-xl border border-mediva-border/60 bg-mediva-surface p-8 text-center shadow-mediva-panel">
        <div className="mx-auto mb-4 flex h-14 w-14 items-center justify-center rounded-mediva-md bg-mediva-danger-bg text-mediva-danger-text">
          <ShieldExclamationIcon className="h-8 w-8" aria-hidden="true" />
        </div>
        <h1 className="text-4xl font-bold text-mediva-primary">403</h1>
        <h2 className="mt-2 text-lg font-semibold text-mediva-text">
          Akses Ditolak
        </h2>
        <p className="mt-2 text-sm leading-relaxed text-mediva-muted">
          Peran akun Anda tidak memiliki izin untuk membuka halaman ini.
        </p>
        <div className="mt-6">
          <Link
            to="/"
            className="inline-flex h-10 items-center justify-center rounded-mediva-sm bg-mediva-primary px-6 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-mediva-primary-hover"
          >
            Kembali ke Beranda
          </Link>
        </div>
      </div>
    </div>
  );
}

export default function AppRoutes() {
  return (
    <Routes>
      <Route path="/login" element={<RoleSelector />} />

      <Route
        path="/"
        element={
          <ProtectedRoute>
            <AppShell>
              <Dashboard />
            </AppShell>
          </ProtectedRoute>
        }
      />

      {/* Operasional Obat & Kategori — STAF ONLY */}
      <Route
        path="/obat"
        element={
          <ProtectedRoute allowedRoles={['staf']}>
            <AppShell>
              <KelolaObat />
            </AppShell>
          </ProtectedRoute>
        }
      />

      <Route
        path="/obat/tambah"
        element={
          <ProtectedRoute allowedRoles={['staf']}>
            <AppShell>
              <TambahObat />
            </AppShell>
          </ProtectedRoute>
        }
      />

      <Route
        path="/obat/edit/:id"
        element={
          <ProtectedRoute allowedRoles={['staf']}>
            <AppShell>
              <EditObat />
            </AppShell>
          </ProtectedRoute>
        }
      />

      <Route
        path="/kategori"
        element={
          <ProtectedRoute allowedRoles={['staf']}>
            <AppShell>
              <KelolaKategori />
            </AppShell>
          </ProtectedRoute>
        }
      />

      {/* Operasional Stok & Batch — STAF ONLY (Admin ditolak sesuai PRD) */}
      <Route
        path="/stok"
        element={
          <ProtectedRoute allowedRoles={['staf']}>
            <AppShell>
              <KelolaStok />
            </AppShell>
          </ProtectedRoute>
        }
      />

      <Route
        path="/stok/tambah"
        element={
          <ProtectedRoute allowedRoles={['staf']}>
            <AppShell>
              <TambahBatch />
            </AppShell>
          </ProtectedRoute>
        }
      />

      <Route
        path="/stok/adjust/:id"
        element={
          <ProtectedRoute allowedRoles={['staf']}>
            <AppShell>
              <AdjustStok />
            </AppShell>
          </ProtectedRoute>
        }
      />

      <Route
        path="/stok/riwayat"
        element={
          <ProtectedRoute allowedRoles={['staf']}>
            <AppShell>
              <RiwayatStok />
            </AppShell>
          </ProtectedRoute>
        }
      />

      {/* Monitoring & Manajemen Pengguna — ADMIN ONLY */}
      <Route
        path="/obat/data"
        element={
          <ProtectedRoute allowedRoles={['admin']}>
            <AppShell>
              <DataObat />
            </AppShell>
          </ProtectedRoute>
        }
      />

      <Route
        path="/pengguna"
        element={
          <ProtectedRoute allowedRoles={['admin']}>
            <AppShell>
              <KelolaPengguna />
            </AppShell>
          </ProtectedRoute>
        }
      />

      {/* POS Kasir — STAF ONLY */}
      <Route
        path="/kasir"
        element={
          <ProtectedRoute allowedRoles={['staf']}>
            <AppShell>
              <Kasir />
            </AppShell>
          </ProtectedRoute>
        }
      />

      {/* Backward compatibility route lama */}
      <Route path="/cart" element={<Navigate to="/kasir" replace />} />
      <Route path="/checkout" element={<Navigate to="/kasir" replace />} />

      <Route path="/403" element={<ForbiddenPage />} />

      <Route path="*" element={<Navigate to="/login" replace />} />
    </Routes>
  );
}
