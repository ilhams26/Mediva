import { useState, useEffect, useCallback, useMemo } from 'react';
import { ExclamationTriangleIcon } from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { SearchInput } from '../components/SearchInput';
import { DataTable } from '../components/DataTable';
import { StatusBadge } from '../components/StatusBadge';
import { getObats } from '../services/medicineService';

const getStockStatus = (obat) => {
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
  { key: 'nama', label: 'Nama Obat', render: (value) => <span className="font-medium text-mediva-text">{value}</span> },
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

export default function DataObat() {
  const { user } = useAuth();

  const [obats, setObats] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');

  const loadObats = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await getObats({ search, per_page: 50 });
      setObats(result.items ?? []);
    } catch (err) {
      console.error('Gagal memuat obat:', err);
      setError('Gagal memuat data obat. Pastikan server backend berjalan.');
      setObats([]);
    } finally {
      setLoading(false);
    }
  }, [search]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadObats();
    }, 300);

    return () => clearTimeout(timer);
  }, [loadObats]);

  const enrichedObats = useMemo(
    () => obats.map((item) => ({ ...item, status: getStockStatus(item) })),
    [obats]
  );

  return (
    <div className="space-y-6">
      <PageHeader title="Data Obat" subtitle="Daftar obat (read-only untuk admin)" role={user?.role} />

      {error && (
        <div className="flex items-center gap-2 rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-800">
          <ExclamationTriangleIcon className="h-5 w-5 shrink-0 text-yellow-600" aria-hidden="true" />
          <span>{error}</span>
        </div>
      )}

      <div className="flex flex-wrap items-center justify-between gap-4">
        <SearchInput value={search} onChange={setSearch} placeholder="Telusuri nama obat" className="w-full sm:w-80 lg:w-1/3" />
      </div>

      <DataTable
        columns={columns}
        data={enrichedObats}
        loading={loading}
        emptyMessage="Tidak ada data obat."
      />
    </div>
  );
}
