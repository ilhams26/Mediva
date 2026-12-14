<?php

namespace Tests\Feature;

use App\Models\Kategori;
use App\Models\Obat;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\RecommendationService;
use Illuminate\Support\Facades\DB;
use ReflectionMethod;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class CoPurchaseOptimizationTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSchema();
    }

    private function createObat(int $kategoriId, string $nama): Obat
    {
        return Obat::create([
            'kategori_id' => $kategoriId,
            'nama' => $nama,
            'harga' => 12000,
            'jenis' => 'biasa',
            'is_active' => true,
        ]);
    }

    /**
     * @param  array<int, int>  $obatIds
     */
    private function createOrder(array $attrs, array $obatIds): Order
    {
        $order = Order::create(array_merge([
            'order_source' => 'mobile',
            'metode_pembayaran' => 'cash',
            'total_harga' => 24000,
            'status' => 'selesai',
            'payment_status' => 'paid',
            'paid_at' => now(),
        ], $attrs));

        foreach ($obatIds as $obatId) {
            OrderItem::create([
                'order_id' => $order->id,
                'obat_id' => $obatId,
                'harga' => 12000,
                'qty' => 1,
                'subtotal' => 12000,
            ]);
        }

        return $order;
    }

    /**
     * @param  array<int, int>  $seedIds
     * @param  array<int, int>  $candidateIds
     * @return array<int, float>
     */
    private function invokeCoPurchase(array $seedIds, array $candidateIds): array
    {
        $service = app(RecommendationService::class);
        $method = new ReflectionMethod(RecommendationService::class, 'getCoPurchaseScores');
        $method->setAccessible(true);

        return $method->invoke($service, $seedIds, $candidateIds);
    }

    public function test_copurchase_handles_pairs_triples_duplicates_pos_mobile_and_invalid_orders_in_single_query(): void
    {
        $kat = Kategori::create(['nama' => 'Umum']);
        $buyer = User::factory()->create(['username' => 'buyer_cp']);
        $staf = User::factory()->create(['username' => 'staf_cp', 'role' => 'staf']);

        $seedA = $this->createObat($kat->id, 'Seed A');
        $seedB = $this->createObat($kat->id, 'Seed B');
        $pairTop = $this->createObat($kat->id, 'Pasangan Terbanyak');
        $pairMid = $this->createObat($kat->id, 'Pasangan Sedang');
        $pairInvalidOnly = $this->createObat($kat->id, 'Pasangan Unpaid/Batal');
        $noPair = $this->createObat($kat->id, 'Tanpa Co-Purchase');

        // 1. Order Mobile paid (2 obat): seedA + pairTop (count pairTop = 1)
        $this->createOrder([
            'user_id' => $buyer->id,
            'order_code' => 'ORD-CP-1',
            'status' => 'diproses',
            'payment_status' => 'paid',
        ], [$seedA->id, $pairTop->id]);

        // 2. Order POS paid (3 obat + duplikat baris item + 2 seed): seedA, seedB, pairTop, pairTop, pairMid
        // WAJIB dihitung 1x per order untuk pairTop (total 2) dan 1x untuk pairMid (total 1) — tanpa double counting!
        $this->createOrder([
            'user_id' => null,
            'created_by' => $staf->id,
            'order_source' => 'pos',
            'metode_pembayaran' => 'qris',
            'order_code' => 'ORD-CP-2',
            'status' => 'selesai',
            'payment_status' => 'paid',
        ], [$seedA->id, $seedB->id, $pairTop->id, $pairTop->id, $pairMid->id]);

        // 3. Order Mobile unpaid: seedA + pairInvalidOnly -> TIDAK dihitung
        $this->createOrder([
            'user_id' => $buyer->id,
            'order_code' => 'ORD-CP-UNPAID',
            'status' => 'diproses',
            'payment_status' => 'unpaid',
            'paid_at' => null,
        ], [$seedA->id, $pairInvalidOnly->id]);

        // 4. Order dibatalkan: seedA + pairInvalidOnly -> TIDAK dihitung
        $this->createOrder([
            'user_id' => $buyer->id,
            'order_code' => 'ORD-CP-CANCEL',
            'status' => 'dibatalkan',
            'payment_status' => 'paid',
        ], [$seedA->id, $pairInvalidOnly->id]);

        // 5. Order tanpa seed: hanya noPair -> tidak masuk co-purchase seed
        $this->createOrder([
            'user_id' => $buyer->id,
            'order_code' => 'ORD-CP-OTHER',
            'status' => 'selesai',
            'payment_status' => 'paid',
        ], [$noPair->id]);

        $allCandidates = [$seedA->id, $seedB->id, $pairTop->id, $pairMid->id, $pairInvalidOnly->id, $noPair->id];

        DB::enableQueryLog();
        DB::flushQueryLog();
        $scores = $this->invokeCoPurchase([$seedA->id, $seedB->id], $allCandidates);
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        // Tepat 1 query SQL (turun dari 2 query + pluck order_id)
        $this->assertCount(1, $queries);

        // Seed tidak pernah menganggap dirinya sendiri sebagai pasangan
        $this->assertArrayNotHasKey($seedA->id, $scores);
        $this->assertArrayNotHasKey($seedB->id, $scores);

        // Unpaid, cancelled, dan produk tanpa co-purchase tidak muncul
        $this->assertArrayNotHasKey($pairInvalidOnly->id, $scores);
        $this->assertArrayNotHasKey($noPair->id, $scores);

        // Skor ternormalisasi: pairTop = 2/2 = 1.0, pairMid = 1/2 = 0.5
        $this->assertEqualsWithDelta(1.0, $scores[$pairTop->id], 0.0001);
        $this->assertEqualsWithDelta(0.5, $scores[$pairMid->id], 0.0001);
    }

    public function test_copurchase_returns_empty_safely_when_product_has_no_copurchases(): void
    {
        $kat = Kategori::create(['nama' => 'Umum']);
        $solo = $this->createObat($kat->id, 'Obat Solo');
        $other = $this->createObat($kat->id, 'Obat Lain');

        $scores = $this->invokeCoPurchase([$solo->id], [$other->id]);
        $this->assertSame([], $scores);
    }
}
