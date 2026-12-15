<?php

use App\Http\Middleware\RoleMiddleware;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        api: __DIR__ . '/../routes/api.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
        then: function (): void {
            \Illuminate\Support\Facades\RateLimiter::for('login', function (Request $request) {
                // Maks 5 percobaan login per menit per IP
                return \Illuminate\Cache\RateLimiting\Limit::perMinute(5)
                    ->by($request->ip())
                    ->response(fn() => response()->json([
                        'status'  => 'error',
                        'message' => 'Terlalu banyak percobaan login. Coba lagi dalam 1 menit.',
                    ], 429));
            });

            \Illuminate\Support\Facades\RateLimiter::for('otp', function (Request $request) {
                // Maks 3 permintaan OTP per menit per IP
                return \Illuminate\Cache\RateLimiting\Limit::perMinute(2)
                    ->by($request->ip())
                    ->response(fn() => response()->json([
                        'status'  => 'error',
                        'message' => 'Terlalu banyak permintaan OTP. Coba lagi dalam 1 menit.',
                    ], 429));
            });

            \Illuminate\Support\Facades\RateLimiter::for('ai', function (Request $request) {
                // Maks 10 request AI per menit per user (atau per IP jika belum login)
                $key = $request->user()?->id ?? $request->ip();

                return \Illuminate\Cache\RateLimiting\Limit::perMinute(5)
                    ->by($key)
                    ->response(fn() => response()->json([
                        'status'  => 'error',
                        'message' => 'Terlalu banyak permintaan ke AI. Coba lagi dalam 1 menit.',
                    ], 429));
            });
        }
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'role' => RoleMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(function (Request $request, \Throwable $e): bool {
            return $request->is('api/*') || $request->expectsJson();
        });

        $exceptions->render(function (ValidationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Data yang dikirim tidak valid.',
                    'errors'  => $e->errors(),
                ], 422);
            }
        });

        // Render AuthenticationException -> 401 JSON
        $exceptions->render(function (AuthenticationException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Tidak terautentikasi. Silakan login terlebih dahulu.',
                ], 401);
            }
        });

        // Render NotFoundHttpException -> 404 JSON
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Endpoint atau resource tidak ditemukan.',
                ], 404);
            }
        });

        // Render MethodNotAllowedHttpException -> 405 JSON
        $exceptions->render(function (MethodNotAllowedHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'HTTP method tidak diizinkan untuk endpoint ini.',
                ], 405);
            }
        });

        // Render QueryException -> pesan aman tanpa membocorkan SQLSTATE/host/query ke client
        $exceptions->render(function (QueryException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                Log::error('Database query error on API request', [
                    'path' => $request->path(),
                    'sql_state' => $e->getCode(),
                    'message' => $e->getMessage(),
                ]);

                $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());

                if ($sqlState === '22003') {
                    return response()->json([
                        'status'  => 'error',
                        'message' => 'Nilai angka melebihi batas yang diperbolehkan.',
                    ], 422);
                }

                if ($sqlState === '23505') {
                    return response()->json([
                        'status'  => 'error',
                        'message' => 'Data yang dimasukkan sudah terdaftar di sistem.',
                    ], 422);
                }

                if ($sqlState === '23503') {
                    return response()->json([
                        'status'  => 'error',
                        'message' => 'Data tidak dapat diproses karena masih terkait dengan data lain.',
                    ], 422);
                }

                return response()->json([
                    'status'  => 'error',
                    'message' => 'Terjadi kesalahan saat memproses data. Silakan periksa input Anda atau coba lagi.',
                ], 500);
            }
        });

<<<<<<< HEAD
=======
        // Render Throttle / TooManyRequests -> 429 JSON Bahasa Indonesia (pertahankan header Retry-After)
        $exceptions->render(function (ThrottleRequestsException|TooManyRequestsHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'status'  => 'error',
                    'message' => 'Terlalu banyak percobaan. Silakan coba lagi nanti.',
                ], 429, $e->getHeaders());
            }
        });

>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
        // Fallback aman untuk exception tak terduga lainnya di API (cegah kebocoran stack trace/host)
        $exceptions->render(function (\Throwable $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                if ($e instanceof HttpExceptionInterface) {
<<<<<<< HEAD
                    return response()->json([
                        'status'  => 'error',
                        'message' => $e->getMessage() ?: 'Permintaan tidak dapat diproses.',
                    ], $e->getStatusCode());
=======
                    $status = $e->getStatusCode();
                    $rawMessage = trim((string) $e->getMessage());
                    $lower = strtolower($rawMessage);

                    $localizedMessage = match (true) {
                        $status === 429 || str_contains($lower, 'too many attempts') || str_contains($lower, 'too many requests')
                            => 'Terlalu banyak percobaan. Silakan coba lagi nanti.',
                        $status === 401 || str_contains($lower, 'unauthenticated')
                            => 'Tidak terautentikasi. Silakan masuk terlebih dahulu.',
                        $status === 403 || str_contains($lower, 'forbidden') || str_contains($lower, 'unauthorized')
                            => 'Anda tidak memiliki akses untuk melakukan tindakan ini.',
                        $status === 404 || $lower === 'not found'
                            => 'Data atau endpoint tidak ditemukan.',
                        $status === 405 || str_contains($lower, 'method not allowed')
                            => 'Metode permintaan tidak diizinkan untuk endpoint ini.',
                        $status === 503 || str_contains($lower, 'service unavailable')
                            => 'Layanan sedang tidak tersedia. Silakan coba beberapa saat lagi.',
                        $rawMessage === '' || $lower === 'server error' || $lower === 'internal server error'
                            => 'Permintaan tidak dapat diproses. Silakan coba lagi.',
                        default => $rawMessage,
                    };

                    return response()->json([
                        'status'  => 'error',
                        'message' => $localizedMessage,
                    ], $status, $e->getHeaders());
>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
                }

                Log::error('Unhandled API exception', [
                    'path' => $request->path(),
                    'exception' => get_class($e),
                    'message' => $e->getMessage(),
                ]);

                return response()->json([
                    'status'  => 'error',
                    'message' => 'Terjadi kesalahan internal pada server. Silakan coba beberapa saat lagi.',
                ], 500);
            }
        });
    })
    ->create();
