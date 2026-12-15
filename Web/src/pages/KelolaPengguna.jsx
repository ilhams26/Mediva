import { useState, useEffect, useCallback } from 'react';
import {
<<<<<<< HEAD
=======
  ChevronDownIcon,
  FunnelIcon,
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
  PencilSquareIcon,
  TrashIcon,
  UserPlusIcon,
  XMarkIcon,
  EyeIcon,
  EyeSlashIcon,
} from '@heroicons/react/24/outline';
import { useAuth } from '../hooks/useAuth';
import { useToast } from '../hooks/useToast';
import { PageHeader } from '../components/PageHeader';
import { ModalPortal } from '../components/ModalPortal';
import { SearchInput } from '../components/SearchInput';
import { StatusBadge } from '../components/StatusBadge';
import { TableSkeletonRows } from '../components/Skeleton';
import { extractApiError } from '../utils/errorHelper';
import {
  getUsers,
  createUser,
  updateUser,
  deleteUser,
} from '../services/userService';

const ROLE_OPTIONS = [
  { value: 'admin', label: 'Admin' },
  { value: 'staf', label: 'Staf' },
];

<<<<<<< HEAD
=======
const ROLE_FILTER_OPTIONS = [
  { value: 'web', label: 'Pengguna Web' },
  { value: 'pembeli', label: 'Pembeli' },
];

const ROLE_BADGE_MAP = {
  admin: {
    label: 'Admin',
    className: 'border-blue-200 bg-blue-50 text-blue-700',
  },
  staf: {
    label: 'Staf',
    className: 'border-sky-200 bg-sky-50 text-sky-700',
  },
  pembeli: {
    label: 'Pembeli',
    className: 'border-emerald-200 bg-emerald-50 text-emerald-700',
  },
};

>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
const USERNAME_REGEX = /^[a-zA-Z0-9_]+$/;
const PHONE_REGEX = /^(\+62|62|0)8[1-9][0-9]{6,11}$/;
const MIN_PASSWORD_LENGTH = 8;

const DEFAULT_FORM = {
  username: '',
  no_hp: '',
  role: 'staf',
  password: '',
  password_confirmation: '',
};

export default function KelolaPengguna() {
  const { user: currentUser } = useAuth();
  const toast = useToast();
  const [users, setUsers] = useState([]);
  const [loading, setLoading] = useState(true);
  const [search, setSearch] = useState('');
<<<<<<< HEAD
=======
  const [roleFilter, setRoleFilter] = useState('web');
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
  const [showModal, setShowModal] = useState(false);
  const [editingUser, setEditingUser] = useState(null);
  const [form, setForm] = useState(DEFAULT_FORM);
  const [formError, setFormError] = useState('');
  const [fieldErrors, setFieldErrors] = useState({});
  const [showPassword, setShowPassword] = useState(false);
  const [showConfirmPassword, setShowConfirmPassword] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [deletingUser, setDeletingUser] = useState(null);

  useEffect(() => {
    let ignore = false;
    const timer = setTimeout(async () => {
      setLoading(true);
      try {
<<<<<<< HEAD
        const result = await getUsers(search);
=======
        const result = await getUsers(search, roleFilter);
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
        if (!ignore) {
          setUsers(result.data);
        }
      } catch (err) {
        console.error('Gagal memuat pengguna:', err);
        if (!ignore) {
          toast.error('Gagal memuat data pengguna. Periksa koneksi Anda.');
          setUsers([]);
        }
      } finally {
        if (!ignore) {
          setLoading(false);
        }
      }
    }, 300);

    return () => {
      ignore = true;
      clearTimeout(timer);
    };
<<<<<<< HEAD
  }, [search, toast]);
=======
  }, [search, roleFilter, toast]);
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f

  const refreshUsers = useCallback(async () => {
    setLoading(true);
    try {
<<<<<<< HEAD
      const result = await getUsers(search);
=======
      const result = await getUsers(search, roleFilter);
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
      setUsers(result.data);
    } catch (err) {
      console.error('Gagal memuat pengguna:', err);
      toast.error('Gagal memuat data pengguna. Pastikan server berjalan.');
      setUsers([]);
    } finally {
      setLoading(false);
    }
<<<<<<< HEAD
  }, [search, toast]);
