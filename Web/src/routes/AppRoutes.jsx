import { lazy, Suspense } from "react";
import { Routes, Route, Navigate } from "react-router-dom";
import { useAuth } from "../hooks/useAuth";
import { ProtectedRoute } from "./ProtectedRoute";
import { RoleSelector } from "../pages/RoleSelector";

const AppShell = lazy(() =>
  import("../layouts/AppShell").then((m) => ({ default: m.AppShell }))
);
const Dashboard = lazy(() =>
  import("../pages/Dashboard").then((m) => ({ default: m.Dashboard }))
);
const KelolaObat = lazy(() =>
  import("../pages/KelolaObat").then((m) => ({ default: m.KelolaObat }))
);
const TambahObat = lazy(() => import("../pages/TambahObat"));
const EditObat = lazy(() => import("../pages/EditObat"));
const KelolaKategori = lazy(() => import("../pages/KelolaKategori"));
const DataObat = lazy(() => import("../pages/DataObat"));
const KelolaPengguna = lazy(() => import("../pages/KelolaPengguna"));
const Kasir = lazy(() => import("../pages/Kasir"));
const Pesanan = lazy(() => import("../pages/Pesanan"));
const KelolaStok = lazy(() => import("../pages/KelolaStok"));
const TambahBatch = lazy(() => import("../pages/TambahBatch"));
const AdjustStok = lazy(() => import("../pages/AdjustStok"));
const RiwayatStok = lazy(() => import("../pages/RiwayatStok"));
const Laporan = lazy(() => import("../pages/Laporan"));

function RouteLoader() {
  return (
    <div className="flex min-h-screen items-center justify-center bg-mediva-page">
      <div className="h-8 w-8 animate-spin rounded-full border-4 border-mediva-primary border-t-transparent" />
    </div>
  );
}

export default function AppRoutes() {
  const { isAuthenticated } = useAuth();

  return (
    <Suspense fallback={<RouteLoader />}>
      <Routes>
      <Route path="/login" element={<RoleSelector />} />

      <Route
        path="/"
        element={
          isAuthenticated ? (
            <ProtectedRoute>
              <AppShell>
                <Dashboard />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/obat"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["staf"]}>
              <AppShell>
                <KelolaObat />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/obat/tambah"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["staf"]}>
              <AppShell>
                <TambahObat />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/obat/edit/:id"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["staf"]}>
              <AppShell>
                <EditObat />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/kategori"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["staf"]}>
              <AppShell>
                <KelolaKategori />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/stok"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["staf"]}>
              <AppShell>
                <KelolaStok />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/stok/tambah"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["staf"]}>
              <AppShell>
                <TambahBatch />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/stok/adjust/:id"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["staf"]}>
              <AppShell>
                <AdjustStok />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/stok/riwayat"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["staf"]}>
              <AppShell>
                <RiwayatStok />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/laporan"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["staf", "admin"]}>
              <AppShell>
                <Laporan />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/obat/data"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["admin"]}>
              <AppShell>
                <DataObat />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/pengguna"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["admin"]}>
              <AppShell>
                <KelolaPengguna />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      {/* Cart */}
      <Route
        path="/kasir"
        element={
          <ProtectedRoute allowedRoles={["staf"]}>
            <AppShell>
              <Kasir />
            </AppShell>
          </ProtectedRoute>
        }
      />

      <Route
        path="/pesanan"
        element={
          isAuthenticated ? (
            <ProtectedRoute allowedRoles={["staf"]}>
              <AppShell>
                <Pesanan />
              </AppShell>
            </ProtectedRoute>
          ) : (
            <Navigate to="/login" replace />
          )
        }
      />

      <Route
        path="/cart"
        element={
          <Navigate to="/kasir" replace />}
        />

      <Route
        path="/checkout"
        element={<Navigate to="/kasir" replace />}
      />

      <Route
        path="/403"
        element={
          <div className="flex min-h-screen items-center justify-center bg-mediva-page p-5">
            <div className="text-center">
              <h1 className="text-5xl font-bold text-mediva-primary">403</h1>
              <p className="mt-3 text-mediva-muted">
                Kamu tidak memiliki akses ke halaman ini.
              </p>
              <button
                onClick={() => {
                  window.location.href = "/";
                }}
                className="mt-5 rounded-xl bg-mediva-primary px-6 py-3 text-white"
              >
                Kembali
              </button>
            </div>
          </div>
        }
      />

      <Route path="*" element={<Navigate to="/login" replace />} />
      </Routes>
    </Suspense>
  );
}
