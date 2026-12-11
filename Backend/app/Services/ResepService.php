<?php

namespace App\Services;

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
        $query = Resep::with(['user', 'order', 'validator']);

        if (isset($filters['user_id'])) {
            $query->where('user_id', $filters['user_id']);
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
                    ->orWhereHas('order', fn ($o) => $o->where('order_code', $operator, $pattern));
            });
        }

        return $query->orderBy('created_at', 'desc')->orderBy('id', 'desc')->paginate(15);
    }

    public function getResepById($id)
    {
        return Resep::with(['user', 'order', 'validator'])->findOrFail($id);
    }

    public function createResep(array $data)
    {
        DB::beginTransaction();

        try {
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
                'order_id' => $data['order_id'] ?? null,
                'foto_resep' => $data['foto_resep'],
                'status' => 'menunggu_validasi',
                'validated_by' => null,
                'validated_at' => null,
            ]);

            Log::info('Resep created', ['resep_id' => $resep->id]);

            DB::commit();
            return $resep->load(['user', 'order']);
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
            $resep = Resep::findOrFail($id);

            $validStatuses = ['disetujui', 'ditolak'];
            if (!in_array($status, $validStatuses)) {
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
                'status' => $status,
                'validated_by' => $validatedBy
            ]);

            DB::commit();

            $this->notifikasiService->notifyResepValidated($resep);

            return $resep->load(['user', 'order', 'validator']);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Failed to validate resep: ' . $e->getMessage());
            throw $e;
        }
    }
}
