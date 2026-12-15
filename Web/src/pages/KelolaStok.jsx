import { useState, useEffect, useCallback, useMemo } from 'react';
import { useNavigate } from 'react-router-dom';
import {
  ArchiveBoxIcon,
  Cog6ToothIcon,
  PlusIcon,
<<<<<<< HEAD
=======
  TrashIcon,
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
  XMarkIcon,
} from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { useToast } from '../hooks/useToast';
import { PageHeader } from '../components/PageHeader';
import { ModalPortal } from '../components/ModalPortal';
import { SearchInput } from '../components/SearchInput';
import { Button } from '../components/Button';
import { TableSkeletonRows } from '../components/Skeleton';
<<<<<<< HEAD
import { getBatches, adjustBatch } from '../services/batchService';
=======
import { getBatches, adjustBatch, deleteBatch } from '../services/batchService';
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
import { extractApiError } from '../utils/errorHelper';

const MAX_JUMLAH_STOK = 1000000;

const ADJUSTMENT_REASONS = [
  { value: 'Koreksi kesalahan input / Stok opname', label: 'Koreksi kesalahan input / Stok opname' },
  { value: 'Barang rusak / kemasan bocor', label: 'Barang rusak / kemasan bocor' },
  { value: 'Barang kedaluwarsa (expired)', label: 'Barang kedaluwarsa (expired)' },
  { value: 'Retur ke supplier', label: 'Retur ke supplier' },
  { value: 'Penambahan koreksi stok', label: 'Penambahan koreksi stok' },
  { value: 'Lainnya', label: 'Lainnya (tulis catatan)' },
];

const formatDateId = (dateStr) => {
  if (!dateStr) return '-';
  const d = new Date(`${dateStr}T00:00:00`);
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  });
};

const getBatchStatus = (batch) => {
  const sisa = Number(batch?.jumlah_sisa ?? 0);

  if (batch?.expired_date) {
    const today = new Date();
    today.setHours(0, 0, 0, 0);
    const exp = new Date(`${batch.expired_date}T00:00:00`);
    if (!Number.isNaN(exp.getTime())) {
      const diffDays = Math.floor((exp.getTime() - today.getTime()) / (1000 * 60 * 60 * 24));
      if (diffDays < 0) return 'Kedaluwarsa';
      if (sisa > 0 && diffDays < 30) return 'Mendekati Kedaluwarsa';
    }
  }

  if (sisa <= 0) return 'Habis';
  if (sisa <= Number(batch?.jumlah_awal ?? 0) / 2) return 'Menipis';
  return 'Aman';
};

const getBatchSubRowTone = (status) => {
  const key = (status || '').toLowerCase();
  if (key === 'kedaluwarsa' || key === 'habis') return 'bg-[#FEE2E2]/70';
  if (key === 'mendekati kedaluwarsa' || key === 'menipis') return 'bg-[#FEF3C7]/75';
  return 'bg-slate-50/50';
};

