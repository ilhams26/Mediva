<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Kategori;
use App\Models\Obat;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StockReservation;
use App\Models\StockReservationItem;
use App\Models\User;
use App\Services\StockReservationService;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class OrderExpirationTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSchema();
    }

    private function createOrderWithReservation(
        User $user,
        string $reservationStatus,
        int $expiresOffsetSeconds,
        string $metode = 'midtrans'
    ): array {
        $kategori = Kategori::create(['nama' => 'Lambung']);
        $obat = Obat::create([
            'kategori_id' => $kategori->id,
            'nama' => 'Antasida Doen',
            'harga' => 9000,
            'jenis' => 'biasa',
            'stok_minimum' => 5,
            'is_active' => true,
        ]);
        $batch = Batch::create([
            'obat_id' => $obat->id,
            'batch_number' => 'B-EXP-' . $obat->id,
            'expired_date' => now()->addMonths(6)->toDateString(),
            'jumlah_awal' => 10,
            'jumlah_sisa' => 10,
        ]);

        $order = Order::create([
            'user_id' => $user->id,
            'order_source' => 'mobile',
            'order_code' => 'ORD-TEST-' . uniqid(),
            'metode_pembayaran' => $metode,
            'total_harga' => 9000,
            'status' => 'diproses',
            'payment_status' => 'unpaid',
            'snap_token' => 'old-snap-token',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'obat_id' => $obat->id,
            'harga' => 9000,
            'qty' => 2,
            'subtotal' => 18000,
        ]);

        $reservation = StockReservation::create([
            'order_id' => $order->id,
            'status' => $reservationStatus,
            'expires_at' => now()->addSeconds($expiresOffsetSeconds),
        ]);

        StockReservationItem::create([
            'reservation_id' => $reservation->id,
            'batch_id' => $batch->id,
            'jumlah' => 2,
        ]);

        return [$order, $obat, $reservation];
    }

    public function test_expired_unpaid_midtrans_order_is_auto_cancelled_on_orders_index(): void
    {
        $pembeli = User::factory()->create(['username' => 'pembeli_exp', 'role' => 'pembeli']);
        [$order, $obat] = $this->createOrderWithReservation($pembeli, 'reserved', -60);

        $response = $this->actingAs($pembeli, 'sanctum')
            ->getJson('/api/orders');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.status', 'dibatalkan')
            ->assertJsonPath('data.0.reservation_status', 'expired');

        $this->assertNotNull($response->json('data.0.expires_at'));

        $order->refresh();
        $this->assertSame('dibatalkan', $order->status);
        $this->assertSame('expired', $order->reservation->status);

        // Stok yang sebelumnya direservasi harus kembali tersedia
        $stockService = app(StockReservationService::class);
        $this->assertSame(10, $stockService->availableStock($obat->id));

        // Notifikasi pesanan kedaluwarsa harus tercatat
        $this->assertDatabaseHas('notifikasis', [
            'user_id' => $pembeli->id,
            'title' => 'Pesanan Kedaluwarsa',
            'reference_id' => $order->id,
        ]);
    }

    public function test_reconciles_stale_order_whose_reservation_was_already_expired(): void
    {
        $pembeli = User::factory()->create(['username' => 'pembeli_stale', 'role' => 'pembeli']);
        [$order] = $this->createOrderWithReservation($pembeli, 'expired', -1800);

        $response = $this->actingAs($pembeli, 'sanctum')
            ->getJson('/api/orders');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.status', 'dibatalkan')
            ->assertJsonPath('data.0.reservation_status', 'expired');
    }

    public function test_pay_endpoint_rejects_expired_order_instead_of_returning_stale_snap_token(): void
    {
        $pembeli = User::factory()->create(['username' => 'pembeli_pay_exp', 'role' => 'pembeli']);
        [$order] = $this->createOrderWithReservation($pembeli, 'reserved', -120);

        $response = $this->actingAs($pembeli, 'sanctum')
            ->postJson("/api/orders/{$order->id}/pay");

        $response->assertStatus(422);
        $this->assertStringContainsString('kedaluwarsa', strtolower((string) $response->json('message')));

        $order->refresh();
        $this->assertSame('dibatalkan', $order->status);
    }

    public function test_active_non_expired_order_stays_diproses_and_exposes_expires_at(): void
    {
        $pembeli = User::factory()->create(['username' => 'pembeli_aktif', 'role' => 'pembeli']);
        [$order, $obat] = $this->createOrderWithReservation($pembeli, 'reserved', 600);

        $response = $this->actingAs($pembeli, 'sanctum')
            ->getJson('/api/orders');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.status', 'diproses')
            ->assertJsonPath('data.0.reservation_status', 'reserved');

        $this->assertNotNull($response->json('data.0.expires_at'));

        // Stok masih tereservasi (10 - 2 = 8)
        $stockService = app(StockReservationService::class);
        $this->assertSame(8, $stockService->availableStock($obat->id));
    }
}
