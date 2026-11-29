import { useState, useEffect, useCallback, useMemo } from 'react';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Panel } from '../components/Panel';
import { TableToolbar } from '../components/TableToolbar';
import { SearchInput } from '../components/SearchInput';
import { SelectInput } from '../components/FormField';
import { DataTable } from '../components/DataTable';
import { StatusBadge } from '../components/StatusBadge';
import { Pagination } from '../components/Pagination';
import { getObats } from '../services/medicineService';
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

export default function DataObat() {
  const { user } = useAuth();

  const [obats, setObats] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');
  const [jenisFilter, setJenisFilter] = useState('');
  const [activeFilter, setActiveFilter] = useState('');
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState(null);

  const loadObats = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const params = {
        search: search.trim() || undefined,
        jenis: jenisFilter || undefined,
        is_active: activeFilter === '' ? undefined : activeFilter,
        page,
        per_page: 15,
      };
      const result = await getObats(params);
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

  return (
    <div className="space-y-6">
      <PageHeader
        title="Data Obat"
        subtitle="Pantauan daftar obat dan kondisi stok (hanya lihat untuk Admin)"
        role={user?.role}
      />

      <Panel
        title="Daftar Katalog Obat"
        subtitle="Tampilan monitoring read-only seluruh obat aktif dan nonaktif"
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
          emptyDescription="Coba ubah kata kunci pencarian atau filter yang dipilih."
          getRowClassName={(row) => getStockRowClassName(row.stockStatus)}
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
