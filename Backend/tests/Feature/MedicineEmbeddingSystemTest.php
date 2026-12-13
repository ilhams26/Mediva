<?php

namespace Tests\Feature;

use App\Jobs\SyncObatEmbeddingJob;
use App\Models\Batch;
use App\Models\Kategori;
use App\Models\Obat;
use App\Models\ObatEmbedding;
use App\Models\User;
use App\Services\ObatService;
use App\Services\SemanticSearchService;
use Database\Seeders\KategoriSeeder;
use Database\Seeders\ObatSeeder;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class MedicineEmbeddingSystemTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSchema();

        config([
            'services.gemini.api_key' => 'fake-test-gemini-key',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
            'services.gemini.embedding_model' => 'gemini-embedding-001',
            'services.gemini.sync_chunk_size' => 100,
            'services.gemini.sync_delay_ms' => 0,
            'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'services.gemini.timeout' => 10,
        ]);
    }

    /**
     * Buat vektor deterministik 768 dimensi yang ternormalisasi pada sumbu tertentu.
     *
     * @param  array<int, float>  $axisWeights
     * @return array<int, float>
     */
    private function makeVector768(array $axisWeights = [0 => 1.0]): array
    {
        $vector = array_fill(0, SemanticSearchService::VECTOR_DIMENSIONS, 0.001);
        foreach ($axisWeights as $index => $weight) {
            if ($index >= 0 && $index < SemanticSearchService::VECTOR_DIMENSIONS) {
                $vector[$index] = $weight;
            }
        }

        return $vector;
    }

    // =========================================================================
    // A. EMBEDDING FOUNDATION & STALENESS DETECTION
    // =========================================================================

    public function test_identifies_missing_valid_and_stale_embeddings_accurately(): void
    {
        $service = app(SemanticSearchService::class);
        $katAnalgesik = Kategori::create(['nama' => 'Analgesik']);
        $katVitamin = Kategori::create(['nama' => 'Vitamin']);

        $obat = Obat::create([
            'kategori_id' => $katAnalgesik->id,
            'nama' => 'Paracetamol 500 mg',
            'deskripsi' => 'Meredakan demam dan sakit kepala.',
            'harga' => 12000,
            'jenis' => 'biasa',
            'is_active' => true,
        ]);

        // 1. Belum ada baris di obat_embeddings -> missing (no_record)
        $stateNoRecord = $service->evaluateEmbeddingState($obat);
        $this->assertSame(SemanticSearchService::STATUS_MISSING, $stateNoRecord['status']);
        $this->assertSame('no_record', $stateNoRecord['reason']);

        // 2. Baris ada tetapi kolom embedding bernilai NULL -> missing (null_vector)
        DB::table('obat_embeddings')->insert([
            'obat_id' => $obat->id,
            'content' => $service->buildObatDocument($obat),
            'embedding_model' => 'gemini-embedding-001',
            'embedding' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $stateNullVector = $service->evaluateEmbeddingState($obat);
        $this->assertSame(SemanticSearchService::STATUS_MISSING, $stateNullVector['status']);
        $this->assertSame('null_vector', $stateNullVector['reason']);

        // 3. Sinkronisasi dengan vektor 768 dimensi yang valid -> valid
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'embedding' => ['values' => $this->makeVector768([0 => 0.95])],
            ], 200),
        ]);

        $this->assertTrue($service->syncObatEmbedding($obat));
        Http::assertSentCount(1);

        $stateValid = $service->evaluateEmbeddingState($obat);
        $this->assertSame(SemanticSearchService::STATUS_VALID, $stateValid['status']);
        $this->assertNull($stateValid['reason']);

        // 4. Obat dengan embedding valid TIDAK diregenerasi ulang tanpa alasan
        $this->assertTrue($service->syncObatEmbedding($obat));
        Http::assertSentCount(1);

        // 5. Perubahan konten obat (deskripsi/nama/jenis/kategori) membuat embedding terdeteksi stale
        $obat->update(['deskripsi' => 'Meredakan demam tinggi, nyeri gigi, dan migrain.']);
        $stateChangedDesc = $service->evaluateEmbeddingState($obat->fresh('kategori'));
        $this->assertSame(SemanticSearchService::STATUS_STALE, $stateChangedDesc['status']);
        $this->assertSame('content_changed', $stateChangedDesc['reason']);

        // Kembalikan deskripsi tetapi ganti kategori -> tetap terdeteksi stale
        $obat->update([
            'deskripsi' => 'Meredakan demam dan sakit kepala.',
            'kategori_id' => $katVitamin->id,
        ]);
        $stateChangedKat = $service->evaluateEmbeddingState($obat->fresh('kategori'));
        $this->assertSame(SemanticSearchService::STATUS_STALE, $stateChangedKat['status']);
        $this->assertSame('content_changed', $stateChangedKat['reason']);

        // Kembalikan kategori semula -> kembali valid
        $obat->update(['kategori_id' => $katAnalgesik->id]);
        $this->assertSame(SemanticSearchService::STATUS_VALID, $service->getEmbeddingStatus($obat->fresh('kategori')));

        // 6. Perubahan model konfigurasi membuat embedding terdeteksi stale (model_mismatch)
        config(['services.gemini.embedding_model' => 'gemini-embedding-002']);
        $stateModelMismatch = $service->evaluateEmbeddingState($obat->fresh('kategori'));
        $this->assertSame(SemanticSearchService::STATUS_STALE, $stateModelMismatch['status']);
        $this->assertSame('model_mismatch', $stateModelMismatch['reason']);
        config(['services.gemini.embedding_model' => 'gemini-embedding-001']);

        // 7. Dimensi vektor tidak sesuai 768 membuat embedding terdeteksi stale (invalid_dimensions)
        DB::table('obat_embeddings')
            ->where('obat_id', $obat->id)
            ->update(['embedding' => json_encode([0.1, 0.2, 0.3])]);

        $stateBadDims = $service->evaluateEmbeddingState($obat->fresh('kategori'));
        $this->assertSame(SemanticSearchService::STATUS_STALE, $stateBadDims['status']);
        $this->assertSame('invalid_dimensions', $stateBadDims['reason']);
    }

    public function test_rejects_invalid_gemini_embedding_responses_and_logs_failures_safely(): void
    {
        Log::spy();

        $service = app(SemanticSearchService::class);
        $kategori = Kategori::create(['nama' => 'Umum']);
        $obat = Obat::create([
            'kategori_id' => $kategori->id,
            'nama' => 'Antasida Doen',
            'deskripsi' => 'Menetralkan asam lambung.',
            'harga' => 9000,
            'jenis' => 'biasa',
            'is_active' => true,
        ]);

        Http::fakeSequence()
            // Percobaan 1: dimensi salah (hanya 3 float, bukan 768)
            ->push(['embedding' => ['values' => [0.1, 0.2, 0.3]]], 200)
            // Percobaan 2: array kosong
            ->push(['embedding' => ['values' => []]], 200)
            // Percobaan 3: 768 angka nol (magnitudo 0 -> tidak valid untuk cosine distance)
            ->push(['embedding' => ['values' => array_fill(0, 768, 0.0)]], 200)
            // Percobaan 4: HTTP 500 dari Gemini API
            ->push(['error' => 'Internal Server Error'], 500);

        $this->assertFalse($service->syncObatEmbedding($obat));
        $this->assertFalse($service->syncObatEmbedding($obat));
        $this->assertFalse($service->syncObatEmbedding($obat));
        $this->assertFalse($service->syncObatEmbedding($obat));

        $this->assertSame(0, ObatEmbedding::count());
        Log::shouldHaveReceived('warning')->atLeast()->times(4);
    }

    // =========================================================================
    // B. SEEDER INTEGRATION
    // =========================================================================

    public function test_seeder_does_not_call_gemini_api_and_seeded_medicines_sync_idempotently(): void
    {
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'embedding' => ['values' => $this->makeVector768([1 => 0.88])],
            ], 200),
        ]);

        // 1. Menjalankan seeder TIDAK memanggil Gemini API sama sekali
        $this->seed(KategoriSeeder::class);
        $this->seed(ObatSeeder::class);

        Http::assertNothingSent();
        $seededCount = Obat::where('is_active', true)->count();
        $this->assertGreaterThanOrEqual(15, $seededCount);
        $this->assertSame(0, ObatEmbedding::count());

        // 2. Menjalankan ulang ObatSeeder tidak menimpa perubahan harga pada data obat yang sudah ada
        $paracetamol = Obat::where('nama', 'Paracetamol 500 mg')->firstOrFail();
        $paracetamol->update(['harga' => 14500]);

        $this->seed(ObatSeeder::class);
        $this->assertEquals(14500.0, (float) $paracetamol->fresh()->harga);
        Http::assertNothingSent();

        // 3. Command sinkronisasi memproses seluruh obat hasil seeding
        $exitCodeFirst = Artisan::call('obat:sync-embeddings', ['--delay-ms' => '0']);
        $this->assertSame(0, $exitCodeFirst);
        $this->assertSame($seededCount, ObatEmbedding::count());
        Http::assertSentCount($seededCount);

        // 4. Menjalankan ulang sinkronisasi bersifat idempoten (0 duplikasi & 0 pemanggilan API tambahan)
        $exitCodeSecond = Artisan::call('obat:sync-embeddings', ['--delay-ms' => '0']);
        $this->assertSame(0, $exitCodeSecond);
        $this->assertSame($seededCount, ObatEmbedding::count());
        Http::assertSentCount($seededCount);
    }

    // =========================================================================
    // C. ASYNCHRONOUS QUEUE & TRANSACTION SAFETY
    // =========================================================================

    public function test_create_and_update_obat_dispatch_embedding_job_after_commit_and_skip_inactive(): void
    {
        Queue::fake();

        $kategori = Kategori::create(['nama' => 'Obat Bebas']);
        $obatService = app(ObatService::class);

        // Create obat aktif -> menjadwalkan SyncObatEmbeddingJob afterCommit
        $obat = $obatService->createObat([
            'kategori_id' => $kategori->id,
            'nama' => 'Ibuprofen 400 mg',
            'deskripsi' => 'Pereda nyeri dan antiinflamasi.',
            'harga' => 18000,
            'jenis' => 'biasa',
            'is_active' => true,
        ]);

        Queue::assertPushed(SyncObatEmbeddingJob::class, function (SyncObatEmbeddingJob $job) use ($obat): bool {
            return $job->obatId === (int) $obat->id && $job->afterCommit === true;
        });

        // Update obat aktif -> menjadwalkan SyncObatEmbeddingJob afterCommit
        $obatService->updateObat($obat->id, [
            'deskripsi' => 'Pereda nyeri otot, sendi, dan demam.',
        ]);

        Queue::assertPushed(SyncObatEmbeddingJob::class, 2);

        // Create obat nonaktif & update menjadi nonaktif -> TIDAK menjadwalkan job baru
        $obatService->createObat([
            'kategori_id' => $kategori->id,
            'nama' => 'Obat Arsip Nonaktif',
            'harga' => 10000,
            'is_active' => false,
        ]);

        $obatService->updateObat($obat->id, [
            'is_active' => false,
        ]);

        Queue::assertPushed(SyncObatEmbeddingJob::class, 2);
    }

    public function test_embedding_job_only_persists_to_database_queue_after_transaction_commits(): void
    {
        config(['queue.default' => 'database']);

        $kategori = Kategori::create(['nama' => 'Antibiotik']);
        $obatService = app(ObatService::class);

        // Transaksi gagal/rollback -> job TIDAK boleh masuk ke tabel jobs
        try {
            DB::transaction(function () use ($obatService, $kategori): void {
                $obatService->createObat([
                    'kategori_id' => $kategori->id,
                    'nama' => 'Obat Batal Simpan',
                    'harga' => 20000,
                    'is_active' => true,
                ]);

                throw new RuntimeException('Simulasi kegagalan transaksi luar');
            });
        } catch (RuntimeException) {
            // Diharapkan rollback
        }

        $this->assertSame(0, Obat::count());
        $this->assertSame(0, DB::table('jobs')->count());

        // Transaksi berhasil commit -> job masuk ke tabel jobs tanpa memanggil Gemini di request utama
        Http::fake();

        $saved = $obatService->createObat([
            'kategori_id' => $kategori->id,
            'nama' => 'Amoxicillin 500 mg',
            'deskripsi' => 'Antibiotik infeksi bakteri.',
            'harga' => 25000,
            'jenis' => 'keras',
            'is_active' => true,
        ]);

        $this->assertSame(1, Obat::whereKey($saved->id)->count());
        $this->assertSame(1, DB::table('jobs')->count());
        Http::assertNothingSent();
    }

    public function test_job_fetches_latest_obat_state_skips_inactive_and_retries_without_corrupting_obat(): void
    {
        $kategori = Kategori::create(['nama' => 'Alergi']);
        $semanticSearch = app(SemanticSearchService::class);

        $obat = Obat::create([
            'kategori_id' => $kategori->id,
            'nama' => 'Cetirizine 10 mg',
            'deskripsi' => 'Deskripsi lama sebelum diedit.',
            'harga' => 15000,
            'jenis' => 'keras',
            'is_active' => true,
        ]);

        // Obat diperbarui lagi sebelum job pertama dijalankan oleh worker
        $obat->update(['deskripsi' => 'Deskripsi terbaru untuk rinitis alergi dan urtikaria.']);

        Http::fakeSequence()
            // Percobaan pertama gagal HTTP 503 -> harus memicu exception retry pada job
            ->push(['error' => 'Service Unavailable'], 503)
            // Percobaan retry berhasil HTTP 200
            ->push(['embedding' => ['values' => $this->makeVector768([2 => 0.91])]], 200);

        $job = new SyncObatEmbeddingJob($obat->id);
        $this->assertSame(3, $job->tries);
        $this->assertSame(30, $job->timeout);
        $this->assertSame([5, 15, 45], $job->backoff());

        // Attempt 1 gagal & melempar RuntimeException agar worker melakukan retry, tetapi data Obat tetap utuh
        $thrown = false;
        try {
            $job->handle($semanticSearch);
        } catch (RuntimeException) {
            $thrown = true;
        }
        $this->assertTrue($thrown);
        $this->assertSame('Cetirizine 10 mg', $obat->fresh()->nama);
        $this->assertSame(0, ObatEmbedding::count());

        // Attempt 2 (retry) berhasil mengambil dokumen TERBARU
        $job->handle($semanticSearch);
        $stored = ObatEmbedding::where('obat_id', $obat->id)->firstOrFail();
        $this->assertStringContainsString('Deskripsi terbaru untuk rinitis alergi dan urtikaria.', $stored->content);
        $this->assertStringNotContainsString('Deskripsi lama sebelum diedit.', $stored->content);
        Http::assertSentCount(2);

        // Jika job duplikat dari update sebelumnya menyusul dieksekusi, embedding sudah valid sehingga dilewati
        $duplicateJob = new SyncObatEmbeddingJob($obat->id);
        $duplicateJob->handle($semanticSearch);
        Http::assertSentCount(2);

        // Jika obat dinonaktifkan sebelum job berjalan, job tidak membuat embedding baru
        $inactiveObat = Obat::create([
            'kategori_id' => $kategori->id,
            'nama' => 'Obat Nonaktif Baru',
            'harga' => 12000,
            'is_active' => false,
        ]);
        (new SyncObatEmbeddingJob($inactiveObat->id))->handle($semanticSearch);
        $this->assertNull(ObatEmbedding::where('obat_id', $inactiveObat->id)->first());
        Http::assertSentCount(2);

        // Bahkan pada QUEUE_CONNECTION=sync, kegagalan Gemini API TIDAK boleh menggagalkan penyimpanan Obat
        config(['queue.default' => 'sync']);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response(['error' => 'Down'], 500),
        ]);

        $createdUnderSync = app(ObatService::class)->createObat([
            'kategori_id' => $kategori->id,
            'nama' => 'CTM 4 mg Tetap Tersimpan',
            'deskripsi' => 'Antihistamin alergi.',
            'harga' => 5000,
            'jenis' => 'biasa',
            'is_active' => true,
        ]);

        $this->assertDatabaseHas('obats', [
            'id' => $createdUnderSync->id,
            'nama' => 'CTM 4 mg Tetap Tersimpan',
        ]);
    }

    // =========================================================================
    // D. CHUNKED BULK SYNCHRONIZATION
    // =========================================================================

    public function test_bulk_sync_processes_in_chunks_supports_cli_options_and_avoids_full_load(): void
    {
        $kategori = Kategori::create(['nama' => 'Katalog Utama']);
        $service = app(SemanticSearchService::class);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'embedding' => ['values' => $this->makeVector768([3 => 0.93])],
            ], 200),
        ]);

        // Siapkan 7 obat aktif: 2 valid, 3 missing, 2 stale, serta 1 obat nonaktif
        $valid1 = Obat::create(['kategori_id' => $kategori->id, 'nama' => 'Obat Valid 1', 'deskripsi' => 'Awal 1', 'harga' => 10000, 'is_active' => true]);
        $valid2 = Obat::create(['kategori_id' => $kategori->id, 'nama' => 'Obat Valid 2', 'deskripsi' => 'Awal 2', 'harga' => 10000, 'is_active' => true]);
        $stale1 = Obat::create(['kategori_id' => $kategori->id, 'nama' => 'Obat Stale 1', 'deskripsi' => 'Versi Lama 1', 'harga' => 10000, 'is_active' => true]);
        $stale2 = Obat::create(['kategori_id' => $kategori->id, 'nama' => 'Obat Stale 2', 'deskripsi' => 'Versi Lama 2', 'harga' => 10000, 'is_active' => true]);

        $service->syncObatEmbedding($valid1);
        $service->syncObatEmbedding($valid2);
        $service->syncObatEmbedding($stale1);
        $service->syncObatEmbedding($stale2);
        Http::assertSentCount(4);

        // Ubah konten 2 obat agar menjadi stale, dan tambahkan 3 obat baru tanpa embedding (missing)
        $stale1->update(['deskripsi' => 'Versi Baru 1']);
        $stale2->update(['deskripsi' => 'Versi Baru 2']);

        $missing1 = Obat::create(['kategori_id' => $kategori->id, 'nama' => 'Obat Missing 1', 'harga' => 10000, 'is_active' => true]);
        $missing2 = Obat::create(['kategori_id' => $kategori->id, 'nama' => 'Obat Missing 2', 'harga' => 10000, 'is_active' => true]);
        $missing3 = Obat::create(['kategori_id' => $kategori->id, 'nama' => 'Obat Missing 3', 'harga' => 10000, 'is_active' => true]);
        Obat::create(['kategori_id' => $kategori->id, 'nama' => 'Obat Nonaktif', 'harga' => 10000, 'is_active' => false]);

        // 1. Uji --dry-run --chunk=3 (7 obat aktif -> 3 chunk: 3 + 3 + 1; 0 HTTP call; tidak ada query tanpa LIMIT pada obats)
        DB::enableQueryLog();
        DB::flushQueryLog();

        $dryExit = Artisan::call('obat:sync-embeddings', [
            '--chunk' => '3',
            '--dry-run' => true,
        ]);
        $dryOutput = Artisan::output();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertSame(0, $dryExit);
        $this->assertStringContainsString('[Chunk #1]', $dryOutput);
        $this->assertStringContainsString('[Chunk #2]', $dryOutput);
        $this->assertStringContainsString('[Chunk #3]', $dryOutput);
        $this->assertStringContainsString('Total: 7, Valid: 2, Missing: 3, Stale: 2, Akan diproses: 5', $dryOutput);
        Http::assertSentCount(4); // Tidak bertambah saat dry-run

        // Pastikan seluruh query pembacaan tabel `obats` menggunakan LIMIT dari chunkById (bukan full get)
        $obatQueries = array_filter($queries, static fn (array $q): bool => str_contains(strtolower($q['query']), 'from "obats"'));
        $this->assertNotEmpty($obatQueries);
        foreach ($obatQueries as $oq) {
            $this->assertStringContainsString('limit 3', strtolower($oq['query']));
        }

        // 2. Uji --only-missing --chunk=3 -> hanya memproses 3 missing, melewati 2 valid & 2 stale
        $onlyMissingExit = Artisan::call('obat:sync-embeddings', [
            '--chunk' => '3',
            '--only-missing' => true,
            '--delay-ms' => '0',
        ]);
        $this->assertSame(0, $onlyMissingExit);
        Http::assertSentCount(7); // Bertambah tepat 3 request
        $this->assertSame(SemanticSearchService::STATUS_VALID, $service->getEmbeddingStatus($missing1));
        $this->assertSame(SemanticSearchService::STATUS_VALID, $service->getEmbeddingStatus($missing2));
        $this->assertSame(SemanticSearchService::STATUS_VALID, $service->getEmbeddingStatus($missing3));
        $this->assertSame(SemanticSearchService::STATUS_STALE, $service->getEmbeddingStatus($stale1->fresh('kategori')));
        $this->assertSame(SemanticSearchService::STATUS_STALE, $service->getEmbeddingStatus($stale2->fresh('kategori')));

        // 3. Uji sinkronisasi penuh -> hanya memproses sisa 2 obat yang stale
        $fullSyncExit = Artisan::call('obat:sync-embeddings', [
            '--chunk' => '3',
            '--delay-ms' => '0',
        ]);
        $this->assertSame(0, $fullSyncExit);
        Http::assertSentCount(9); // Bertambah tepat 2 request
        $this->assertSame(SemanticSearchService::STATUS_VALID, $service->getEmbeddingStatus($stale1->fresh('kategori')));
        $this->assertSame(SemanticSearchService::STATUS_VALID, $service->getEmbeddingStatus($stale2->fresh('kategori')));
        $this->assertSame(7, ObatEmbedding::count());

        // 4. Opsi --chunk tidak valid ditolak dengan aman
        $invalidExit = Artisan::call('obat:sync-embeddings', ['--chunk' => '0']);
        $this->assertNotSame(0, $invalidExit);
    }

    public function test_bulk_sync_isolates_single_item_failure_records_failed_ids_and_recovers_on_rerun(): void
    {
        $kategori = Kategori::create(['nama' => 'Herbal']);

        $obat1 = Obat::create(['kategori_id' => $kategori->id, 'nama' => 'Obat Batch 1', 'harga' => 10000, 'is_active' => true]);
        $obat2 = Obat::create(['kategori_id' => $kategori->id, 'nama' => 'Obat Batch 2', 'harga' => 10000, 'is_active' => true]);
        $obat3 = Obat::create(['kategori_id' => $kategori->id, 'nama' => 'Obat Batch 3', 'harga' => 10000, 'is_active' => true]);

        Http::fakeSequence()
            ->push(['embedding' => ['values' => $this->makeVector768([4 => 0.85])]], 200)
            ->push(['error' => 'Rate Limit Exceeded'], 429)
            ->push(['embedding' => ['values' => $this->makeVector768([5 => 0.86])]], 200)
            // Respons untuk eksekusi ulang (re-run) pada obat ke-2 yang sebelumnya gagal
            ->push(['embedding' => ['values' => $this->makeVector768([6 => 0.87])]], 200);

        $firstRunExit = Artisan::call('obat:sync-embeddings', ['--chunk' => '2', '--delay-ms' => '0']);
        $firstOutput = Artisan::output();

        $this->assertSame(1, $firstRunExit);
        $this->assertStringContainsString("ID obat yang gagal diproses: {$obat2->id}", $firstOutput);
        $this->assertSame(2, ObatEmbedding::count());
        $this->assertNotNull(ObatEmbedding::where('obat_id', $obat1->id)->first());
        $this->assertNull(ObatEmbedding::where('obat_id', $obat2->id)->first());
        $this->assertNotNull(ObatEmbedding::where('obat_id', $obat3->id)->first());

        // Re-run: melewati obat1 & obat3 yang sudah valid, hanya memproses obat2 tanpa duplikasi
        $secondRunExit = Artisan::call('obat:sync-embeddings', ['--chunk' => '2', '--delay-ms' => '0']);
        $this->assertSame(0, $secondRunExit);
        $this->assertSame(3, ObatEmbedding::count());
        $this->assertNotNull(ObatEmbedding::where('obat_id', $obat2->id)->first());
        Http::assertSentCount(4);
    }

    // =========================================================================
    // E. VECTOR INDEX COMPATIBILITY & SEMANTIC SEARCH CONTRACTS
    // =========================================================================

    public function test_pgvector_query_and_migration_use_compatible_cosine_operator_and_model_filter(): void
    {
        $service = app(SemanticSearchService::class);
        $literal = $service->formatVectorLiteral($this->makeVector768([0 => 1.0]));

        $built = $service->buildPgVectorSearchQuery($literal, 'gemini-embedding-001', 3, 'keras', 50);

        $this->assertStringContainsString('e.embedding <=> ?::vector', $built['sql']);
        $this->assertStringContainsString('o.is_active = true', $built['sql']);
        $this->assertStringContainsString('e.embedding IS NOT NULL', $built['sql']);
        $this->assertStringContainsString('e.embedding_model = ?', $built['sql']);
        $this->assertStringContainsString('o.kategori_id = ?', $built['sql']);
        $this->assertStringContainsString('o.jenis = ?', $built['sql']);
        $this->assertStringContainsString('ORDER BY e.embedding <=> ?::vector ASC', $built['sql']);
        $this->assertSame([$literal, 'gemini-embedding-001', 3, 'keras', $literal, 50], $built['bindings']);

        // Verifikasi file migration vector index menggunakan HNSW + vector_cosine_ops yang selaras dengan `<=>`
        $migrationPath = database_path('migrations/2026_12_13_000001_add_vector_index_to_obat_embeddings_table.php');
        $this->assertFileExists($migrationPath);

        $migrationSource = (string) file_get_contents($migrationPath);
        $this->assertStringContainsString('USING hnsw (embedding vector_cosine_ops)', $migrationSource);
        $this->assertStringContainsString('DROP INDEX IF EXISTS', $migrationSource);

        // Pastikan migration aman (no-op) bila dieksekusi pada driver non-pgsql (SQLite)
        $migration = require $migrationPath;
        $migration->up();
        $migration->down();
    }

    public function test_semantic_search_preserves_business_filters_ranking_and_api_contracts(): void
    {
        $katAnalgesik = Kategori::create(['nama' => 'Analgesik']);
        $katLambung = Kategori::create(['nama' => 'Lambung']);
        $service = app(SemanticSearchService::class);

        // Buat kandidat aktif + kasus batas (tanpa embedding, nonaktif, dan model embedding tidak kompatibel)
        $topMatch = Obat::create([
            'kategori_id' => $katAnalgesik->id,
            'nama' => 'Paracetamol Kaplet',
            'deskripsi' => 'Analgesik antipiretik.',
            'harga' => 12000,
            'jenis' => 'biasa',
            'is_active' => true,
        ]);
        $secondMatchKeras = Obat::create([
            'kategori_id' => $katAnalgesik->id,
            'nama' => 'Asam Mefenamat 500 mg',
            'deskripsi' => 'Analgesik nyeri sedang.',
            'harga' => 16000,
            'jenis' => 'keras',
            'is_active' => true,
        ]);
        $unrelated1 = Obat::create(['kategori_id' => $katLambung->id, 'nama' => 'Oralit Elektrolit', 'deskripsi' => 'Rehidrasi.', 'harga' => 3000, 'jenis' => 'biasa', 'is_active' => true]);
        $unrelated2 = Obat::create(['kategori_id' => $katLambung->id, 'nama' => 'Vitamin D3 Kalsium', 'deskripsi' => 'Tulang.', 'harga' => 35000, 'jenis' => 'biasa', 'is_active' => true]);
        $unrelated3 = Obat::create(['kategori_id' => $katLambung->id, 'nama' => 'Betadine Antiseptik', 'deskripsi' => 'Luka luar.', 'harga' => 28000, 'jenis' => 'biasa', 'is_active' => true]);
        $unrelated4 = Obat::create(['kategori_id' => $katLambung->id, 'nama' => 'Salbutamol Inhaler', 'deskripsi' => 'Bronkodilator.', 'harga' => 14000, 'jenis' => 'keras', 'is_active' => true]);

        // Obat aktif tanpa embedding -> tidak boleh menyebabkan error
        $withoutEmbedding = Obat::create([
            'kategori_id' => $katAnalgesik->id,
            'nama' => 'Obat Baru Belum Ada Embedding',
            'deskripsi' => 'Belum sempat disinkronkan.',
            'harga' => 11000,
            'jenis' => 'biasa',
            'is_active' => true,
        ]);

        // Obat nonaktif dengan vektor sangat mirip -> WAJIB tersaring keluar
        $inactiveClone = Obat::create([
            'kategori_id' => $katAnalgesik->id,
            'nama' => 'Obat Nonaktif Sangat Mirip',
            'deskripsi' => 'Sudah ditarik.',
            'harga' => 15000,
            'jenis' => 'biasa',
            'is_active' => false,
        ]);

        // Obat aktif dengan model embedding lama/tidak kompatibel -> WAJIB tersaring keluar
        $incompatibleModelObat = Obat::create([
            'kategori_id' => $katAnalgesik->id,
            'nama' => 'Obat Model Embedding Lama',
            'deskripsi' => 'Vektor dari model lawas.',
            'harga' => 15000,
            'jenis' => 'biasa',
            'is_active' => true,
        ]);

        $queryVec = $this->makeVector768([10 => 1.0, 11 => 0.5]);
        $topVec = $this->makeVector768([10 => 0.99, 11 => 0.49]);
        $secondVec = $this->makeVector768([10 => 0.96, 11 => 0.46]);
        $orthogonalVec1 = $this->makeVector768([50 => 1.0]);
        $orthogonalVec2 = $this->makeVector768([60 => 1.0]);
        $orthogonalVec3 = $this->makeVector768([70 => 1.0]);
        $orthogonalVec4 = $this->makeVector768([80 => 1.0]);

        $insertVec = function (int $obatId, array $vec, string $model = 'gemini-embedding-001') use ($service): void {
            DB::table('obat_embeddings')->insert([
                'obat_id' => $obatId,
                'content' => 'Dokumen uji #'.$obatId,
                'embedding_model' => $model,
                'embedding' => $service->formatVectorLiteral($vec),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        };

        $insertVec($topMatch->id, $topVec);
        $insertVec($secondMatchKeras->id, $secondVec);
        $insertVec($unrelated1->id, $orthogonalVec1);
        $insertVec($unrelated2->id, $orthogonalVec2);
        $insertVec($unrelated3->id, $orthogonalVec3);
        $insertVec($unrelated4->id, $orthogonalVec4);
        $insertVec($inactiveClone->id, $queryVec);
        $insertVec($incompatibleModelObat->id, $queryVec, 'legacy-embedding-v0');

        Batch::create([
            'obat_id' => $topMatch->id,
            'batch_number' => 'B-TOP-01',
            'expired_date' => now()->addMonths(8)->toDateString(),
            'jumlah_awal' => 25,
            'jumlah_sisa' => 25,
        ]);

        Http::fake(function (HttpClientRequest $request) use ($queryVec) {
            if (str_contains($request->url(), ':embedContent')) {
                return Http::response(['embedding' => ['values' => $queryVec]], 200);
            }

            return Http::response([
                'candidates' => [[
                    'content' => [
                        'parts' => [['text' => 'Paracetamol Kaplet tersedia di Mediva untuk keluhan Anda.']],
                    ],
                ]],
            ], 200);
        });

        // 1. Katalog publik menggunakan frasa semantik yang tidak ada secara literal di nama/deskripsi
        $catalogRes = $this->getJson('/api/katalog/obats?search='.urlencode('kepala cenat cenut berdenyut'));

        $catalogRes->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'message',
                'data' => [
                    'data' => [
                        ['id', 'kategori', 'nama', 'harga', 'jenis', 'is_active', 'stok_total'],
                    ],
                    'pagination' => ['current_page', 'last_page', 'per_page', 'total'],
                ],
            ]);

        $returnedIds = collect($catalogRes->json('data.data'))->pluck('id')->all();
        $this->assertSame([$topMatch->id, $secondMatchKeras->id], $returnedIds);
        $this->assertNotContains($inactiveClone->id, $returnedIds);
        $this->assertNotContains($incompatibleModelObat->id, $returnedIds);
        $this->assertNotContains($withoutEmbedding->id, $returnedIds);

        // 2. Filter bisnis `jenis=keras` tetap dipertahankan pada semantic search
        $kerasRes = $this->getJson('/api/katalog/obats?jenis=keras&search='.urlencode('kepala cenat cenut berdenyut'));
        $kerasRes->assertStatus(200);
        $kerasIds = collect($kerasRes->json('data.data'))->pluck('id')->all();
        $this->assertSame([$secondMatchKeras->id], $kerasIds);

        // 3. Kontrak endpoint AI Assistant tetap kompatibel dan menerima konteks dari semantic search
        $buyer = User::factory()->create();
        $aiRes = $this->actingAs($buyer, 'sanctum')->postJson('/api/ai/chat', [
            'message' => 'Kepala cenat cenut berdenyut minum apa?',
        ]);

        $aiRes->assertStatus(200)
            ->assertJsonStructure([
                'status',
                'message',
                'data' => ['reply', 'disclaimer', 'show_disclaimer', 'referenced_products', 'model'],
            ]);

        $referencedIds = collect($aiRes->json('data.referenced_products'))->pluck('id')->all();
        $this->assertSame($topMatch->id, $referencedIds[0]);
        $this->assertNotContains($inactiveClone->id, $referencedIds);
    }
}
