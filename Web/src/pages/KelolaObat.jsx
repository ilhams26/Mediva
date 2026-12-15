import { useState, useEffect, useCallback, useMemo } from 'react';
import { useNavigate } from 'react-router-dom';
import { TrashIcon } from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { useToast } from '../hooks/useToast';
import { PageHeader } from '../components/PageHeader';
import { ModalPortal } from '../components/ModalPortal';
import { SearchInput } from '../components/SearchInput';
import { Button } from '../components/Button';
import { DataTable } from '../components/DataTable';
import { StatusBadge } from '../components/StatusBadge';
import { MedicineThumbnail } from '../components/MedicineThumbnail';
<<<<<<< HEAD
=======
import { extractApiError } from '../utils/errorHelper';
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
import { getObats, deleteObat } from '../services/medicineService';

const stockStatus = (obat) => {
  const stok = Number(obat?.stok ?? obat?.stok_total ?? 0);
  const minimum = Number(obat?.stok_minimum ?? 0);
  const expiredStock = Number(obat?.expired_stock ?? 0);
  const hasExpiringSoon = Boolean(obat?.has_expiring_soon || Number(obat?.expiring_soon_stock ?? 0) > 0);

  if (stok <= 0 && expiredStock > 0) return 'Kedaluwarsa';
  if (stok <= 0) return 'Habis';
  if (hasExpiringSoon) return 'Mendekati Kedaluwarsa';
  if (minimum > 0 && stok <= minimum) return 'Menipis';
  return 'Aman';
};

const columns = [
  {
    key: 'nama',
    label: 'Nama Obat',
    render: (value, row) => (
      <div className="flex items-center gap-3">
        <MedicineThumbnail src={row?.foto} alt={value} />
        <span className="font-medium text-mediva-text">{value}</span>
      </div>
    ),
  },
  { key: 'kategori', label: 'Kategori' },
  {
    key: 'harga',
    label: 'Harga',
    render: (value) =>
      Number(value ?? 0).toLocaleString('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
      }),
  },
  { key: 'stok', label: 'Stok', render: (value) => <span className="font-semibold text-mediva-text">{Number(value ?? 0)}</span> },
  { key: 'status', label: 'Status', render: (value) => <StatusBadge status={value} /> },
];

