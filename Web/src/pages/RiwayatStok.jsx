import { useState, useEffect, useCallback } from 'react';
import { ArrowPathIcon } from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Panel } from '../components/Panel';
import { TableToolbar } from '../components/TableToolbar';
import { SelectInput } from '../components/FormField';
import { Button } from '../components/Button';
import { DataTable } from '../components/DataTable';
import { StatusBadge } from '../components/StatusBadge';
import { Pagination } from '../components/Pagination';
import { getMovements } from '../services/batchService';
import { formatDateTime } from '../utils/format';

const columns = [
  {
    key: 'created_at',
    label: 'Waktu',
    render: (value) => (
      <span className="whitespace-nowrap text-mediva-muted">{formatDateTime(value)}</span>
    ),
  },
  {
    key: 'obat_nama',
    label: 'Nama Obat',
    render: (value, row) => (
      <div>
        <div className="font-semibold text-mediva-text">
          {value || (row.obat_id ? `Obat #${row.obat_id}` : '-')}
        </div>
        {row.batch_number && (
          <div className="font-mono text-[11px] text-mediva-muted">
            Batch: {row.batch_number}
          </div>
        )}
      </div>
    ),
  },
  {
    key: 'tipe',
    label: 'Tipe',
    render: (value) => <StatusBadge status={value} />,
  },
  {
    key: 'jumlah',
    label: 'Jumlah',
    align: 'right',
    render: (value, row) => {
      const sign = row.tipe === 'keluar' ? '-' : row.tipe === 'masuk' ? '+' : '';
      const color =
        row.tipe === 'keluar'
          ? 'text-red-600'
          : row.tipe === 'masuk'
            ? 'text-emerald-700'
            : 'text-amber-700';

      return (
        <span className={`font-bold ${color}`}>
          {sign}
          {Number(value ?? 0)}
        </span>
      );
    },
  },
  {
    key: 'sumber',
    label: 'Sumber',
    render: (value) => (
      <span className="rounded-mediva-xs bg-mediva-page px-2 py-0.5 text-xs font-medium text-mediva-muted">
        {value || '-'}
      </span>
    ),
  },
  {
    key: 'keterangan',
    label: 'Keterangan',
    render: (value) => <span className="text-mediva-muted">{value || '-'}</span>,
  },
];

export default function RiwayatStok() {
  const { user } = useAuth();

  const [movements, setMovements] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [tipeFilter, setTipeFilter] = useState('');
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState(null);

  const loadMovements = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await getMovements({
        tipe: tipeFilter || undefined,
        page,
        per_page: 15,
      });
      setMovements(result.items ?? []);
      setPagination(result.pagination ?? null);
    } catch (err) {
      console.error('Gagal memuat riwayat stok:', err);
      setError('Gagal memuat riwayat pergerakan stok. Pastikan server backend berjalan.');
      setMovements([]);
      setPagination(null);
    } finally {
      setLoading(false);
    }
  }, [tipeFilter, page]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadMovements();
    }, 0);
    return () => clearTimeout(timer);
  }, [loadMovements]);

  return (
    <div className="space-y-6">
      <PageHeader
        backTo="/stok"
        backLabel="Kembali ke Kelola Stok"
        title="Riwayat Stok"
        subtitle="Audit log pergerakan stok masuk, keluar, dan penyesuaian"
        role={user?.role}
      />

      <Panel title="Log Pergerakan Stok">
        <TableToolbar
          left={
            <SelectInput
              aria-label="Filter tipe pergerakan stok"
              value={tipeFilter}
              onChange={(e) => {
                setTipeFilter(e.target.value);
                setPage(1);
              }}
              className="h-10 w-full py-0 sm:w-48"
            >
              <option value="">Semua Tipe</option>
              <option value="masuk">Stok Masuk</option>
              <option value="keluar">Stok Keluar</option>
              <option value="penyesuaian">Penyesuaian</option>
            </SelectInput>
          }
          right={
            <Button variant="secondary" size="sm" onClick={loadMovements} disabled={loading}>
              <ArrowPathIcon className="h-4 w-4" aria-hidden="true" />
              <span>Muat Ulang</span>
            </Button>
          }
        />

        <DataTable
          columns={columns}
          data={movements}
          loading={loading}
          error={error}
          onRetry={loadMovements}
          emptyMessage="Belum ada riwayat pergerakan stok."
          emptyDescription="Pergerakan stok dari penambahan batch, penyesuaian, POS, dan pesanan akan tercatat di sini."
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
