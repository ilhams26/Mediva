import { useState, useEffect, useCallback, useMemo } from 'react';
import { useNavigate } from 'react-router-dom';
import {
  PlusIcon,
  TagIcon,
  PencilSquareIcon,
  NoSymbolIcon,
  CheckCircleIcon,
} from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Panel } from '../components/Panel';
import { TableToolbar } from '../components/TableToolbar';
import { SearchInput } from '../components/SearchInput';
import { SelectInput } from '../components/FormField';
import { Button } from '../components/Button';
import { DataTable } from '../components/DataTable';
import { StatusBadge } from '../components/StatusBadge';
import { Pagination } from '../components/Pagination';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { Alert } from '../components/Alert';
import { getObats, deleteObat, updateObat } from '../services/medicineService';
import {
  formatRupiah,
  getMedicineStockStatus,
  getStockRowClassName,
} from '../utils/format';

const columns = [
  {
    key: 'nama',
    label: 'Nama Obat',
    render: (value) => <span className="font-semibold text-mediva-text">{value}</span>,
  },
  {
    key: 'kategori',
    label: 'Kategori',
    render: (value) => <span className="text-mediva-muted">{value || '-'}</span>,
  },
  {
    key: 'jenis',
    label: 'Jenis',
    render: (value) => <StatusBadge status={value} showDot={false} />,
  },
  {
    key: 'harga',
    label: 'Harga',
    align: 'right',
    render: (value) => <span className="font-medium text-mediva-text">{formatRupiah(value)}</span>,
  },
  {
    key: 'stok',
    label: 'Stok',
    align: 'right',
    render: (value, row) => (
      <span className="font-semibold text-mediva-text">
        {Number(value ?? 0)}
        {Number(row.stok_minimum ?? 0) > 0 && (
          <span className="ml-1 text-[11px] font-normal text-mediva-muted">
            (min {row.stok_minimum})
          </span>
        )}
      </span>
    ),
  },
  {
    key: 'stockStatus',
    label: 'Status Stok',
    render: (value) => <StatusBadge status={value} />,
  },
  {
    key: 'is_active',
    label: 'Katalog',
    render: (value) => <StatusBadge status={value ? 'Aktif' : 'Nonaktif'} />,
  },
];