export function KelolaObat() {
  const { user } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const isStaf = user?.role === 'staf';

  const [obats, setObats] = useState([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState(null);
  const [deletingObat, setDeletingObat] = useState(null);
  const [deleting, setDeleting] = useState(false);

  const loadObats = useCallback(async () => {
    setLoading(true);
    try {
      const result = await getObats({ search, page, per_page: 15 });
      setObats(result.items ?? []);
      setPagination(result.pagination ?? null);
    } catch (err) {
      console.error('Gagal memuat obat:', err);
      toast.error('Gagal memuat data obat. Pastikan server backend berjalan.');
      setObats([]);
      setPagination(null);
    } finally {
      setLoading(false);
    }
  }, [search, page, toast]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadObats();
    }, 300);

    return () => clearTimeout(timer);
  }, [loadObats]);

  const enrichedObats = useMemo(
    () => obats.map((item) => ({ ...item, status: stockStatus(item) })),
    [obats]
  );

  const confirmDelete = (obat) => {
    setDeletingObat(obat);
  };

  const handleDelete = async () => {
    if (!deletingObat) return;
    setDeleting(true);
    try {
      await deleteObat(deletingObat.id);
<<<<<<< HEAD
      toast.success(`Obat ${deletingObat.nama} berhasil dinonaktifkan.`);
      setDeletingObat(null);
      await loadObats();
    } catch (err) {
      console.error('Gagal menonaktifkan obat:', err);
      toast.error('Gagal menonaktifkan obat.');
=======
      toast.success(`Obat ${deletingObat.nama} berhasil dihapus.`);
      setDeletingObat(null);
      await loadObats();
    } catch (err) {
      console.error('Gagal menghapus obat:', err);
      const parsed = extractApiError(err, 'Gagal menghapus obat.');
      toast.error(parsed.message);
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
      setDeletingObat(null);
    } finally {
      setDeleting(false);
    }
  };

  const handleEdit = (obat) => {
    navigate(`/obat/edit/${obat.id}`);
  };

  return (
    <div className="space-y-6">
      <PageHeader title={isStaf ? 'Kelola Obat' : 'Data Obat'} role={user?.role} />

      <div className="flex flex-wrap items-center justify-between gap-4">
        <SearchInput
          value={search}
          onChange={(value) => {
            setSearch(value);
            setPage(1);
          }}
          placeholder="Telusuri nama obat"
          className="w-full sm:w-80 lg:w-1/3"
        />
        {isStaf && (
          <Button onClick={() => navigate('/obat/tambah')}>
            Tambah Obat
          </Button>
        )}
      </div>

      <DataTable
        columns={columns}
        data={enrichedObats}
        loading={loading}
        onEdit={isStaf ? handleEdit : null}
        onDelete={isStaf ? confirmDelete : null}
        emptyMessage="Tidak ada data obat."
      />

      {pagination && pagination.last_page > 1 && (
        <div className="flex items-center justify-end gap-2">
          <Button variant="secondary" disabled={page <= 1} onClick={() => setPage((p) => Math.max(1, p - 1))}>
            Sebelumnya
          </Button>
          <span className="text-xs text-mediva-muted">
            Halaman {page} dari {pagination.last_page}
          </span>
          <Button variant="secondary" disabled={page >= pagination.last_page} onClick={() => setPage((p) => p + 1)}>
            Berikutnya
          </Button>
        </div>
      )}

      {deletingObat && (
        <ModalPortal destructive={true} onBackdropClick={() => !deleting && setDeletingObat(null)}>
          <div className="mediva-modal-in w-full max-w-sm rounded-xl bg-white p-6 shadow-xl">
            <div className="mb-4 flex items-center justify-center">
              <div className="flex h-12 w-12 items-center justify-center rounded-full bg-red-100">
                <TrashIcon className="h-6 w-6 text-red-600" aria-hidden="true" />
              </div>
            </div>
            <h3 className="mb-2 text-center text-base font-semibold text-gray-800">
<<<<<<< HEAD
              Nonaktifkan Obat
            </h3>
            <p className="mb-6 text-center text-sm text-gray-500">
              Yakin ingin menonaktifkan obat <strong className="text-gray-800">{deletingObat.nama}</strong>? Obat yang dinonaktifkan tidak akan tampil di katalog pembeli dan tidak dapat dibeli.
=======
              Hapus Obat
            </h3>
            <p className="mb-6 text-center text-sm text-gray-500">
              Yakin ingin menghapus obat <strong className="text-gray-800">{deletingObat.nama}</strong> secara permanen? Data obat beserta batch terkait akan dihapus dan tindakan ini tidak dapat dibatalkan.
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
            </p>
            <div className="flex justify-center gap-3">
              <button
                type="button"
                disabled={deleting}
                onClick={() => setDeletingObat(null)}
                className="rounded-lg border border-gray-200 px-5 py-2 text-sm font-medium text-gray-600 hover:bg-gray-50 transition disabled:opacity-50"
              >
                Batal
              </button>
              <button
                type="button"
                disabled={deleting}
                onClick={handleDelete}
                className="rounded-lg bg-red-600 px-5 py-2 text-sm font-medium text-white hover:bg-red-700 transition disabled:opacity-50"
              >
<<<<<<< HEAD
                {deleting ? 'Memproses...' : 'Ya, Nonaktifkan'}
=======
                {deleting ? 'Menghapus...' : 'Ya, Hapus'}
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
              </button>
            </div>
          </div>
        </ModalPortal>
      )}
    </div>
  );
}
