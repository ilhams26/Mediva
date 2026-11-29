import { useState, useEffect, useCallback } from 'react';
import {
  PencilSquareIcon,
  TrashIcon,
  UserPlusIcon,
  NoSymbolIcon,
  CheckCircleIcon,
} from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { PageHeader } from '../components/PageHeader';
import { Panel } from '../components/Panel';
import { TableToolbar } from '../components/TableToolbar';
import { SearchInput } from '../components/SearchInput';
import { Button } from '../components/Button';
import { DataTable } from '../components/DataTable';
import { StatusBadge } from '../components/StatusBadge';
import { Pagination } from '../components/Pagination';
import { Modal } from '../components/Modal';
import { ConfirmDialog } from '../components/ConfirmDialog';
import { FormField, TextInput, SelectInput } from '../components/FormField';
import { Alert } from '../components/Alert';
import {
  getUsers,
  createUser,
  updateUser,
  deleteUser,
  toggleUserStatus,
} from '../services/userService';

const ROLE_OPTIONS = [
  { value: 'admin', label: 'Admin' },
  { value: 'staf', label: 'Staf' },
];

const DEFAULT_FORM = {
  username: '',
  no_hp: '08',
  role: 'staf',
  password: '',
  password_confirmation: '',
};

const formatCode = (user, index) =>
  `USR-${String(user.id ?? index + 1).padStart(3, '0')}`;

const columns = [
  {
    key: 'kode',
    label: 'Kode',
    render: (_, row, idx) => (
      <span className="font-mono text-xs font-semibold text-mediva-primary">
        {formatCode(row, idx)}
      </span>
    ),
  },
  {
    key: 'username',
    label: 'Username',
    render: (value) => <span className="font-semibold text-mediva-text">{value}</span>,
  },
  {
    key: 'no_hp',
    label: 'No HP',
    render: (value) => <span className="text-mediva-muted">{value || '-'}</span>,
  },
  {
    key: 'role',
    label: 'Peran',
    render: (value) => <StatusBadge status={value} showDot={false} />,
  },
  {
    key: 'is_active',
    label: 'Status',
    render: (value) => <StatusBadge status={value ? 'Aktif' : 'Nonaktif'} />,
  },
];

