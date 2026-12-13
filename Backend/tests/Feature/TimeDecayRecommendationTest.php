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
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class TimeDecayRecommendationTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSchema();

        Carbon::setTestNow(Carbon::create(2026, 12, 13, 12, 0, 0));

        config([
            'recommendations.popularity_window_days' => 90,
            'recommendations.half_life_days' => 30.0,
            'recommendations.interaction_weights' => [
                'view' => 1.0,
                'add_to_cart' => 3.0,
                'purchase' => 5.0,
            ],
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function createObatWithStock(int $kategoriId, string $nama): Obat
    {
        $obat = Obat::create([
            'kategori_id' => $kategoriId,
            'nama' => $nama,
            'deskripsi' => "Deskripsi {$nama}",
            'harga' => 15000,
            'jenis' => 'biasa',
            'is_active' => true,
        ]);

        Batch::create([
            'obat_id' => $obat->id,
            'batch_number' => 'B-TD-' . $obat->id,
            'expired_date' => now()->addMonths(6)->toDateString(),
            'jumlah_awal' => 100,
            'jumlah_sisa' => 100,
        ]);

        return $obat;
    }

    private function recordPaidOrder(User $buyer, string $code, Obat $obat, int $qty, Carbon $paidAt, string $paymentStatus = 'paid'): void
    {
        $order = Order::create([
            'user_id' => $buyer->id,
            'order_source' => 'mobile',
            'order_code' => $code,
            'metode_pembayaran' => 'cash',
            'total_harga' => 15000 * $qty,
            'status' => $paymentStatus === 'paid' ? 'selesai' : 'diproses',
            'payment_status' => $paymentStatus,
            'paid_at' => $paymentStatus === 'paid' ? $paidAt : null,
            'created_at' => $paidAt,
            'updated_at' => $paidAt,
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'obat_id' => $obat->id,
            'harga' => 15000,
            'qty' => $qty,
            'subtotal' => 15000 * $qty,
        ]);
    }

    public function test_exponential_time_decay_formula_values(): void
    {
        $service = app(RecommendationService::class);

        $this->assertEqualsWithDelta(1.0, $service->calculateTimeDecayWeight(0.0, 30.0), 0.0001);
        $this->assertEqualsWithDelta(0.5, $service->calculateTimeDecayWeight(30.0, 30.0), 0.0001);
        $this->assertEqualsWithDelta(0.25, $service->calculateTimeDecayWeight(60.0, 30.0), 0.0001);
    }

    public function test_recent_paid_sales_outrank_older_sales_and_outside_window_or_unpaid_are_excluded(): void
    {
        $kat = Kategori::create(['nama' => 'Analgesik']);
        $buyer = User::factory()->create(['username' => 'buyer_td_1']);

        $outsideWindow = $this->createObatWithStock($kat->id, 'Obat 120 Hari Lalu (Di Luar Window)');
        $unpaidToday = $this->createObatWithStock($kat->id, 'Obat Unpaid Hari Ini');
        $sixtyDaysAgo = $this->createObatWithStock($kat->id, 'Obat 60 Hari Lalu');
        $thirtyDaysAgo = $this->createObatWithStock($kat->id, 'Obat 30 Hari Lalu');
        $todayObat = $this->createObatWithStock($kat->id, 'Obat Hari Ini');

        // Di luar jendela 90 hari dengan qty besar (50) -> tidak boleh dihitung
        $this->recordPaidOrder($buyer, 'ORD-TD-120D', $outsideWindow, 50, now()->subDays(120));
        // Unpaid hari ini dengan qty besar (40) -> tidak boleh dihitung
        $this->recordPaidOrder($buyer, 'ORD-TD-UNPAID', $unpaidToday, 40, now(), 'unpaid');

        // Kuantitas sama (qty = 4), berbeda usia paid_at: hari ini (1.0) > 30 hari (0.5) > 60 hari (0.25)
        $this->recordPaidOrder($buyer, 'ORD-TD-60D', $sixtyDaysAgo, 4, now()->subDays(60));
        $this->recordPaidOrder($buyer, 'ORD-TD-30D', $thirtyDaysAgo, 4, now()->subDays(30));
        $this->recordPaidOrder($buyer, 'ORD-TD-0D', $todayObat, 4, now());

        $service = app(RecommendationService::class);
        $firstRun = $service->getRecommendations(null, 5)['items']->pluck('id')->all();
        $secondRun = $service->getRecommendations(null, 5)['items']->pluck('id')->all();

        // Urutan 3 teratas harus ketat: hari ini -> 30 hari lalu -> 60 hari lalu
        $this->assertSame([$todayObat->id, $thirtyDaysAgo->id, $sixtyDaysAgo->id], array_slice($firstRun, 0, 3));
        // Ranking deterministik pada waktu evaluasi yang sama
        $this->assertSame($firstRun, $secondRun);
    }

    public function test_interaction_weights_respect_configuration_and_prevent_purchase_double_counting(): void
    {
        $kat = Kategori::create(['nama' => 'Suplemen']);
        $buyer = User::factory()->create(['username' => 'buyer_td_int']);

        $viewedObat = $this->createObatWithStock($kat->id, 'Obat View Saja');
        $cartObat = $this->createObatWithStock($kat->id, 'Obat Add To Cart');
        $paidOnceWithDupInteraction = $this->createObatWithStock($kat->id, 'Obat Paid 1x + Duplikat Event Purchase');
        $paidTwiceNoInteraction = $this->createObatWithStock($kat->id, 'Obat Paid 2x Tanpa Event Purchase');

        // 1 view (bobot 1) vs 1 add_to_cart (bobot 3) pada waktu yang sama -> cartObat > viewedObat
        InteraksiPengguna::create([
            'user_id' => $buyer->id,
            'obat_id' => $viewedObat->id,
            'event_type' => 'view',
            'created_at' => now(),
        ]);
        InteraksiPengguna::create([
            'user_id' => $buyer->id,
            'obat_id' => $cartObat->id,
            'event_type' => 'add_to_cart',
            'created_at' => now(),
        ]);

        // Obat A dibeli 1x (skor 5.0) + tercatat juga 3 event 'purchase' di interaksi_penggunas (harus TIDAK digandakan)
        $this->recordPaidOrder($buyer, 'ORD-TD-DUP-1', $paidOnceWithDupInteraction, 1, now());
        for ($i = 0; $i < 3; $i++) {
            InteraksiPengguna::create([
                'user_id' => $buyer->id,
                'obat_id' => $paidOnceWithDupInteraction->id,
                'event_type' => 'purchase',
                'created_at' => now(),
            ]);
        }

        // Obat B dibeli 2x (skor 10.0) -> WAJIB tetap di atas Obat A meskipun Obat A punya 3 baris interaksi 'purchase'
        $this->recordPaidOrder($buyer, 'ORD-TD-DUP-2', $paidTwiceNoInteraction, 2, now());

        $service = app(RecommendationService::class);
        $orderedIds = $service->getRecommendations(null, 4)['items']->pluck('id')->all();

        // Urutan skor popularity: paidTwice (10.0) > paidOnce (5.0) > cart (3.0) > view (1.0)
        $this->assertSame([
            $paidTwiceNoInteraction->id,
            $paidOnceWithDupInteraction->id,
            $cartObat->id,
            $viewedObat->id,
        ], $orderedIds);
    }

    public function test_user_without_interactions_receives_valid_fallback_recommendation(): void
    {
        $kat = Kategori::create(['nama' => 'Herbal']);
        $freshBuyer = User::factory()->create(['username' => 'buyer_td_empty']);
        $obat = $this->createObatWithStock($kat->id, 'Tolak Angin Herbal');

        $result = app(RecommendationService::class)->getRecommendations($freshBuyer, 5);

        $this->assertSame('popularity_fallback', $result['strategy']);
        $this->assertCount(1, $result['items']);
        $this->assertSame($obat->id, $result['items']->first()->id);
    }
}
