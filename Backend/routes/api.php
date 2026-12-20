<?php

use App\Http\Controllers\AiAssistantController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BatchController;
use App\Http\Controllers\ForgotPasswordController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\KategoriController;
use App\Http\Controllers\KasirController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\ObatController;
use App\Http\Controllers\OrdersController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\ResepController;
use App\Http\Controllers\StockMovementController;
use App\Http\Controllers\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// PUBLIC ENDPOINTS

Route::get('/health', [HealthController::class, 'check'])->name('health');

// Product Catalog — Katalog publik (akses tanpa auth khusus; untuk pembeli & staf/admin)
Route::get('/katalog/kategoris', [KategoriController::class, 'index'])->name('katalog.kategoris');
Route::get('/katalog/obats', [ObatController::class, 'catalogIndex'])->name('katalog.obats');
Route::get('/katalog/obats/{id}', [ObatController::class, 'catalogShow'])->name('katalog.obats.show');
Route::get('/katalog/rekomendasi', [RecommendationController::class, 'index'])->name('katalog.rekomendasi');

// Authentication
Route::post('/register', [AuthController::class, 'register'])
    ->name('register')
    ->middleware('throttle:1,5');

Route::post('/verify-otp-register', [AuthController::class, 'verifyOtpRegister'])
    ->name('verify-otp-register')
    ->middleware('throttle:5,10');

Route::post('/login', [AuthController::class, 'login'])
    ->name('login')
    ->middleware('throttle:5,1');

// OTP & Forgot Password
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendOtp'])
    ->name('forgot-password')
    ->middleware('throttle:3,10');

Route::post('/verify-otp', [ForgotPasswordController::class, 'verifyOtp'])
    ->name('verify-otp')
    ->middleware('throttle:5,10');

Route::post('/reset-password', [ForgotPasswordController::class, 'resetPassword'])
    ->name('reset-password')
    ->middleware('throttle:3,10');

// PROTECTED ENDPOINTS

