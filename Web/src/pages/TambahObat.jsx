import { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { useToast } from '../hooks/useToast';
import { PageHeader } from '../components/PageHeader';
import { Button } from '../components/Button';
import { MedicinePhotoField } from '../components/MedicinePhotoField';
import { getKategoris } from '../services/kategoriService';
import { createObat } from '../services/medicineService';
import { extractApiError } from '../utils/errorHelper';
import { validateImageFile } from '../utils/urlHelper';

const MAX_HARGA = 99999999;
const MAX_STOK_MINIMUM = 1000000;

const EMPTY_FORM = {
  nama: '',
  kategori_id: '',
  harga: '',
  jenis: 'biasa',
  stok_minimum: '0',
  deskripsi: '',
};

const formatRupiah = (value) =>
  new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number(value) || 0);

export default function TambahObat() {
  const { user } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();

  const [form, setForm] = useState(EMPTY_FORM);
  const [fotoFile, setFotoFile] = useState(null);
  const [kategoris, setKategoris] = useState([]);
  const [loading, setLoading] = useState(false);
  const [fieldErrors, setFieldErrors] = useState({});

  useEffect(() => {
    const loadKategoris = async () => {
      try {
        const data = await getKategoris();
        setKategoris(data);
      } catch (err) {
        console.error('Gagal memuat kategori:', err);
      }
    };
    loadKategoris();
  }, []);

  const handleChange = (e) => {
    const { name, value } = e.target;
    let nextValue = value;

    if (name === 'harga') {
      nextValue = value.replace(/\D/g, '').slice(0, 8);
    } else if (name === 'stok_minimum') {
      nextValue = value.replace(/\D/g, '').slice(0, 7);
    }

    setForm((prev) => ({ ...prev, [name]: nextValue }));
    if (fieldErrors[name]) {
      setFieldErrors((prev) => ({ ...prev, [name]: '' }));
    }
  };

  const validateForm = () => {
    const errors = {};

    if (!form.nama.trim()) {
      errors.nama = 'Nama obat wajib diisi.';
    } else if (form.nama.trim().length > 150) {
      errors.nama = 'Nama obat maksimal 150 karakter.';
    }

    if (!form.kategori_id) {
      errors.kategori_id = 'Kategori wajib dipilih.';
    }

    const harga = Number(form.harga);
    if (!form.harga || !Number.isInteger(harga) || harga < 1) {
      errors.harga = 'Harga wajib diisi dengan bilangan bulat minimal Rp 1.';
    } else if (harga > MAX_HARGA) {
      errors.harga = 'Harga maksimal Rp 99.999.999.';
    }

    const stokMinimum = form.stok_minimum === '' ? 0 : Number(form.stok_minimum);
    if (!Number.isInteger(stokMinimum) || stokMinimum < 0) {
      errors.stok_minimum = 'Stok minimum tidak boleh negatif.';
    } else if (stokMinimum > MAX_STOK_MINIMUM) {
      errors.stok_minimum = 'Stok minimum maksimal 1.000.000.';
    }

    if (fotoFile) {
      const fileError = validateImageFile(fotoFile);
      if (fileError) {
        errors.foto = fileError;
      }
    }

    return errors;
  };

  const handleSubmit = async (e) => {
    e.preventDefault();

    const errors = validateForm();
    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors);
      toast.warning(Object.values(errors)[0]);
      return;
    }

    setFieldErrors({});
    setLoading(true);
    try {
      await createObat({
        kategori_id: Number(form.kategori_id),
        nama: form.nama.trim(),
        deskripsi: form.deskripsi || null,
        harga: Number(form.harga),
        jenis: form.jenis,
        stok_minimum: Number(form.stok_minimum || 0),
        foto: fotoFile || undefined,
        is_active: true,
      });
      toast.success(`Obat ${form.nama.trim()} berhasil ditambahkan.`);
      navigate('/obat');
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal menyimpan obat. Periksa kembali data input Anda.');
      toast.error(parsed.message);
      setFieldErrors(parsed.fieldErrors);
    } finally {
      setLoading(false);
    }
  };

  const inputClass = (field) =>
    `w-full rounded-lg border px-3 py-2 text-sm focus:outline-none focus:ring-1 ${
      fieldErrors[field]
        ? 'border-red-400 bg-red-50/30 focus:border-red-500 focus:ring-red-200'
        : 'border-gray-200 focus:border-mediva-primary focus:ring-mediva-primary/30'
    }`;

  return (
    <div className="space-y-6">
      <PageHeader title="Tambah Obat" role={user?.role} />

      <div className="rounded-xl bg-white p-6 shadow-sm">
        <form onSubmit={handleSubmit} noValidate className="grid grid-cols-1 gap-4 md:grid-cols-2">
          <div>
            <label className="mb-1 block text-xs font-medium text-gray-600">
              Nama Obat <span className="text-red-500">*</span>
            </label>
            <input
              type="text"
              name="nama"
              maxLength={150}
              value={form.nama}
              onChange={handleChange}
              placeholder="Contoh: Paracetamol 500mg"
              className={inputClass('nama')}
            />
            {fieldErrors.nama && <p className="mt-1 text-xs text-red-600">{fieldErrors.nama}</p>}
          </div>

          <div>
            <label className="mb-1 block text-xs font-medium text-gray-600">
              Kategori <span className="text-red-500">*</span>
            </label>
            <select
              name="kategori_id"
              value={form.kategori_id}
              onChange={handleChange}
              className={`${inputClass('kategori_id')} bg-white`}
            >
              <option value="">Pilih kategori</option>
              {kategoris.map((k) => (
                <option key={k.id} value={k.id}>
                  {k.nama}
                </option>
              ))}
            </select>
            {fieldErrors.kategori_id && (
              <p className="mt-1 text-xs text-red-600">{fieldErrors.kategori_id}</p>
            )}
          </div>

          <div>
            <label className="mb-1 block text-xs font-medium text-gray-600">
              Harga (IDR) <span className="text-red-500">*</span>
            </label>
            <input
              type="text"
              inputMode="numeric"
              name="harga"
              maxLength={8}
              value={form.harga}
              onChange={handleChange}
              placeholder="Contoh: 25000"
              className={inputClass('harga')}
            />
            {fieldErrors.harga ? (
              <p className="mt-1 text-xs text-red-600">{fieldErrors.harga}</p>
            ) : (
              <p className="mt-1 text-xs text-gray-500">
                Bilangan bulat tanpa koma, maks. Rp 99.999.999
                {form.harga ? ` · Preview: ${formatRupiah(form.harga)}` : ''}
              </p>
            )}
          </div>

          <div>
            <label className="mb-1 block text-xs font-medium text-gray-600">Jenis</label>
            <select
              name="jenis"
              value={form.jenis}
              onChange={handleChange}
              className={`${inputClass('jenis')} bg-white`}
            >
              <option value="biasa">Biasa</option>
              <option value="keras">Keras</option>
            </select>
          </div>

          <div>
            <label className="mb-1 block text-xs font-medium text-gray-600">Stok Minimum</label>
            <input
              type="text"
              inputMode="numeric"
              name="stok_minimum"
              maxLength={7}
              value={form.stok_minimum}
              onChange={handleChange}
              placeholder="0"
              className={inputClass('stok_minimum')}
            />
            {fieldErrors.stok_minimum ? (
              <p className="mt-1 text-xs text-red-600">{fieldErrors.stok_minimum}</p>
            ) : (
              <p className="mt-1 text-xs text-gray-500">Bilangan bulat 0 s/d 1.000.000</p>
            )}
          </div>

          <MedicinePhotoField
            file={fotoFile}
            onChange={setFotoFile}
            error={fieldErrors.foto}
            onError={(msg) => setFieldErrors((prev) => ({ ...prev, foto: msg }))}
            isEdit={false}
          />

          <div className="md:col-span-2">
            <label className="mb-1 block text-xs font-medium text-gray-600">Deskripsi</label>
            <textarea
              name="deskripsi"
              value={form.deskripsi}
              onChange={handleChange}
              rows={3}
              className={inputClass('deskripsi')}
            />
          </div>

          <div className="flex justify-end gap-3 md:col-span-2">
            <button
              type="button"
              onClick={() => navigate('/obat')}
              className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-50"
            >
              Batal
            </button>
            <Button type="submit" loading={loading}>
              Simpan
            </Button>
          </div>
        </form>
      </div>
    </div>
  );
}
