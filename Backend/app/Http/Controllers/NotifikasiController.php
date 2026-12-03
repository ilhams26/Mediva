<?php

namespace App\Http\Controllers;

use App\Http\Resources\NotifikasiResource;
use App\Services\NotifikasiService;
use App\Traits\ApiResponse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotifikasiController extends Controller
{
    use ApiResponse;

    public function __construct(private NotifikasiService $notifikasiService)
    {
    }

    /**
     * GET /api/notifications - Daftar notifikasi milik user yang login.
     */
    public function index(Request $request): JsonResponse
    {
        $perPage = max(1, min(100, (int) ($request->query('per_page') ?? 15)));
        $notifications = $this->notifikasiService->getUserNotifications((int) $request->user()->id, $perPage);

        return $this->success([
            'data'       => NotifikasiResource::collection($notifications),
            'pagination' => [
                'current_page' => $notifications->currentPage(),
                'last_page'    => $notifications->lastPage(),
                'per_page'     => $notifications->perPage(),
                'total'        => $notifications->total(),
            ],
        ], 'Daftar notifikasi berhasil diambil.');
    }

    /**
     * GET /api/notifications/unread-count - Jumlah notifikasi belum dibaca.
     */
    public function unreadCount(Request $request): JsonResponse
    {
        $count = $this->notifikasiService->getUnreadCount((int) $request->user()->id);

        return $this->success([
            'unread_count' => $count,
        ], 'Jumlah notifikasi belum dibaca berhasil diambil.');
    }

    /**
     * PATCH /api/notifications/{id}/read & PATCH /api/notifications/{id} - Tandai dibaca.
     */
    public function markAsRead(Request $request, int $id): JsonResponse
    {
        try {
            $notifikasi = $this->notifikasiService->markAsRead($id, (int) $request->user()->id);

            return $this->success(
                new NotifikasiResource($notifikasi),
                'Notifikasi berhasil ditandai telah dibaca.'
            );
        } catch (ModelNotFoundException) {
            return $this->notFound('Notifikasi tidak ditemukan.');
        } catch (AuthorizationException) {
            return $this->forbidden('Anda tidak memiliki akses ke notifikasi ini.');
        }
    }
}
