<?php

namespace Tests\Unit;

use App\Http\Middleware\RoleMiddleware;
use App\Http\Requests\CreateOrderRequest;
use App\Http\Requests\CreatePosTransactionRequest;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\StockReservationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Mockery;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * Unit & route-policy tests yang aman dijalankan tanpa menyentuh database bersama (Supabase).
 * Memverifikasi:
 * - Authorization middleware (Admin ditolak pada stok/batch/kasir/validasi resep; tetap boleh baca Data Obat)
 * - Pemisahan aturan Mobile Order vs Offline POS
 * - Validasi POS Cash & QRIS Manual (tanpa Midtrans)
 * - Durasi reservasi Mobile (15 menit Midtrans, 48 jam tunai)
 * - Verifikasi signature Midtrans (PaymentService tetap utuh)
 */
class OrderAndAuthorizationRulesTest extends TestCase
{
    public function test_stock_batch_and_pos_routes_require_staf_only_middleware(): void
    {
        $stafOnlyRoutes = [
            'batches.index',
            'batches.show',
            'batches.store',
            'batches.adjust',
            'stock.movements',
            'kasir.transaksi',
            'orders.updateStatus',
            'orders.confirm-payment',
            'resep.validate',
            'obat.store',
            'obat.update',
            'obat.destroy',
            'kategoris.store',
            'kategoris.update',
            'kategoris.destroy',
        ];

        foreach ($stafOnlyRoutes as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Route {$routeName} tidak ditemukan.");

            $middleware = $route->gatherMiddleware();
            $this->assertContains('role:staf', $middleware, "Route {$routeName} harus dibatasi role:staf.");
            $this->assertNotContains('role:staf,admin', $middleware, "Route {$routeName} tidak boleh mengizinkan admin.");
        }
    }

    public function test_admin_retains_read_only_access_to_data_obat_routes(): void
    {
        foreach (['obat.index', 'obat.show'] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route);
            $this->assertContains('role:staf,admin', $route->gatherMiddleware());
        }
    }

    public function test_resep_upload_route_is_restricted_to_pembeli_only(): void
    {
        $route = Route::getRoutes()->getByName('resep.store');
        $this->assertNotNull($route);
        $this->assertContains('role:pembeli', $route->gatherMiddleware());
    }

    public function test_role_middleware_rejects_admin_on_staf_only_endpoint(): void
    {
        $middleware = new RoleMiddleware();
        $admin = new User();
        $admin->role = 'admin';

        $request = Request::create('/api/batches', 'GET');
        $request->setUserResolver(fn () => $admin);

        $response = $middleware->handle($request, fn () => response()->json(['ok' => true]), 'staf');

        $this->assertSame(Response::HTTP_FORBIDDEN, $response->getStatusCode());
    }

    public function test_role_middleware_allows_staf_on_staf_only_endpoint(): void
    {
        $middleware = new RoleMiddleware();
        $staf = new User();
        $staf->role = 'staf';

        $request = Request::create('/api/batches', 'GET');
        $request->setUserResolver(fn () => $staf);

        $response = $middleware->handle($request, fn () => response()->json(['ok' => true]), 'staf');

        $this->assertSame(Response::HTTP_OK, $response->getStatusCode());
    }

    public function test_mobile_reservation_durations_match_business_decision(): void
    {
        $service = new StockReservationService();

        $midtransOrder = new Order(['metode_pembayaran' => 'midtrans']);
        $cashOrder = new Order(['metode_pembayaran' => 'cash']);

        $this->assertSame(15 * 60, $service->durasiReservasi($midtransOrder));
        $this->assertSame(48 * 3600, $service->durasiReservasi($cashOrder));
    }

    public function test_pos_request_only_authorizes_staf(): void
    {
        $admin = new User();
        $admin->role = 'admin';

        $staf = new User();
        $staf->role = 'staf';

        $adminReq = CreatePosTransactionRequest::create('/api/kasir/transaksi', 'POST');
        $adminReq->setUserResolver(fn () => $admin);
        $this->assertFalse($adminReq->authorize());

        $stafReq = CreatePosTransactionRequest::create('/api/kasir/transaksi', 'POST');
        $stafReq->setUserResolver(fn () => $staf);
        $this->assertTrue($stafReq->authorize());
    }

    public function test_order_service_rejects_midtrans_on_pos_flow(): void
    {
        $stockMock = Mockery::mock(StockReservationService::class);
        $service = new OrderService($stockMock);

        $this->expectException(ValidationException::class);

        $service->createOrder([
            'user_id' => null,
            'created_by' => 2,
            'order_source' => 'pos',
            'metode_pembayaran' => 'midtrans',
            'items' => [['obat_id' => 1, 'qty' => 1]],
        ]);
    }

    public function test_order_service_rejects_qris_on_pos_without_staff_confirmation(): void
    {
        $stockMock = Mockery::mock(StockReservationService::class);
        $service = new OrderService($stockMock);

        $this->expectException(ValidationException::class);

        $service->createOrder([
            'user_id' => null,
            'created_by' => 2,
            'order_source' => 'pos',
            'metode_pembayaran' => 'qris',
            'payment_confirmed' => false,
            'items' => [['obat_id' => 1, 'qty' => 1]],
        ]);
    }

    public function test_order_service_rejects_qris_on_mobile_flow(): void
    {
        $stockMock = Mockery::mock(StockReservationService::class);
        $service = new OrderService($stockMock);

        $this->expectException(ValidationException::class);

        $service->createOrder([
            'user_id' => 5,
            'created_by' => null,
            'order_source' => 'mobile',
            'metode_pembayaran' => 'qris',
            'items' => [['obat_id' => 1, 'qty' => 1]],
        ]);
    }

    public function test_create_order_request_separates_mobile_and_pos_payment_methods(): void
    {
        $mobileRequest = CreateOrderRequest::create('/api/orders', 'POST', [
            'order_source' => 'mobile',
            'metode_pembayaran' => 'midtrans',
        ]);
        $posRequest = CreateOrderRequest::create('/api/orders', 'POST', [
            'order_source' => 'pos',
            'metode_pembayaran' => 'qris',
        ]);

        $this->assertArrayHasKey('metode_pembayaran', $mobileRequest->rules());
        $this->assertArrayHasKey('payment_confirmed', $posRequest->rules());
    }

    public function test_midtrans_signature_verification_remains_intact(): void
    {
        config(['midtrans.server_key' => 'test-server-key']);

        $orderServiceMock = Mockery::mock(OrderService::class);
        $paymentService = new PaymentService($orderServiceMock);

        $validSig = hash('sha512', 'ORD-20261128-001' . '200' . '50000.00' . 'test-server-key');

        $this->assertTrue($paymentService->verifySignature([
            'order_id' => 'ORD-20261128-001',
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'signature_key' => $validSig,
        ]));

        $this->assertFalse($paymentService->verifySignature([
            'order_id' => 'ORD-20261128-001',
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'signature_key' => 'invalid-signature',
        ]));
    }
}
