import { useState, useEffect } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Button } from '../components/Button';
import { FormSkeleton } from '../components/Skeleton';
import { getBatchById, adjustBatch } from '../services/batchService';
import { extractApiError } from '../utils/errorHelper';

const MAX_JUMLAH_STOK = 1000000;

export default function AdjustStok() {
    const { user } = useAuth();
    const navigate = useNavigate();
    const { id } = useParams();

    const [batch, setBatch] = useState(null);
    const [jumlahSisa, setJumlahSisa] = useState('0');
    const [loading, setLoading] = useState(true);
    const [saving, setSaving] = useState(false);
    const [error, setError] = useState('');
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
                setError(parsed.message);
            } finally {
                setLoading(false);
            }
        };
        loadBatch();
    }, [id]);

    const handleChange = (e) => {
        const nextValue = e.target.value.replace(/\D/g, '').slice(0, 7);
        setJumlahSisa(nextValue);
        if (fieldError) setFieldError('');
    };

    const handleSubmit = async (e) => {
        e.preventDefault();
        setError('');
        setFieldError('');

        if (jumlahSisa === '') {
            const msg = 'Jumlah sisa wajib diisi.';
            setFieldError(msg);
            setError(msg);
            return;
        }

        const nilai = Number(jumlahSisa);
        if (!Number.isInteger(nilai) || nilai < 0) {
            const msg = 'Jumlah stok harus bilangan bulat dan tidak boleh negatif.';
            setFieldError(msg);
            setError(msg);
            return;
        }
        if (nilai > MAX_JUMLAH_STOK) {
            const msg = 'Jumlah stok maksimal 1.000.000.';
            setFieldError(msg);
            setError(msg);
            return;
        }

        setSaving(true);
        try {
            await adjustBatch(id, { jumlah_sisa: nilai });
            navigate('/stok');
        } catch (err) {
            const parsed = extractApiError(err, 'Gagal menyesuaikan stok. Coba lagi.');
            setError(parsed.message);
            if (parsed.fieldErrors.jumlah_sisa) {
                setFieldError(parsed.fieldErrors.jumlah_sisa);
            }
        } finally {
            setSaving(false);
        }
    };

    return (
        <div className="space-y-6">
            <PageHeader title="Adjust Stok" subtitle={`Menyesuaikan jumlah stok batch #${id}`} role={user?.role} />

            <div className="rounded-xl bg-white p-6 shadow-sm">
                {error && <div className="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700">{error}</div>}

                {loading ? (
                    <FormSkeleton fields={2} />
                ) : (
                    <form onSubmit={handleSubmit} noValidate className="space-y-4">
                        {batch && (
                            <div className="rounded-lg bg-gray-50 p-4 text-sm text-gray-600">
                                <div>Batch: <strong>{batch.batch_number}</strong></div>
                                <div>Obat: <strong>{typeof batch.obat === 'object' ? batch.obat?.nama : batch.obat_nama}</strong></div>
                                <div>Jumlah awal: <strong>{batch.jumlah_awal}</strong></div>
                                <div>Jumlah sisa saat ini: <strong>{batch.jumlah_sisa}</strong></div>
                            </div>
                        )}

                        <div>
                            <label className="mb-1 block text-xs font-medium text-gray-600">Jumlah Sisa Baru <span className="text-red-500">*</span></label>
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

                        <div className="flex justify-end gap-3">
                            <button type="button" onClick={() => navigate('/stok')} className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-50">Batal</button>
                            <Button type="submit" loading={saving}>Simpan</Button>
                        </div>
                    </form>
                )}
            </div>
        </div>
    );
}
