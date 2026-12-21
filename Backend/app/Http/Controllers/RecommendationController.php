<?php

namespace App\Http\Controllers;

use App\Http\Resources\ObatResource;
use App\Services\RecommendationService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RecommendationController extends Controller
{
    use ApiResponse;

    public function __construct(private RecommendationService $recommendationService)
    {
    }

    /**
     * GET /api/katalog/rekomendasi - Rekomendasi produk cerdas (publik atau opsional auth Sanctum).
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user('sanctum');
        $limit = max(1, min(30, (int) ($request->query('limit') ?? 10)));
        $contextObatId = $request->query('obat_id') ? (int) $request->query('obat_id') : null;

        $result = $this->recommendationService->getRecommendations($user, $limit, $contextObatId);

        $cacheControl = $user !== null
            ? 'private, max-age=60'
            : 'public, max-age=60, stale-while-revalidate=120';

        return $this->success([
            'data' => ObatResource::collection($result['items']),
            'meta' => [
                'personalized' => $user !== null,
                'strategy'     => $result['strategy'],
                'total'        => $result['items']->count(),
            ],
        ], 'Rekomendasi produk berhasil diambil.')
            ->header('Cache-Control', $cacheControl);
    }
}
