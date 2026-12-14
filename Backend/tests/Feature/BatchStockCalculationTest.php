<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Kategori;
use App\Models\Obat;
use App\Models\Order;
use App\Models\StockReservation;
use App\Models\StockReservationItem;
use App\Models\User;
use App\Services\StockReservationService;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class BatchStockCalculationTest extends TestCase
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
            'deskripsi' => "Deskripsi {$nama}",
            'harga' => 15000,
            'jenis' => 'biasa',
            'stok_minimum' => 5,
            'is_active' => true,
        ]);
    }

    private function createReservation(User $buyer, string $code, Batch $batch, int $qty, string $status, ?int $expiresOffsetSeconds): void
    {
        $order = Order::create([
            'user_id' => $buyer->id,
            'order_source' => 'mobile',
            'order_code' => $code,
            'metode_pembayaran' => 'midtrans',
            'total_harga' => 15000 * $qty,
            'status' => $status === 'released' ? 'dibatalkan' : 'diproses',
            'payment_status' => $status === 'confirmed' ? 'paid' : 'unpaid',
        ]);

        $reservation = StockReservation::create([
            'order_id' => $order->id,
            'status' => $status,
            'expires_at' => $expiresOffsetSeconds === null ? null : now()->addSeconds($expiresOffsetSeconds),
        ]);

        StockReservationItem::create([
            'reservation_id' => $reservation->id,
            'batch_id' => $batch->id,
            'jumlah' => $qty,
        ]);
    }

    public function test_batch_stock_calculation_matches_single_method_across_all_edge_cases(): void
    {
        $service = app(StockReservationService::class);
        $kat = Kategori::create(['nama' => 'Umum']);
        $buyer = User::factory()->create(['username' => 'buyer_stock_batch']);

        // 1. Obat dengan satu batch valid (stok 30)
        $singleValid = $this->createObat($kat->id, 'Obat Satu Batch');
        Batch::create([
            'obat_id' => $singleValid->id,
            'batch_number' => 'B-SINGLE-1',
            'expired_date' => now()->addMonths(4)->toDateString(),
            'jumlah_awal' => 30,
            'jumlah_sisa' => 30,
        ]);

        // 2. Obat dengan beberapa batch valid + 1 batch kedaluwarsa (20 + 15 = 35, abaikan 50 expired)
        $multiValidAndExpired = $this->createObat($kat->id, 'Obat Multi Batch');
        Batch::create([
            'obat_id' => $multiValidAndExpired->id,
            'batch_number' => 'B-MULTI-1',
            'expired_date' => now()->addMonths(2)->toDateString(),
            'jumlah_awal' => 20,
            'jumlah_sisa' => 20,
        ]);
        Batch::create([
            'obat_id' => $multiValidAndExpired->id,
            'batch_number' => 'B-MULTI-2',
            'expired_date' => now()->addMonths(6)->toDateString(),
            'jumlah_awal' => 15,
            'jumlah_sisa' => 15,
        ]);
        Batch::create([
            'obat_id' => $multiValidAndExpired->id,
            'batch_number' => 'B-MULTI-EXP',
            'expired_date' => now()->subDay()->toDateString(),
            'jumlah_awal' => 50,
            'jumlah_sisa' => 50,
        ]);

        // 3. Obat dengan batch kedaluwarsa saja -> 0
        $expiredOnly = $this->createObat($kat->id, 'Obat Expired Only');
        Batch::create([
            'obat_id' => $expiredOnly->id,
            'batch_number' => 'B-EXP-ONLY',
            'expired_date' => now()->subDays(5)->toDateString(),
            'jumlah_awal' => 40,
            'jumlah_sisa' => 40,
        ]);

        // 4. Obat dengan reservasi aktif, reservasi expired, reservasi released, dan reservasi confirmed
        // Fisik: 50; aktif valid (12 + 3 null-expiry) = 15; expired (7) abaikan; released (10) abaikan; confirmed (5) abaikan -> hasil: 35
        $withReservations = $this->createObat($kat->id, 'Obat Berbagai Reservasi');
        $resBatch = Batch::create([
            'obat_id' => $withReservations->id,
            'batch_number' => 'B-RES-1',
            'expired_date' => now()->addMonths(5)->toDateString(),
            'jumlah_awal' => 50,
            'jumlah_sisa' => 50,
        ]);
        $this->createReservation($buyer, 'ORD-ST-ACT1', $resBatch, 12, 'reserved', 600);
        $this->createReservation($buyer, 'ORD-ST-ACT2', $resBatch, 3, 'reserved', null);
        $this->createReservation($buyer, 'ORD-ST-EXP1', $resBatch, 7, 'reserved', -120);
        $this->createReservation($buyer, 'ORD-ST-REL1', $resBatch, 10, 'released', 600);
        $this->createReservation($buyer, 'ORD-ST-CONF1', $resBatch, 5, 'confirmed', 600);

        // 5. Obat tanpa batch -> 0
        $noBatch = $this->createObat($kat->id, 'Obat Tanpa Batch');

        // 6. Obat dengan stok tersedia 0 karena seluruh fisik tereservasi (tidak boleh negatif)
        $zeroAvailable = $this->createObat($kat->id, 'Obat Stok Nol');
        $zeroBatch = Batch::create([
            'obat_id' => $zeroAvailable->id,
            'batch_number' => 'B-ZERO-1',
            'expired_date' => now()->addMonths(3)->toDateString(),
            'jumlah_awal' => 10,
            'jumlah_sisa' => 6,
        ]);
        $this->createReservation($buyer, 'ORD-ST-OVER', $zeroBatch, 8, 'reserved', 600);

        $allIds = [
            $singleValid->id,
            $multiValidAndExpired->id,
            $expiredOnly->id,
            $withReservations->id,
            $noBatch->id,
            $zeroAvailable->id,
        ];

        $batchResult = $service->availableStockForObatIds($allIds);

        $expected = [
            $singleValid->id => 30,
            $multiValidAndExpired->id => 35,
            $expiredOnly->id => 0,
            $withReservations->id => 35,
            $noBatch->id => 0,
            $zeroAvailable->id => 0,
        ];

        $this->assertSame($expected, $batchResult);

        // Pastikan hasil batch 100% identik dengan panggilan availableStock() per obat
        foreach ($allIds as $id) {
            $this->assertSame(
                $service->availableStock($id),
                $batchResult[$id],
                "Mismatch stok antara availableStock() dan availableStockForObatIds() pada obat ID {$id}."
            );
        }

        // Input kosong tidak boleh mengeksekusi query
        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->assertSame([], $service->availableStockForObatIds([]));
        $this->assertCount(0, DB::getQueryLog());
        DB::disableQueryLog();
    }

    public function test_batch_stock_query_count_stays_constant_for_10_100_and_500_medicines(): void
    {
        $service = app(StockReservationService::class);
        $kat = Kategori::create(['nama' => 'Skala']);
        $now = now();
        $exp = $now->copy()->addMonths(6)->toDateString();

        $obatRows = [];
        for ($i = 1; $i <= 500; $i++) {
            $obatRows[] = [
                'kategori_id' => $kat->id,
                'nama' => "Obat Skala {$i}",
                'harga' => 10000,
                'jenis' => 'biasa',
                'stok_minimum' => 5,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($obatRows, 100) as $chunk) {
            DB::table('obats')->insert($chunk);
        }

        $allIds = DB::table('obats')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $batchRows = [];
        foreach ($allIds as $oid) {
            $batchRows[] = [
                'obat_id' => $oid,
                'batch_number' => "BS-{$oid}",
                'expired_date' => $exp,
                'jumlah_awal' => 25,
                'jumlah_sisa' => 25,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }
        foreach (array_chunk($batchRows, 100) as $chunk) {
            DB::table('batches')->insert($chunk);
        }

        $queryCounts = [];
        foreach ([10, 100, 500] as $size) {
            $slice = array_slice($allIds, 0, $size);
            DB::enableQueryLog();
            DB::flushQueryLog();

            $result = $service->availableStockForObatIds($slice);

            $queryCounts[$size] = count(DB::getQueryLog());
            DB::disableQueryLog();

            $this->assertCount($size, $result);
            $this->assertSame(25, $result[$slice[0]]);
            $this->assertSame(25, $result[$slice[$size - 1]]);
        }

        // Harus konstan 2 query (agregasi fisik + agregasi reservasi), tidak linear terhadap N
        $this->assertSame(2, $queryCounts[10]);
        $this->assertSame(2, $queryCounts[100]);
        $this->assertSame(2, $queryCounts[500]);
    }
}