Route::middleware('auth:sanctum')->group(function () {

    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::post('/change-password', [AuthController::class, 'changePassword'])->name('change-password');
    Route::get('/user', fn (Request $request) => $request->user())->name('user');

    // Profile pengguna yang sedang login (pembeli / staf / admin)
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::post('/profile/avatar', [ProfileController::class, 'uploadAvatar'])->name('profile.avatar.upload');
    Route::delete('/profile/avatar', [ProfileController::class, 'deleteAvatar'])->name('profile.avatar.delete');

    // Notifications (Fase 8)
    Route::prefix('notifications')->group(function () {
        Route::get('/', [NotifikasiController::class, 'index'])->name('notifications.index');
        Route::get('/unread-count', [NotifikasiController::class, 'unreadCount'])->name('notifications.unread-count');
        Route::patch('/{id}/read', [NotifikasiController::class, 'markAsRead'])->name('notifications.read');
        Route::patch('/{id}', [NotifikasiController::class, 'markAsRead'])->name('notifications.mark-read');
    });

    // Mediva AI Assistant (Fase 7)
    Route::post('/ai/chat', [AiAssistantController::class, 'chat'])
        ->middleware('throttle:20,1')
        ->name('ai.chat');

    // Dashboard (Admin & Staf)
    Route::get('/dashboard/stats', [ObatController::class, 'dashboardStats'])
        ->middleware('role:staf,admin')
        ->name('dashboard.stats');

    // Admin only
    Route::middleware('role:admin')->group(function () {
        Route::get('/obat/count', [ObatController::class, 'count'])->name('obat.count');

        // User Management
        Route::prefix('users')->group(function () {
            Route::get('/', [UserController::class, 'index']);
            Route::post('/', [UserController::class, 'store']);
            Route::get('/{id}', [UserController::class, 'show']);
            Route::put('/{id}', [UserController::class, 'update']);
            Route::delete('/{id}', [UserController::class, 'destroy']);
            Route::patch('/{id}/status', [UserController::class, 'toggleStatus']);
        });
    });

    // Orders (Mobile Order oleh pembeli; operasional daftar/detail/update/confirm oleh staf — Admin dilarang)
    Route::prefix('orders')->group(function () {
        Route::get('/', [OrdersController::class, 'index'])
            ->middleware('role:pembeli,staf')
            ->name('orders.index');
        Route::post('/', [OrdersController::class, 'store'])
            ->middleware('role:pembeli,staf')
            ->name('orders.store');
        Route::get('/{id}', [OrdersController::class, 'show'])
            ->middleware('role:pembeli,staf')
            ->name('orders.show');
        Route::patch('/{id}/status', [OrdersController::class, 'updateStatus'])
            ->name('orders.updateStatus')
            ->middleware('role:staf');
        Route::post('/{id}/confirm-payment', [OrdersController::class, 'confirmPayment'])
            ->name('orders.confirm-payment')
            ->middleware('role:staf');
        Route::post('/{id}/pay', [PaymentController::class, 'initiate'])
            ->name('orders.pay')
            ->middleware('role:pembeli,staf');
        Route::post('/{id}/cancel', [OrdersController::class, 'cancel'])
            ->name('orders.cancel')
            ->middleware('role:pembeli,staf');
    });

    // Resep (Upload khusus pembeli; lihat pembeli/staf; validasi khusus staf)
    Route::prefix('resep')->group(function () {
        Route::get('/', [ResepController::class, 'index'])
            ->middleware('role:pembeli,staf')
            ->name('resep.index');
        Route::post('/', [ResepController::class, 'store'])
            ->middleware('role:pembeli')
            ->name('resep.store');
        Route::get('/{id}/foto', [ResepController::class, 'showPhoto'])
            ->whereNumber('id')
            ->middleware('role:pembeli,staf')
            ->name('resep.photo');
        Route::get('/{id}', [ResepController::class, 'show'])
            ->middleware('role:pembeli,staf')
            ->name('resep.show');
        Route::post('/{id}/validate', [ResepController::class, 'validate'])
            ->name('resep.validate')
            ->middleware('role:staf');
    });

    // Product Catalog — Read obat (staf & admin read-only)
    Route::middleware('role:staf,admin')->prefix('obat')->group(function () {
        Route::get('/', [ObatController::class, 'index'])->name('obat.index');
        Route::get('/{id}', [ObatController::class, 'show'])->name('obat.show');
    });

    // Product Catalog — Write obat (staf only)
    Route::middleware('role:staf')->prefix('obat')->group(function () {
        Route::post('/', [ObatController::class, 'store'])->name('obat.store');
        Route::put('/{id}', [ObatController::class, 'update'])->name('obat.update');
        Route::delete('/{id}', [ObatController::class, 'destroy'])->name('obat.destroy');
    });

    // Product Catalog — Management kategori (staf only)
    Route::middleware('role:staf')->prefix('kategoris')->group(function () {
        Route::post('/', [KategoriController::class, 'store'])->name('kategoris.store');
        Route::put('/{id}', [KategoriController::class, 'update'])->name('kategoris.update');
        Route::delete('/{id}', [KategoriController::class, 'destroy'])->name('kategoris.destroy');
    });

    // Stock & Batch Management — STAF ONLY (Admin dilarang mengakses operasional stok)
    Route::middleware('role:staf')->prefix('batches')->group(function () {
        Route::get('/', [BatchController::class, 'index'])->name('batches.index');
        Route::get('/{id}', [BatchController::class, 'show'])->name('batches.show');
        Route::post('/', [BatchController::class, 'store'])->name('batches.store');
        Route::put('/{id}/adjust', [BatchController::class, 'adjust'])->name('batches.adjust');
        Route::delete('/{id}', [BatchController::class, 'destroy'])->name('batches.destroy');
    });

    // Stock movement history — STAF ONLY
    Route::middleware('role:staf')->prefix('stock')->group(function () {
        Route::get('/movements', [StockMovementController::class, 'index'])->name('stock.movements');
    });

    // Sales report — ADMIN & STAF
    Route::middleware('role:admin,staf')->prefix('stock')->group(function () {
        Route::get('/sales-report', [StockMovementController::class, 'salesReport'])->name('stock.sales-report');
    });

    // POS Kasir — STAF ONLY
    Route::middleware('role:staf')
        ->post('/kasir/transaksi', [KasirController::class, 'store'])
        ->name('kasir.transaksi');
});

// PAYMENT WEBHOOK — Midtrans notification (signature-based, no auth user)
Route::post('/payment/midtrans/callback', [PaymentController::class, 'callback'])->name('payment.midtrans.callback');
