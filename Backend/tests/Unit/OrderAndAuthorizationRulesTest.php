<?php

namespace Tests\Unit;

use App\Http\Middleware\RoleMiddleware;
use App\Http\Requests\AdjustBatchRequest;
use App\Http\Requests\CreateBatchRequest;
use App\Http\Requests\CreateObatRequest;
use App\Http\Requests\CreateOrderRequest;
use App\Http\Requests\CreatePosTransactionRequest;
use App\Http\Requests\CreateResepRequest;
use App\Http\Requests\UpdateObatRequest;
use App\Http\Resources\ObatResource;
use App\Http\Resources\ResepResource;
use App\Models\Obat;
use App\Models\Order;
use App\Models\Resep;
use App\Models\User;
use App\Services\OrderService;
use App\Services\PaymentService;
use App\Services\SecureImageUploadService;
use App\Services\StockReservationService;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Mockery;
use PDOException;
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

    public function test_order_read_routes_restrict_access_to_pembeli_and_staf_only(): void
    {
        foreach (['orders.index', 'orders.show'] as $routeName) {
            $route = Route::getRoutes()->getByName($routeName);
            $this->assertNotNull($route, "Route {$routeName} tidak ditemukan.");

            $middleware = $route->gatherMiddleware();
            $this->assertContains('role:pembeli,staf', $middleware, "Route {$routeName} harus dibatasi role:pembeli,staf.");
            $this->assertNotContains('role:staf,admin', $middleware, "Route {$routeName} tidak boleh mengizinkan admin.");
            $this->assertNotContains('role:admin,staf', $middleware, "Route {$routeName} tidak boleh mengizinkan admin.");
        }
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

        $rawIntSig = hash('sha512', 'ORD-20261128-001' . '200' . '50000' . 'test-server-key');
        $this->assertTrue($paymentService->verifySignature([
            'order_id' => 'ORD-20261128-001',
            'status_code' => '200',
            'gross_amount' => '50000',
            'signature_key' => $rawIntSig,
        ]));

        $this->assertFalse($paymentService->verifySignature([
            'order_id' => 'ORD-20261128-001',
            'status_code' => '200',
            'gross_amount' => '50000.00',
            'signature_key' => 'invalid-signature',
        ]));
    }

    public function test_payment_service_initiate_handles_snap_response_without_transaction_id_and_reuses_token(): void
    {
        require_once base_path('vendor/midtrans/midtrans-php/tests/MT_Tests.php');

        config([
            'midtrans.server_key' => 'Mid-server-test-key',
            'midtrans.client_key' => 'Mid-client-test-key',
            'midtrans.is_production' => false,
            'midtrans.notification_url' => 'https://example.ngrok-free.dev/api/payment/midtrans/callback',
        ]);

        $orderServiceMock = Mockery::mock(OrderService::class);
        $paymentService = new PaymentService($orderServiceMock);

        $order = new class extends Order {
            public function save(array $options = []): bool
            {
                return true;
            }
        };
        $order->order_code = 'ORD-20261206-777';
        $order->total_harga = 25000;
        $order->payment_status = 'unpaid';
        $order->setRelation('user', new User(['username' => 'budi', 'no_hp' => '08123456789']));

        \Midtrans\MT_Tests::$stubHttp = true;
        \Midtrans\MT_Tests::$stubHttpStatus = ['http_code' => 201];
        \Midtrans\MT_Tests::$stubHttpResponse = json_encode([
            'token' => 'snap-token-xyz',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-xyz',
        ]);

        try {
            $firstResult = $paymentService->initiate($order);
            $this->assertSame('snap-token-xyz', $firstResult['snap_token']);
            $this->assertSame('https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-xyz', $firstResult['redirect_url']);
            $this->assertNull($firstResult['transaction_id']);
            $this->assertSame('pending', $firstResult['status']);
            $this->assertSame('Mid-server-test-key', \Midtrans\MT_Tests::$lastHttpRequest['server_key']);

            // Retry pada order yang sama harus memakai ulang snap_token tanpa memanggil Snap API lagi
            \Midtrans\MT_Tests::$lastHttpRequest = null;
            $retryResult = $paymentService->initiate($order);
            $this->assertSame('snap-token-xyz', $retryResult['snap_token']);
            $this->assertNull(\Midtrans\MT_Tests::$lastHttpRequest);
        } finally {
            \Midtrans\MT_Tests::reset();
        }
    }

    public function test_payment_service_handle_notification_configures_midtrans_before_status_check(): void
    {
        require_once base_path('vendor/midtrans/midtrans-php/tests/MT_Tests.php');

        config([
            'midtrans.server_key' => 'Mid-server-webhook-key',
            'midtrans.client_key' => 'Mid-client-webhook-key',
            'midtrans.is_production' => false,
            'midtrans.notification_url' => '',
        ]);

        \Midtrans\Config::$serverKey = '';

        $orderServiceMock = Mockery::mock(OrderService::class);
        $paymentService = new PaymentService($orderServiceMock);

        $sig = hash('sha512', 'ORD-20261206-888' . '201' . '30000.00' . 'Mid-server-webhook-key');

        \Midtrans\MT_Tests::$stubHttp = true;
        \Midtrans\MT_Tests::$stubHttpStatus = ['http_code' => 200];
        \Midtrans\MT_Tests::$stubHttpResponse = json_encode([
            'status_code' => '200',
            'transaction_status' => 'pending',
            'fraud_status' => 'accept',
            'order_id' => 'ORD-20261206-888',
            'transaction_id' => 'tx-888',
        ]);

        try {
            $res = $paymentService->handleNotification([
                'order_id' => 'ORD-20261206-888',
                'status_code' => '201',
                'gross_amount' => '30000.00',
                'transaction_id' => 'tx-888',
                'signature_key' => $sig,
            ]);

            $this->assertSame('pending', $res['status']);
            $this->assertSame('Mid-server-webhook-key', \Midtrans\MT_Tests::$lastHttpRequest['server_key']);
        } finally {
            \Midtrans\MT_Tests::reset();
        }
    }

    public function test_secure_image_upload_service_upgrades_forwarded_https_scheme(): void
    {
        $request = Request::create('http://deon-experimental-dalton.ngrok-free.dev/api/katalog/obats', 'GET');
        $request->headers->set('X-Forwarded-Proto', 'https');

        $url = SecureImageUploadService::toPublicUrl('storage/obat/sample.jpg', $request);

        $this->assertSame('https://deon-experimental-dalton.ngrok-free.dev/storage/obat/sample.jpg', $url);
    }

    public function test_obat_requests_enforce_integer_price_limit_and_stok_minimum_limit(): void
    {
        $createRules = (new CreateObatRequest())->rules();
        $this->assertContains('integer', $createRules['harga']);
        $this->assertContains('min:1', $createRules['harga']);
        $this->assertContains('max:99999999', $createRules['harga']);
        $this->assertContains('max:1000000', $createRules['stok_minimum']);

        $updateRules = (new UpdateObatRequest())->rules();
        $this->assertContains('integer', $updateRules['harga']);
        $this->assertContains('min:1', $updateRules['harga']);
        $this->assertContains('max:99999999', $updateRules['harga']);
        $this->assertContains('max:1000000', $updateRules['stok_minimum']);
    }

    public function test_batch_requests_enforce_numeric_upper_bounds(): void
    {
        $createRules = (new CreateBatchRequest())->rules();
        $this->assertContains('max:1000000', $createRules['jumlah_awal']);

        $adjustRules = (new AdjustBatchRequest())->rules();
        $this->assertContains('max:1000000', $adjustRules['jumlah_sisa']);
    }

    public function test_query_exception_handler_hides_sqlstate_and_supabase_host(): void
    {
        Log::shouldReceive('error')->twice();

        $handler = app(ExceptionHandler::class);
        $request = Request::create('/api/obat', 'POST');
        $request->headers->set('Accept', 'application/json');

        $pdoOverflow = new PDOException('SQLSTATE[22003]: Numeric value out of range (Host: aws-0-ap-southeast-1.pooler.supabase.com)');
        $pdoOverflow->errorInfo = ['22003', 7, 'numeric field overflow'];
        $overflowException = new QueryException(
            'pgsql',
            'insert into "obats" ("harga") values (?)',
            [999999999999],
            $pdoOverflow
        );

        $overflowResponse = $handler->render($request, $overflowException);
        $this->assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $overflowResponse->getStatusCode());
        $overflowBody = (string) $overflowResponse->getContent();
        $this->assertStringNotContainsString('SQLSTATE', $overflowBody);
        $this->assertStringNotContainsString('supabase', $overflowBody);
        $this->assertStringNotContainsString('insert into', $overflowBody);

        $pdoGeneric = new PDOException('SQLSTATE[42P01]: Undefined table (Host: aws-0-ap-southeast-1.pooler.supabase.com)');
        $pdoGeneric->errorInfo = ['42P01', 7, 'undefined table'];
        $genericException = new QueryException(
            'pgsql',
            'select * from "unknown_table"',
            [],
            $pdoGeneric
        );

        $genericResponse = $handler->render($request, $genericException);
        $this->assertSame(Response::HTTP_INTERNAL_SERVER_ERROR, $genericResponse->getStatusCode());
        $genericBody = (string) $genericResponse->getContent();
        $this->assertStringNotContainsString('SQLSTATE', $genericBody);
        $this->assertStringNotContainsString('supabase', $genericBody);
        $this->assertStringNotContainsString('select *', $genericBody);
    }

    public function test_obat_resource_exposes_expiring_soon_and_expired_stock_flags(): void
    {
        $obat = new Obat([
            'nama' => 'Paracetamol 500mg',
            'harga' => 12000,
            'jenis' => 'biasa',
            'stok_minimum' => 10,
            'is_active' => true,
        ]);
        $obat->setAttribute('id', 10);
        $obat->setAttribute('stok_total_agg', 25);
        $obat->setAttribute('expiring_soon_stock_agg', 15);
        $obat->setAttribute('expired_stock_agg', 5);
        $obat->setAttribute('nearest_expired_date_agg', '2026-12-15');

        $payload = (new ObatResource($obat))->toArray(Request::create('/api/obat', 'GET'));

        $this->assertSame(25, $payload['stok_total']);
        $this->assertSame(15, $payload['expiring_soon_stock']);
        $this->assertSame(5, $payload['expired_stock']);
        $this->assertTrue($payload['has_expiring_soon']);
        $this->assertTrue($payload['has_expired_stock']);
        $this->assertSame('2026-12-15', $payload['nearest_expired_date']);
    }

    public function test_resep_resource_maps_username_no_hp_and_total_harga_fields(): void
    {
        $buyer = new User(['username' => 'pembeli_demo', 'no_hp' => '081234567890']);
        $buyer->id = 7;

        $validator = new User(['username' => 'staf_apotek']);
        $validator->id = 2;

        $order = new Order(['order_code' => 'ORD-20261130-001', 'total_harga' => 45000, 'status' => 'diproses', 'payment_status' => 'unpaid']);
        $order->id = 12;

        $resep = new Resep(['foto_resep' => 'https://example.com/resep.jpg', 'status' => 'menunggu_validasi']);
        $resep->id = 3;
        $resep->setRelation('user', $buyer);
        $resep->setRelation('order', $order);
        $resep->setRelation('validator', $validator);

        $payload = (new ResepResource($resep))->toArray(Request::create('/api/resep', 'GET'));

        $this->assertSame('pembeli_demo', $payload['user']['username']);
        $this->assertSame('081234567890', $payload['user']['no_hp']);
        $this->assertSame('ORD-20261130-001', $payload['order']['order_code']);
        $this->assertSame(45000.0, $payload['order']['total_harga']);
        $this->assertSame('staf_apotek', $payload['validator']['username']);
    }

    public function test_obat_and_resep_requests_enforce_strict_image_upload_rules(): void
    {
        $createObatRules = (new CreateObatRequest())->rules()['foto'];
        $updateObatRules = (new UpdateObatRequest())->rules()['foto'];
        $resepRules = (new CreateResepRequest())->rules()['foto_resep'];

        foreach ([$createObatRules, $updateObatRules, $resepRules] as $rules) {
            $this->assertContains('file', $rules);
            $this->assertContains('image', $rules);
            $this->assertContains('extensions:jpg,jpeg,png', $rules);
            $this->assertContains('mimes:jpg,jpeg,png', $rules);
            $this->assertContains('mimetypes:image/jpeg,image/png', $rules);
            $this->assertContains('max:2048', $rules);
        }

        $this->assertContains('required', $resepRules);
        $this->assertContains('nullable', $createObatRules);
        $this->assertContains('nullable', $updateObatRules);
    }

    public function test_secure_image_upload_service_rejects_disguised_script_and_accepts_real_png(): void
    {
        $service = new SecureImageUploadService();

        // Buat skrip PHP palsu yang disamarkan menjadi .jpg
        $fakeTmp = tempnam(sys_get_temp_dir(), 'fakeimg');
        file_put_contents($fakeTmp, "<?php system(\$_GET['cmd']); ?>");
        $fakeUpload = new UploadedFile($fakeTmp, 'shell.jpg', 'image/jpeg', null, true);

        $rejected = false;
        try {
            $service->storeUploadedImage($fakeUpload, 'obat');
        } catch (ValidationException) {
            $rejected = true;
        } finally {
            @unlink($fakeTmp);
        }

        $this->assertTrue($rejected, 'Script PHP yang disamarkan sebagai .jpg harus ditolak.');

        // Buat gambar PNG valid menggunakan GD
        $validPng = UploadedFile::fake()->image('obat-valid.png', 100, 100);
        $storedPath = $service->storeUploadedImage($validPng, 'obat');

        $this->assertStringStartsWith('storage/obat/', $storedPath);
        $this->assertStringEndsWith('.png', $storedPath);

        // Bersihkan file hasil uji coba
        $service->deleteStoredImage($storedPath);
    }

    public function test_public_storage_image_route_is_registered(): void
    {
        $route = Route::getRoutes()->getByName('storage.public.image');
        $this->assertNotNull($route);
        $this->assertSame('storage/{folder}/{filename}', $route->uri());
    }

    public function test_payment_service_initiate_includes_midtrans_redirect_callbacks(): void
    {
        require_once base_path('vendor/midtrans/midtrans-php/tests/MT_Tests.php');

        config([
            'midtrans.server_key' => 'Mid-server-callback-test',
            'midtrans.client_key' => 'Mid-client-callback-test',
            'midtrans.is_production' => false,
            'midtrans.notification_url' => 'https://notif.mediva.test/api/payment/midtrans/callback',
            'midtrans.finish_url' => '',
            'midtrans.error_url' => '',
        ]);

        $orderServiceMock = Mockery::mock(OrderService::class);
        $paymentService = new PaymentService($orderServiceMock);

        $makeOrder = static function (string $code): Order {
            $order = new class extends Order {
                public function save(array $options = []): bool
                {
                    return true;
                }
            };
            $order->order_code = $code;
            $order->total_harga = 18000;
            $order->payment_status = 'unpaid';
            $order->setRelation('user', new User(['username' => 'rina', 'no_hp' => '081234567890']));

            return $order;
        };

        \Midtrans\MT_Tests::$stubHttp = true;
        \Midtrans\MT_Tests::$stubHttpStatus = ['http_code' => 201];
        \Midtrans\MT_Tests::$stubHttpResponse = json_encode([
            'token' => 'snap-token-cb-1',
            'redirect_url' => 'https://app.sandbox.midtrans.com/snap/v4/redirection/snap-token-cb-1',
        ]);

        try {
            // 1. Menggunakan origin dari request aktif jika config finish_url/error_url kosong
            $paymentService->initiate($makeOrder('ORD-20261221-001'), 'https://api-demo.ngrok-free.dev');
            $payload = \Midtrans\MT_Tests::$lastHttpRequest['data_hash'] ?? [];
            $this->assertSame('https://api-demo.ngrok-free.dev/payment/finish', $payload['callbacks']['finish'] ?? null);
            $this->assertSame('https://api-demo.ngrok-free.dev/payment/error', $payload['callbacks']['error'] ?? null);

            // 2. Fallback ke origin notification_url saat requestBaseUrl tidak diberikan
            \Midtrans\MT_Tests::$lastHttpRequest = null;
            $paymentService->initiate($makeOrder('ORD-20261221-002'));
            $fallbackPayload = \Midtrans\MT_Tests::$lastHttpRequest['data_hash'] ?? [];
            $this->assertSame('https://notif.mediva.test/payment/finish', $fallbackPayload['callbacks']['finish'] ?? null);
            $this->assertSame('https://notif.mediva.test/payment/error', $fallbackPayload['callbacks']['error'] ?? null);

            // 3. Menghormati override eksplisit MIDTRANS_FINISH_URL & MIDTRANS_ERROR_URL
            config([
                'midtrans.finish_url' => 'https://kelompok9.my.id/payment/finish',
                'midtrans.error_url' => 'https://kelompok9.my.id/payment/error',
            ]);
            \Midtrans\MT_Tests::$lastHttpRequest = null;
            $paymentService->initiate($makeOrder('ORD-20261221-003'), 'https://api-demo.ngrok-free.dev');
            $overridePayload = \Midtrans\MT_Tests::$lastHttpRequest['data_hash'] ?? [];
            $this->assertSame('https://kelompok9.my.id/payment/finish', $overridePayload['callbacks']['finish'] ?? null);
            $this->assertSame('https://kelompok9.my.id/payment/error', $overridePayload['callbacks']['error'] ?? null);
        } finally {
            \Midtrans\MT_Tests::reset();
        }
    }

    public function test_midtrans_redirect_result_routes_render_mediva_status_page_safely(): void
    {
        $finishResponse = $this->get('/payment/finish?order_id=ORD-20261221-001&status_code=200&transaction_status=settlement');
        $finishResponse->assertOk();
        $finishResponse->assertSee('Pembayaran Berhasil');
        $finishResponse->assertSee('ORD-20261221-001');
        $finishResponse->assertSee('Terima kasih, pembayaran Anda telah diterima. Silakan tutup halaman ini dan kembali ke aplikasi Mediva.');
        $finishResponse->assertDontSee('Status pembayaran akan otomatis diperbarui');
        $finishResponse->assertSee('checkmark-path', false);

        $pendingResponse = $this->get('/payment/finish?order_id=ORD-20261221-002&status_code=201&transaction_status=pending');
        $pendingResponse->assertOk();
        $pendingResponse->assertSee('Menunggu Pembayaran');

        $errorResponse = $this->get('/payment/error?order_id=<script>alert(1)</script>&transaction_status=cancel');
        $errorResponse->assertOk();
        $errorResponse->assertSee('Pembayaran Belum Selesai');
        $errorResponse->assertDontSee('<script>alert(1)</script>', false);
    }
}