export default function KelolaStok() {
  const { user } = useAuth();
  const toast = useToast();
  const navigate = useNavigate();

  const [batches, setBatches] = useState([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');

  // Modal Penyesuaian Batch
  const [adjustingBatch, setAdjustingBatch] = useState(null);
  const [jumlahSisaBaru, setJumlahSisaBaru] = useState('');
  const [alasanSelect, setAlasanSelect] = useState(ADJUSTMENT_REASONS[0].value);
  const [catatanTambahan, setCatatanTambahan] = useState('');
  const [fieldError, setFieldError] = useState('');
  const [saving, setSaving] = useState(false);
<<<<<<< HEAD
=======
  const [deletingBatch, setDeletingBatch] = useState(null);
  const [deleting, setDeleting] = useState(false);
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f

  const loadBatches = useCallback(async () => {
    setLoading(true);
    try {
      const result = await getBatches({ search, per_page: 200 });
      setBatches(result.items ?? []);
    } catch (err) {
      console.error('Gagal memuat batch:', err);
      const parsed = extractApiError(err, 'Gagal memuat data stok. Pastikan server backend berjalan.');
      toast.error(parsed.message);
      setBatches([]);
    } finally {
      setLoading(false);
    }
  }, [search, toast]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadBatches();
    }, 250);
    return () => clearTimeout(timer);
  }, [loadBatches]);

  // Kelompokkan batch berdasarkan obat, urut nama obat A-Z & batch FEFO (expired_date asc)
  const groupedMedicines = useMemo(() => {
    const map = new Map();
    const today = new Date();
    today.setHours(0, 0, 0, 0);

    batches.forEach((batch) => {
      const obatId = batch.obat?.id ?? batch.obat_id ?? `unknown-${batch.id}`;
      const obatNama =
        (typeof batch.obat === 'object' ? batch.obat?.nama : batch.obat) ??
        batch.obat_nama ??
        `Obat #${obatId}`;

      if (!map.has(obatId)) {
        map.set(obatId, {
          obat_id: obatId,
          nama: obatNama,
          total_stok_real: 0,
          total_stok_expired: 0,
          batches: [],
        });
      }

      const group = map.get(obatId);
      const status = getBatchStatus(batch);
      const sisa = Number(batch.jumlah_sisa ?? 0);
      const exp = batch.expired_date ? new Date(`${batch.expired_date}T00:00:00`) : null;
      const isExpired = exp && !Number.isNaN(exp.getTime()) && exp < today;

      if (isExpired) {
        group.total_stok_expired += sisa;
      } else {
        group.total_stok_real += sisa;
      }

      group.batches.push({
        ...batch,
        obat_nama: obatNama,
        status,
      });
    });

    return Array.from(map.values())
      .map((group) => ({
        ...group,
        batches: group.batches.sort((a, b) => {
          const da = a.expired_date || '9999-12-31';
          const db = b.expired_date || '9999-12-31';
          return da.localeCompare(db);
        }),
      }))
      .sort((a, b) => a.nama.localeCompare(b.nama, 'id'));
  }, [batches]);

  const openAdjustModal = (batch) => {
    setAdjustingBatch(batch);
    setJumlahSisaBaru(String(batch.jumlah_sisa ?? 0));
    setAlasanSelect(
      batch.status === 'Kedaluwarsa'
        ? 'Barang kedaluwarsa (expired)'
        : ADJUSTMENT_REASONS[0].value
    );
    setCatatanTambahan('');
    setFieldError('');
  };

  const closeAdjustModal = () => {
    if (saving) return;
    setAdjustingBatch(null);
    setFieldError('');
  };

  const handleAdjustSubmit = async (e) => {
    e.preventDefault();
    if (!adjustingBatch) return;
    setFieldError('');

    if (jumlahSisaBaru === '') {
      setFieldError('Jumlah sisa baru wajib diisi.');
      return;
    }

    const nilai = Number(jumlahSisaBaru);
    if (!Number.isInteger(nilai) || nilai < 0) {
      setFieldError('Jumlah stok harus bilangan bulat dan tidak boleh negatif.');
      return;
    }
    if (nilai > MAX_JUMLAH_STOK) {
      setFieldError('Jumlah stok maksimal 1.000.000.');
      return;
    }

    const finalReason =
      alasanSelect === 'Lainnya'
        ? catatanTambahan.trim()
        : catatanTambahan.trim()
          ? `${alasanSelect} — ${catatanTambahan.trim()}`
          : alasanSelect;

    if (alasanSelect === 'Lainnya' && !catatanTambahan.trim()) {
      setFieldError('Tuliskan catatan alasan penyesuaian.');
      return;
    }

    setSaving(true);
    try {
      await adjustBatch(adjustingBatch.id, {
        jumlah_sisa: nilai,
        keterangan: finalReason || undefined,
      });
      toast.success(
        `Stok batch ${adjustingBatch.batch_number} (${adjustingBatch.obat_nama}) berhasil disesuaikan menjadi ${nilai}.`
      );
      setAdjustingBatch(null);
      await loadBatches();
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal menyesuaikan stok batch. Coba lagi.');
      setFieldError(parsed.fieldErrors.jumlah_sisa || parsed.fieldErrors.keterangan || '');
      toast.error(parsed.message);
    } finally {
      setSaving(false);
    }
  };

