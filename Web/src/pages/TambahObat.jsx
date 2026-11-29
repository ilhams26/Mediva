import { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Panel } from '../components/Panel';
import { Button } from '../components/Button';
import { Alert } from '../components/Alert';
import {
  FormField,
  TextInput,
  SelectInput,
  TextareaInput,
} from '../components/FormField';
import { getKategoris } from '../services/kategoriService';
import { createObat } from '../services/medicineService';

const EMPTY_FORM = {
  nama: '',
  kategori_id: '',
  harga: '',
  jenis: 'biasa',
  stok_minimum: '0',
  deskripsi: '',
  foto: '',
};

export default function TambahObat() {
  const { user } = useAuth();
  const navigate = useNavigate();

  const [form, setForm] = useState(EMPTY_FORM);
  const [kategoris, setKategoris] = useState([]);
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    const loadKategoris = async () => {
      try {
        const data = await getKategoris();
        setKategoris(data ?? []);
      } catch (err) {
        console.error('Gagal memuat kategori:', err);
      }
    };
    loadKategoris();
  }, []);

  const handleChange = (e) => {
    setForm((prev) => ({ ...prev, [e.target.name]: e.target.value }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');

    if (!form.nama.trim()) {
      setError('Nama obat wajib diisi.');
      return;
    }
    if (!form.kategori_id) {
      setError('Kategori wajib dipilih.');
      return;
    }
    const harga = Number(form.harga);
    if (!harga || harga <= 0) {
      setError('Harga wajib diisi dan harus lebih dari 0.');
      return;
    }

    setLoading(true);
    try {
      await createObat({
        kategori_id: Number(form.kategori_id),
        nama: form.nama.trim(),
        deskripsi: form.deskripsi.trim() || null,
        harga,
        jenis: form.jenis,
        stok_minimum: Number(form.stok_minimum || 0),
        foto: form.foto.trim() || null,
        is_active: true,
      });
      navigate('/obat');
    } catch (err) {
      const validationErrors = err?.response?.data?.errors;
      const firstValidationError = validationErrors
        ? Object.values(validationErrors).flat()[0]
        : null;
      const message =
        firstValidationError ??
        err?.response?.data?.message ??
        'Gagal menyimpan obat. Coba lagi.';
      setError(typeof message === 'object' ? JSON.stringify(message) : message);
    } finally {
      setLoading(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader
        backTo="/obat"
        backLabel="Kembali ke Kelola Obat"
        title="Tambah Obat"
        subtitle="Tambahkan produk obat baru ke katalog Mediva"
        role={user?.role}
      />

      <Panel
        title="Informasi Produk Obat"
        subtitle="Stok aktual dikelola terpisah melalui menu Kelola Stok (batch & FEFO)"
      >
        {error && (
          <Alert variant="error" className="mb-5" onDismiss={() => setError('')}>
            {error}
          </Alert>
        )}

        <form onSubmit={handleSubmit} className="grid grid-cols-1 gap-5 md:grid-cols-2">
          <FormField label="Nama Obat" htmlFor="obat-nama" required>
            <TextInput
              id="obat-nama"
              type="text"
              name="nama"
              value={form.nama}
              onChange={handleChange}
              placeholder="Contoh: Paracetamol 500mg"
              autoFocus
            />
          </FormField>

          <FormField label="Kategori" htmlFor="obat-kategori" required>
            <SelectInput
              id="obat-kategori"
              name="kategori_id"
              value={form.kategori_id}
              onChange={handleChange}
            >
              <option value="">Pilih kategori</option>
              {kategoris.map((k) => (
                <option key={k.id} value={k.id}>
                  {k.nama}
                </option>
              ))}
            </SelectInput>
          </FormField>

          <FormField label="Harga (IDR)" htmlFor="obat-harga" required>
            <TextInput
              id="obat-harga"
              type="number"
              name="harga"
              min="1"
              step="1"
              value={form.harga}
              onChange={handleChange}
              placeholder="Contoh: 15000"
            />
          </FormField>

          <FormField
            label="Jenis Obat"
            htmlFor="obat-jenis"
            helperText="Obat keras memerlukan resep dokter saat pembelian mobile."
          >
            <SelectInput
              id="obat-jenis"
              name="jenis"
              value={form.jenis}
              onChange={handleChange}
            >
              <option value="biasa">Obat Biasa</option>
              <option value="keras">Obat Keras</option>
            </SelectInput>
          </FormField>

          <FormField
            label="Stok Minimum"
            htmlFor="obat-stok-min"
            helperText="Ambang batas peringatan status stok Menipis."
          >
            <TextInput
              id="obat-stok-min"
              type="number"
              name="stok_minimum"
              min="0"
              value={form.stok_minimum}
              onChange={handleChange}
            />
          </FormField>

          <FormField
            label="URL Foto Produk (Opsional)"
            htmlFor="obat-foto"
            helperText="Tautan gambar produk apabila tersedia."
          >
            <TextInput
              id="obat-foto"
              type="text"
              name="foto"
              value={form.foto}
              onChange={handleChange}
              placeholder="https://..."
            />
          </FormField>

          <FormField
            label="Deskripsi"
            htmlFor="obat-deskripsi"
            className="md:col-span-2"
          >
            <TextareaInput
              id="obat-deskripsi"
              name="deskripsi"
              value={form.deskripsi}
              onChange={handleChange}
              rows={4}
              placeholder="Keterangan singkat komposisi, indikasi umum, atau aturan pakai..."
            />
          </FormField>

          <div className="flex flex-wrap items-center justify-end gap-3 border-t border-mediva-border-soft pt-5 md:col-span-2">
            <Button
              variant="secondary"
              onClick={() => navigate('/obat')}
              disabled={loading}
            >
              Batal
            </Button>
            <Button type="submit" loading={loading}>
              Simpan Obat
            </Button>
          </div>
        </form>
      </Panel>
    </div>
  );
}
