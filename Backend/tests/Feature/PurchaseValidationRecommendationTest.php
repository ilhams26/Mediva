<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Kategori;
use App\Models\Obat;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\User;
use App\Services\RecommendationService;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class PurchaseValidationRecommendationTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSchema();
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
            'batch_number' => 'B-PV-' . $obat->id,
            'expired_date' => now()->addMonths(6)->toDateString(),
            'jumlah_awal' => 100,
            'jumlah_sisa' => 100,
        ]);

        return $obat;
    }

    private function createOrderWithItems(array $orderAttrs, array $items): Order
    {
        $order = Order::create(array_merge([
            'order_source' => 'mobile',
            'metode_pembayaran' => 'midtrans',
            'total_harga' => 15000,
            'status' => 'diproses',
            'payment_status' => 'unpaid',
            'paid_at' => null,
        ], $orderAttrs));

        foreach ($items as [$obat, $qty]) {
            OrderItem::create([
                'order_id' => $order->id,
                'obat_id' => $obat->id,
                'harga' => 15000,
                'qty' => $qty,
                'subtotal' => 15000 * $qty,
            ]);
        }

        return $order;
    }

    public function test_unpaid_and_cancelled_orders_are_excluded_from_popularity_while_paid_mobile_and_pos_are_counted(): void
    {
        $kat = Kategori::create(['nama' => 'Umum']);
        $buyer = User::factory()->create(['username' => 'buyer_pv_1']);
        $staf = User::factory()->create(['username' => 'staf_pv_1', 'role' => 'staf']);

        $unpaidObat = $this->createObatWithStock($kat->id, 'Obat Unpaid Banyak');
        $cancelledObat = $this->createObatWithStock($kat->id, 'Obat Dibatalkan Banyak');
        $paidDiprosesObat = $this->createObatWithStock($kat->id, 'Obat Mobile Paid Diproses');
        $paidSiapDiambilObat = $this->createObatWithStock($kat->id, 'Obat Mobile Paid Siap Diambil');
        $posPaidObat = $this->createObatWithStock($kat->id, 'Obat POS Paid');

        // 1. Mobile Order unpaid + diproses (qty besar 50) -> TIDAK BOLEH dihitung
        $this->createOrderWithItems([
            'user_id' => $buyer->id,
            'order_code' => 'ORD-PV-UNPAID',
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ], [[$unpaidObat, 50]]);

        // 2. Mobile Order dibatalkan (meskipun historis paid atau unpaid, qty 40) -> TIDAK BOLEH dihitung
        $this->createOrderWithItems([
            'user_id' => $buyer->id,
            'order_code' => 'ORD-PV-CANCEL',
            'status' => 'dibatalkan',
            'payment_status' => 'paid',
            'paid_at' => now(),
        ], [[$cancelledObat, 40]]);

        // 3. Mobile Order paid + diproses (qty 5) -> DIHITUNG
        $this->createOrderWithItems([
            'user_id' => $buyer->id,
            'order_code' => 'ORD-PV-PAID-PROC',
            'status' => 'diproses',
            'payment_status' => 'paid',
            'paid_at' => now(),
        ], [[$paidDiprosesObat, 5]]);

        // 4. Mobile Order paid + siap_diambil (qty 8) -> DIHITUNG
        $this->createOrderWithItems([
            'user_id' => $buyer->id,
            'order_code' => 'ORD-PV-PAID-READY',
            'status' => 'siap_diambil',
            'payment_status' => 'paid',
            'paid_at' => now(),
        ], [[$paidSiapDiambilObat, 8]]);

        // 5. Offline POS paid + selesai (user_id NULL, created_by staf, qty 10) -> DIHITUNG
        $this->createOrderWithItems([
            'user_id' => null,
            'created_by' => $staf->id,
            'order_source' => 'pos',
            'metode_pembayaran' => 'qris',
            'order_code' => 'ORD-PV-POS-PAID',
            'status' => 'selesai',
            'payment_status' => 'paid',
            'paid_at' => now(),
            'completed_at' => now(),
        ], [[$posPaidObat, 10]]);

        $service = app(RecommendationService::class);
        $result = $service->getRecommendations(null, 5);
        $orderedIds = $result['items']->pluck('id')->all();

        // 3 teratas WAJIB: POS paid (10) -> Mobile paid siap_diambil (8) -> Mobile paid diproses (5)
        $this->assertSame(
            [$posPaidObat->id, $paidSiapDiambilObat->id, $paidDiprosesObat->id],
            array_slice($orderedIds, 0, 3)
        );
    }

    public function test_unpaid_mobile_order_does_not_drive_personal_history_or_copurchase(): void
    {
        $katA = Kategori::create(['nama' => 'Kategori A']);
        $katB = Kategori::create(['nama' => 'Kategori B']);
        $buyer = User::factory()->create(['username' => 'buyer_pv_hist']);
        $other = User::factory()->create(['username' => 'other_pv_hist']);
        $staf = User::factory()->create(['username' => 'staf_pv_hist', 'role' => 'staf']);

        $seedObat = $this->createObatWithStock($katA->id, 'Seed Obat');
        $unpaidPairObat = $this->createObatWithStock($katB->id, 'Pasangan Order Unpaid');
        $paidPairObat = $this->createObatWithStock($katB->id, 'Pasangan Order Paid POS');

        // Buyer hanya punya order UNPAID -> tidak boleh dianggap sebagai riwayat pembelian valid
        $this->createOrderWithItems([
            'user_id' => $buyer->id,
            'order_code' => 'ORD-PV-BUYER-UNPAID',
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ], [[$seedObat, 1]]);

        // Order lain berisi seedObat + unpaidPairObat berstatus UNPAID -> tidak boleh masuk co-purchase
        $this->createOrderWithItems([
            'user_id' => $other->id,
            'order_code' => 'ORD-PV-CO-UNPAID',
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ], [[$seedObat, 1], [$unpaidPairObat, 1]]);

        $service = app(RecommendationService::class);

        // Karena buyer belum punya pembelian paid dan tanpa interaksi, strategi harus popularity_fallback (bukan personalized)
        $buyerResult = $service->getRecommendations($buyer, 5);
        $this->assertSame('popularity_fallback', $buyerResult['strategy']);

        // Sekarang tambahkan transaksi POS paid berisi seedObat + paidPairObat, dan transaksi Mobile paid diproses untuk buyer
        $this->createOrderWithItems([
            'user_id' => null,
            'created_by' => $staf->id,
            'order_source' => 'pos',
            'metode_pembayaran' => 'cash',
            'order_code' => 'ORD-PV-CO-POS-PAID',
            'status' => 'selesai',
            'payment_status' => 'paid',
            'paid_at' => now(),
            'completed_at' => now(),
        ], [[$seedObat, 1], [$paidPairObat, 1]]);

        $this->createOrderWithItems([
            'user_id' => $buyer->id,
            'order_code' => 'ORD-PV-BUYER-PAID',
            'status' => 'diproses',
            'payment_status' => 'paid',
            'paid_at' => now(),
        ], [[$seedObat, 1]]);

        $personalized = $service->getRecommendations($buyer, 5);
        $this->assertSame('personalized_relational', $personalized['strategy']);
        // paidPairObat WAJIB mengungguli unpaidPairObat karena co-purchase berasal dari POS paid
        $this->assertSame($paidPairObat->id, $personalized['items']->first()->id);
    }

    public function test_user_without_purchase_history_receives_valid_fallback_recommendations(): void
    {
        $kat = Kategori::create(['nama' => 'Vitamin']);
        $newBuyer = User::factory()->create(['username' => 'buyer_no_hist']);

        $obat = $this->createObatWithStock($kat->id, 'Vitamin C 500 mg');

        $result = app(RecommendationService::class)->getRecommendations($newBuyer, 5);
        $this->assertSame('popularity_fallback', $result['strategy']);
        $this->assertCount(1, $result['items']);
        $this->assertSame($obat->id, $result['items']->first()->id);
    }
}
