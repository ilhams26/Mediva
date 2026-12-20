<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreateResepRequest;
use App\Http\Requests\ValidateResepRequest;
use App\Http\Resources\ResepResource;
use App\Services\ResepService;
use App\Services\SecureImageUploadService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ResepController extends Controller
{
    protected $resepService;

    protected SecureImageUploadService $imageUploadService;

    public function __construct(ResepService $resepService, SecureImageUploadService $imageUploadService)
    {
        $this->resepService = $resepService;
        $this->imageUploadService = $imageUploadService;
    }

    public function index(Request $request)
    {
        try {
            $user = $request->user();

            if (! in_array($user->role, ['pembeli', 'staf'], true)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akses ditolak. Hanya pembeli atau staf yang dapat melihat data resep.',
                ], 403);
            }

            $filters = [];
            if ($user->role === 'pembeli') {
                $filters['user_id'] = $user->id;
                if ($request->filled('obat_id')) {
                    $filters['obat_id'] = (int) $request->query('obat_id');
                }
                if ($request->filled('status')) {
                    $filters['status'] = (string) $request->query('status');
                }
            } else {
                $filters = $request->only(['user_id', 'obat_id', 'status', 'search']);
            }
            $filters['per_page'] = max(1, min(100, (int) ($request->query('per_page') ?? 15)));

            $reseps = $this->resepService->getAllResep($filters);

            return ResepResource::collection($reseps);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengambil data resep.',
            ], 500);
        }
    }

    public function store(CreateResepRequest $request)
    {
        $storedPhotoPath = null;

        try {
            $user = $request->user();

            // Resep hanya boleh diunggah melalui aplikasi mobile oleh role pembeli
            if ($user->role !== 'pembeli') {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akses ditolak. Unggah resep hanya tersedia untuk role pembeli.',
                ], 403);
            }

            $data = $request->validated();
            $data['user_id'] = $user->id;
            $storedPhotoPath = $this->imageUploadService->storeUploadedImage(
                $request->file('foto_resep'),
                'resep'
            );
            $data['foto_resep'] = $storedPhotoPath;

            $resep = $this->resepService->createResep($data);

            return (new ResepResource($resep))
                ->response()
                ->setStatusCode(201);
        } catch (ValidationException $e) {
            if ($storedPhotoPath !== null) {
                try {
                    $this->imageUploadService->deleteStoredImage($storedPhotoPath);
                } catch (\Throwable) {
                }
            }

            throw $e;
        } catch (\Exception $e) {
            if ($storedPhotoPath !== null) {
                try {
                    $this->imageUploadService->deleteStoredImage($storedPhotoPath);
                } catch (\Throwable) {
                }
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Gagal membuat resep.',
            ], 500);
        }
    }

    public function show(Request $request, $id)
    {
        try {
            $user = $request->user();

            if (! in_array($user->role, ['pembeli', 'staf'], true)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akses ditolak. Hanya pembeli atau staf yang dapat melihat detail resep.',
                ], 403);
            }

            $resep = $this->resepService->getResepById($id);

            if ($user->role === 'pembeli' && (int) $resep->user_id !== (int) $user->id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Anda tidak memiliki akses ke resep ini.',
                ], 403);
            }

            return new ResepResource($resep);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Resep tidak ditemukan.',
            ], 404);
        } catch (\Exception) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal mengambil detail resep.',
            ], 500);
        }
    }

    /**
     * GET /api/resep/{id}/foto — Sajikan foto resep dokter dari penyimpanan private
     * hanya untuk pemilik resep atau staf apotek yang berwenang.
     */
    public function showPhoto(Request $request, int $id)
    {
        try {
            $user = $request->user();

            if (! $user || ! in_array($user->role, ['pembeli', 'staf'], true)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Akses ditolak. Hanya pemilik resep atau staf yang dapat melihat foto resep.',
                ], 403);
            }

            $resep = $this->resepService->getResepById($id);

            if ($user->role === 'pembeli' && (int) $resep->user_id !== (int) $user->id) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Anda tidak memiliki akses ke foto resep ini.',
                ], 403);
            }

            $resolved = $this->imageUploadService->resolvePrivatePrescriptionFile($resep->foto_resep);
            if ($resolved === null) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Foto resep tidak ditemukan.',
                ], 404);
            }

            $response = response()->file($resolved['full_path'], [
                'Content-Type' => $resolved['mime'],
                'Content-Disposition' => 'inline; filename="resep-'.$resep->id.'.'.$resolved['extension'].'"',
                'X-Content-Type-Options' => 'nosniff',
                'Content-Security-Policy' => "default-src 'none'",
            ]);
            $response->setPrivate();
            $response->setMaxAge(0);
            $response->headers->addCacheControlDirective('no-store');
            $response->headers->removeCacheControlDirective('public');

            return $response;
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Resep tidak ditemukan.',
            ], 404);
        } catch (\Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memuat foto resep.',
            ], 500);
        }
    }

    public function validate(ValidateResepRequest $request, $id)
    {
        if ($request->user()->role !== 'staf') {
            return response()->json([
                'status' => 'error',
                'message' => 'Akses ditolak. Hanya staf yang dapat memvalidasi resep.',
            ], 403);
        }

        try {
            $resep = $this->resepService->validateResep(
                $id,
                $request->validated()['status'],
                $request->user()->id
            );

            return new ResepResource($resep);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 400);
        } catch (ModelNotFoundException) {
            return response()->json([
                'status' => 'error',
                'message' => 'Resep tidak ditemukan.',
            ], 404);
        } catch (\Exception) {
            return response()->json([
                'status' => 'error',
                'message' => 'Gagal memvalidasi resep.',
            ], 500);
        }
    }
}
