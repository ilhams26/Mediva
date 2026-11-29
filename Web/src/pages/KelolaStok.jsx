import { useState, useEffect, useCallback, useMemo } from 'react';
import { useNavigate } from 'react-router-dom';
import {
  PlusIcon,
  ClockIcon,
  AdjustmentsHorizontalIcon,
} from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Panel } from '../components/Panel';
import { TableToolbar } from '../components/TableToolbar';
import { SearchInput } from '../components/SearchInput';
import { Button } from '../components/Button';
import { DataTable } from '../components/DataTable';
import { StatusBadge } from '../components/StatusBadge';
import { Pagination } from '../components/Pagination';
import { getBatches } from '../services/batchService';
import {
  formatDate,
  getBatchStockStatus,
  getStockRowClassName,
} from '../utils/format';

const columns = [
  {
    key: 'batch_number',
    label: 'Nomor Batch',
    render: (value) => (
      <span className="font-mono text-xs font-semibold text-mediva-primary">{value}</span>
    ),
  },
  {
    key: 'obat',
    label: 'Nama Obat',
    render: (value) => (
      <span className="font-semibold text-mediva-text">
        {typeof value === 'object' ? value?.nama : value || '-'}
      </span>
    ),
  },
  {
    key: 'expired_date',
    label: 'Tanggal Kedaluwarsa',
    render: (value) => <span className="text-mediva-muted">{formatDate(value)}</span>,
  },
  {
    key: 'jumlah_awal',
    label: 'Jumlah Awal',
    align: 'right',
    render: (value) => <span className="text-mediva-muted">{Number(value ?? 0)}</span>,
  },
  {
    key: 'jumlah_sisa',
    label: 'Sisa Stok',
    align: 'right',
    render: (value) => <span className="font-bold text-mediva-text">{Number(value ?? 0)}</span>,
  },
  {
    key: 'status',
    label: 'Status',
    render: (value) => <StatusBadge status={value} />,
  },
];

export default function KelolaStok() {
  const { user } = useAuth();
  const navigate = useNavigate();

  const [batches, setBatches] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState(null);

  const loadBatches = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await getBatches({
        search: search.trim() || undefined,
        page,
        per_page: 15,
      });
      setBatches(result.items ?? []);
      setPagination(result.pagination ?? null);
    } catch (err) {
      console.error('Gagal memuat batch:', err);
      setError('Gagal memuat data stok batch. Pastikan server backend berjalan.');
      setBatches([]);
      setPagination(null);
    } finally {
      setLoading(false);
    }
  }, [search, page]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadBatches();
    }, 300);

    return () => clearTimeout(timer);
  }, [loadBatches]);

  const enriched = useMemo(
    () =>
      batches.map((b) => ({
        ...b,
        status: getBatchStockStatus(b),
      })),
    [batches]
  );

  return (
    <div className="space-y-6">
      <PageHeader
        title="Kelola Stok"
        subtitle="Manajemen batch obat dan pemantauan tanggal kedaluwarsa (FEFO)"
        role={user?.role}
        action={
          <>
            <Button variant="secondary" onClick={() => navigate('/stok/riwayat')}>
              <ClockIcon className="h-4 w-4" aria-hidden="true" />
              <span>Riwayat Stok</span>
            </Button>
            <Button onClick={() => navigate('/stok/tambah')}>
              <PlusIcon className="h-4 w-4" aria-hidden="true" />
              <span>Tambah Batch</span>
            </Button>
          </>
        }
      />

      <Panel
        title="Daftar Batch Stok Obat"
        subtitle="Diurutkan berdasarkan tanggal kedaluwarsa terdekat (First Expired First Out)"
      >
        <TableToolbar
          left={
            <SearchInput
              value={search}
              onChange={(val) => {
                setSearch(val);
                setPage(1);
              }}
              placeholder="Telusuri nomor batch atau nama obat..."
              className="w-full sm:max-w-sm"
            />
          }
        />

        <DataTable
          columns={columns}
          data={enriched}
          loading={loading}
          error={error}
          onRetry={loadBatches}
          emptyMessage="Belum ada data batch stok."
          emptyDescription="Tambahkan batch obat baru untuk mulai mencatat persediaan."
          getRowClassName={(row) => getStockRowClassName(row.status)}
          renderActions={(row) => (
            <Button
              variant="secondary"
              size="sm"
              onClick={() => navigate(`/stok/adjust/${row.id}`)}
            >
              <AdjustmentsHorizontalIcon className="h-4 w-4" aria-hidden="true" />
              <span>Sesuaikan</span>
            </Button>
          )}
        />

        <Pagination
          currentPage={pagination?.current_page ?? page}
          lastPage={pagination?.last_page ?? 1}
          total={pagination?.total}
          perPage={pagination?.per_page ?? 15}
          onPageChange={setPage}
        />
      </Panel>
    </div>
  );
}
