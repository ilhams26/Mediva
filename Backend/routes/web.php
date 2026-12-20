<?php

use App\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/payment/finish', [PaymentController::class, 'redirectResult'])->name('payment.midtrans.finish');
Route::get('/payment/error', [PaymentController::class, 'redirectResult'])->name('payment.midtrans.error');

Route::get('/storage/{folder}/{filename}', function (string $folder, string $filename) {
    $relativePath = "{$folder}/{$filename}";
    if (!Storage::disk('public')->exists($relativePath)) {
        abort(404);
    }

    $fullPath = Storage::disk('public')->path($relativePath);
    $imageInfo = @getimagesize($fullPath);
    $mime = match ($imageInfo[2] ?? null) {
        IMAGETYPE_JPEG => 'image/jpeg',
        IMAGETYPE_PNG => 'image/png',
        default => null,
    };

    if ($mime === null) {
        abort(404);
    }

    return response()->file($fullPath, [
        'Content-Type' => $mime,
        'X-Content-Type-Options' => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'",
        'Cache-Control' => 'public, max-age=86400',
    ]);
})
    ->whereIn('folder', ['obat', 'avatar'])
    ->where('filename', '^[A-Za-z0-9._-]+\.(jpg|jpeg|png)$')
    ->name('storage.public.image');
