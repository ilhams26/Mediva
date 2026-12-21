<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Kategori;
use App\Models\Notifikasi;
use App\Models\Obat;
use App\Models\Order;
use App\Models\Resep;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

/**
 * Pengujian terintegrasi (SQLite in-memory terisolasi) untuk:
 * 1. Pembatasan hak akses Admin, Staf, dan Pembeli pada endpoint pesanan & resep.
 * 2. Relasi resep <-> obat keras, notifikasi persetujuan resep, serta validasi checkout obat keras.
 * 3. Perjalanan end-to-end pembelian obat keras (upload -> approve -> notifikasi -> checkout)
 *    dan non-regresi pembelian obat biasa & reservasi FEFO.
 */
class PrescriptionOrderAndAccessControlTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    private Kategori $kategori;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSchema();

        $this->kategori = Kategori::create(['nama' => 'Antibiotik']);
    }

    private function createObatWithStock(
        string $nama,
        string $jenis = 'keras',
        float $harga = 25000,
        int $stok = 20,
        bool $isActive = true
    ): Obat {
        $obat = Obat::create([
            'kategori_id' => $this->kategori->id,
            'nama' => $nama,
            'deskripsi' => "Deskripsi {$nama}",
            'harga' => $harga,
            'jenis' => $jenis,
            'stok_minimum' => 2,
            'is_active' => $isActive,
        ]);

        if ($stok > 0) {
            Batch::create([
                'obat_id' => $obat->id,
                'batch_number' => 'BCH-' . $obat->id . '-001',
                'expired_date' => now()->addMonths(8)->toDateString(),
                'jumlah_awal' => $stok,
                'jumlah_sisa' => $stok,
            ]);
        }

        return $obat;
    }

    // ── A. Pembatasan Hak Akses Pesanan (Admin vs Staf vs Pembeli) ──────

    public function test_admin_receives_403_when_accessing_order_list_and_order_detail(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'admin_test']);
        $pembeli = User::factory()->create(['username' => 'pembeli_test']);

        $order = Order::create([
            'user_id' => $pembeli->id,
            'created_by' => null,
            'order_source' => 'mobile',
            'order_code' => 'ORD-20261221-001',
            'metode_pembayaran' => 'cash',
            'total_harga' => 15000,
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/orders')
            ->assertStatus(403);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/orders/{$order->id}")
            ->assertStatus(403);
    }

    public function test_admin_retains_access_to_dashboard_sales_report_and_read_only_obat(): void
    {
        $admin = User::factory()->admin()->create(['username' => 'admin_allowed']);
        $this->createObatWithStock('Paracetamol 500mg', 'biasa', 10000, 15);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/dashboard/stats')
            ->assertStatus(200);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/stock/sales-report')
            ->assertStatus(200);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/obat')
            ->assertStatus(200);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/users')
            ->assertStatus(200);
    }

    public function test_staf_can_view_all_orders_and_order_details(): void
    {
        $staf = User::factory()->staf()->create(['username' => 'staf_orders']);
        $pembeliA = User::factory()->create(['username' => 'pembeli_a']);
        $pembeliB = User::factory()->create(['username' => 'pembeli_b']);

        $orderA = Order::create([
            'user_id' => $pembeliA->id,
            'created_by' => null,
            'order_source' => 'mobile',
            'order_code' => 'ORD-20261221-101',
            'metode_pembayaran' => 'cash',
            'total_harga' => 10000,
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ]);

        $orderB = Order::create([
            'user_id' => $pembeliB->id,
            'created_by' => null,
            'order_source' => 'mobile',
            'order_code' => 'ORD-20261221-102',
            'metode_pembayaran' => 'midtrans',
            'total_harga' => 20000,
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ]);

        $this->actingAs($staf, 'sanctum')
            ->getJson('/api/orders')
            ->assertStatus(200)
            ->assertJsonCount(2, 'data');

        $this->actingAs($staf, 'sanctum')
            ->getJson("/api/orders/{$orderA->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.order_code', 'ORD-20261221-101');

        $this->actingAs($staf, 'sanctum')
            ->getJson("/api/orders/{$orderB->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.order_code', 'ORD-20261221-102');
    }

    public function test_pembeli_only_sees_own_orders_and_cannot_read_other_buyers_order(): void
    {
        $pembeliA = User::factory()->create(['username' => 'buyer_one']);
        $pembeliB = User::factory()->create(['username' => 'buyer_two']);

        $orderA = Order::create([
            'user_id' => $pembeliA->id,
            'created_by' => null,
            'order_source' => 'mobile',
            'order_code' => 'ORD-20261221-201',
            'metode_pembayaran' => 'cash',
            'total_harga' => 12000,
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ]);

        $orderB = Order::create([
            'user_id' => $pembeliB->id,
            'created_by' => null,
            'order_source' => 'mobile',
            'order_code' => 'ORD-20261221-202',
            'metode_pembayaran' => 'cash',
            'total_harga' => 18000,
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ]);

        $this->actingAs($pembeliA, 'sanctum')
            ->getJson('/api/orders')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $orderA->id);

        $this->actingAs($pembeliA, 'sanctum')
            ->getJson("/api/orders/{$orderA->id}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $orderA->id);

        $this->actingAs($pembeliA, 'sanctum')
            ->getJson("/api/orders/{$orderB->id}")
            ->assertStatus(403);
    }

    // ── B. Upload Resep, Validasi Staf, dan Notifikasi Persetujuan ──────

    public function test_upload_resep_links_obat_id_and_rejects_non_keras_obat(): void
    {
        $pembeli = User::factory()->create(['username' => 'uploader_buyer']);
        $obatKeras = $this->createObatWithStock('Amoxicillin 500mg', 'keras', 25000, 10);
        $obatBiasa = $this->createObatWithStock('Paracetamol 500mg', 'biasa', 10000, 10);

        // Tanpa obat_id ditolak
        $this->actingAs($pembeli, 'sanctum')
            ->post('/api/resep', [
                'foto_resep' => UploadedFile::fake()->image('resep1.png', 100, 100),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['obat_id']);

        // Untuk obat biasa ditolak
        $this->actingAs($pembeli, 'sanctum')
            ->post('/api/resep', [
                'obat_id' => $obatBiasa->id,
                'foto_resep' => UploadedFile::fake()->image('resep2.png', 100, 100),
            ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['obat_id']);

        // Untuk obat keras berhasil dan menyimpan obat_id
        $response = $this->actingAs($pembeli, 'sanctum')
            ->post('/api/resep', [
                'obat_id' => $obatKeras->id,
                'foto_resep' => UploadedFile::fake()->image('resep3.png', 100, 100),
            ], ['Accept' => 'application/json']);

        $response->assertStatus(201)
            ->assertJsonPath('data.obat_id', $obatKeras->id)
            ->assertJsonPath('data.obat.nama', 'Amoxicillin 500mg')
            ->assertJsonPath('data.status', 'menunggu_validasi');

        $resepId = $response->json('data.id');
        $this->assertDatabaseHas('resep', [
            'id' => $resepId,
            'user_id' => $pembeli->id,
            'obat_id' => $obatKeras->id,
            'status' => 'menunggu_validasi',
        ]);
    }

    public function test_only_staf_can_validate_resep_and_approval_notifies_owner_with_obat_reference(): void
    {
        $pembeliOwner = User::factory()->create(['username' => 'resep_owner']);
        $pembeliOther = User::factory()->create(['username' => 'resep_other']);
        $admin = User::factory()->admin()->create(['username' => 'resep_admin']);
        $staf = User::factory()->staf()->create(['username' => 'resep_staf']);
        $obatKeras = $this->createObatWithStock('Ciprofloxacin 500mg', 'keras', 32000, 10);

        $resep = Resep::create([
            'user_id' => $pembeliOwner->id,
            'obat_id' => $obatKeras->id,
            'foto_resep' => 'storage/resep/sample.png',
            'status' => 'menunggu_validasi',
        ]);

        // Pembeli dan Admin tidak boleh memvalidasi resep
        $this->actingAs($pembeliOwner, 'sanctum')
            ->postJson("/api/resep/{$resep->id}/validate", ['status' => 'disetujui'])
            ->assertStatus(403);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/resep/{$resep->id}/validate", ['status' => 'disetujui'])
            ->assertStatus(403);

        $this->assertSame(0, Notifikasi::count());

        // Staf menyetujui resep
        $this->actingAs($staf, 'sanctum')
            ->postJson("/api/resep/{$resep->id}/validate", ['status' => 'disetujui'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'disetujui')
            ->assertJsonPath('data.obat_id', $obatKeras->id);

        // Notifikasi dibuat hanya untuk pemilik resep dan membawa resep_id + obat_id
        $this->assertSame(1, Notifikasi::count());
        $this->assertDatabaseHas('notifikasis', [
            'user_id' => $pembeliOwner->id,
            'tipe' => 'resep_disetujui',
            'reference_id' => $resep->id,
            'obat_id' => $obatKeras->id,
            'title' => 'Resep Anda Telah Disetujui',
            'is_read' => 0,
        ]);
        $this->assertDatabaseMissing('notifikasis', [
            'user_id' => $pembeliOther->id,
        ]);

        // Verifikasi payload endpoint GET /api/notifications membawa resep_id & obat_id
        $this->actingAs($pembeliOwner, 'sanctum')
            ->getJson('/api/notifications')
            ->assertStatus(200)
            ->assertJsonPath('data.data.0.tipe', 'resep_disetujui')
            ->assertJsonPath('data.data.0.reference_id', $resep->id)
            ->assertJsonPath('data.data.0.resep_id', $resep->id)
            ->assertJsonPath('data.data.0.obat_id', $obatKeras->id)
            ->assertJsonPath('data.data.0.obat_nama', 'Ciprofloxacin 500mg');

        // Validasi ulang resep yang sudah disetujui gagal dan tidak menggandakan notifikasi
        $this->actingAs($staf, 'sanctum')
            ->postJson("/api/resep/{$resep->id}/validate", ['status' => 'disetujui'])
            ->assertStatus(400);
        $this->assertSame(1, Notifikasi::count());
    }

    // ── C. Validasi Checkout Obat Keras & End-to-End Flow ───────────────

    public function test_checkout_obat_keras_enforces_matching_approved_unused_owner_resep(): void
    {
        $pembeliA = User::factory()->create(['username' => 'checkout_buyer_a']);
        $pembeliB = User::factory()->create(['username' => 'checkout_buyer_b']);
        $staf = User::factory()->staf()->create(['username' => 'checkout_staf']);

        $obatKerasA = $this->createObatWithStock('Amoxicillin 500mg', 'keras', 25000, 10);
        $obatKerasB = $this->createObatWithStock('Cefixime 200mg', 'keras', 40000, 10);
        $obatBiasa = $this->createObatWithStock('Vitamin C 500mg', 'biasa', 12000, 15);

        $resepPending = Resep::create([
            'user_id' => $pembeliA->id,
            'obat_id' => $obatKerasA->id,
            'foto_resep' => 'storage/resep/pending.png',
            'status' => 'menunggu_validasi',
        ]);

        $resepApprovedForA = Resep::create([
            'user_id' => $pembeliA->id,
            'obat_id' => $obatKerasA->id,
            'foto_resep' => 'storage/resep/approved_a.png',
            'status' => 'disetujui',
            'validated_by' => $staf->id,
            'validated_at' => now(),
        ]);

        $resepApprovedForOtherUser = Resep::create([
            'user_id' => $pembeliB->id,
            'obat_id' => $obatKerasA->id,
            'foto_resep' => 'storage/resep/other_user.png',
            'status' => 'disetujui',
            'validated_by' => $staf->id,
            'validated_at' => now(),
        ]);

        // 1. Checkout obat keras tanpa resep -> 422
        $this->actingAs($pembeliA, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'cash',
                'items' => [['obat_id' => $obatKerasA->id, 'qty' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['resep_id']);

        // 2. Checkout obat keras dengan resep pending -> 422
        $this->actingAs($pembeliA, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'cash',
                'resep_id' => $resepPending->id,
                'items' => [['obat_id' => $obatKerasA->id, 'qty' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['resep_id']);

        // 3. Checkout obat keras dengan resep milik pembeli lain -> 422
        $this->actingAs($pembeliA, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'cash',
                'resep_id' => $resepApprovedForOtherUser->id,
                'items' => [['obat_id' => $obatKerasA->id, 'qty' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['resep_id']);

        // 4. Checkout obat keras B menggunakan resep yang disetujui untuk obat keras A -> 422
        $this->actingAs($pembeliA, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'cash',
                'resep_id' => $resepApprovedForA->id,
                'items' => [['obat_id' => $obatKerasB->id, 'qty' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['resep_id']);

        // 5. Checkout campuran obat keras A + obat biasa dengan resep yang sesuai -> 201
        $successOrder = $this->actingAs($pembeliA, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'cash',
                'resep_id' => $resepApprovedForA->id,
                'items' => [
                    ['obat_id' => $obatKerasA->id, 'qty' => 2],
                    ['obat_id' => $obatBiasa->id, 'qty' => 1],
                ],
            ]);

        $successOrder->assertStatus(201)
            ->assertJsonPath('data.status', 'diproses')
            ->assertJsonPath('data.payment_status', 'unpaid')
            ->assertJsonPath('data.reservation_status', 'reserved');

        $orderId = $successOrder->json('data.id');
        $this->assertDatabaseHas('resep', [
            'id' => $resepApprovedForA->id,
            'order_id' => $orderId,
        ]);

        // 6. Menggunakan ulang resep yang sudah dipakai pada pesanan aktif -> 422
        $this->actingAs($pembeliA, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'cash',
                'resep_id' => $resepApprovedForA->id,
                'items' => [['obat_id' => $obatKerasA->id, 'qty' => 1]],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['resep_id']);

        // 7. Obat biasa tetap dapat checkout tanpa resep -> 201
        $this->actingAs($pembeliA, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'cash',
                'items' => [['obat_id' => $obatBiasa->id, 'qty' => 2]],
            ])
            ->assertStatus(201);
    }

    public function test_end_to_end_obat_keras_journey_from_upload_to_approval_notification_to_checkout(): void
    {
        $pembeli = User::factory()->create(['username' => 'e2e_buyer']);
        $staf = User::factory()->staf()->create(['username' => 'e2e_staf']);
        $obatKeras = $this->createObatWithStock('Azithromycin 500mg', 'keras', 35000, 10);

        // 1. Pembeli upload resep untuk Azithromycin
        $uploadResp = $this->actingAs($pembeli, 'sanctum')
            ->post('/api/resep', [
                'obat_id' => $obatKeras->id,
                'foto_resep' => UploadedFile::fake()->image('azithro.png', 100, 100),
            ], ['Accept' => 'application/json'])
            ->assertStatus(201);

        $resepId = $uploadResp->json('data.id');

        // 2. Sebelum disetujui, checkout ditolak
        $this->actingAs($pembeli, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'midtrans',
                'resep_id' => $resepId,
                'items' => [['obat_id' => $obatKeras->id, 'qty' => 1]],
            ])
            ->assertStatus(422);

        // 3. Staf menyetujui resep
        $this->actingAs($staf, 'sanctum')
            ->postJson("/api/resep/{$resepId}/validate", ['status' => 'disetujui'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'disetujui');

        // 4. Pembeli membaca notifikasi persetujuan dan menandai sudah dibaca
        $notifResp = $this->actingAs($pembeli, 'sanctum')
            ->getJson('/api/notifications')
            ->assertStatus(200);

        $notifId = $notifResp->json('data.data.0.id');
        $this->assertSame('resep_disetujui', $notifResp->json('data.data.0.tipe'));
        $this->assertSame($resepId, $notifResp->json('data.data.0.resep_id'));
        $this->assertSame($obatKeras->id, $notifResp->json('data.data.0.obat_id'));

        $this->actingAs($pembeli, 'sanctum')
            ->patchJson("/api/notifications/{$notifId}/read")
            ->assertStatus(200)
            ->assertJsonPath('data.is_read', true);

        // 5. Pembeli memverifikasi detail resep terbaru dari Backend sebelum unlock
        $this->actingAs($pembeli, 'sanctum')
            ->getJson("/api/resep/{$resepId}")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'disetujui')
            ->assertJsonPath('data.obat_id', $obatKeras->id)
            ->assertJsonPath('data.is_used', false);

        // 6. Pembeli checkout obat keras -> berhasil & reservasi FEFO aktif
        $this->actingAs($pembeli, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'midtrans',
                'resep_id' => $resepId,
                'items' => [['obat_id' => $obatKeras->id, 'qty' => 2]],
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.resep', $resepId)
            ->assertJsonPath('data.reservation_status', 'reserved');

        // 7. Setelah checkout, resep tercatat is_used = true
        $this->actingAs($pembeli, 'sanctum')
            ->getJson("/api/resep/{$resepId}")
            ->assertStatus(200)
            ->assertJsonPath('data.is_used', true);
    }

    public function test_checkout_multiple_obat_keras_requires_matching_approved_resep_for_each(): void
    {
        $pembeli = User::factory()->create(['username' => 'multi_keras_buyer']);
        $staf = User::factory()->staf()->create(['username' => 'multi_keras_staf']);
        $obatA = $this->createObatWithStock('Amoxicillin 500mg', 'keras', 25000, 10);
        $obatB = $this->createObatWithStock('Clindamycin 300mg', 'keras', 30000, 10);

        $resepA = Resep::create([
            'user_id' => $pembeli->id,
            'obat_id' => $obatA->id,
            'foto_resep' => 'storage/resep/a.png',
            'status' => 'disetujui',
            'validated_by' => $staf->id,
            'validated_at' => now(),
        ]);

        $resepB = Resep::create([
            'user_id' => $pembeli->id,
            'obat_id' => $obatB->id,
            'foto_resep' => 'storage/resep/b.png',
            'status' => 'disetujui',
            'validated_by' => $staf->id,
            'validated_at' => now(),
        ]);

        // Hanya mengirim resepA untuk order berisi obatA + obatB -> ditolak
        $this->actingAs($pembeli, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'cash',
                'resep_id' => $resepA->id,
                'items' => [
                    ['obat_id' => $obatA->id, 'qty' => 1],
                    ['obat_id' => $obatB->id, 'qty' => 1],
                ],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['resep_id']);

        // Mengirim resep_ids untuk kedua obat keras -> berhasil dan kedua resep tertaut ke order
        $resp = $this->actingAs($pembeli, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'cash',
                'resep_ids' => [$resepA->id, $resepB->id],
                'items' => [
                    ['obat_id' => $obatA->id, 'qty' => 1],
                    ['obat_id' => $obatB->id, 'qty' => 1],
                ],
            ])
            ->assertStatus(201);

        $orderId = $resp->json('data.id');
        $this->assertDatabaseHas('resep', ['id' => $resepA->id, 'order_id' => $orderId]);
        $this->assertDatabaseHas('resep', ['id' => $resepB->id, 'order_id' => $orderId]);
    }

    public function test_unpaid_cash_order_cannot_be_completed_until_payment_confirmed_at_siap_diambil(): void
    {
        $pembeli = User::factory()->create(['username' => 'pembeli_cod', 'role' => 'pembeli']);
        $staf = User::factory()->create(['username' => 'staf_cod', 'role' => 'staf']);
        $obat = $this->createObatWithStock('Paracetamol 500mg', 'biasa', 7000, 10);

        $orderRes = $this->actingAs($pembeli, 'sanctum')
            ->postJson('/api/orders', [
                'order_source' => 'mobile',
                'metode_pembayaran' => 'cash',
                'items' => [['obat_id' => $obat->id, 'qty' => 1]],
            ])
            ->assertStatus(201);

        $orderId = (int) $orderRes->json('data.id');

        // Staf mengubah status diproses -> siap_diambil (masih unpaid)
        $this->actingAs($staf, 'sanctum')
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'siap_diambil'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'siap_diambil')
            ->assertJsonPath('data.payment_status', 'unpaid');

        // Menyelesaikan order yang belum lunas -> ditolak
        $this->actingAs($staf, 'sanctum')
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'selesai'])
            ->assertStatus(400)
            ->assertJsonPath('message', 'Pesanan belum lunas tidak dapat diselesaikan. Konfirmasi pembayaran terlebih dahulu.');

        // Konfirmasi pembayaran tunai saat status siap_diambil -> berhasil (paid)
        $this->actingAs($staf, 'sanctum')
            ->postJson("/api/orders/{$orderId}/confirm-payment")
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'siap_diambil')
            ->assertJsonPath('data.payment_status', 'paid');

        // Setelah lunas, pesanan siap_diambil -> selesai berhasil
        $this->actingAs($staf, 'sanctum')
            ->patchJson("/api/orders/{$orderId}/status", ['status' => 'selesai'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'selesai')
            ->assertJsonPath('data.payment_status', 'paid');
    }
}
