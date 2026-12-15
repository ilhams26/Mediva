<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class UserService
{
    /**
<<<<<<< HEAD
     * Ambil semua user (admin + staf saja), support search case-insensitive pada username & no_hp, paginate 10.
=======
     * Ambil daftar user dengan filter role (web = admin & staf, pembeli, admin, staf, atau all),
     * support search case-insensitive pada username & no_hp.
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
     */
    public function getAllUsers(?string $search = null, ?string $role = 'web', int $perPage = 10): LengthAwarePaginator
    {
        $keyword = trim((string) ($search ?? ''));
<<<<<<< HEAD
=======
        $roleFilter = strtolower(trim((string) ($role ?? 'web')));
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
        $operator = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
        $pattern = '%' . $escaped . '%';

<<<<<<< HEAD
        return User::query()
            ->whereIn('role', ['admin', 'staf'])
=======
        $query = User::query();

        if ($roleFilter === 'pembeli' || $roleFilter === 'admin' || $roleFilter === 'staf') {
            $query->where('role', $roleFilter);
        } elseif ($roleFilter !== 'all') {
            $query->whereIn('role', ['admin', 'staf']);
        }

        return $query
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
            ->when($keyword !== '', fn ($q) => $q->where(function ($sub) use ($operator, $pattern) {
                $sub->where('username', $operator, $pattern)
                    ->orWhere('no_hp', $operator, $pattern);
            }))
            ->orderBy('created_at', 'desc')
            ->paginate($perPage);
    }

    /**
     * Ambil satu user berdasarkan ID.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    public function getUserById(int $id): User
    {
        return User::findOrFail($id);
    }

    /**
     * Buat user baru. Kode user di-generate otomatis: USR-001, USR-002, dst.
     */
    public function createUser(array $data): User
    {
        $user = new User();
        $user->fill([
            'username'      => $data['username'],
            'no_hp'         => $data['no_hp'],
            'password'      => Hash::make($data['password']),
            'role'          => $data['role'],
            'jenis_kelamin' => $data['jenis_kelamin'] ?? null,
            'tanggal_lahir' => $data['tanggal_lahir'] ?? null,
            'is_active'     => true,
        ]);
        $user->save();

        return $user;
    }

    /**
     * Update data user berdasarkan ID.
     */
    public function updateUser(int $id, array $data): User
    {
        $user = $this->getUserById($id);

        $fillable = [
            'username'      => $data['username'],
            'no_hp'         => $data['no_hp'],
            'role'          => $data['role'],
            'jenis_kelamin' => $data['jenis_kelamin'] ?? null,
            'tanggal_lahir' => $data['tanggal_lahir'] ?? null,
        ];

        // Password hanya di-update jika disertakan
        if (!empty($data['password'])) {
            $fillable['password'] = Hash::make($data['password']);
        }

        $user->fill($fillable);
        $user->save();

        return $user;
    }

    /**
     * Hapus user berdasarkan ID.
     */
    public function deleteUser(int $id): void
    {
        $user = $this->getUserById($id);
        $user->delete();
    }

    /**
     * Toggle status is_active user.
     */
    public function toggleStatus(int $id): User
    {
        $user = $this->getUserById($id);
        $user->is_active = !$user->is_active;
        $user->save();

        return $user;
    }

    /**
     * Perbarui profil milik pengguna yang sedang login (tanpa mengubah role atau is_active).
     */
    public function updateProfile(User $user, array $data): User
    {
        $user->username = $data['username'];

        if (array_key_exists('tanggal_lahir', $data)) {
            $user->tanggal_lahir = $data['tanggal_lahir'];
        }

        if (array_key_exists('jenis_kelamin', $data)) {
            $user->jenis_kelamin = $data['jenis_kelamin'];
        }

        $user->save();

        return $user->fresh();
    }

    /**
     * Perbarui foto avatar milik pengguna yang sedang login dan hapus file avatar lama.
     */
    public function updateAvatar(User $user, string $storedPath, SecureImageUploadService $imageUploadService): User
    {
        $oldAvatar = $user->avatar;

        $user->avatar = $storedPath;
        $user->save();

        if ($oldAvatar && $oldAvatar !== $storedPath) {
            $imageUploadService->deleteStoredImage($oldAvatar);
        }

        return $user->fresh();
    }

    /**
     * Hapus foto avatar milik pengguna yang sedang login.
     */
    public function removeAvatar(User $user, SecureImageUploadService $imageUploadService): User
    {
        $oldAvatar = $user->avatar;

        $user->avatar = null;
        $user->save();

        if ($oldAvatar) {
            $imageUploadService->deleteStoredImage($oldAvatar);
        }

        return $user->fresh();
    }
}