<<<<<<< HEAD
=======
  const handleDeleteBatch = async () => {
    if (!deletingBatch || deleting) return;
    setDeleting(true);
    try {
      await deleteBatch(deletingBatch.id);
      toast.success(`Batch ${deletingBatch.batch_number} berhasil dihapus.`);
      setDeletingBatch(null);
      setAdjustingBatch(null);
      await loadBatches();
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal menghapus batch.');
      toast.error(parsed.message);
      setDeletingBatch(null);
    } finally {
      setDeleting(false);
    }
  };

>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
  const diffPreview = adjustingBatch
    ? Number(jumlahSisaBaru || 0) - Number(adjustingBatch.jumlah_sisa ?? 0)
    : 0;

  return (
    <div className="space-y-6">
      <PageHeader title="Kelola Stok & Batch" role={user?.role} />

      <div className="flex flex-wrap items-center justify-between gap-4">
        <SearchInput
          value={search}
          onChange={setSearch}
          placeholder="Telusuri obat atau nomor batch..."
          className="w-full sm:w-80 lg:w-1/3"
        />
        <Button onClick={() => navigate('/stok/tambah')}>
          <PlusIcon className="h-4 w-4 shrink-0" aria-hidden="true" />
          <span>Tambah Stok</span>
        </Button>
      </div>

      {/* Grouped Stock & Batch Table */}
      <div className="overflow-hidden rounded-xl border border-mediva-border-soft bg-white shadow-sm transition-shadow duration-200 hover:shadow-md">
        <div className="overflow-x-auto">
          <table className="w-full border-collapse bg-white text-xs sm:text-[13px]">
            <thead className="bg-mediva-primary text-white">
              <tr>
                <th className="w-[24%] whitespace-nowrap px-5 py-3.5 text-left text-xs font-bold tracking-wide">
                  Nama Obat
                </th>
                <th className="w-[16%] whitespace-nowrap px-5 py-3.5 text-left text-xs font-bold tracking-wide">
                  Total Stok Real
                </th>
                <th className="px-5 py-3.5 text-left text-xs font-bold tracking-wide">
                  Detail Batch (Kedaluwarsa, Sisa & Aksi)
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-200 bg-white">
              {loading ? (
                <TableSkeletonRows columns={3} rows={6} />
              ) : groupedMedicines.length === 0 ? (
                <tr>
                  <td colSpan={3} className="bg-white py-12 text-center text-xs text-mediva-muted">
                    Tidak ada data stok batch ditemukan.
                  </td>
                </tr>
              ) : (
                groupedMedicines.map((group) => (
                  <tr key={group.obat_id} className="align-top transition-colors hover:bg-mediva-page/30">
                    <td className="px-5 py-4">
                      <div className="text-sm font-bold text-slate-800">{group.nama}</div>
                      <span className="mt-1 inline-flex rounded-full bg-mediva-chip px-2.5 py-0.5 text-[11px] font-semibold text-mediva-primary">
                        {group.batches.length} batch
                      </span>
                    </td>
                    <td className="px-5 py-4">
                      <div className="text-base font-bold tabular-nums text-slate-900">
                        {group.total_stok_real.toLocaleString('id-ID')}
                      </div>
                      {group.total_stok_expired > 0 && (
                        <div className="mt-0.5 text-[11px] font-medium text-[#F44336]">
                          +{group.total_stok_expired.toLocaleString('id-ID')} kedaluwarsa
                        </div>
                      )}
                    </td>
                    <td className="px-5 py-3.5">
                      <div className="space-y-2">
                        {group.batches.map((batch) => (
                          <div
                            key={batch.id}
                            className={`flex items-center justify-between gap-3 rounded-lg border border-slate-200/80 px-3.5 py-2.5 transition-all duration-150 hover:border-mediva-border ${getBatchSubRowTone(
                              batch.status
                            )}`}
                          >
                            <div className="flex min-w-0 flex-wrap items-center gap-x-3 gap-y-1">
                              <ArchiveBoxIcon
                                className="h-4 w-4 shrink-0 text-slate-500"
                                aria-hidden="true"
                              />
                              <span className="font-mono text-xs font-semibold text-slate-700">
                                {batch.batch_number}
                              </span>
                              <span className="text-slate-400">·</span>
                              <span className="font-medium text-slate-800">
                                {formatDateId(batch.expired_date)}
                              </span>
                              <span className="font-semibold text-mediva-primary">
                                (Sisa: {Number(batch.jumlah_sisa ?? 0).toLocaleString('id-ID')})
                              </span>
                            </div>

                            <button
                              type="button"
                              onClick={() => openAdjustModal(batch)}
                              className="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-[#FF9800] px-3 py-1.5 text-xs font-semibold text-white shadow-sm transition-all duration-150 hover:-translate-y-[1px] hover:bg-amber-600 active:scale-[0.98]"
                            >
                              <Cog6ToothIcon className="h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                              <span>Sesuaikan</span>
                            </button>
                          </div>
                        ))}
                      </div>
                    </td>
                  </tr>
                ))
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Modal Penyesuaian Batch dengan Alasan */}
      {adjustingBatch && (
        <ModalPortal destructive={false} onBackdropClick={closeAdjustModal}>
          <div className="mediva-modal-in max-h-[90vh] w-full max-w-md overflow-y-auto rounded-xl border border-mediva-border bg-white shadow-[0_24px_60px_-15px_rgba(15,23,42,0.28)]">
            <div className="flex items-center justify-between border-b border-gray-100 px-6 py-4">
              <div>
                <h3 className="text-base font-bold text-slate-800">Penyesuaian Stok Batch</h3>
                <p className="text-xs text-slate-500">
                  {adjustingBatch.obat_nama} · {adjustingBatch.batch_number}
                </p>
              </div>
              <button
                type="button"
                onClick={closeAdjustModal}
                aria-label="Tutup modal penyesuaian"
                className="rounded-lg p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600"
              >
                <XMarkIcon className="h-5 w-5" aria-hidden="true" />
              </button>
            </div>

            <form onSubmit={handleAdjustSubmit} noValidate className="space-y-4 px-6 py-5">
              <div className="grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3 text-xs text-slate-600">
                <div>
                  <span className="text-slate-400">Kedaluwarsa</span>
                  <div className="mt-0.5 font-semibold text-slate-800">
                    {formatDateId(adjustingBatch.expired_date)}
                  </div>
                </div>
                <div>
                  <span className="text-slate-400">Stok Saat Ini</span>
                  <div className="mt-0.5 font-semibold text-slate-800">
                    {Number(adjustingBatch.jumlah_sisa ?? 0).toLocaleString('id-ID')}
                  </div>
                </div>
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-slate-600">
                  Jumlah Sisa Baru <span className="text-red-500">*</span>
                </label>
                <input
                  type="text"
                  inputMode="numeric"
                  maxLength={7}
                  value={jumlahSisaBaru}
                  onChange={(e) => {
                    setJumlahSisaBaru(e.target.value.replace(/\D/g, '').slice(0, 7));
                    if (fieldError) setFieldError('');
                  }}
                  placeholder="0"
                  className={`w-full rounded-lg border px-3 py-2 text-sm focus:outline-none focus:ring-1 ${
                    fieldError
                      ? 'border-red-400 bg-red-50/30 focus:border-red-500 focus:ring-red-200'
                      : 'border-gray-200 focus:border-mediva-primary focus:ring-mediva-primary/30'
                  }`}
                />
                {jumlahSisaBaru !== '' && (
                  <p className="mt-1 text-xs">
                    {diffPreview > 0 ? (
                      <span className="font-semibold text-emerald-600">
                        Stok bertambah +{diffPreview.toLocaleString('id-ID')}
                      </span>
                    ) : diffPreview < 0 ? (
                      <span className="font-semibold text-[#F44336]">
                        Stok berkurang {diffPreview.toLocaleString('id-ID')}
                      </span>
                    ) : (
                      <span className="text-slate-500">Jumlah tidak berubah</span>
                    )}
                  </p>
                )}
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-slate-600">
                  Alasan Penyesuaian <span className="text-red-500">*</span>
                </label>
                <select
                  value={alasanSelect}
                  onChange={(e) => {
                    setAlasanSelect(e.target.value);
                    if (fieldError) setFieldError('');
                  }}
                  className="w-full rounded-lg border border-gray-200 bg-white px-3 py-2 text-sm text-slate-800 focus:border-mediva-primary focus:outline-none focus:ring-1 focus:ring-mediva-primary/30"
                >
                  {ADJUSTMENT_REASONS.map((opt) => (
                    <option key={opt.value} value={opt.value}>
                      {opt.label}
                    </option>
                  ))}
                </select>
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-slate-600">
                  Catatan Tambahan {alasanSelect === 'Lainnya' && <span className="text-red-500">*</span>}
                </label>
                <textarea
                  rows={2}
                  maxLength={180}
                  value={catatanTambahan}
                  onChange={(e) => {
                    setCatatanTambahan(e.target.value);
                    if (fieldError) setFieldError('');
                  }}
                  placeholder="Contoh: 5 strip kemasan rusak saat pengecekan rak"
                  className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm text-slate-800 focus:border-mediva-primary focus:outline-none focus:ring-1 focus:ring-mediva-primary/30"
                />
                {fieldError && <p className="mt-1 text-xs text-red-600">{fieldError}</p>}
              </div>

<<<<<<< HEAD
              <div className="flex justify-end gap-3 pt-2">
                <button
                  type="button"
                  disabled={saving}
                  onClick={closeAdjustModal}
                  className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-50 disabled:opacity-50"
                >
                  Batal
                </button>
                <Button type="submit" loading={saving}>
                  Simpan Penyesuaian
                </Button>
=======
              <div className="flex flex-wrap items-center justify-between gap-3 pt-2">
                <button
                  type="button"
                  disabled={saving}
                  onClick={() => setDeletingBatch(adjustingBatch)}
                  className="inline-flex items-center gap-1.5 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs font-semibold text-red-600 transition hover:bg-red-100 disabled:opacity-50"
                >
                  <TrashIcon className="h-4 w-4" aria-hidden="true" />
                  <span>Hapus Batch</span>
                </button>
                <div className="flex items-center gap-2.5">
                  <button
                    type="button"
                    disabled={saving}
                    onClick={closeAdjustModal}
                    className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-50 disabled:opacity-50"
                  >
                    Batal
                  </button>
                  <Button type="submit" loading={saving}>
                    Simpan Penyesuaian
                  </Button>
                </div>
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
              </div>
            </form>
          </div>
        </ModalPortal>
      )}
<<<<<<< HEAD
=======

      {/* Modal Konfirmasi Hapus Batch */}
      {deletingBatch && (
        <ModalPortal destructive={true} onBackdropClick={() => !deleting && setDeletingBatch(null)}>
          <div className="mediva-modal-in w-full max-w-sm rounded-xl bg-white p-6 shadow-xl">
            <div className="mb-4 flex items-center justify-center">
              <div className="flex h-12 w-12 items-center justify-center rounded-full bg-red-100">
                <TrashIcon className="h-6 w-6 text-red-600" aria-hidden="true" />
              </div>
            </div>
            <h3 className="mb-2 text-center text-base font-semibold text-gray-800">
              Hapus Batch
            </h3>
            <p className="mb-6 text-center text-sm text-gray-500">
              Yakin ingin menghapus batch <strong className="text-gray-800">{deletingBatch.batch_number}</strong> ({deletingBatch.obat_nama}) secara permanen? Tindakan ini tidak dapat dibatalkan.
            </p>
            <div className="flex justify-center gap-3">
              <button
                type="button"
                disabled={deleting}
                onClick={() => setDeletingBatch(null)}
                className="rounded-lg border border-gray-200 px-5 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-50 disabled:opacity-50"
              >
                Batal
              </button>
              <button
                type="button"
                disabled={deleting}
                onClick={handleDeleteBatch}
                className="rounded-lg bg-red-600 px-5 py-2 text-sm font-medium text-white transition hover:bg-red-700 disabled:opacity-50"
              >
                {deleting ? 'Menghapus...' : 'Ya, Hapus'}
              </button>
            </div>
          </div>
        </ModalPortal>
      )}
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
    </div>
  );
}
