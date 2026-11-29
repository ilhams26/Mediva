import { useState, useEffect, useCallback } from 'react';
import {
  ExclamationTriangleIcon,
  TrashIcon,
  XMarkIcon,
} from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { SearchInput } from '../components/SearchInput';
import { Button } from '../components/Button';
import { DataTable } from '../components/DataTable';
import { extractApiError } from '../utils/errorHelper';
import { getKategoris, createKategori, updateKategori, deleteKategori } from '../services/kategoriService';

const columns = [
  { key: 'id', label: 'ID' },
  { key: 'nama', label: 'Nama Kategori', render: (value) => <span className="font-medium text-mediva-text">{value}</span> },
];

export default function KelolaKategori() {
  const { user } = useAuth();
  const isStaf = user?.role === 'staf';

  const [kategoris, setKategoris] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [search, setSearch] = useState('');
  const [showModal, setShowModal] = useState(false);
  const [editingKategori, setEditingKategori] = useState(null);
  const [form, setForm] = useState({ nama: '' });
  const [formError, setFormError] = useState('');
  const [submitting, setSubmitting] = useState(false);
  const [deletingKategori, setDeletingKategori] = useState(null);
  const [deleting, setDeleting] = useState(false);

  const loadKategoris = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const data = await getKategoris();
      setKategoris(data ?? []);
    } catch (err) {
      console.error('Gagal memuat kategori:', err);
      setError('Gagal memuat data kategori.');
      setKategoris([]);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadKategoris();
    }, 0);
    return () => clearTimeout(timer);
  }, [loadKategoris]);

  const openCreateModal = () => {
    setEditingKategori(null);
    setForm({ nama: '' });
    setFormError('');
    setShowModal(true);
  };

  const openEditModal = (kategori) => {
    setEditingKategori(kategori);
    setForm({ nama: kategori.nama ?? '' });
    setFormError('');
    setShowModal(true);
  };

  const closeModal = () => {
    setShowModal(false);
    setEditingKategori(null);
    setForm({ nama: '' });
    setFormError('');
  };

  const handleFormChange = (e) => {
    setForm((prev) => ({ ...prev, [e.target.name]: e.target.value }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setFormError('');

    if (!form.nama?.trim()) {
      setFormError('Nama kategori wajib diisi.');
      return;
    }

    setSubmitting(true);
    try {
      if (editingKategori) {
        await updateKategori(editingKategori.id, { nama: form.nama.trim() });
      } else {
        await createKategori({ nama: form.nama.trim() });
      }
      closeModal();
      loadKategoris();
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal menyimpan kategori. Coba lagi.');
      setFormError(parsed.message);
    } finally {
      setSubmitting(false);
    }
  };

  const confirmDelete = (kategori) => {
    setDeletingKategori(kategori);
  };

  const handleDelete = async () => {
    if (!deletingKategori) return;
    setDeleting(true);
    try {
      await deleteKategori(deletingKategori.id);
      setDeletingKategori(null);
      loadKategoris();
    } catch (err) {
      console.error('Gagal menghapus kategori:', err);
      const parsed = extractApiError(
        err,
        'Gagal menghapus kategori. Pastikan tidak ada obat yang masih menggunakan kategori ini.'
      );
      setError(parsed.message);
      setDeletingKategori(null);
    } finally {
      setDeleting(false);
    }
  };

  const filteredData = (kategoris ?? []).filter(
    (item) =>
      !search ||
      item.nama.toLowerCase().includes(search.toLowerCase()) ||
      String(item.id).includes(search)
  );

  return (
    <div className="space-y-6">
      <PageHeader title="Kelola Kategori" subtitle="Manajemen kategori obat" role={user?.role} />

      {error && (
        <div className="flex items-center gap-2 rounded-lg border border-yellow-200 bg-yellow-50 px-4 py-3 text-sm text-yellow-800">
          <ExclamationTriangleIcon className="h-5 w-5 shrink-0 text-yellow-600" aria-hidden="true" />
          <span>{error}</span>
        </div>
      )}

      <div className="flex flex-wrap items-center justify-between gap-4">
        <SearchInput value={search} onChange={setSearch} placeholder="Telusuri kategori" className="w-full sm:w-80 lg:w-1/3" />
        {isStaf && (
          <Button onClick={openCreateModal}>Tambah Kategori</Button>
        )}
      </div>

      <DataTable
        columns={columns}
        data={filteredData}
        loading={loading}
        onEdit={isStaf ? openEditModal : null}
        onDelete={isStaf ? confirmDelete : null}
        emptyMessage="Tidak ada data kategori."
      />

      {showModal && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-[1px]" role="dialog" aria-modal="true">
          <div className="mediva-modal-in w-full max-w-md rounded-xl bg-white shadow-xl">
            <div className="flex items-center justify-between border-b border-gray-100 px-6 py-4">
              <h3 className="text-base font-semibold text-gray-800">{editingKategori ? 'Edit Kategori' : 'Tambah Kategori Baru'}</h3>
              <button
                type="button"
                onClick={closeModal}
                aria-label="Tutup modal"
                className="rounded-lg p-1 text-gray-400 hover:bg-gray-100 hover:text-gray-600"
              >
                <XMarkIcon className="h-5 w-5" aria-hidden="true" />
              </button>
            </div>

            <form onSubmit={handleSubmit} className="space-y-4 px-6 py-5">
              {formError && <div className="rounded-lg bg-red-50 border border-red-200 px-4 py-2 text-sm text-red-700">{formError}</div>}

              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">Nama Kategori *</label>
                <input
                  type="text"
                  name="nama"
                  value={form.nama}
                  onChange={handleFormChange}
                  placeholder="Contoh: Analgesik"
                  className="w-full rounded-lg border border-gray-200 px-3 py-2 text-sm"
                />
              </div>

              <div className="flex justify-end gap-3 pt-2">
                <button type="button" onClick={closeModal} className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-600 hover:bg-gray-50">Batal</button>
                <Button type="submit" loading={submitting}>Simpan</Button>
              </div>
            </form>
          </div>
        </div>
      )}

      {deletingKategori && (
        <div className="fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4 backdrop-blur-[1px]" role="dialog" aria-modal="true">
          <div className="mediva-modal-in w-full max-w-sm rounded-xl bg-white p-6 shadow-xl">
            <div className="mb-4 flex items-center justify-center">
              <div className="flex h-12 w-12 items-center justify-center rounded-full bg-red-100">
                <TrashIcon className="h-6 w-6 text-red-600" aria-hidden="true" />
              </div>
            </div>
            <h3 className="mb-2 text-center text-base font-semibold text-gray-800">Hapus Kategori</h3>
            <p className="mb-6 text-center text-sm text-gray-500">
              Yakin ingin menghapus kategori <strong className="text-gray-800">{deletingKategori.nama}</strong>? Tindakan ini tidak dapat dibatalkan.
            </p>
            <div className="flex justify-center gap-3">
              <button
                type="button"
                disabled={deleting}
                onClick={() => setDeletingKategori(null)}
                className="rounded-lg border border-gray-200 px-5 py-2 text-sm font-medium text-gray-600 hover:bg-gray-50 disabled:opacity-50"
              >
                Batal
              </button>
              <button
                type="button"
                disabled={deleting}
                onClick={handleDelete}
                className="rounded-lg bg-red-600 px-5 py-2 text-sm font-medium text-white hover:bg-red-700 disabled:opacity-50"
              >
                {deleting ? 'Menghapus...' : 'Ya, Hapus'}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
