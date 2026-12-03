<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\InteraksiPengguna;
use App\Models\Kategori;
use App\Models\Obat;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\StockReservation;
use App\Models\StockReservationItem;
use App\Models\User;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class RecommendationTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSchema();
    }

    private function createObatWithStock(
        int $kategoriId,
        string $nama,
        int $jumlahSisa = 10,
        bool $isActive = true,
        ?string $expiredDate = null
    ): Obat {
        $obat = Obat::create([
            'kategori_id' => $kategoriId,
            'nama'        => $nama,
            'deskripsi'   => "Deskripsi {$nama}",
            'harga'       => 15000,
            'jenis'       => 'biasa',
            'is_active'   => $isActive,
        ]);

        if ($jumlahSisa > 0 || $expiredDate !== null) {
            Batch::create([
                'obat_id'      => $obat->id,
                'batch_number' => 'B-' . $obat->id,
                'expired_date' => $expiredDate ?? now()->addMonths(6)->toDateString(),
                'jumlah_awal'  => max($jumlahSisa, 10),
                'jumlah_sisa'  => $jumlahSisa,
            ]);
        }

        return $obat;
    }

    public function test_guest_receives_popular_active_in_stock_recommendations_in_obat_resource_format(): void
    {
        $kat = Kategori::create(['nama' => 'Vitamin']);
        $pembeli = User::factory()->create();

        $kurangPopuler = $this->createObatWithStock($kat->id, 'Vitamin B1', 10);
        $palingPopuler = $this->createObatWithStock($kat->id, 'Vitamin C 500mg', 20);

        $order = Order::create([
            'user_id'           => $pembeli->id,
            'order_source'      => 'mobile',
            'order_code'        => 'ORD-REC-001',
            'metode_pembayaran' => 'cash',
            'total_harga'       => 75000,
            'status'            => 'selesai',
            'payment_status'    => 'paid',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'obat_id'  => $palingPopuler->id,
            'harga'    => 15000,
            'qty'      => 5,
            'subtotal' => 75000,
        ]);

        $response = $this->getJson('/api/katalog/rekomendasi');

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data'   => [
                    'meta' => [
                        'personalized' => false,
                        'strategy'     => 'popularity_fallback',
                        'total'        => 2,
                    ],
                ],
            ])
            ->assertJsonPath('data.data.0.id', $palingPopuler->id)
            ->assertJsonPath('data.data.1.id', $kurangPopuler->id)
            ->assertJsonStructure([
                'data' => [
                    'data' => [
                        ['id', 'kategori', 'nama', 'harga', 'jenis', 'is_active', 'stok_total'],
                    ],
                ],
            ]);
    }

    public function test_recommendations_exclude_inactive_expired_zero_stock_and_fully_reserved_products(): void
    {
        $kat = Kategori::create(['nama' => 'Umum']);
        $pembeli = User::factory()->create();

        $layak = $this->createObatWithStock($kat->id, 'Obat Layak', 10, true);
        $this->createObatWithStock($kat->id, 'Obat Nonaktif', 10, false);
        $this->createObatWithStock($kat->id, 'Obat Expired', 10, true, now()->subDay()->toDateString());
        $this->createObatWithStock($kat->id, 'Obat Habis', 0, true);

        // Obat dengan fisik 5 tapi seluruhnya sedang direservasi (available_stock = 0)
        $fullyReserved = $this->createObatWithStock($kat->id, 'Obat Terbooking Penuh', 5, true);
        $batchReserved = Batch::where('obat_id', $fullyReserved->id)->firstOrFail();

        $order = Order::create([
            'user_id'           => $pembeli->id,
            'order_source'      => 'mobile',
            'order_code'        => 'ORD-RES-001',
            'metode_pembayaran' => 'midtrans',
            'total_harga'       => 75000,
            'status'            => 'diproses',
            'payment_status'    => 'unpaid',
        ]);
        $reservation = StockReservation::create([
            'order_id'   => $order->id,
            'status'     => 'reserved',
            'expires_at' => now()->addMinutes(15),
        ]);
        StockReservationItem::create([
            'reservation_id' => $reservation->id,
            'batch_id'       => $batchReserved->id,
            'jumlah'         => 5,
        ]);

        $response = $this->getJson('/api/katalog/rekomendasi');

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $layak->id);
    }

    public function test_authenticated_buyer_receives_personalized_recommendations_from_purchase_and_interactions(): void
    {
        $katDemam = Kategori::create(['nama' => 'Demam']);
        $katKulit = Kategori::create(['nama' => 'Kulit']);

        $pembeli = User::factory()->create(['username' => 'buyer_rec']);
        $pembeliLain = User::factory()->create(['username' => 'other_rec']);

        $paracetamol = $this->createObatWithStock($katDemam->id, 'Paracetamol 500mg', 20);
        $kompresDemam = $this->createObatWithStock($katDemam->id, 'Kompres Demam', 20);
        $salepKulit = $this->createObatWithStock($katKulit->id, 'Salep Kulit Populer', 20);

        // Pembeli pernah beli Paracetamol
        $orderUser = Order::create([
            'user_id'           => $pembeli->id,
            'order_source'      => 'mobile',
            'order_code'        => 'ORD-USR-001',
            'metode_pembayaran' => 'cash',
            'total_harga'       => 15000,
            'status'            => 'selesai',
            'payment_status'    => 'paid',
        ]);
        OrderItem::create([
            'order_id' => $orderUser->id,
            'obat_id'  => $paracetamol->id,
            'harga'    => 15000,
            'qty'      => 1,
            'subtotal' => 15000,
        ]);

        // Pembeli lain sering membeli Paracetamol bersama Kompres Demam (co-purchase)
        $orderPair = Order::create([
            'user_id'           => $pembeliLain->id,
            'order_source'      => 'mobile',
            'order_code'        => 'ORD-PAIR-001',
            'metode_pembayaran' => 'cash',
            'total_harga'       => 30000,
            'status'            => 'selesai',
            'payment_status'    => 'paid',
        ]);
        OrderItem::create(['order_id' => $orderPair->id, 'obat_id' => $paracetamol->id, 'harga' => 15000, 'qty' => 1, 'subtotal' => 15000]);
        OrderItem::create(['order_id' => $orderPair->id, 'obat_id' => $kompresDemam->id, 'harga' => 15000, 'qty' => 1, 'subtotal' => 15000]);

        // Pembeli juga pernah melihat Kompres Demam
        InteraksiPengguna::create([
            'user_id'    => $pembeli->id,
            'obat_id'    => $kompresDemam->id,
            'event_type' => 'view',
            'created_at' => now(),
        ]);

        // Salep kulit populer secara global namun tidak relevan dengan riwayat pembeli
        $orderPopular = Order::create([
            'user_id'           => $pembeliLain->id,
            'order_source'      => 'mobile',
            'order_code'        => 'ORD-POP-001',
            'metode_pembayaran' => 'cash',
            'total_harga'       => 150000,
            'status'            => 'selesai',
            'payment_status'    => 'paid',
        ]);
        OrderItem::create(['order_id' => $orderPopular->id, 'obat_id' => $salepKulit->id, 'harga' => 15000, 'qty' => 10, 'subtotal' => 150000]);

        $response = $this->actingAs($pembeli, 'sanctum')->getJson('/api/katalog/rekomendasi?limit=2');

        $response->assertStatus(200)
            ->assertJsonPath('data.meta.personalized', true)
            ->assertJsonPath('data.meta.strategy', 'personalized_relational')
            ->assertJsonCount(2, 'data.data')
            ->assertJsonPath('data.data.0.id', $kompresDemam->id);
    }

    public function test_related_product_recommendation_excludes_context_product_and_handles_empty_catalog(): void
    {
        // Katalog kosong
        $this->getJson('/api/katalog/rekomendasi')
            ->assertStatus(200)
            ->assertJsonPath('data.meta.strategy', 'empty')
            ->assertJsonCount(0, 'data.data');

        $kat = Kategori::create(['nama' => 'Flu']);
        $obatA = $this->createObatWithStock($kat->id, 'Obat Flu A', 10);
        $obatB = $this->createObatWithStock($kat->id, 'Obat Flu B', 10);

        $response = $this->getJson("/api/katalog/rekomendasi?obat_id={$obatA->id}");

        $response->assertStatus(200)
            ->assertJsonCount(1, 'data.data')
            ->assertJsonPath('data.data.0.id', $obatB->id);
    }
}
