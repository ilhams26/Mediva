import { useState, useEffect, useCallback } from 'react';
import { useAuth } from '../hooks/useAuth';
import { useToast } from '../hooks/useToast';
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
  const toast = useToast();

  const [movements, setMovements] = useState([]);
  const [loading, setLoading] = useState(true);

  const loadMovements = useCallback(async () => {
    setLoading(true);
    try {
      const result = await getMovements({});
      setMovements(result.items ?? []);
    } catch (err) {
      console.error('Gagal memuat riwayat stok:', err);
      toast.error('Gagal memuat riwayat pergerakan stok.');
      setMovements([]);
    } finally {
      setLoading(false);
    }
  }, [toast]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadMovements();
    }, 0);
    return () => clearTimeout(timer);
  }, [loadMovements]);

  return (
    <div className="space-y-6">
      <PageHeader title="Riwayat Stok" role={user?.role} />

      <DataTable
        columns={columns}
        data={movements}
        loading={loading}
        emptyMessage="Tidak ada riwayat pergerakan stok."
      />
    </div>
  );
}
