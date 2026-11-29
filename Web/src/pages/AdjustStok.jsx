import { useState, useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Panel } from '../components/Panel';
import { Button } from '../components/Button';
import { Alert } from '../components/Alert';
import { StatusBadge } from '../components/StatusBadge';
import { LoadingSpinner } from '../components/LoadingSpinner';
import { FormField, TextInput } from '../components/FormField';
import { getBatchById, adjustBatch } from '../services/batchService';
import { formatDate, getBatchStockStatus } from '../utils/format';

export default function AdjustStok() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const { id } = useParams();

  const [batch, setBatch] = useState(null);
  const [jumlahSisa, setJumlahSisa] = useState('0');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    const loadBatch = async () => {
      try {
        const data = await getBatchById(id);
        if (!active) return;
        setBatch(data);
        setJumlahSisa(String(data?.jumlah_sisa ?? 0));
      } catch (err) {
        console.error('Gagal memuat batch:', err);
        if (active) {
          setError('Gagal memuat data batch.');
        }
      } finally {
        if (active) {
          setLoading(false);
        }
      }
    };
    loadBatch();

    return () => {
      active = false;
    };
  }, [id]);

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');

    const nilai = Number(jumlahSisa);
    if (Number.isNaN(nilai) || nilai < 0) {
      setError('Jumlah stok tidak boleh negatif.');
      return;
    }

    setSaving(true);
    try {
      await adjustBatch(id, { jumlah_sisa: nilai });
      navigate('/stok');
    } catch (err) {
      const validationErrors = err?.response?.data?.errors;
      const firstValidationError = validationErrors
        ? Object.values(validationErrors).flat()[0]
        : null;
      const message =
        firstValidationError ??
        err?.response?.data?.message ??
        'Gagal menyesuaikan stok. Coba lagi.';
      setError(typeof message === 'object' ? JSON.stringify(message) : message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader
        backTo="/stok"
        backLabel="Kembali ke Kelola Stok"
        title="Penyesuaian Stok Batch"
        subtitle={`Menyesuaikan jumlah stok tersisa untuk batch #${id}`}
        role={user?.role}
      />

      <Panel
        title="Form Penyesuaian Stok"
        subtitle="Pastikan jumlah stok baru sesuai hasil pemeriksaan fisik di apotek"
      >
        {loading ? (
          <div className="flex flex-col items-center justify-center gap-3 py-14 text-sm text-mediva-muted">
            <LoadingSpinner size="lg" className="text-mediva-primary" />
            <span>Memuat detail batch...</span>
          </div>
        ) : (
          <>
            {error && (
              <Alert variant="error" className="mb-5" onDismiss={() => setError('')}>
                {error}
              </Alert>
            )}

            <form onSubmit={handleSubmit} className="space-y-6">
              {batch && (
                <div className="grid grid-cols-1 gap-4 rounded-mediva-md border border-mediva-border-soft bg-mediva-page/50 p-4 sm:grid-cols-2 lg:grid-cols-4">
                  <div>
                    <div className="text-[11px] font-semibold uppercase tracking-wide text-mediva-muted">
                      Nomor Batch
                    </div>
                    <div className="mt-1 font-mono text-sm font-bold text-mediva-primary">
                      {batch.batch_number}
                    </div>
                  </div>
                  <div>
                    <div className="text-[11px] font-semibold uppercase tracking-wide text-mediva-muted">
                      Nama Obat
                    </div>
                    <div className="mt-1 text-sm font-semibold text-mediva-text">
                      {typeof batch.obat === 'object'
                        ? batch.obat?.nama
                        : batch.obat_nama || '-'}
                    </div>
                  </div>
                  <div>
                    <div className="text-[11px] font-semibold uppercase tracking-wide text-mediva-muted">
                      Kedaluwarsa
                    </div>
                    <div className="mt-1 text-sm font-semibold text-mediva-text">
                      {formatDate(batch.expired_date)}
                    </div>
                  </div>
                  <div>
                    <div className="text-[11px] font-semibold uppercase tracking-wide text-mediva-muted">
                      Stok Saat Ini / Awal
                    </div>
                    <div className="mt-1 flex items-center gap-2">
                      <span className="text-sm font-bold text-mediva-text">
                        {batch.jumlah_sisa} / {batch.jumlah_awal}
                      </span>
                      <StatusBadge status={getBatchStockStatus(batch)} />
                    </div>
                  </div>
                </div>
              )}

              <FormField
                label="Jumlah Sisa Baru"
                htmlFor="adjust-jumlah-sisa"
                required
                helperText="Masukkan angka 0 atau lebih. Perubahan akan dicatat pada riwayat pergerakan stok."
                className="max-w-md"
              >
                <TextInput
                  id="adjust-jumlah-sisa"
                  type="number"
                  min="0"
                  value={jumlahSisa}
                  onChange={(e) => setJumlahSisa(e.target.value)}
                />
              </FormField>

              <div className="flex flex-wrap items-center justify-end gap-3 border-t border-mediva-border-soft pt-5">
                <Button
                  variant="secondary"
                  onClick={() => navigate('/stok')}
                  disabled={saving}
                >
                  Batal
                </Button>
                <Button type="submit" loading={saving}>
                  Simpan Penyesuaian
                </Button>
              </div>
            </form>
          </>
        )}
      </Panel>
    </div>
  );
}
