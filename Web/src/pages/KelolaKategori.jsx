import { useState, useEffect, useCallback, useMemo } from 'react';
import { PlusIcon } from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Panel } from '../components/Panel';
import { TableToolbar } from '../components/TableToolbar';
import { SearchInput } from '../components/SearchInput';
import { Button } from '../components/Button';
import { DataTable } from '../components/DataTable';
import { Modal } from '../components/Modal';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { FormField, TextInput } from '../components/FormField';
import { Alert } from '../components/Alert';
import {
  getKategoris,
  createKategori,
  updateKategori,
  deleteKategori,
} from '../services/kategoriService';

const columns = [
  {
    key: 'id',
    label: 'ID',
    render: (value) => (
      <span className="font-mono text-xs font-semibold text-mediva-primary">
        KAT-{String(value ?? 0).padStart(3, '0')}
      </span>
    ),
  },
  {
    key: 'nama',
    label: 'Nama Kategori',
    render: (value) => <span className="font-semibold text-mediva-text">{value}</span>,
  },
];

export default function KelolaKategori() {
  const { user } = useAuth();
  const isStaf = user?.role === 'staf';

  const [kategoris, setKategoris] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState('');
  const [feedback, setFeedback] = useState(null);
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
      setError('Gagal memuat data kategori. Pastikan server backend berjalan.');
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
        setFeedback({ variant: 'success', message: 'Kategori berhasil diperbarui.' });
      } else {
        await createKategori({ nama: form.nama.trim() });
        setFeedback({ variant: 'success', message: 'Kategori baru berhasil ditambahkan.' });
      }
      closeModal();
      await loadKategoris();
    } catch (err) {
      const message =
        err?.response?.data?.errors?.nama?.[0] ??
        err?.response?.data?.message ??
        'Gagal menyimpan kategori. Coba lagi.';
      setFormError(typeof message === 'object' ? JSON.stringify(message) : message);
    } finally {
      setSubmitting(false);
    }
  };

  const handleDelete = async () => {
    if (!deletingKategori) return;
    setDeleting(true);
    setFeedback(null);
    try {
      await deleteKategori(deletingKategori.id);
      setFeedback({
        variant: 'success',
        message: `Kategori "${deletingKategori.nama}" berhasil dihapus.`,
      });
      setDeletingKategori(null);
      await loadKategoris();
    } catch (err) {
      console.error('Gagal menghapus kategori:', err);
      setFeedback({
        variant: 'error',
        message:
          err?.response?.data?.message ||
          'Kategori tidak dapat dihapus karena masih digunakan oleh obat.',
      });
      setDeletingKategori(null);
    } finally {
      setDeleting(false);
    }
  };

  const filteredData = useMemo(() => {
    const keyword = search.trim().toLowerCase();
    if (!keyword) return kategoris;

    return kategoris.filter(
      (item) =>
        item.nama.toLowerCase().includes(keyword) ||
        String(item.id).includes(keyword)
    );
  }, [kategoris, search]);

  return (
    <div className="space-y-6">
      <PageHeader
        backTo="/obat"
        backLabel="Kembali ke Kelola Obat"
        title="Kelola Kategori"
        subtitle="Pengelompokan kategori produk obat di apotek"
        role={user?.role}
        action={
          isStaf && (
            <Button onClick={openCreateModal}>
              <PlusIcon className="h-4 w-4" aria-hidden="true" />
              <span>Tambah Kategori</span>
            </Button>
          )
        }
      />

      {feedback && (
        <Alert variant={feedback.variant} onDismiss={() => setFeedback(null)}>
          {feedback.message}
        </Alert>
      )}

      <Panel title="Daftar Kategori Obat">
        <TableToolbar
          left={
            <SearchInput
              value={search}
              onChange={setSearch}
              placeholder="Telusuri nama kategori..."
              className="w-full sm:max-w-xs"
            />
          }
        />

        <DataTable
          columns={columns}
          data={filteredData}
          loading={loading}
          error={error}
          onRetry={loadKategoris}
          emptyMessage="Belum ada kategori obat."
          emptyDescription="Tambahkan kategori untuk mengelompokkan produk obat."
          onEdit={isStaf ? openEditModal : undefined}
          onDelete={isStaf ? (row) => setDeletingKategori(row) : undefined}
        />
      </Panel>

      <Modal
        isOpen={showModal}
        onClose={submitting ? undefined : closeModal}
        closeOnBackdrop={!submitting}
        title={editingKategori ? 'Edit Kategori' : 'Tambah Kategori Baru'}
        subtitle="Kategori digunakan untuk mengelompokkan katalog obat"
        footer={
          <>
            <Button variant="secondary" onClick={closeModal} disabled={submitting}>
              Batal
            </Button>
            <Button type="submit" form="kategori-form" loading={submitting}>
              Simpan
            </Button>
          </>
        }
      >
        <form id="kategori-form" onSubmit={handleSubmit} className="space-y-4">
          {formError && <Alert variant="error">{formError}</Alert>}

          <FormField label="Nama Kategori" htmlFor="kategori-nama" required>
            <TextInput
              id="kategori-nama"
              type="text"
              name="nama"
              value={form.nama}
              onChange={(e) => setForm({ nama: e.target.value })}
              placeholder="Contoh: Analgesik, Antibiotik, Vitamin"
              autoFocus
            />
          </FormField>
        </form>
      </Modal>

      <ConfirmDialog
        isOpen={Boolean(deletingKategori)}
        onClose={() => setDeletingKategori(null)}
        onConfirm={handleDelete}
        loading={deleting}
        variant="danger"
        title="Hapus Kategori?"
        description={`Yakin ingin menghapus kategori "${deletingKategori?.nama}"? Kategori yang masih digunakan oleh obat tidak dapat dihapus.`}
        confirmLabel="Ya, Hapus"
      />
    </div>
  );
}
