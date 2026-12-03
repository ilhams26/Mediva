<?php

namespace Tests\Feature;

use App\Models\Notifikasi;
use App\Models\Order;
use App\Models\Resep;
use App\Models\StockReservation;
use App\Models\User;
use App\Services\OrderService;
use App\Services\ResepService;
use Illuminate\Support\Facades\Schema;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class NotifikasiTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSchema();
    }

    public function test_unauthenticated_user_cannot_access_notification_endpoints(): void
    {
        $this->getJson('/api/notifications')->assertStatus(401);
        $this->getJson('/api/notifications/unread-count')->assertStatus(401);
        $this->patchJson('/api/notifications/1/read')->assertStatus(401);
        $this->patchJson('/api/notifications/1')->assertStatus(401);
    }

    public function test_user_only_sees_own_notifications_ordered_newest_first_and_accurate_unread_count(): void
    {
        $pembeliA = User::factory()->create(['username' => 'pembeli_a']);
        $pembeliB = User::factory()->create(['username' => 'pembeli_b']);

        $lama = Notifikasi::create([
            'user_id' => $pembeliA->id,
            'title' => 'Lama',
            'message' => 'Notif lama',
            'tipe' => 'order_siap_diambil',
            'reference_id' => 10,
            'is_read' => true,
        ]);

        $baru = Notifikasi::create([
            'user_id' => $pembeliA->id,
            'title' => 'Baru',
            'message' => 'Notif baru',
            'tipe' => 'resep_disetujui',
            'reference_id' => 20,
            'is_read' => false,
        ]);

        Notifikasi::create([
            'user_id' => $pembeliB->id,
            'title' => 'Milik B',
            'message' => 'Bukan milik A',
            'tipe' => 'order_selesai',
            'reference_id' => 30,
            'is_read' => false,
        ]);

        $listResponse = $this->actingAs($pembeliA, 'sanctum')->getJson('/api/notifications');
        $listResponse->assertStatus(200)
            ->assertJson(['status' => 'success'])
            ->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.data.0.id', $baru->id)
            ->assertJsonPath('data.data.1.id', $lama->id);

        $countResponse = $this->actingAs($pembeliA, 'sanctum')->getJson('/api/notifications/unread-count');
        $countResponse->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => ['unread_count' => 1],
            ]);
    }

    public function test_user_can_mark_own_notification_as_read_via_both_patch_routes(): void
    {
        $pembeli = User::factory()->create(['username' => 'pembeli_notif']);

        $n1 = Notifikasi::create([
            'user_id' => $pembeli->id,
            'title' => 'Notif 1',
            'message' => 'Pesan 1',
            'tipe' => 'order_siap_diambil',
            'reference_id' => 1,
            'is_read' => false,
        ]);

        $n2 = Notifikasi::create([
            'user_id' => $pembeli->id,
            'title' => 'Notif 2',
            'message' => 'Pesan 2',
            'tipe' => 'order_selesai',
            'reference_id' => 2,
            'is_read' => false,
        ]);

        $this->actingAs($pembeli, 'sanctum')
            ->patchJson("/api/notifications/{$n1->id}/read")
            ->assertStatus(200)
            ->assertJsonPath('data.is_read', true);

        $this->actingAs($pembeli, 'sanctum')
            ->patchJson("/api/notifications/{$n2->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.is_read', true);

        $this->assertDatabaseHas('notifikasis', ['id' => $n1->id, 'is_read' => 1]);
        $this->assertDatabaseHas('notifikasis', ['id' => $n2->id, 'is_read' => 1]);

        $this->actingAs($pembeli, 'sanctum')
            ->getJson('/api/notifications/unread-count')
            ->assertStatus(200)
            ->assertJsonPath('data.unread_count', 0);
    }

    public function test_user_cannot_mark_another_users_notification_or_missing_notification(): void
    {
        $pembeliA = User::factory()->create(['username' => 'pemilik_a']);
        $pembeliB = User::factory()->create(['username' => 'penyusup_b']);

        $notifA = Notifikasi::create([
            'user_id' => $pembeliA->id,
            'title' => 'Rahasia A',
            'message' => 'Resep disetujui',
            'tipe' => 'resep_disetujui',
            'reference_id' => 5,
            'is_read' => false,
        ]);

        $this->actingAs($pembeliB, 'sanctum')
            ->patchJson("/api/notifications/{$notifA->id}/read")
            ->assertStatus(403);

        $this->assertDatabaseHas('notifikasis', ['id' => $notifA->id, 'is_read' => 0]);

        $this->actingAs($pembeliB, 'sanctum')
            ->patchJson('/api/notifications/999999/read')
            ->assertStatus(404);
    }

    public function test_resep_validation_automatically_creates_notification_for_owner(): void
    {
        $pembeli = User::factory()->create(['username' => 'pembeli_resep']);
        $staf = User::factory()->staf()->create(['username' => 'staf_resep']);

        $resepApproved = Resep::create([
            'user_id' => $pembeli->id,
            'foto_resep' => 'resep/test1.jpg',
            'status' => 'menunggu_validasi',
        ]);

        $resepRejected = Resep::create([
            'user_id' => $pembeli->id,
            'foto_resep' => 'resep/test2.jpg',
            'status' => 'menunggu_validasi',
        ]);

        $resepService = app(ResepService::class);
        $resepService->validateResep($resepApproved->id, 'disetujui', $staf->id);
        $resepService->validateResep($resepRejected->id, 'ditolak', $staf->id);

        $this->assertDatabaseHas('notifikasis', [
            'user_id' => $pembeli->id,
            'tipe' => 'resep_disetujui',
            'reference_id' => $resepApproved->id,
            'is_read' => 0,
        ]);

        $this->assertDatabaseHas('notifikasis', [
            'user_id' => $pembeli->id,
            'tipe' => 'resep_ditolak',
            'reference_id' => $resepRejected->id,
            'is_read' => 0,
        ]);
    }

    public function test_order_status_change_notifies_mobile_buyer_and_skips_pos_orders(): void
    {
        $pembeli = User::factory()->create(['username' => 'pembeli_order']);
        $staf = User::factory()->staf()->create(['username' => 'staf_order']);

        $mobileOrder1 = Order::create([
            'user_id' => $pembeli->id,
            'created_by' => null,
            'order_source' => 'mobile',
            'order_code' => 'ORD-20261203-001',
            'metode_pembayaran' => 'cash',
            'total_harga' => 25000,
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ]);

        $mobileOrder2 = Order::create([
            'user_id' => $pembeli->id,
            'created_by' => null,
            'order_source' => 'mobile',
            'order_code' => 'ORD-20261203-002',
            'metode_pembayaran' => 'cash',
            'total_harga' => 30000,
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ]);
        StockReservation::create([
            'order_id' => $mobileOrder2->id,
            'status' => 'reserved',
            'expires_at' => now()->addHours(48),
        ]);

        $posOrder = Order::create([
            'user_id' => null,
            'created_by' => $staf->id,
            'order_source' => 'pos',
            'order_code' => 'ORD-20261203-003',
            'metode_pembayaran' => 'cash',
            'total_harga' => 15000,
            'status' => 'siap_diambil',
            'payment_status' => 'paid',
        ]);

        $orderService = app(OrderService::class);
        $orderService->updateOrderStatus($mobileOrder1->id, 'siap_diambil', $staf->id);
        $orderService->updateOrderStatus($mobileOrder1->id, 'selesai', $staf->id);
        $orderService->cancelOrder($mobileOrder2);
        $orderService->updateOrderStatus($posOrder->id, 'selesai', $staf->id);

        $this->assertDatabaseHas('notifikasis', [
            'user_id' => $pembeli->id,
            'tipe' => 'order_siap_diambil',
            'reference_id' => $mobileOrder1->id,
        ]);
        $this->assertDatabaseHas('notifikasis', [
            'user_id' => $pembeli->id,
            'tipe' => 'order_selesai',
            'reference_id' => $mobileOrder1->id,
        ]);
        $this->assertDatabaseHas('notifikasis', [
            'user_id' => $pembeli->id,
            'tipe' => 'order_dibatalkan',
            'reference_id' => $mobileOrder2->id,
        ]);

        // POS order tidak boleh membuat notifikasi
        $this->assertDatabaseMissing('notifikasis', [
            'reference_id' => $posOrder->id,
        ]);
        $this->assertSame(3, Notifikasi::count());
    }

    public function test_notification_failure_is_non_blocking_for_resep_and_order_services(): void
    {
        $pembeli = User::factory()->create(['username' => 'pembeli_nonblock']);
        $staf = User::factory()->staf()->create(['username' => 'staf_nonblock']);

        $resep = Resep::create([
            'user_id' => $pembeli->id,
            'foto_resep' => 'resep/nonblock.jpg',
            'status' => 'menunggu_validasi',
        ]);

        $order = Order::create([
            'user_id' => $pembeli->id,
            'created_by' => null,
            'order_source' => 'mobile',
            'order_code' => 'ORD-20261203-099',
            'metode_pembayaran' => 'cash',
            'total_harga' => 10000,
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ]);

        // Simulasikan gangguan pada tabel notifikasis
        Schema::dropIfExists('notifikasis');

        $validated = app(ResepService::class)->validateResep($resep->id, 'disetujui', $staf->id);
        $updatedOrder = app(OrderService::class)->updateOrderStatus($order->id, 'siap_diambil', $staf->id);

        $this->assertSame('disetujui', $validated->status);
        $this->assertSame('siap_diambil', $updatedOrder->status);
    }
}
