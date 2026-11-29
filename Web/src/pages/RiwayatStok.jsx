import { useState, useEffect, useCallback } from 'react';
import { ExclamationTriangleIcon } from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { DataTable } from '../components/DataTable';
import { StatusBadge } from '../components/StatusBadge';
import { getMovements } from '../services/batchService';

const columns = [
  { key: 'created_at', label: 'Waktu' },
  { key: 'tipe', label: 'Tipe', render: (value) => <StatusBadge status={value} /> },
  { key: 'jumlah', label: 'Jumlah', render: (value) => <span className="font-semibold text-mediva-text">{Number(value ?? 0)}</span> },
  { key: 'sumber', label: 'Sumber' },
  { key: 'keterangan', label: 'Keterangan' },
  { key: 'obat_nama', label: 'Obat' },
];

export default function RiwayatStok() {
  const { user } = useAuth();

  const [movements, setMovements] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');

  const loadMovements = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await getMovements({});
      setMovements(result.items ?? []);
    } catch (err) {
      console.error('Gagal memuat riwayat stok:', err);
      setError('Gagal memuat riwayat pergerakan stok.');
      setMovements([]);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadMovements();
    }, 0);
    return () => clearTimeout(timer);
  }, [loadMovements]);

  return (
    <div className="space-y-6">
      <PageHeader title="Riwayat Stok" subtitle="Riwayat pergerakan stok (keluar/masuk)" role={user?.role} />

      {error && (
        <div className="flex items-center gap-2 rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-800">
          <ExclamationTriangleIcon className="h-5 w-5 shrink-0 text-yellow-600" aria-hidden="true" />
          <span>{error}</span>
        </div>
      )}

      <DataTable
        columns={columns}
        data={movements}
        loading={loading}
        emptyMessage="Tidak ada riwayat pergerakan stok."
      />
    </div>
  );
}
