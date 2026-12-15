import { useState, useEffect } from 'react';
import { useNavigate } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { useToast } from '../hooks/useToast';
import { PageHeader } from '../components/PageHeader';
import { Button } from '../components/Button';
import { getObats } from '../services/medicineService';
import { createBatch } from '../services/batchService';
import { extractApiError } from '../utils/errorHelper';

const MAX_JUMLAH_STOK = 1000000;

export default function TambahBatch() {
    const { user } = useAuth();
    const toast = useToast();
    const navigate = useNavigate();

    const [obats, setObats] = useState([]);
<<<<<<< HEAD
    const [form, setForm] = useState({ obat_id: '', batch_number: '', expired_date: '', jumlah_awal: '1' });
=======
    const [form, setForm] = useState({ obat_id: '', batch_number: '', expired_date: '', jumlah_awal: '' });
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
    const [loading, setLoading] = useState(false);
    const [fieldErrors, setFieldErrors] = useState({});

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
        const { name, value } = e.target;
        const nextValue = name === 'jumlah_awal' ? value.replace(/\D/g, '').slice(0, 7) : value;
        setForm((prev) => ({ ...prev, [name]: nextValue }));
        if (fieldErrors[name]) {
            setFieldErrors((prev) => ({ ...prev, [name]: '' }));
        }
    };

    const handleSubmit = async (e) => {
        e.preventDefault();

        const errors = {};
        if (!form.obat_id) errors.obat_id = 'Obat wajib dipilih.';
        if (!form.batch_number?.trim()) errors.batch_number = 'Nomor batch wajib diisi.';
        if (!form.expired_date) errors.expired_date = 'Tanggal kedaluwarsa wajib diisi.';

        const jumlahAwal = Number(form.jumlah_awal);
        if (!form.jumlah_awal || !Number.isInteger(jumlahAwal) || jumlahAwal < 1) {
            errors.jumlah_awal = 'Jumlah awal harus bilangan bulat minimal 1.';
        } else if (jumlahAwal > MAX_JUMLAH_STOK) {
            errors.jumlah_awal = 'Jumlah awal maksimal 1.000.000.';
        }

        if (Object.keys(errors).length > 0) {
            setFieldErrors(errors);
            toast.warning(Object.values(errors)[0]);
            return;
        }

        setFieldErrors({});
        setLoading(true);
        try {
            await createBatch({
                obat_id: Number(form.obat_id),
                batch_number: form.batch_number.trim(),
                expired_date: form.expired_date,
                jumlah_awal: jumlahAwal,
            });
            toast.success(`Batch ${form.batch_number.trim()} berhasil ditambahkan.`);
            navigate('/stok');
        } catch (err) {
            const parsed = extractApiError(err, 'Gagal menyimpan batch. Coba lagi.');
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
            <PageHeader title="Tambah Batch" role={user?.role} />

            <div className="rounded-xl bg-white p-6 shadow-sm">
                <form onSubmit={handleSubmit} noValidate className="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <label className="mb-1 block text-xs font-medium text-gray-600">Obat <span className="text-red-500">*</span></label>
                        <select name="obat_id" value={form.obat_id} onChange={handleChange} className={`${inputClass('obat_id')} bg-white`}>
                            <option value="">Pilih obat</option>
                            {obats.map((o) => (
                                <option key={o.id} value={o.id}>{o.nama}</option>
                            ))}
                        </select>
                        {fieldErrors.obat_id && <p className="mt-1 text-xs text-red-600">{fieldErrors.obat_id}</p>}
                    </div>

                    <div>
                        <label className="mb-1 block text-xs font-medium text-gray-600">Nomor Batch <span className="text-red-500">*</span></label>
<<<<<<< HEAD
                        <input type="text" name="batch_number" value={form.batch_number} onChange={handleChange} placeholder="Contoh: BATCH-001" className={inputClass('batch_number')} />
=======
                        <input type="text" name="batch_number" maxLength={100} value={form.batch_number} onChange={handleChange} placeholder="Contoh: BATCH-001" className={inputClass('batch_number')} />
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
                        {fieldErrors.batch_number && <p className="mt-1 text-xs text-red-600">{fieldErrors.batch_number}</p>}
                    </div>

                    <div>
                        <label className="mb-1 block text-xs font-medium text-gray-600">Tanggal Kedaluwarsa <span className="text-red-500">*</span></label>
                        <input type="date" name="expired_date" value={form.expired_date} onChange={handleChange} className={inputClass('expired_date')} />
                        {fieldErrors.expired_date && <p className="mt-1 text-xs text-red-600">{fieldErrors.expired_date}</p>}
                    </div>

<<<<<<< HEAD
=======
                    <div>
                        <label className="mb-1 block text-xs font-medium text-gray-600">Jumlah Stok Awal <span className="text-red-500">*</span></label>
                        <input
                            type="text"
                            name="jumlah_awal"
                            inputMode="numeric"
                            maxLength={7}
                            value={form.jumlah_awal}
                            onChange={handleChange}
                            placeholder="Contoh: 100"
                            className={inputClass('jumlah_awal')}
                        />
                        {fieldErrors.jumlah_awal ? (
                            <p className="mt-1 text-xs text-red-600">{fieldErrors.jumlah_awal}</p>
                        ) : (
                            <p className="mt-1 text-xs text-gray-400">Minimal 1, maksimal 1.000.000 unit.</p>
                        )}
                    </div>

>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
                    <div className="flex justify-end gap-3 md:col-span-2">
                        <button type="button" onClick={() => navigate('/stok')} className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-50">Batal</button>
                        <Button type="submit" loading={loading}>Simpan</Button>
                    </div>
                </form>
            </div>
        </div>
    );
}
