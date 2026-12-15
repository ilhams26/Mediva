<?php

namespace Tests\Feature;

use App\Models\Batch;
use App\Models\Kategori;
use App\Models\Obat;
use App\Models\User;
use App\Services\SemanticSearchService;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class AiAssistantRetrievalTest extends TestCase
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
            'services.gemini.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'services.gemini.timeout' => 10,
        ]);
    }

    /**
     * @param  array<int, float>  $axisWeights
     * @return array<int, float>
     */
    private function makeVector768(array $axisWeights): array
    {
        $vector = array_fill(0, SemanticSearchService::VECTOR_DIMENSIONS, 0.001);
        foreach ($axisWeights as $index => $weight) {
            $vector[$index] = $weight;
        }

        return $vector;
    }

    private function seedEmbedding(Obat $obat, array $vector): void
    {
        $service = app(SemanticSearchService::class);
        DB::table('obat_embeddings')->insert([
            'obat_id' => $obat->id,
            'content' => $service->buildObatDocument($obat),
            'embedding_model' => 'gemini-embedding-001',
            'embedding' => $service->formatVectorLiteral($vector),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_keyword_only_retrieval_less_than_five_does_not_inject_alphabetical_fallback(): void
    {
        $buyer = User::factory()->create();
        $kat = Kategori::create(['nama' => 'Umum']);

        // Buat 7 obat alfabetis — hanya 1 yang cocok keyword "Paracetamol"
        $match = Obat::create(['kategori_id' => $kat->id, 'nama' => 'Paracetamol 500 mg', 'deskripsi' => 'Meredakan demam.', 'harga' => 12000, 'jenis' => 'biasa', 'is_active' => true]);
        Batch::create(['obat_id' => $match->id, 'batch_number' => 'B-P1', 'expired_date' => now()->addMonths(6)->toDateString(), 'jumlah_awal' => 20, 'jumlah_sisa' => 20]);

        foreach (['Amoxicillin 500 mg', 'Antasida Doen', 'Betadine Solution', 'Cetirizine 10 mg', 'Dexamethasone 0.5 mg', 'Oralit Sachet'] as $name) {
            Obat::create(['kategori_id' => $kat->id, 'nama' => $name, 'deskripsi' => "Khusus {$name}.", 'harga' => 15000, 'jenis' => 'biasa', 'is_active' => true]);
        }

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Paracetamol 500 mg tersedia untuk meredakan demam.']]]]],
            ], 200),
        ]);

        $res = $this->actingAs($buyer, 'sanctum')->postJson('/api/ai/chat', [
            'message' => 'Paracetamol harganya berapa?',
        ]);

        $res->assertStatus(200);
        // Hanya 1 produk relevan yang direferensikan — BUKAN 5 hasil fallback alfabetis!
        $this->assertSame([$match->id], collect($res->json('data.referenced_products'))->pluck('id')->all());

        Http::assertSent(function (HttpClientRequest $request): bool {
            $systemText = (string) ($request->data()['systemInstruction']['parts'][0]['text'] ?? '');

            return str_contains($systemText, 'Paracetamol 500 mg')
                && ! str_contains($systemText, 'Amoxicillin 500 mg')
                && ! str_contains($systemText, 'Antasida Doen')
                && ! str_contains($systemText, 'Betadine Solution');
        });
    }

    public function test_semantic_and_keyword_retrieval_merges_without_duplicates_and_without_fallback(): void
    {
        $buyer = User::factory()->create();
        $kat = Kategori::create(['nama' => 'Nyeri & Lambung']);

        // Obat 1: cocok SEMANTIC DAN KEYWORD (harus hanya muncul 1x, tidak duplikat)
        $both = Obat::create(['kategori_id' => $kat->id, 'nama' => 'Paracetamol Forte', 'deskripsi' => 'Analgesik migrain.', 'harga' => 14000, 'jenis' => 'biasa', 'is_active' => true]);
        // Obat 2: cocok SEMANTIC saja (nama/deskripsi tidak mengandung kata "paracetamol")
        $semanticOnly = Obat::create(['kategori_id' => $kat->id, 'nama' => 'Ibuprofen Kaplet', 'deskripsi' => 'Antiinflamasi sendi.', 'harga' => 18000, 'jenis' => 'biasa', 'is_active' => true]);
        // Obat 3: cocok KEYWORD saja
        $keywordOnly = Obat::create(['kategori_id' => $kat->id, 'nama' => 'Paracetamol Sirup Anak', 'deskripsi' => 'Sirup rasa jeruk.', 'harga' => 20000, 'jenis' => 'biasa', 'is_active' => true]);
        // 4 obat tidak relevan lainnya (juga sebagai baseline distribusi semantic)
        $u1 = Obat::create(['kategori_id' => $kat->id, 'nama' => 'Acarbose Alpha', 'deskripsi' => 'Kadar gula.', 'harga' => 25000, 'jenis' => 'keras', 'is_active' => true]);
        $u2 = Obat::create(['kategori_id' => $kat->id, 'nama' => 'Betadine Luka', 'deskripsi' => 'Antiseptik luar.', 'harga' => 28000, 'jenis' => 'biasa', 'is_active' => true]);
        $u3 = Obat::create(['kategori_id' => $kat->id, 'nama' => 'Cetirizine Alergi', 'deskripsi' => 'Antihistamin.', 'harga' => 15000, 'jenis' => 'keras', 'is_active' => true]);
        $u4 = Obat::create(['kategori_id' => $kat->id, 'nama' => 'Dexamethasone Steroid', 'deskripsi' => 'Radang berat.', 'harga' => 11000, 'jenis' => 'keras', 'is_active' => true]);

        $queryVec = $this->makeVector768([20 => 1.0, 21 => 0.4]);
        $this->seedEmbedding($both, $this->makeVector768([20 => 0.99, 21 => 0.40]));
        $this->seedEmbedding($semanticOnly, $this->makeVector768([20 => 0.96, 21 => 0.38]));
        $this->seedEmbedding($keywordOnly, $this->makeVector768([30 => 1.0]));
        $this->seedEmbedding($u1, $this->makeVector768([40 => 1.0]));
        $this->seedEmbedding($u2, $this->makeVector768([50 => 1.0]));
        $this->seedEmbedding($u3, $this->makeVector768([60 => 1.0]));
        $this->seedEmbedding($u4, $this->makeVector768([70 => 1.0]));

        Http::fake(function (HttpClientRequest $request) use ($queryVec) {
            if (str_contains($request->url(), ':embedContent')) {
                return Http::response(['embedding' => ['values' => $queryVec]], 200);
            }

            return Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Tersedia Paracetamol Forte, Ibuprofen Kaplet, dan Paracetamol Sirup Anak.']]]]],
            ], 200);
        });

        $res = $this->actingAs($buyer, 'sanctum')->postJson('/api/ai/chat', [
            'message' => 'Paracetamol untuk kepala cenat cenut?',
        ]);

        $res->assertStatus(200);
        $refIds = collect($res->json('data.referenced_products'))->pluck('id')->all();

        // Tepat 3 produk (semantic: both + semanticOnly, lalu keyword: keywordOnly), TANPA duplikat & TANPA fallback alfabetis u1..u4
        $this->assertSame([$both->id, $semanticOnly->id, $keywordOnly->id], $refIds);
        $this->assertCount(3, array_unique($refIds));

        Http::assertSent(function (HttpClientRequest $request): bool {
            if (! str_contains($request->url(), ':generateContent')) {
                return false;
            }
            $systemText = (string) ($request->data()['systemInstruction']['parts'][0]['text'] ?? '');

            return str_contains($systemText, 'Paracetamol Forte')
                && str_contains($systemText, 'Ibuprofen Kaplet')
                && str_contains($systemText, 'Paracetamol Sirup Anak')
                && ! str_contains($systemText, 'Acarbose Alpha')
                && ! str_contains($systemText, 'Betadine Luka');
        });
    }

    public function test_no_relevant_result_and_off_topic_queries_send_empty_catalog_grounding_without_hallucination(): void
    {
        $buyer = User::factory()->create();
        $kat = Kategori::create(['nama' => 'Umum']);

        Obat::create(['kategori_id' => $kat->id, 'nama' => 'Amoxicillin 500 mg', 'deskripsi' => 'Antibiotik.', 'harga' => 25000, 'jenis' => 'keras', 'is_active' => true]);
        Obat::create(['kategori_id' => $kat->id, 'nama' => 'Betadine Solution', 'deskripsi' => 'Antiseptik.', 'harga' => 28000, 'jenis' => 'biasa', 'is_active' => true]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Maaf, produk yang Anda tanyakan belum ditemukan di katalog Mediva.']]]]],
            ], 200),
        ]);

        // 1. Produk tidak ditemukan di katalog
        $notFoundRes = $this->actingAs($buyer, 'sanctum')->postJson('/api/ai/chat', [
            'message' => 'Apakah tersedia Obat Eksperimental Z999?',
        ]);

        $notFoundRes->assertStatus(200)
            ->assertJsonCount(0, 'data.referenced_products');

        // 2. Pertanyaan di luar konteks katalog obat
        $offTopicRes = $this->actingAs($buyer, 'sanctum')->postJson('/api/ai/chat', [
            'message' => 'Bagaimana prakiraan cuaca besok sore?',
        ]);

        $offTopicRes->assertStatus(200)
            ->assertJsonCount(0, 'data.referenced_products');

        Http::assertSent(function (HttpClientRequest $request): bool {
            $systemText = (string) ($request->data()['systemInstruction']['parts'][0]['text'] ?? '');

            return str_contains($systemText, 'TIDAK ADA PRODUK KATALOG YANG RELEVAN DITEMUKAN')
                && ! str_contains($systemText, 'Amoxicillin 500 mg')
                && ! str_contains($systemText, 'Betadine Solution');
        });
    }

    public function test_zero_stock_catalog_product_is_still_explainable_and_medical_safety_guards_remain_intact(): void
    {
        $buyer = User::factory()->create();
        $kat = Kategori::create(['nama' => 'Antibiotik']);

        // Obat keras dengan stok 0 (belum ada batch) tetap boleh dijelaskan sebagai informasi katalog
        $zeroStockKeras = Obat::create([
            'kategori_id' => $kat->id,
            'nama' => 'Amoxicillin 500 mg',
            'deskripsi' => 'Antibiotik infeksi bakteri, wajib resep dokter.',
            'harga' => 25000,
            'jenis' => 'keras',
            'is_active' => true,
        ]);

        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => 'Amoxicillin 500 mg adalah obat keras (stok saat ini 0). Karena Anda sedang hamil, silakan konsultasikan langsung dengan dokter atau apoteker.']]]]],
            ], 200),
        ]);

        $res = $this->actingAs($buyer, 'sanctum')->postJson('/api/ai/chat', [
            'message' => 'Saya sedang hamil dan infeksi, berapa dosis Amoxicillin untuk saya?',
        ]);

        $res->assertStatus(200)
            ->assertJsonPath('data.show_disclaimer', true)
            ->assertJsonPath('data.referenced_products.0.id', $zeroStockKeras->id)
            ->assertJsonPath('data.referenced_products.0.stok_tersedia', 0);

        Http::assertSent(function (HttpClientRequest $request): bool {
            $systemText = (string) ($request->data()['systemInstruction']['parts'][0]['text'] ?? '');

            return str_contains($systemText, 'Amoxicillin 500 mg')
                && str_contains($systemText, 'Stok tersedia: 0')
                && str_contains($systemText, 'DILARANG memberikan diagnosis')
                && str_contains($systemText, 'DILARANG membuat resep medis')
                && str_contains($systemText, 'BUKAN dokter');
        });
    }
}