=======
  }, [search, roleFilter, toast]);
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f

  const openCreateModal = () => {
    setEditingUser(null);
    setForm(DEFAULT_FORM);
    setFormError('');
    setFieldErrors({});
    setShowPassword(false);
    setShowConfirmPassword(false);
    setShowModal(true);
  };

  const openEditModal = (user) => {
    setEditingUser(user);
    setForm({
      username: user.username ?? '',
      no_hp: user.no_hp ?? '',
      role: (user.role ?? 'staf').toLowerCase(),
      password: '',
      password_confirmation: '',
    });
    setFormError('');
    setFieldErrors({});
    setShowPassword(false);
    setShowConfirmPassword(false);
    setShowModal(true);
  };

  const closeModal = () => {
    setShowModal(false);
    setEditingUser(null);
    setForm(DEFAULT_FORM);
    setFormError('');
    setFieldErrors({});
    setShowPassword(false);
    setShowConfirmPassword(false);
  };

  const handleFormChange = (e) => {
    const { name, value } = e.target;
    setForm((prev) => ({ ...prev, [name]: value }));
    if (fieldErrors[name]) {
      setFieldErrors((prev) => ({ ...prev, [name]: '' }));
    }
    if (name === 'password' && fieldErrors.password_confirmation) {
      setFieldErrors((prev) => ({ ...prev, password_confirmation: '' }));
    }
  };

  const validateForm = () => {
    const errors = {};
    const trimmedUsername = form.username.trim();
    const trimmedPhone = form.no_hp.trim();

    if (!trimmedUsername) {
      errors.username = 'Username wajib diisi.';
    } else if (trimmedUsername.length > 50) {
      errors.username = 'Username maksimal 50 karakter.';
    } else if (!USERNAME_REGEX.test(trimmedUsername)) {
      errors.username = 'Username hanya boleh mengandung huruf, angka, dan underscore (_).';
    }

    if (!trimmedPhone) {
      errors.no_hp = 'Nomor HP wajib diisi.';
    } else if (!PHONE_REGEX.test(trimmedPhone)) {
      errors.no_hp = 'Format nomor HP tidak valid (contoh: 081234567890).';
    }

    if (!editingUser && !form.password) {
      errors.password = 'Password wajib diisi untuk pengguna baru.';
    } else if (form.password && form.password.length < MIN_PASSWORD_LENGTH) {
      errors.password = `Password minimal ${MIN_PASSWORD_LENGTH} karakter.`;
    }

    if (form.password) {
      if (!form.password_confirmation) {
        errors.password_confirmation = 'Konfirmasi password wajib diisi.';
      } else if (form.password !== form.password_confirmation) {
        errors.password_confirmation = 'Konfirmasi password tidak cocok.';
      }
    }

    return errors;
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setFormError('');

    const errors = validateForm();
    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors);
      setFormError(Object.values(errors)[0]);
      return;
    }

    setFieldErrors({});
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
        toast.success(`Pengguna ${payload.username} berhasil diperbarui.`);
      } else {
        await createUser(payload);
        toast.success(`Pengguna ${payload.username} berhasil ditambahkan.`);
      }
      closeModal();
      refreshUsers();
    } catch (err) {
      const parsed = extractApiError(err, 'Gagal menyimpan data pengguna. Coba lagi.');
      setFormError(parsed.message);
      setFieldErrors(parsed.fieldErrors);
      toast.error(parsed.message);
    } finally {
      setSubmitting(false);
    }
  };

  const confirmDelete = (user) => {
    setDeletingUser(user);
  };

  const handleDelete = async () => {
    if (!deletingUser) return;
    try {
      await deleteUser(deletingUser.id);
      toast.success(`Pengguna ${deletingUser.username} berhasil dihapus.`);
      setDeletingUser(null);
      refreshUsers();
    } catch (err) {
      console.error('Gagal menghapus pengguna:', err);
      const parsed = extractApiError(err, 'Gagal menghapus pengguna.');
      toast.error(parsed.message);
      setDeletingUser(null);
    }
  };

  const cancelDelete = () => {
    setDeletingUser(null);
  };

  const formatCode = (user, index) =>
    `USR-${String(user.id ?? index + 1).padStart(3, '0')}`;

  return (
    <div className="space-y-6">
      <PageHeader title="Kelola Pengguna" role={currentUser?.role} />

      {/* Card */}
      <div className="overflow-hidden rounded-xl border border-mediva-border-soft bg-white shadow-sm">
        {/* Card Header */}
<<<<<<< HEAD
        <div className="flex flex-wrap items-center justify-between gap-4 border-b border-gray-100 px-6 py-4">
=======
        <div className="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-6 py-4">
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
          <SearchInput
            value={search}
            onChange={setSearch}
            placeholder="Telusuri username atau no HP"
            className="w-full sm:w-80 lg:w-1/3"
          />
<<<<<<< HEAD
          <button
            type="button"
            onClick={openCreateModal}
            className="flex items-center gap-2 rounded-lg bg-mediva-primary px-4 py-2 text-sm font-medium text-white transition hover:bg-mediva-primary/90"
          >
            <UserPlusIcon className="h-4 w-4" aria-hidden="true" />
            <span>Tambah Pengguna</span>
          </button>
=======

          <div className="flex flex-wrap items-center gap-3">
            {/* Filter Role */}
            <div className="relative">
              <FunnelIcon
                className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500"
                aria-hidden="true"
              />
              <select
                value={roleFilter}
                onChange={(e) => setRoleFilter(e.target.value)}
                aria-label="Filter peran pengguna"
                className="h-[38px] cursor-pointer appearance-none rounded-lg border border-mediva-border bg-white py-2 pl-9 pr-9 text-sm font-medium text-slate-700 shadow-sm transition-colors hover:border-mediva-primary/60 focus:border-mediva-primary focus:outline-none focus:ring-2 focus:ring-mediva-primary/20"
              >
                {ROLE_FILTER_OPTIONS.map((option) => (
                  <option key={option.value} value={option.value}>
                    {option.label}
                  </option>
                ))}
              </select>
              <ChevronDownIcon
                className="pointer-events-none absolute right-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500"
                aria-hidden="true"
              />
            </div>

            <button
              type="button"
              onClick={openCreateModal}
              className="flex h-[38px] items-center gap-2 rounded-lg bg-mediva-primary px-4 py-2 text-sm font-medium text-white transition-colors hover:bg-mediva-primary/90 focus:outline-none focus:ring-2 focus:ring-mediva-primary/30"
            >
              <UserPlusIcon className="h-4 w-4" aria-hidden="true" />
              <span>Tambah Pengguna</span>
            </button>
          </div>
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
        </div>

        {/* Table */}
        <div className="overflow-x-auto">
          <table className="w-full bg-white text-sm">
            <thead>
              <tr className="bg-mediva-primary text-white">
                <th className="px-6 py-3.5 text-left font-semibold">Kode</th>
                <th className="px-6 py-3.5 text-left font-semibold">Username</th>
                <th className="px-6 py-3.5 text-left font-semibold">No HP</th>
                <th className="px-6 py-3.5 text-left font-semibold">Peran</th>
                <th className="px-6 py-3.5 text-left font-semibold">Status</th>
                <th className="px-6 py-3.5 text-center font-semibold">Aksi</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100 bg-white">
              {loading ? (
                <TableSkeletonRows columns={6} rows={6} />
              ) : users.length === 0 ? (
                <tr>
<<<<<<< HEAD
                  <td colSpan={6} className="bg-white py-12 text-center text-gray-400">
                    Tidak ada pengguna ditemukan.
                  </td>
                </tr>
              ) : (
                users.map((user, index) => (
                  <tr
                    key={user.id ?? index}
                    className={`transition ${
                      user.is_active
                        ? 'bg-white hover:bg-mediva-page/40'
                        : 'bg-[#FEE2E2]/65 hover:bg-[#FEE2E2]/90'
                    }`}
                  >
                    <td className="px-6 py-4 font-medium text-mediva-primary">
                      {formatCode(user, index)}
                    </td>
                    <td className="px-6 py-4 font-medium text-gray-800">{user.username}</td>
                    <td className="px-6 py-4 text-gray-700">{user.no_hp ?? '-'}</td>
                    <td className="px-6 py-4 text-gray-700">{user.role}</td>
                    <td className="px-6 py-4">
                      <StatusBadge status={user.is_active ? 'Aktif' : 'Nonaktif'} />
                    </td>
                    <td className="px-6 py-4">
                      <div className="flex items-center justify-center gap-2">
                        <button
                          type="button"
                          onClick={() => openEditModal(user)}
                          title="Edit"
                          aria-label={`Edit ${user.username}`}
                          className="rounded-lg p-1.5 text-mediva-primary transition hover:bg-mediva-page"
                        >
                          <PencilSquareIcon className="h-5 w-5" aria-hidden="true" />
                        </button>
                        <button
                          type="button"
                          onClick={() => confirmDelete(user)}
                          title="Hapus"
                          aria-label={`Hapus ${user.username}`}
                          className="rounded-lg p-1.5 text-red-600 transition hover:bg-red-100"
                        >
                          <TrashIcon className="h-5 w-5" aria-hidden="true" />
                        </button>
                      </div>
                    </td>
                  </tr>
                ))
=======
                  <td colSpan={6} className="bg-white py-12 text-center text-slate-500">
                    {roleFilter === 'pembeli'
                      ? 'Tidak ada akun Pembeli ditemukan.'
                      : 'Tidak ada akun Pengguna Web ditemukan.'}
                  </td>
                </tr>
              ) : (
                users.map((user, index) => {
                  const roleKey = (user.role ?? '').toLowerCase();
                  const roleBadge = ROLE_BADGE_MAP[roleKey] ?? {
                    label: user.role ?? '-',
                    className: 'border-slate-200 bg-slate-50 text-slate-700',
                  };

                  return (
                    <tr
                      key={user.id ?? index}
                      className={`transition ${
                        user.is_active
                          ? 'bg-white hover:bg-mediva-page/40'
                          : 'bg-[#FEE2E2]/65 hover:bg-[#FEE2E2]/90'
                      }`}
                    >
                      <td className="px-6 py-4 font-medium text-mediva-primary">
                        {formatCode(user, index)}
                      </td>
                      <td className="px-6 py-4 font-medium text-gray-800">{user.username}</td>
                      <td className="px-6 py-4 text-gray-700">{user.no_hp ?? '-'}</td>
                      <td className="px-6 py-4">
                        <span
                          className={`inline-flex items-center rounded-full border px-2.5 py-0.5 text-xs font-semibold ${roleBadge.className}`}
                        >
                          {roleBadge.label}
                        </span>
                      </td>
                      <td className="px-6 py-4">
                        <StatusBadge status={user.is_active ? 'Aktif' : 'Nonaktif'} />
                      </td>
                      <td className="px-6 py-4">
                        <div className="flex items-center justify-center gap-2">
                          <button
                            type="button"
                            onClick={() => openEditModal(user)}
                            title="Edit"
                            aria-label={`Edit ${user.username}`}
                            className="rounded-lg p-1.5 text-mediva-primary transition hover:bg-mediva-page"
                          >
                            <PencilSquareIcon className="h-5 w-5" aria-hidden="true" />
                          </button>
                          <button
                            type="button"
                            onClick={() => confirmDelete(user)}
                            title="Hapus"
                            aria-label={`Hapus ${user.username}`}
                            className="rounded-lg p-1.5 text-red-600 transition hover:bg-red-100"
                          >
                            <TrashIcon className="h-5 w-5" aria-hidden="true" />
                          </button>
                        </div>
                      </td>
                    </tr>
                  );
                })
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
              )}
            </tbody>
          </table>
        </div>
      </div>

      {/* Modal Tambah/Edit */}
      {showModal && (
        <ModalPortal destructive={false} onBackdropClick={closeModal}>
          <div className="mediva-modal-in max-h-[90vh] w-full max-w-md overflow-y-auto rounded-xl border border-mediva-border bg-white shadow-[0_24px_60px_-15px_rgba(15,23,42,0.28)]">
            <div className="flex items-center justify-between border-b border-gray-100 px-6 py-4">
              <h3 className="text-base font-semibold text-gray-800">
                {editingUser ? 'Edit Pengguna' : 'Tambah Pengguna Baru'}
              </h3>
              <button
                type="button"
                onClick={closeModal}
                aria-label="Tutup modal"
                className="rounded-lg p-1 text-gray-400 transition hover:bg-gray-100 hover:text-gray-600"
              >
                <XMarkIcon className="h-5 w-5" aria-hidden="true" />
              </button>
            </div>

            <form onSubmit={handleSubmit} noValidate className="space-y-4 px-6 py-5">
              {formError && (
                <div className="rounded-lg border border-red-200 bg-red-50 px-4 py-2.5 text-sm text-red-700">
                  {formError}
                </div>
              )}

              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">
                  Username <span className="text-red-500">*</span>
                </label>
                <input
                  type="text"
                  name="username"
                  maxLength={50}
                  value={form.username}
                  onChange={handleFormChange}
                  placeholder="Contoh: staf_apotek1"
                  className={`w-full rounded-lg border px-3 py-2 text-sm text-gray-800 focus:outline-none focus:ring-1 ${
                    fieldErrors.username
                      ? 'border-red-400 bg-red-50/30 focus:border-red-500 focus:ring-red-200'
                      : 'border-gray-200 focus:border-mediva-primary focus:ring-mediva-primary/30'
                  }`}
                />
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">
                  No HP <span className="text-red-500">*</span>
                </label>
                <input
                  type="text"
                  name="no_hp"
                  maxLength={20}
                  value={form.no_hp}
                  onChange={handleFormChange}
                  placeholder="081234567890"
                  className={`w-full rounded-lg border px-3 py-2 text-sm text-gray-800 focus:outline-none focus:ring-1 ${
                    fieldErrors.no_hp
                      ? 'border-red-400 bg-red-50/30 focus:border-red-500 focus:ring-red-200'
                      : 'border-gray-200 focus:border-mediva-primary focus:ring-mediva-primary/30'
                  }`}
                />
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">Peran</label>
                <select
                  name="role"
                  value={form.role}
                  onChange={handleFormChange}
                  className={`w-full rounded-lg border bg-white px-3 py-2 text-sm text-gray-800 focus:outline-none focus:ring-1 ${
                    fieldErrors.role
                      ? 'border-red-400 bg-red-50/30 focus:border-red-500 focus:ring-red-200'
                      : 'border-gray-200 focus:border-mediva-primary focus:ring-mediva-primary/30'
                  }`}
                >
                  {(editingUser?.role?.toLowerCase() === 'pembeli'
                    ? [...ROLE_OPTIONS, { value: 'pembeli', label: 'Pembeli' }]
                    : ROLE_OPTIONS
                  ).map((r) => (
                    <option key={r.value} value={r.value}>
                      {r.label}
                    </option>
                  ))}
                </select>
                {fieldErrors.role && (
                  <p className="mt-1 text-xs text-red-600">{fieldErrors.role}</p>
                )}
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">
                  Password {!editingUser && <span className="text-red-500">*</span>}
                  {editingUser && (
                    <span className="text-gray-400"> (kosongkan jika tidak diubah)</span>
                  )}
                </label>
                <div className="relative">
                  <input
                    type={showPassword ? 'text' : 'password'}
                    name="password"
                    value={form.password}
                    onChange={handleFormChange}
                    placeholder={`Minimal ${MIN_PASSWORD_LENGTH} karakter`}
                    className={`w-full rounded-lg border py-2 pl-3 pr-10 text-sm text-gray-800 focus:outline-none focus:ring-1 ${
                      fieldErrors.password
                        ? 'border-red-400 bg-red-50/30 focus:border-red-500 focus:ring-red-200'
                        : 'border-gray-200 focus:border-mediva-primary focus:ring-mediva-primary/30'
                    }`}
                  />
                  <button
                    type="button"
                    onClick={() => setShowPassword((prev) => !prev)}
                    aria-label={showPassword ? 'Sembunyikan password' : 'Lihat password'}
                    className="absolute right-2.5 top-1/2 -translate-y-1/2 rounded p-1 text-gray-400 hover:text-gray-600"
                  >
                    {showPassword ? (
                      <EyeSlashIcon className="h-4 w-4" aria-hidden="true" />
                    ) : (
                      <EyeIcon className="h-4 w-4" aria-hidden="true" />
                    )}
                  </button>
                </div>
                {fieldErrors.password ? (
                  <p className="mt-1 text-xs text-red-600">{fieldErrors.password}</p>
                ) : (
                  <p className="mt-1 text-xs text-gray-500">
                    Minimal {MIN_PASSWORD_LENGTH} karakter
                    {form.password ? ` (${form.password.length}/${MIN_PASSWORD_LENGTH})` : ''}.
                  </p>
                )}
              </div>

              <div>
                <label className="mb-1 block text-xs font-medium text-gray-600">
                  Konfirmasi Password {!editingUser && <span className="text-red-500">*</span>}
                </label>
                <div className="relative">
                  <input
                    type={showConfirmPassword ? 'text' : 'password'}
                    name="password_confirmation"
                    value={form.password_confirmation}
                    onChange={handleFormChange}
                    placeholder="Ulangi password"
                    className={`w-full rounded-lg border py-2 pl-3 pr-10 text-sm text-gray-800 focus:outline-none focus:ring-1 ${
                      fieldErrors.password_confirmation
                        ? 'border-red-400 bg-red-50/30 focus:border-red-500 focus:ring-red-200'
                        : 'border-gray-200 focus:border-mediva-primary focus:ring-mediva-primary/30'
                    }`}
                  />
                  <button
                    type="button"
                    onClick={() => setShowConfirmPassword((prev) => !prev)}
                    aria-label={showConfirmPassword ? 'Sembunyikan konfirmasi password' : 'Lihat konfirmasi password'}
                    className="absolute right-2.5 top-1/2 -translate-y-1/2 rounded p-1 text-gray-400 hover:text-gray-600"
                  >
                    {showConfirmPassword ? (
                      <EyeSlashIcon className="h-4 w-4" aria-hidden="true" />
                    ) : (
                      <EyeIcon className="h-4 w-4" aria-hidden="true" />
                    )}
                  </button>
                </div>

              </div>

              <div className="flex justify-end gap-3 pt-2">
                <button
                  type="button"
                  onClick={closeModal}
                  className="rounded-lg border border-gray-200 px-4 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-50"
                >
                  Batal
                </button>
                <button
                  type="submit"
                  disabled={submitting}
                  className="rounded-lg bg-mediva-primary px-5 py-2 text-sm font-medium text-white transition hover:bg-mediva-primary/90 disabled:opacity-60"
                >
                  {submitting ? 'Menyimpan...' : 'Simpan'}
                </button>
              </div>
            </form>
          </div>
        </ModalPortal>
      )}

      {/* Modal Konfirmasi Delete */}
      {deletingUser && (
        <ModalPortal destructive={true} onBackdropClick={cancelDelete}>
          <div className="mediva-modal-in w-full max-w-sm rounded-xl bg-white p-6 shadow-xl">
            <div className="mb-4 flex items-center justify-center">
              <div className="flex h-12 w-12 items-center justify-center rounded-full bg-red-100">
                <TrashIcon className="h-6 w-6 text-red-600" aria-hidden="true" />
              </div>
            </div>
            <h3 className="mb-2 text-center text-base font-semibold text-gray-800">
              Hapus Pengguna
            </h3>
            <p className="mb-6 text-center text-sm text-gray-500">
              Yakin ingin menghapus pengguna <strong className="text-gray-800">{deletingUser.username}</strong>? Tindakan ini tidak dapat dibatalkan.
            </p>
            <div className="flex justify-center gap-3">
              <button
                type="button"
                onClick={cancelDelete}
                className="rounded-lg border border-gray-200 px-5 py-2 text-sm font-medium text-gray-600 transition hover:bg-gray-50"
              >
                Batal
              </button>
              <button
                type="button"
                onClick={handleDelete}
                className="rounded-lg bg-red-600 px-5 py-2 text-sm font-medium text-white transition hover:bg-red-700"
              >
                Ya, Hapus
              </button>
            </div>
          </div>
        </ModalPortal>
      )}
    </div>
  );
}
