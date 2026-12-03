<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Services\UserService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    use ApiResponse;

    public function __construct(private UserService $userService)
    {
    }

    /**
     * GET /api/profile - Ambil profil pengguna yang sedang login.
     */
    public function show(Request $request): JsonResponse
    {
        return $this->success(
            new UserResource($request->user()),
            'Profil pengguna berhasil diambil.'
        );
    }

    /**
     * PUT /api/profile - Perbarui profil pengguna yang sedang login.
     */
    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $this->userService->updateProfile($request->user(), $request->validated());

        return $this->success(
            new UserResource($user),
            'Profil pengguna berhasil diperbarui.'
        );
    }
}
