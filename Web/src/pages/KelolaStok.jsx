import { useState, useEffect, useCallback, useMemo } from 'react';
import { useNavigate } from 'react-router-dom';
import { ExclamationTriangleIcon } from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { SearchInput } from '../components/SearchInput';
import { Button } from '../components/Button';
import { DataTable } from '../components/DataTable';
import { StatusBadge } from '../components/StatusBadge';
import { getBatches } from '../services/batchService';

const getBatchStatus = (batch) => {
  const sisa = Number(batch?.jumlah_sisa ?? 0);

  if (batch?.expired_date) {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const exp = new Date(batch.expired_date);
    if (!Number.isNaN(exp.getTime())) {
      exp.setHours(0, 0, 0, 0);
      const diffDays = Math.floor((exp.getTime() - today.getTime()) / (1000 * 60 * 60 * 24));
      if (diffDays < 0) return 'Kedaluwarsa';
      if (sisa > 0 && diffDays < 30) return 'Mendekati Kedaluwarsa';
    }
  }

  if (sisa <= 0) return 'Habis';
  if (sisa <= Number(batch?.jumlah_awal ?? 0) / 2) return 'Menipis';
  return 'Aman';
};

const columns = [
  { key: 'batch_number', label: 'Batch', render: (value) => <span className="font-mono font-semibold text-mediva-primary">{value}</span> },
  { key: 'obat', label: 'Obat', render: (value) => <span className="font-medium text-mediva-text">{typeof value === 'object' ? value?.nama : value}</span> },
  { key: 'expired_date', label: 'Tanggal Kedaluwarsa' },
  { key: 'jumlah_awal', label: 'Jumlah Awal', render: (value) => Number(value ?? 0) },
  { key: 'jumlah_sisa', label: 'Jumlah Sisa', render: (value) => <span className="font-semibold text-mediva-text">{Number(value ?? 0)}</span> },
  { key: 'status', label: 'Status', render: (value) => <StatusBadge status={value} /> },
];

export default function KelolaStok() {
  const { user } = useAuth();
  const navigate = useNavigate();

  const [batches, setBatches] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');

  const loadBatches = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await getBatches({ search });
      setBatches(result.items ?? []);
    } catch (err) {
      console.error('Gagal memuat batch:', err);
      setError('Gagal memuat data stok.');
      setBatches([]);
    } finally {
      setLoading(false);
    }
  }, [search]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadBatches();
    }, 300);

    return () => clearTimeout(timer);
  }, [loadBatches]);

  const handleAdjust = (batch) => {
    navigate(`/stok/adjust/${batch.id}`);
  };

  const enriched = useMemo(
    () => batches.map((b) => ({ ...b, status: getBatchStatus(b) })),
    [batches]
  );

  return (
    <div className="space-y-6">
      <PageHeader title="Kelola Stok" subtitle="Manajemen batch stok obat" role={user?.role} />

      {error && (
        <div className="flex items-center gap-2 rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-800">
          <ExclamationTriangleIcon className="h-5 w-5 shrink-0 text-yellow-600" aria-hidden="true" />
          <span>{error}</span>
        </div>
      )}

      <div className="flex flex-wrap items-center justify-between gap-4">
        <SearchInput value={search} onChange={setSearch} placeholder="Telusuri batch atau obat" className="w-full sm:w-80 lg:w-1/3" />
        <Button onClick={() => navigate('/stok/tambah')}>Tambah Batch</Button>
      </div>

      <DataTable
        columns={columns}
        data={enriched}
        loading={loading}
        onEdit={handleAdjust}
        emptyMessage="Tidak ada data batch."
      />
    </div>
  );
}
