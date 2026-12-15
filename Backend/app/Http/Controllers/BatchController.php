<?php

namespace App\Http\Controllers;

use App\Http\Requests\AdjustBatchRequest;
use App\Http\Requests\CreateBatchRequest;
use App\Http\Resources\BatchResource;
use App\Services\StockService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BatchController extends Controller
{
    use ApiResponse;

    public function __construct(private StockService $stockService)
    {
    }

    /**
     * GET /api/batches — Daftar batch stok (staf only).
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(200, (int) ($request->query('per_page') ?? 15)));

        $batches = $this->stockService->getBatches(
            $request->query('obat_id') ? (int) $request->query('obat_id') : null,
            $request->query('search') ? (string) $request->query('search') : null,
            $perPage
        );

        return $this->success([
            'data' => BatchResource::collection($batches),
            'pagination' => [
                'current_page' => $batches->currentPage(),
                'last_page' => $batches->lastPage(),
                'per_page' => $batches->perPage(),
                'total' => $batches->total(),
            ],
        ], 'Daftar batch berhasil diambil.');
    }

    /**
     * GET /api/batches/{id} — Detail batch stok (staf only).
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $batch = $this->stockService->getBatchById($id);

        if (!$batch) {
            return $this->notFound('Batch tidak ditemukan.');
        }

        return $this->success(new BatchResource($batch), 'Detail batch berhasil diambil.');
    }

    /**
     * POST /api/batches — Buat batch baru (staf only).
     */
    public function store(CreateBatchRequest $request): JsonResponse
    {
        $batch = $this->stockService->createBatch(
            $request->validated(),
            $request->user()?->id
        );

        return $this->created(new BatchResource($batch), 'Batch berhasil ditambahkan.');
    }

    /**
     * PUT /api/batches/{id}/adjust — Adjust jumlah_sisa batch (staf only).
     */
    public function adjust(AdjustBatchRequest $request, int $id): JsonResponse
    {
        $batch = $this->stockService->adjustBatch(
            $id,
            (int) $request->validated('jumlah_sisa'),
            $request->user()?->id,
            $request->validated('keterangan')
        );

        if (!$batch) {
            return $this->notFound('Batch tidak ditemukan.');
        }

        return $this->success(new BatchResource($batch), 'Jumlah stok batch berhasil diubah.');
    }

    /**
     * DELETE /api/batches/{id} — Hapus batch secara permanen (staf only).
     */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $deleted = $this->stockService->deleteBatch($id, $request->user()?->id);

        if (!$deleted) {
            return $this->notFound('Batch tidak ditemukan.');
        }

        return $this->success(null, 'Batch berhasil dihapus.');
    }
}
