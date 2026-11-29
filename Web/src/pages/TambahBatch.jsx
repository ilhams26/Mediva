import { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Panel } from '../components/Panel';
import { Button } from '../components/Button';
import { Alert } from '../components/Alert';
import { FormField, TextInput, SelectInput } from '../components/FormField';
import { getObats } from '../services/medicineService';
import { createBatch } from '../services/batchService';

export default function TambahBatch() {
  const { user } = useAuth();
  const navigate = useNavigate();

  const [obats, setObats] = useState([]);
  const [form, setForm] = useState({
    obat_id: '',
    batch_number: '',
    expired_date: '',
    jumlah_awal: '1',
  });
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    const loadObats = async () => {
      try {
        const result = await getObats({ per_page: 100 });
        setObats(result.items ?? []);
      } catch (err) {
        console.error('Gagal memuat obat:', err);
      }
    };
    loadObats();
  }, []);

  const handleChange = (e) => {
    setForm((prev) => ({ ...prev, [e.target.name]: e.target.value }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');

    if (!form.obat_id) {
      setError('Obat wajib dipilih.');
      return;
    }
    if (!form.batch_number?.trim()) {
      setError('Nomor batch wajib diisi.');
      return;
    }
    if (!form.expired_date) {
      setError('Tanggal kedaluwarsa wajib diisi.');
      return;
    }
    const jumlahAwal = Number(form.jumlah_awal);
    if (!jumlahAwal || jumlahAwal <= 0) {
      setError('Jumlah awal harus minimal 1.');
      return;
    }

    setLoading(true);
    try {
      await createBatch({
        obat_id: Number(form.obat_id),
        batch_number: form.batch_number.trim(),
        expired_date: form.expired_date,
        jumlah_awal: jumlahAwal,
      });
      navigate('/stok');
    } catch (err) {
      const validationErrors = err?.response?.data?.errors;
      const firstValidationError = validationErrors
        ? Object.values(validationErrors).flat()[0]
        : null;
      const message =
        firstValidationError ??
        err?.response?.data?.message ??
        'Gagal menyimpan batch. Coba lagi.';
      setError(typeof message === 'object' ? JSON.stringify(message) : message);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader
        backTo="/stok"
        backLabel="Kembali ke Kelola Stok"
        title="Tambah Batch"
        subtitle="Catat penerimaan batch stok obat baru untuk pengelolaan FEFO"
        role={user?.role}
      />

      <Panel
        title="Data Batch Baru"
        subtitle="Stok awal akan langsung dicatat sebagai stok masuk pada riwayat pergerakan stok"
      >
        {error && (
          <Alert variant="error" className="mb-5" onDismiss={() => setError('')}>
            {error}
          </Alert>
        )}

        <form onSubmit={handleSubmit} className="grid grid-cols-1 gap-5 md:grid-cols-2">
          <FormField label="Obat" htmlFor="batch-obat" required>
            <SelectInput
              id="batch-obat"
              name="obat_id"
              value={form.obat_id}
              onChange={handleChange}
            >
              <option value="">Pilih obat</option>
              {obats.map((o) => (
                <option key={o.id} value={o.id}>
                  {o.nama}
                </option>
              ))}
            </SelectInput>
          </FormField>

          <FormField label="Nomor Batch" htmlFor="batch-number" required>
            <TextInput
              id="batch-number"
              type="text"
              name="batch_number"
              value={form.batch_number}
              onChange={handleChange}
              placeholder="Contoh: BATCH-2026-001"
            />
          </FormField>

          <FormField label="Tanggal Kedaluwarsa" htmlFor="batch-expired" required>
            <TextInput
              id="batch-expired"
              type="date"
              name="expired_date"
              value={form.expired_date}
              onChange={handleChange}
            />
          </FormField>

          <FormField label="Jumlah Awal" htmlFor="batch-jumlah" required>
            <TextInput
              id="batch-jumlah"
              type="number"
              name="jumlah_awal"
              min="1"
              value={form.jumlah_awal}
              onChange={handleChange}
            />
          </FormField>

          <div className="flex flex-wrap items-center justify-end gap-3 border-t border-mediva-border-soft pt-5 md:col-span-2">
            <Button
              variant="secondary"
              onClick={() => navigate('/stok')}
              disabled={loading}
            >
              Batal
            </Button>
            <Button type="submit" loading={loading}>
              Simpan Batch
            </Button>
          </div>
        </form>
      </Panel>
    </div>
  );
}