export function KelolaObat() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const isStaf = user?.role === 'staf';

  const [obats, setObats] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [feedback, setFeedback] = useState(null);
  const [search, setSearch] = useState('');
  const [jenisFilter, setJenisFilter] = useState('');
  const [activeFilter, setActiveFilter] = useState('');
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState(null);
  const [confirmTarget, setConfirmTarget] = useState(null);
  const [actionLoading, setActionLoading] = useState(false);

  const loadObats = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await getObats({
        search: search.trim() || undefined,
        jenis: jenisFilter || undefined,
        is_active: activeFilter === '' ? undefined : activeFilter,
        page,
        per_page: 15,
      });
      setObats(result.items ?? []);
      setPagination(result.pagination ?? null);
    } catch (err) {
      console.error('Gagal memuat obat:', err);
      setError('Gagal memuat data obat. Pastikan server backend berjalan.');
      setObats([]);
      setPagination(null);
    } finally {
      setLoading(false);
    }
  }, [search, jenisFilter, activeFilter, page]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadObats();
    }, 300);

    return () => clearTimeout(timer);
  }, [loadObats]);

  const rows = useMemo(
    () =>
      obats.map((item) => ({
        ...item,
        stockStatus: getMedicineStockStatus(item),
      })),
    [obats]
  );

  const handleToggleStatus = async () => {
    if (!confirmTarget) return;
    setActionLoading(true);
    setFeedback(null);
    try {
      if (confirmTarget.is_active) {
        await deleteObat(confirmTarget.id);
        setFeedback({
          variant: 'success',
          message: `Obat "${confirmTarget.nama}" berhasil dinonaktifkan dari katalog.`,
        });
      } else {
        await updateObat(confirmTarget.id, { is_active: true });
        setFeedback({
          variant: 'success',
          message: `Obat "${confirmTarget.nama}" berhasil diaktifkan kembali.`,
        });
      }
      setConfirmTarget(null);
      await loadObats();
    } catch (err) {
      console.error('Gagal memperbarui status obat:', err);
      setFeedback({
        variant: 'error',
        message: err?.response?.data?.message || 'Gagal memperbarui status obat.',
      });
      setConfirmTarget(null);
    } finally {
      setActionLoading(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Kelola Obat"
        subtitle="Manajemen katalog, harga, jenis, dan status aktif obat"
        role={user?.role}
        action={
          isStaf && (
            <>
              <Button variant="secondary" onClick={() => navigate('/kategori')}>
                <TagIcon className="h-4 w-4" aria-hidden="true" />
                <span>Kelola Kategori</span>
              </Button>
              <Button onClick={() => navigate('/obat/tambah')}>
                <PlusIcon className="h-4 w-4" aria-hidden="true" />
                <span>Tambah Obat</span>
              </Button>
            </>
          )
        }
      />

      {feedback && (
        <Alert variant={feedback.variant} onDismiss={() => setFeedback(null)}>
          {feedback.message}
        </Alert>
      )}

      <Panel
        title="Daftar Obat Apotek"
        subtitle="Baris kuning menandakan stok menipis dan baris merah menandakan stok habis"
      >
        <TableToolbar
          left={
            <>
              <SearchInput
                value={search}
                onChange={(val) => {
                  setSearch(val);
                  setPage(1);
                }}
                placeholder="Telusuri nama obat..."
                className="w-full sm:max-w-xs"
              />
              <SelectInput
                aria-label="Filter jenis obat"
                value={jenisFilter}
                onChange={(e) => {
                  setJenisFilter(e.target.value);
                  setPage(1);
                }}
                className="h-10 w-full py-0 sm:w-40"
              >
                <option value="">Semua Jenis</option>
                <option value="biasa">Obat Biasa</option>
                <option value="keras">Obat Keras</option>
              </SelectInput>
              <SelectInput
                aria-label="Filter status katalog"
                value={activeFilter}
                onChange={(e) => {
                  setActiveFilter(e.target.value);
                  setPage(1);
                }}
                className="h-10 w-full py-0 sm:w-40"
              >
                <option value="">Semua Status</option>
                <option value="true">Aktif</option>
                <option value="false">Nonaktif</option>
              </SelectInput>
            </>
          }
        />

        <DataTable
          columns={columns}
          data={rows}
          loading={loading}
          error={error}
          onRetry={loadObats}
          emptyMessage="Tidak ada data obat ditemukan."
          emptyDescription="Tambahkan obat baru atau ubah filter pencarian Anda."
          getRowClassName={(row) => getStockRowClassName(row.stockStatus)}
          renderActions={
            isStaf
              ? (row) => (
                  <>
                    <button
                      type="button"
                      onClick={() => navigate(`/obat/edit/${row.id}`)}
                      title="Edit Obat"
                      aria-label={`Edit ${row.nama}`}
                      className="rounded-mediva-xs p-1.5 text-mediva-primary transition-colors hover:bg-mediva-info-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-mediva-primary"
                    >
                      <PencilSquareIcon className="h-4 w-4" aria-hidden="true" />
                    </button>
                    <button
                      type="button"
                      onClick={() => setConfirmTarget(row)}
                      title={row.is_active ? 'Nonaktifkan Obat' : 'Aktifkan Obat'}
                      aria-label={
                        row.is_active
                          ? `Nonaktifkan ${row.nama}`
                          : `Aktifkan ${row.nama}`
                      }
                      className={`rounded-mediva-xs p-1.5 transition-colors focus-visible:outline-none focus-visible:ring-2 ${
                        row.is_active
                          ? 'text-red-600 hover:bg-mediva-danger-bg focus-visible:ring-red-500'
                          : 'text-emerald-600 hover:bg-mediva-success-bg focus-visible:ring-emerald-500'
                      }`}
                    >
                      {row.is_active ? (
                        <NoSymbolIcon className="h-4 w-4" aria-hidden="true" />
                      ) : (
                        <CheckCircleIcon className="h-4 w-4" aria-hidden="true" />
                      )}
                    </button>
                  </>
                )
              : undefined
          }
        />

        <Pagination
          currentPage={pagination?.current_page ?? page}
          lastPage={pagination?.last_page ?? 1}
          total={pagination?.total}
          perPage={pagination?.per_page ?? 15}
          onPageChange={setPage}
        />
      </Panel>

      <ConfirmDialog
        isOpen={Boolean(confirmTarget)}
        onClose={() => setConfirmTarget(null)}
        onConfirm={handleToggleStatus}
        loading={actionLoading}
        variant={confirmTarget?.is_active ? 'danger' : 'primary'}
        icon={confirmTarget?.is_active ? NoSymbolIcon : CheckCircleIcon}
        title={confirmTarget?.is_active ? 'Nonaktifkan Obat?' : 'Aktifkan Kembali Obat?'}
        description={
          confirmTarget?.is_active
            ? `Obat "${confirmTarget?.nama}" akan disembunyikan dari katalog pembeli dan tidak dapat dibeli, tetapi riwayat transaksi tetap dipertahankan.`
            : `Obat "${confirmTarget?.nama}" akan kembali tampil di katalog dan dapat ditransaksikan.`
        }
        confirmLabel={confirmTarget?.is_active ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan'}
      />
    </div>
  );
}
