<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\InteraksiPengguna;
use App\Models\Kategori;
use App\Models\Obat;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\RecommendationService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class CandidatePoolRecommendationTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSchema();
        Carbon::setTestNow(Carbon::create(2026, 12, 13, 12, 0, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_candidate_pool_matches_full_scan_top_ranking_while_drastically_reducing_candidates(): void
    {
        $now = now();
        $expFuture = $now->copy()->addMonths(6)->toDateString();

        $katTarget = Kategori::create(['nama' => 'Analgesik']);
        $katOther = Kategori::create(['nama' => 'Lainnya']);

        $buyer = User::factory()->create(['username' => 'buyer_pool']);
        $otherBuyer = User::factory()->create(['username' => 'other_pool']);

        // Buat 120 obat aktif (melebihi threshold default 60) + 5 obat nonaktif
        $rows = [];
        for ($i = 1; $i <= 120; $i++) {
            $rows[] = [
                'kategori_id' => $i <= 15 ? $katTarget->id : $katOther->id,
                'nama' => sprintf('Obat Pool %03d', $i),
                'harga' => 15000,
                'jenis' => 'biasa',
                'stok_minimum' => 5,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('obats')->insert($rows);

        $activeIds = DB::table('obats')->where('is_active', true)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();

        $batchRows = [];
        foreach ($activeIds as $idx => $oid) {
            // Obat index 5 & 90 stoknya nol untuk memastikan zero-stock tersaring
            $qty = in_array($idx, [5, 90], true) ? 0 : 30;
            $batchRows[] = [
                'obat_id' => $oid,
                'batch_number' => "BP-{$oid}",
                'expired_date' => $expFuture,
                'jumlah_awal' => 30,
                'jumlah_sisa' => $qty,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('batches')->insert($batchRows);

        // Obat nonaktif dengan penjualan tinggi -> WAJIB tersaring
        $inactiveTop = Obat::create([
            'kategori_id' => $katTarget->id,
            'nama' => 'Obat Nonaktif Populer',
            'harga' => 15000,
            'jenis' => 'biasa',
            'is_active' => false,
        ]);
        Batch::create([
            'obat_id' => $inactiveTop->id,
            'batch_number' => 'BP-INACT',
            'expired_date' => $expFuture,
            'jumlah_awal' => 50,
            'jumlah_sisa' => 50,
        ]);

        // Seed buyer membeli obat #1 (katTarget)
        $seedObatId = $activeIds[0];
        $coPurchaseAndPopularId = $activeIds[100]; // Obat di ujung katalog (index 100!) yang sering dibeli bersama + populer
        $zeroStockPopularId = $activeIds[90];      // Populer tapi stok 0 -> harus dibuang
        $recentCartId = $activeIds[110];           // Di ujung katalog (index 110!) tapi di-add_to_cart oleh buyer

        $oBuyer = Order::create([
            'user_id' => $buyer->id,
            'order_source' => 'mobile',
            'order_code' => 'ORD-POOL-B1',
            'metode_pembayaran' => 'cash',
            'total_harga' => 15000,
            'status' => 'selesai',
            'payment_status' => 'paid',
            'paid_at' => $now->copy()->subDays(2),
        ]);
        OrderItem::create(['order_id' => $oBuyer->id, 'obat_id' => $seedObatId, 'harga' => 15000, 'qty' => 1, 'subtotal' => 15000]);

        // Co-purchase + Popularity pada obat di index 100 (serta obat nonaktif & obat stok 0)
        $oPair = Order::create([
            'user_id' => $otherBuyer->id,
            'order_source' => 'mobile',
            'order_code' => 'ORD-POOL-P1',
            'metode_pembayaran' => 'cash',
            'total_harga' => 60000,
            'status' => 'selesai',
            'payment_status' => 'paid',
            'paid_at' => $now->copy()->subDay(),
        ]);
        OrderItem::create(['order_id' => $oPair->id, 'obat_id' => $seedObatId, 'harga' => 15000, 'qty' => 1, 'subtotal' => 15000]);
        OrderItem::create(['order_id' => $oPair->id, 'obat_id' => $coPurchaseAndPopularId, 'harga' => 15000, 'qty' => 5, 'subtotal' => 75000]);
        OrderItem::create(['order_id' => $oPair->id, 'obat_id' => $zeroStockPopularId, 'harga' => 15000, 'qty' => 10, 'subtotal' => 150000]);
        OrderItem::create(['order_id' => $oPair->id, 'obat_id' => $inactiveTop->id, 'harga' => 15000, 'qty' => 15, 'subtotal' => 225000]);

        // Interaksi add_to_cart pada obat di index 110
        InteraksiPengguna::create([
            'user_id' => $buyer->id,
            'obat_id' => $recentCartId,
            'event_type' => 'add_to_cart',
            'created_at' => $now->copy()->subHours(2),
        ]);

        $service = app(RecommendationService::class);

        // 1. Jalankan dengan Candidate Pool aktif (threshold = 60, totalActive = 120)
        config(['recommendations.candidate_pool.enabled_threshold' => 60]);
        $poolResult = $service->getRecommendations($buyer, 10);

        // 2. Jalankan dengan Full Scan baseline (threshold = 500)
        config(['recommendations.candidate_pool.enabled_threshold' => 500]);
        $fullScanResult = $service->getRecommendations($buyer, 10);

        $this->assertTrue($poolResult['metrics']['used_candidate_pool']);
        $this->assertFalse($fullScanResult['metrics']['used_candidate_pool']);

        // Candidate pool jauh lebih kecil daripada seluruh 120 obat aktif (terbatas oleh pool limit konfigurasi)
        $this->assertLessThan(60, $poolResult['metrics']['candidate_pool_raw']);
        $this->assertLessThan(60, $poolResult['metrics']['candidate_pool_eligible']);

        $poolIds = $poolResult['items']->pluck('id')->all();
        $fullIds = $fullScanResult['items']->pluck('id')->all();

        // Top-10 ranking HARUS identik dengan full-scan baseline!
        $this->assertSame($fullIds, $poolIds);
        // Obat di index 100 (co-purchase + populer) & index 110 (add_to_cart) tidak terbuang
        $this->assertSame($coPurchaseAndPopularId, $poolIds[0]);
        $this->assertContains($recentCartId, $poolIds);
        // Obat nonaktif & stok 0 WAJIB tidak pernah direkomendasikan
        $this->assertNotContains($inactiveTop->id, $poolIds);
        $this->assertNotContains($zeroStockPopularId, $poolIds);
    }

    public function test_candidate_pool_handles_guest_cold_start_with_zero_orders_and_interactions(): void
    {
        $now = now();
        $expFuture = $now->copy()->addMonths(6)->toDateString();
        $kat = Kategori::create(['nama' => 'Umum']);

        $rows = [];
        for ($i = 1; $i <= 80; $i++) {
            $rows[] = [
                'kategori_id' => $kat->id,
                'nama' => "Obat Cold {$i}",
                'harga' => 10000,
                'jenis' => 'biasa',
                'stok_minimum' => 5,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('obats')->insert($rows);

        $ids = DB::table('obats')->orderBy('id')->pluck('id')->all();
        $batches = [];
        foreach ($ids as $oid) {
            $batches[] = [
                'obat_id' => $oid,
                'batch_number' => "BC-{$oid}",
                'expired_date' => $expFuture,
                'jumlah_awal' => 10,
                'jumlah_sisa' => 10,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        DB::table('batches')->insert($batches);

        config(['recommendations.candidate_pool.enabled_threshold' => 50]);
        $result = app(RecommendationService::class)->getRecommendations(null, 10);

        $this->assertTrue($result['metrics']['used_candidate_pool']);
        $this->assertSame('popularity_fallback', $result['strategy']);
        $this->assertCount(10, $result['items']);
        // Hanya mengambil kandidat pengisi secukupnya (30), bukan semua 80 obat aktif
        $this->assertLessThanOrEqual(30, $result['metrics']['candidate_pool_raw']);
    }
}
