<?php

namespace Tests\Unit;

use App\Jobs\SyncObatEmbeddingJob;
use App\Models\Kategori;
use App\Models\Obat;
use App\Models\ObatEmbedding;
use App\Services\SemanticSearchService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class EmbeddingDocumentEnrichmentTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    private function makeObatModel(array $attrs, ?string $kategoriNama = null): Obat
    {
        $obat = new Obat(array_merge([
            'nama' => 'Paracetamol 500 mg',
            'deskripsi' => 'Meredakan demam dan nyeri ringan.',
            'jenis' => 'biasa',
        ], $attrs));

        if ($kategoriNama !== null) {
            $obat->setRelation('kategori', new Kategori(['nama' => $kategoriNama]));
        } else {
            $obat->setRelation('kategori', null);
        }

        return $obat;
    }

    public function test_builds_structured_deterministic_document_from_actual_fields_without_fabricating_medical_data(): void
    {
        $service = new SemanticSearchService();

        // 1. Obat dengan nama, kategori, jenis biasa, dan deskripsi lengkap (plus spasi/newline berlebih)
        $complete = $this->makeObatModel([
            'nama' => "  Paracetamol   500 mg \r\n",
            'deskripsi' => "Analgesik\t dan   antipiretik\nuntuk meredakan demam.",
            'jenis' => 'biasa',
        ], 'Analgesik dan Antipiretik');

        $doc = $service->buildObatDocument($complete);

        $expected = implode("\n", [
            'Nama obat: Paracetamol 500 mg',
            'Kategori: Analgesik dan Antipiretik',
            'Jenis obat: Obat biasa (obat bebas)',
            'Deskripsi: Analgesik dan antipiretik untuk meredakan demam.',
        ]);
        $this->assertSame($expected, $doc);

        // 2. Deterministik: pemanggilan ulang & dokumen identik menghasilkan fingerprint SHA-256 yang sama
        $this->assertSame($doc, $service->buildObatDocument($complete));
        $this->assertSame($service->documentFingerprint($doc), $service->documentFingerprint($expected));

        // 3. Obat dengan deskripsi kosong -> TIDAK membuat deskripsi sintetis
        $noDesc = $this->makeObatModel([
            'nama' => 'Amoxicillin 500 mg',
            'deskripsi' => '   ',
            'jenis' => 'keras',
        ], 'Obat Keras');

        $noDescDoc = $service->buildObatDocument($noDesc);
        $this->assertSame(
            "Nama obat: Amoxicillin 500 mg\nKategori: Obat Keras\nJenis obat: Obat keras (wajib resep dokter)",
            $noDescDoc
        );
        $this->assertStringNotContainsString('Deskripsi:', $noDescDoc);

        // 4. Kategori null/kosong -> TIDAK memaksakan label kategori fiktif
        $noKat = $this->makeObatModel([
            'nama' => 'Oralit Sachet',
            'deskripsi' => 'Mencegah dehidrasi akibat diare.',
            'jenis' => 'biasa',
        ], null);

        $noKatDoc = $service->buildObatDocument($noKat);
        $this->assertSame(
            "Nama obat: Oralit Sachet\nJenis obat: Obat biasa (obat bebas)\nDeskripsi: Mencegah dehidrasi akibat diare.",
            $noKatDoc
        );
        $this->assertStringNotContainsString('Kategori:', $noKatDoc);

        // 5. Perubahan konten mengubah fingerprint
        $modified = $this->makeObatModel([
            'nama' => 'Paracetamol 500 mg',
            'deskripsi' => 'Meredakan demam tinggi dan migrain.',
            'jenis' => 'biasa',
        ], 'Analgesik dan Antipiretik');

        $this->assertNotSame(
            $service->documentFingerprint($doc),
            $service->documentFingerprint($service->buildObatDocument($modified))
        );
    }

    public function test_queue_job_and_bulk_sync_produce_identical_document_and_detect_legacy_format_as_stale(): void
    {
        $this->setUpIsolatedSchema();

        config([
            'services.gemini.api_key' => 'fake-test-gemini-key',
            'services.gemini.embedding_model' => 'gemini-embedding-001',
            'services.gemini.sync_delay_ms' => 0,
            'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
        ]);

        $service = app(SemanticSearchService::class);
        $kat = Kategori::create(['nama' => 'Obat Bebas']);

        $obatQueue = Obat::create([
            'kategori_id' => $kat->id,
            'nama' => 'Paracetamol 500 mg',
            'deskripsi' => 'Meredakan demam.',
            'harga' => 12000,
            'jenis' => 'biasa',
            'is_active' => true,
        ]);

        $obatBulk = Obat::create([
            'kategori_id' => $kat->id,
            'nama' => 'Paracetamol 500 mg',
            'deskripsi' => 'Meredakan demam.',
            'harga' => 12000,
            'jenis' => 'biasa',
            'is_active' => true,
        ]);

        $vec = array_fill(0, SemanticSearchService::VECTOR_DIMENSIONS, 0.05);
        $literal = $service->formatVectorLiteral($vec);

        // Simulasikan embedding format lama (sebelum pengayaan Fase 7) -> WAJIB terdeteksi STALE
        DB::table('obat_embeddings')->insert([
            'obat_id' => $obatBulk->id,
            'content' => "Nama obat: Paracetamol 500 mg\nKategori: Obat Bebas\nJenis: biasa (obat bebas)\nKegunaan dan deskripsi: Meredakan demam.",
            'embedding_model' => 'gemini-embedding-001',
            'embedding' => $literal,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $staleCheck = $service->evaluateEmbeddingState($obatBulk);
        $this->assertSame(SemanticSearchService::STATUS_STALE, $staleCheck['status']);
        $this->assertSame('content_changed', $staleCheck['reason']);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'embedding' => ['values' => $vec],
            ], 200),
        ]);

        // 1. Proses obat pertama melalui Queue Job
        (new SyncObatEmbeddingJob($obatQueue->id))->handle($service);

        // 2. Proses obat kedua melalui Bulk Sync (sekaligus melewati obatQueue yang sudah valid)
        $bulkStats = $service->syncAllActiveObats(['chunk_size' => 10, 'delay_ms' => 0]);

        $this->assertSame(2, $bulkStats['total']);
        $this->assertSame(1, $bulkStats['valid']);
        $this->assertSame(1, $bulkStats['stale']);
        $this->assertSame(1, $bulkStats['synced']);

        $docFromQueue = ObatEmbedding::where('obat_id', $obatQueue->id)->value('content');
        $docFromBulk = ObatEmbedding::where('obat_id', $obatBulk->id)->value('content');

        // Dokumen hasil Queue Job dan Bulk Sync 100% identik
        $this->assertSame($docFromQueue, $docFromBulk);
        $this->assertSame($service->buildObatDocument($obatQueue), $docFromQueue);
    }
}
