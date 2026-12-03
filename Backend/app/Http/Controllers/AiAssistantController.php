<?php

namespace App\Http\Controllers;

use App\Http\Requests\AiChatRequest;
use App\Services\AiAssistantService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;

class AiAssistantController extends Controller
{
    use ApiResponse;

    public function __construct(private AiAssistantService $aiAssistantService)
    {
    }

    /**
     * POST /api/ai/chat - Konsultasi informasi obat melalui Mediva AI Assistant.
     */
    public function chat(AiChatRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->aiAssistantService->chat(
            $validated['message'],
            $validated['history'] ?? []
        );

        if (!$result['ok']) {
            return $this->error(
                $result['message'] ?? 'Layanan Mediva AI Assistant sedang tidak tersedia.',
                $result['status_code'] ?? 503
            );
        }

        return $this->success(
            $result['data'],
            'Respons Mediva AI Assistant berhasil diperoleh.'
        );
    }
}
