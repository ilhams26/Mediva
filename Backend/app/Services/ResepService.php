<?php

namespace App\Services;

use App\Models\Obat;
use App\Models\Resep;
use App\Models\Order;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ResepService
{
    public function __construct(private ?NotifikasiService $notifikasiService = null)
    {
        $this->notifikasiService ??= app(NotifikasiService::class);
    }

    public function getAllResep($filters = [])
    {
        $query = Resep::with(['user', 'obat', 'order', 'validator']);

        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
        }

        if (!empty($filters['obat_id'])) {
            $query->where('obat_id', (int) $filters['obat_id']);
        }

        if (!empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }

        $keyword = trim((string) ($filters['search'] ?? ''));
        if ($keyword !== '') {
            $operator = DB::getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $keyword);
            $pattern = '%' . $escaped . '%';

            $query->where(function ($q) use ($operator, $pattern) {
                $q->whereHas('user', fn ($u) => $u->where('username', $operator, $pattern)->orWhere('no_hp', $operator, $pattern))
                    ->orWhereHas('obat', fn ($ob) => $ob->where('nama', $operator, $pattern))
                    ->orWhereHas('order', fn ($o) => $o->where('order_code', $operator, $pattern));
            });
        }

        $perPage = max(1, min(100, (int) ($filters['per_page'] ?? 15)));

        return $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->paginate($perPage);
    }

    public function getResepById($id)
    {
        return Resep::with(['user', 'obat', 'order', 'validator'])->findOrFail($id);
    }

    public function createResep(array $data)
    {
        DB::beginTransaction();

        try {
            $obatId = isset($data['obat_id']) ? (int) $data['obat_id'] : null;
            if (!$obatId) {
                throw ValidationException::withMessages([
                    'obat_id' => ['Obat keras yang terkait dengan resep wajib dipilih.'],
                ]);
            }

            $obat = Obat::where('id', $obatId)->where('is_active', true)->first();
            if (!$obat) {
                throw ValidationException::withMessages([
                    'obat_id' => ['Obat tidak ditemukan atau tidak aktif.'],
                ]);
            }

            if (strtolower((string) $obat->jenis) !== 'keras') {
                throw ValidationException::withMessages([
                    'obat_id' => ['Unggah resep hanya diperlukan untuk obat keras.'],
                ]);
            }

            if (!empty($data['order_id'])) {
                $order = Order::findOrFail($data['order_id']);
                if (
                    (int) $order->user_id !== (int) $data['user_id'] ||
                    ($order->order_source ?? 'mobile') !== 'mobile'
                ) {
                    throw ValidationException::withMessages([
                        'order_id' => ['Order tidak ditemukan atau tidak dapat ditautkan dengan akun Anda.'],
                    ]);
                }
            }

            $resep = Resep::create([
                'user_id' => $data['user_id'],
                'obat_id' => $obat->id,
                'order_id' => $data['order_id'] ?? null,
                'foto_resep' => $data['foto_resep'],
                'status' => 'menunggu_validasi',
                'validated_by' => null,
                'validated_at' => null,
            ]);

            Log::info('Resep created', ['resep_id' => $resep->id, 'obat_id' => $obat->id]);

            DB::commit();
            return $resep->load(['user', 'obat', 'order']);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to create resep: ' . $e->getMessage());
            throw $e;
        }
    }

    public function validateResep($id, string $status, int $validatedBy)
    {
        DB::beginTransaction();

        try {
            $resep = Resep::with(['obat', 'user', 'order'])->findOrFail($id);

            $validStatuses = ['disetujui', 'ditolak'];
            if (!in_array($status, $validStatuses, true)) {
                throw new \InvalidArgumentException('Status harus disetujui atau ditolak');
            }

            if ($resep->status !== 'menunggu_validasi') {
                throw new \InvalidArgumentException('Resep sudah divalidasi, tidak bisa diubah');
            }

            $resep->status = $status;
            $resep->validated_by = $validatedBy;
            $resep->validated_at = now();
            $resep->save();

            Log::info('Resep validated', [
                'resep_id' => $id,
                'obat_id' => $resep->obat_id,
                'status' => $status,
                'validated_by' => $validatedBy,
            ]);

            DB::commit();

            $resep->load(['user', 'obat', 'order', 'validator']);
            $this->notifikasiService->notifyResepValidated($resep);

            return $resep;
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to validate resep: ' . $e->getMessage());
            throw $e;
        }
    }
}
