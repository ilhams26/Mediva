import { useState, useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { useToast } from '../hooks/useToast';
import { PageHeader } from '../components/PageHeader';
import { Button } from '../components/Button';
import { FormSkeleton } from '../components/Skeleton';
import { getBatchById, adjustBatch } from '../services/batchService';
import { extractApiError } from '../utils/errorHelper';

const MAX_JUMLAH_STOK = 1000000;

const ADJUSTMENT_REASONS = [
  'Koreksi kesalahan input / Stok opname',
  'Barang rusak / kemasan bocor',
  'Barang kedaluwarsa (expired)',
  'Retur ke supplier',
  'Penambahan koreksi stok',
  'Lainnya',
];

export default function AdjustStok() {
  const { user } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();
  const { id } = useParams();

  const [batch, setBatch] = useState(null);
  const [jumlahSisa, setJumlahSisa] = useState('0');
  const [alasan, setAlasan] = useState(ADJUSTMENT_REASONS[0]);
  const [catatan, setCatatan] = useState('');
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [fieldError, setFieldError] = useState('');

  useEffect(() => {
    const loadBatch = async () => {
      try {
        const data = await getBatchById(id);
        setBatch(data);
        setJumlahSisa(String(data?.jumlah_sisa ?? 0));
      } catch (err) {
        console.error('Gagal memuat batch:', err);
        const parsed = extractApiError(err, 'Gagal memuat data batch.');
        toast.error(parsed.message);
      } finally {
        setLoading(false);
      }
    };
    loadBatch();
  }, [id, toast]);

  const handleChange = (e) => {
    const nextValue = e.target.value.replace(/\D/g, '').slice(0, 7);
    setJumlahSisa(nextValue);
    if (fieldError) setFieldError('');
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setFieldError('');

    if (jumlahSisa === '') {
      setFieldError('Jumlah sisa wajib diisi.');
      return;
    }

    const nilai = Number(jumlahSisa);
    if (!Number.isInteger(nilai) || nilai < 0) {
      setFieldError('Jumlah stok harus bilangan bulat dan tidak boleh negatif.');
      return;
    }
    if (nilai > MAX_JUMLAH_STOK) {
      setFieldError('Jumlah stok maksimal 1.000.000.');
      return;
    }
    if (alasan === 'Lainnya' && !catatan.trim()) {
      setFieldError('Tuliskan catatan alasan penyesuaian.');
      return;
    }

    const keterangan =
      alasan === 'Lainnya'
        ? catatan.trim()
        : catatan.trim()
          ? `${alasan} — ${catatan.trim()}`
          : alasan;

    setSaving(true);
    try {
      await adjustBatch(id, { jumlah_sisa: nilai, keterangan });
      toast.success('Stok batch berhasil disesuaikan.');
      navigate('/stok');
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal menyesuaikan stok. Coba lagi.');
      if (parsed.fieldErrors.jumlah_sisa) {
        setFieldError(parsed.fieldErrors.jumlah_sisa);
      }
      toast.error(parsed.message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader title="Adjust Stok" role={user?.role} />

      <div className="rounded-xl bg-white p-6 shadow-sm">
        {loading ? (
          <FormSkeleton fields={2} />
        ) : (
          <form onSubmit={handleSubmit} noValidate className="space-y-4">
            {batch && (
              <div className="rounded-lg bg-gray-50 p-4 text-sm text-gray-600">
                <div>
                  Batch: <strong>{batch.batch_number}</strong>
                </div>
                <div>
                  Obat:{' '}
                  <strong>
                    {typeof batch.obat === 'object' ? batch.obat?.nama : batch.obat_nama}
                  </strong>
                </div>
                <div>
                  Jumlah awal: <strong>{batch.jumlah_awal}</strong>
                </div>
                <div>
                  Jumlah sisa saat ini: <strong>{batch.jumlah_sisa}</strong>
                </div>
              </div>
            )}

            <div>
              <label className="mb-1 block text-xs font-medium text-gray-600">
                Jumlah Sisa Baru <span className="text-red-500">*</span>
              </label>
              <input
                type="text"
                inputMode="numeric"
                maxLength={7}
                value={jumlahSisa}
                onChange={handleChange}
                className={`w-full rounded-lg border px-3 py-2 text-sm focus:outline-none focus:ring-1 ${
                  fieldError
                    ? 'border-red-400 bg-red-50/30 focus:border-red-500 focus:ring-red-200'
                    : 'border-gray-200 focus:border-mediva-primary focus:ring-mediva-primary/30'
                }`}
              />
              {fieldError ? (
                <p className="mt-1 text-xs text-red-600">{fieldError}</p>
              ) : (
                <p className="mt-1 text-xs text-gray-500">Bilangan bulat 0 s/d 1.000.000</p>
              )}
            </div>

            <div>
              <label className="mb-1 block text-xs font-medium text-gray-600">
                Alasan Penyesuaian
              </label>
              <select
                value={alasan}
                onChange={(e) => setAlasan(e.target.value)}
                className="w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm focus:border-mediva-primary focus:outline-none focus:ring-1 focus:ring-mediva-primary/30"
              >
                {ADJUSTMENT_REASONS.map((opt) => (
                  <option key={opt} value={opt}>
                    {opt}
                  </option>
                ))}
              </select>
            </div>

            <div>
              <label className="mb-1 block text-xs font-medium text-gray-600">
                Catatan Tambahan {alasan === 'Lainnya' && <span className="text-red-500">*</span>}
              </label>
              <textarea
                rows={2}
                maxLength={180}
                value={catatan}
                onChange={(e) => setCatatan(e.target.value)}
                placeholder="Contoh: 3 strip kemasan rusak"
                className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm focus:border-mediva-primary focus:outline-none focus:ring-1 focus:ring-mediva-primary/30"
              />
            </div>

            <div className="flex justify-end gap-3">
              <button
                type="button"
                onClick={() => navigate('/stok')}
                className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-50"
              >
                Batal
              </button>
              <Button type="submit" loading={saving}>
                Simpan
              </Button>
            </div>
          </form>
        )}
      </div>
    </div>
  );
}