export default function KelolaPengguna() {
  const { user: currentUser } = useAuth();

  const [users, setUsers] = useState([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
  const [page, setPage] = useState(1);
  const [pagination, setPagination] = useState(null);
  const [error, setError] = useState('');
  const [feedback, setFeedback] = useState(null);

  const [showModal, setShowModal] = useState(false);
  const [editingUser, setEditingUser] = useState(null);
  const [form, setForm] = useState(DEFAULT_FORM);
  const [formError, setFormError] = useState('');
  const [submitting, setSubmitting] = useState(false);

  const [deletingUser, setDeletingUser] = useState(null);
  const [deleting, setDeleting] = useState(false);
  const [togglingId, setTogglingId] = useState(null);

  const loadUsers = useCallback(async () => {
    setLoading(true);
    setError('');
    try {
      const result = await getUsers(search, page);
      setUsers(result.data ?? []);
      setPagination(result.pagination ?? null);
    } catch (err) {
      console.error('Gagal memuat pengguna:', err);
      setError('Gagal memuat data pengguna. Periksa koneksi Anda.');
      setUsers([]);
      setPagination(null);
    } finally {
      setLoading(false);
    }
  }, [search, page]);

  useEffect(() => {
    const timer = setTimeout(() => {
      loadUsers();
    }, 300);

    return () => clearTimeout(timer);
  }, [loadUsers]);

  const openCreateModal = () => {
    setEditingUser(null);
    setForm(DEFAULT_FORM);
    setFormError('');
    setShowModal(true);
  };

  const openEditModal = (target) => {
    setEditingUser(target);
    setForm({
      username: target.username ?? '',
      no_hp: target.no_hp ?? '',
      role: (target.role ?? 'staf').toLowerCase(),
      password: '',
      password_confirmation: '',
    });
    setFormError('');
    setShowModal(true);
  };

  const closeModal = () => {
    setShowModal(false);
    setEditingUser(null);
    setForm(DEFAULT_FORM);
    setFormError('');
  };

  const handleFormChange = (e) => {
    setForm((prev) => ({ ...prev, [e.target.name]: e.target.value }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setFormError('');

    if (!form.username.trim()) {
      setFormError('Username wajib diisi.');
      return;
    }
    if (!form.no_hp.trim()) {
      setFormError('Nomor HP wajib diisi.');
      return;
    }
    if (!editingUser && !form.password) {
      setFormError('Password wajib diisi untuk pengguna baru.');
      return;
    }
    if (form.password && form.password !== form.password_confirmation) {
      setFormError('Password dan Konfirmasi Password tidak cocok.');
      return;
    }

    const payload = {
      username: form.username.trim(),
      no_hp: form.no_hp.trim(),
      role: form.role,
    };
    if (form.password) {
      payload.password = form.password;
      payload.password_confirmation = form.password_confirmation;
    }

    setSubmitting(true);
    try {
      if (editingUser) {
        await updateUser(editingUser.id, payload);
        setFeedback({ variant: 'success', message: 'Data pengguna berhasil diperbarui.' });
      } else {
        await createUser(payload);
        setFeedback({ variant: 'success', message: 'Pengguna baru berhasil ditambahkan.' });
      }
      closeModal();
      await loadUsers();
    } catch (err) {
      const validationErrors = err?.response?.data?.errors;
      const firstValidationError = validationErrors
        ? Object.values(validationErrors).flat()[0]
        : null;
      const msg =
        firstValidationError ??
        err?.response?.data?.message ??
        'Gagal menyimpan data. Coba lagi.';
      setFormError(typeof msg === 'object' ? JSON.stringify(msg) : msg);
    } finally {
      setSubmitting(false);
    }
  };

  const handleToggleStatus = async (target) => {
    setTogglingId(target.id);
    setFeedback(null);
    try {
      await toggleUserStatus(target.id);
      setFeedback({
        variant: 'success',
        message: `Status akun "${target.username}" berhasil diperbarui.`,
      });
      await loadUsers();
    } catch (err) {
      console.error('Gagal mengubah status pengguna:', err);
      setFeedback({
        variant: 'error',
        message: err?.response?.data?.message || 'Gagal mengubah status akun pengguna.',
      });
    } finally {
      setTogglingId(null);
    }
  };

  const handleDelete = async () => {
    if (!deletingUser) return;
    setDeleting(true);
    setFeedback(null);
    try {
      await deleteUser(deletingUser.id);
      setFeedback({
        variant: 'success',
        message: `Pengguna "${deletingUser.username}" berhasil dihapus.`,
      });
      setDeletingUser(null);
      await loadUsers();
    } catch (err) {
      console.error('Gagal menghapus pengguna:', err);
      setFeedback({
        variant: 'error',
        message: err?.response?.data?.message || 'Gagal menghapus pengguna.',
      });
      setDeletingUser(null);
    } finally {
      setDeleting(false);
    }
  };

  return (
    <div className="space-y-6">
      <PageHeader
        title="Kelola Pengguna"
        subtitle="Manajemen akun admin dan staf Mediva"
        role={currentUser?.role}
        action={
          <Button onClick={openCreateModal}>
            <UserPlusIcon className="h-4 w-4" aria-hidden="true" />
            <span>Tambah Pengguna</span>
          </Button>
        }
      />

      {feedback && (
        <Alert variant={feedback.variant} onDismiss={() => setFeedback(null)}>
          {feedback.message}
        </Alert>
      )}

      <Panel
        title="Daftar Pengguna"
        subtitle="Kelola peran, data akun, dan status aktif pengguna internal"
      >
        <TableToolbar
          left={
            <SearchInput
              value={search}
              onChange={(val) => {
                setSearch(val);
                setPage(1);
              }}
              placeholder="Telusuri username atau nomor HP..."
              className="w-full sm:max-w-xs"
            />
          }
        />

        <DataTable
          columns={columns}
          data={users}
          loading={loading}
          error={error}
          onRetry={loadUsers}
          emptyMessage="Tidak ada pengguna ditemukan."
          emptyDescription="Tambahkan akun baru atau ubah kata kunci pencarian."
          renderActions={(row) => (
            <>
              <button
                type="button"
                onClick={() => openEditModal(row)}
                title="Edit Pengguna"
                aria-label={`Edit ${row.username}`}
                className="rounded-mediva-xs p-1.5 text-mediva-primary transition-colors hover:bg-mediva-info-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-mediva-primary"
              >
                <PencilSquareIcon className="h-4 w-4" aria-hidden="true" />
              </button>
              <button
                type="button"
                disabled={togglingId === row.id}
                onClick={() => handleToggleStatus(row)}
                title={row.is_active ? 'Nonaktifkan Akun' : 'Aktifkan Akun'}
                aria-label={
                  row.is_active
                    ? `Nonaktifkan ${row.username}`
                    : `Aktifkan ${row.username}`
                }
                className={`rounded-mediva-xs p-1.5 transition-colors focus-visible:outline-none focus-visible:ring-2 disabled:opacity-40 ${
                  row.is_active
                    ? 'text-amber-600 hover:bg-mediva-warning-bg focus-visible:ring-amber-500'
                    : 'text-emerald-600 hover:bg-mediva-success-bg focus-visible:ring-emerald-500'
                }`}
              >
                {row.is_active ? (
                  <NoSymbolIcon className="h-4 w-4" aria-hidden="true" />
                ) : (
                  <CheckCircleIcon className="h-4 w-4" aria-hidden="true" />
                )}
              </button>
              <button
                type="button"
                onClick={() => setDeletingUser(row)}
                title="Hapus Pengguna"
                aria-label={`Hapus ${row.username}`}
                className="rounded-mediva-xs p-1.5 text-red-600 transition-colors hover:bg-mediva-danger-bg focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-red-500"
              >
                <TrashIcon className="h-4 w-4" aria-hidden="true" />
              </button>
            </>
          )}
        />

        <Pagination
          currentPage={pagination?.current_page ?? page}
          lastPage={pagination?.last_page ?? 1}
          total={pagination?.total}
          perPage={pagination?.per_page ?? 15}
          onPageChange={setPage}
        />
      </Panel>

      <Modal
        isOpen={showModal}
        onClose={submitting ? undefined : closeModal}
        closeOnBackdrop={!submitting}
        title={editingUser ? 'Edit Pengguna' : 'Tambah Pengguna Baru'}
        subtitle={
          editingUser
            ? `Perbarui informasi akun ${editingUser.username}`
            : 'Buat akun baru untuk admin atau staf apotek'
        }
        footer={
          <>
            <Button variant="secondary" onClick={closeModal} disabled={submitting}>
              Batal
            </Button>
            <Button type="submit" form="user-form" loading={submitting}>
              Simpan
            </Button>
          </>
        }
      >
        <form id="user-form" onSubmit={handleSubmit} className="space-y-4">
          {formError && <Alert variant="error">{formError}</Alert>}

          <FormField label="Username" htmlFor="user-username" required>
            <TextInput
              id="user-username"
              type="text"
              name="username"
              value={form.username}
              onChange={handleFormChange}
              placeholder="Masukkan username"
              autoFocus
            />
          </FormField>

          <FormField label="Nomor HP" htmlFor="user-no-hp" required>
            <TextInput
              id="user-no-hp"
              type="text"
              name="no_hp"
              value={form.no_hp}
              onChange={handleFormChange}
              placeholder="08xxxxxxxxxx"
            />
          </FormField>

          <FormField label="Peran" htmlFor="user-role" required>
            <SelectInput
              id="user-role"
              name="role"
              value={form.role}
              onChange={handleFormChange}
            >
              {ROLE_OPTIONS.map((r) => (
                <option key={r.value} value={r.value}>
                  {r.label}
                </option>
              ))}
            </SelectInput>
          </FormField>

          <FormField
            label="Password"
            htmlFor="user-password"
            required={!editingUser}
            helperText={editingUser ? 'Kosongkan jika tidak ingin mengganti password.' : undefined}
          >
            <TextInput
              id="user-password"
              type="password"
              name="password"
              value={form.password}
              onChange={handleFormChange}
              placeholder="Masukkan password"
            />
          </FormField>

          <FormField label="Konfirmasi Password" htmlFor="user-password-confirm">
            <TextInput
              id="user-password-confirm"
              type="password"
              name="password_confirmation"
              value={form.password_confirmation}
              onChange={handleFormChange}
              placeholder="Ulangi password"
            />
          </FormField>
        </form>
      </Modal>

      <ConfirmDialog
        isOpen={Boolean(deletingUser)}
        onClose={() => setDeletingUser(null)}
        onConfirm={handleDelete}
        loading={deleting}
        variant="danger"
        title="Hapus Pengguna?"
        description={`Yakin ingin menghapus akun "${deletingUser?.username}"? Tindakan ini tidak dapat dibatalkan.`}
        confirmLabel="Ya, Hapus"
      />
    </div>
  );
}
