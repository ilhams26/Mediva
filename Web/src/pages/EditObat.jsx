import { useState, useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Panel } from '../components/Panel';
import { Button } from '../components/Button';
import { Alert } from '../components/Alert';
import { LoadingSpinner } from '../components/LoadingSpinner';
import {
  FormField,
  TextInput,
  SelectInput,
  TextareaInput,
  CheckboxField,
} from '../components/FormField';
import { getKategoris } from '../services/kategoriService';
import { getObatById, updateObat } from '../services/medicineService';

export default function EditObat() {
  const { user } = useAuth();
  const navigate = useNavigate();
  const { id } = useParams();

  const [form, setForm] = useState({
    nama: '',
    kategori_id: '',
    harga: '',
    jenis: 'biasa',
    stok_minimum: '0',
    deskripsi: '',
    foto: '',
    is_active: true,
  });
  const [kategoris, setKategoris] = useState([]);
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState('');

  useEffect(() => {
    let active = true;
    const loadData = async () => {
      try {
        const [obat, kategoriList] = await Promise.all([
          getObatById(id),
          getKategoris(),
        ]);
        if (!active) return;

        setKategoris(kategoriList ?? []);
        setForm({
          nama: obat?.nama ?? '',
          kategori_id: obat?.kategori?.id ? String(obat.kategori.id) : '',
          harga: obat?.harga ? String(Number(obat.harga)) : '',
          jenis: obat?.jenis ?? 'biasa',
          stok_minimum:
            obat?.stok_minimum !== undefined && obat?.stok_minimum !== null
              ? String(obat.stok_minimum)
              : '0',
          deskripsi: obat?.deskripsi ?? '',
          foto: obat?.foto ?? '',
          is_active: obat?.is_active ?? true,
        });
      } catch (err) {
        console.error('Gagal memuat obat:', err);
        if (active) {
          setError('Gagal memuat data obat. Pastikan data tersedia.');
        }
      } finally {
        if (active) {
          setLoading(false);
        }
      }
    };
    loadData();

    return () => {
      active = false;
    };
  }, [id]);

  const handleChange = (e) => {
    const { name, value, type, checked } = e.target;
    setForm((prev) => ({
      ...prev,
      [name]: type === 'checkbox' ? checked : value,
    }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setError('');

    if (!form.nama.trim()) {
      setError('Nama obat wajib diisi.');
      return;
    }
    const harga = Number(form.harga);
    if (!harga || harga <= 0) {
      setError('Harga wajib diisi dan harus lebih dari 0.');
      return;
    }

    setSaving(true);
    try {
      await updateObat(id, {
        nama: form.nama.trim(),
        kategori_id: form.kategori_id ? Number(form.kategori_id) : undefined,
        harga,
        jenis: form.jenis,
        stok_minimum: Number(form.stok_minimum || 0),
        deskripsi: form.deskripsi.trim() || null,
        foto: form.foto.trim() || null,
        is_active: form.is_active,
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
        'Gagal memperbarui obat. Coba lagi.';
      setError(typeof message === 'object' ? JSON.stringify(message) : message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader
        backTo="/obat"
        backLabel="Kembali ke Kelola Obat"
        title="Edit Obat"
        subtitle={`Memperbarui informasi produk obat #${id}`}
        role={user?.role}
      />

      <Panel title="Detail Produk Obat">
        {loading ? (
          <div className="flex flex-col items-center justify-center gap-3 py-14 text-sm text-mediva-muted">
            <LoadingSpinner size="lg" className="text-mediva-primary" />
            <span>Memuat data obat...</span>
          </div>
        ) : (
          <>
            {error && (
              <Alert variant="error" className="mb-5" onDismiss={() => setError('')}>
                {error}
              </Alert>
            )}

            <form onSubmit={handleSubmit} className="grid grid-cols-1 gap-5 md:grid-cols-2">
              <FormField label="Nama Obat" htmlFor="edit-obat-nama" required>
                <TextInput
                  id="edit-obat-nama"
                  type="text"
                  name="nama"
                  value={form.nama}
                  onChange={handleChange}
                />
              </FormField>

              <FormField label="Kategori" htmlFor="edit-obat-kategori">
                <SelectInput
                  id="edit-obat-kategori"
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

              <FormField label="Harga (IDR)" htmlFor="edit-obat-harga" required>
                <TextInput
                  id="edit-obat-harga"
                  type="number"
                  name="harga"
                  min="1"
                  step="1"
                  value={form.harga}
                  onChange={handleChange}
                />
              </FormField>

              <FormField label="Jenis Obat" htmlFor="edit-obat-jenis">
                <SelectInput
                  id="edit-obat-jenis"
                  name="jenis"
                  value={form.jenis}
                  onChange={handleChange}
                >
                  <option value="biasa">Obat Biasa</option>
                  <option value="keras">Obat Keras</option>
                </SelectInput>
              </FormField>

              <FormField label="Stok Minimum" htmlFor="edit-obat-stok-min">
                <TextInput
                  id="edit-obat-stok-min"
                  type="number"
                  name="stok_minimum"
                  min="0"
                  value={form.stok_minimum}
                  onChange={handleChange}
                />
              </FormField>

              <FormField label="URL Foto Produk (Opsional)" htmlFor="edit-obat-foto">
                <TextInput
                  id="edit-obat-foto"
                  type="text"
                  name="foto"
                  value={form.foto}
                  onChange={handleChange}
                  placeholder="https://..."
                />
              </FormField>

              <FormField label="Status Katalog" className="md:col-span-2">
                <CheckboxField
                  name="is_active"
                  checked={form.is_active}
                  onChange={handleChange}
                  label="Obat aktif di katalog"
                  description="Jika dinonaktifkan, obat tidak tampil di katalog pembeli tetapi riwayat transaksi tetap tersimpan."
                />
              </FormField>

              <FormField
                label="Deskripsi"
                htmlFor="edit-obat-deskripsi"
                className="md:col-span-2"
              >
                <TextareaInput
                  id="edit-obat-deskripsi"
                  name="deskripsi"
                  rows={4}
                  value={form.deskripsi}
                  onChange={handleChange}
                />
              </FormField>

              <div className="flex flex-wrap items-center justify-end gap-3 border-t border-mediva-border-soft pt-5 md:col-span-2">
                <Button
                  variant="secondary"
                  onClick={() => navigate('/obat')}
                  disabled={saving}
                >
                  Batal
                </Button>
                <Button type="submit" loading={saving}>
                  Simpan Perubahan
                </Button>
              </div>
            </form>
          </>
        )}
      </Panel>
    </div>
  );
}
