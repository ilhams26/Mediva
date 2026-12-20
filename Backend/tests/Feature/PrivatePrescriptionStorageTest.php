<?php

namespace Tests\Feature;

use App\Http\Resources\OrderResource;
use App\Http\Resources\ResepResource;
use App\Models\Kategori;
use App\Models\Obat;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Resep;
use App\Models\User;
use App\Services\ResepService;
use App\Services\SecureImageUploadService;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class PrivatePrescriptionStorageTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSchema();
        Storage::fake('public');
        Storage::fake('private');
    }

    private function uploadPrescriptionFor(User $buyer): array
    {
        $kat = Kategori::firstOrCreate(['nama' => 'Antibiotik']);
        $obat = Obat::firstOrCreate(
            ['nama' => 'Amoxicillin 500 mg'],
            [
                'kategori_id' => $kat->id,
                'harga' => 25000,
                'jenis' => 'keras',
                'is_active' => true,
            ]
        );
        $file = UploadedFile::fake()->image('resep-dokter.png', 200, 200);

        $response = $this->actingAs($buyer, 'sanctum')
            ->post('/api/resep', [
                'obat_id' => $obat->id,
                'foto_resep' => $file,
            ], ['Accept' => 'application/json']);

        $response->assertStatus(201);
        $resepId = (int) $response->json('data.id');
        $resep = Resep::findOrFail($resepId);

        return [$resep, $response];
    }

    public function test_uploaded_prescription_is_stored_privately_and_owner_can_access_via_protected_endpoint(): void
    {
        $owner = User::factory()->create(['username' => 'pembeli_owner', 'role' => 'pembeli']);
        [$resep, $uploadResponse] = $this->uploadPrescriptionFor($owner);

        // 8. Tersimpan hanya di disk private, bukan disk public
        $this->assertStringStartsWith('private/resep/', $resep->foto_resep);
        $relativePath = substr($resep->foto_resep, strlen('private/'));
        Storage::disk('private')->assertExists($relativePath);
        Storage::disk('public')->assertMissing($relativePath);

        // URL response menunjuk endpoint terproteksi, tidak membocorkan path internal/private
        $fotoUrl = (string) $uploadResponse->json('data.foto_resep');
        $this->assertStringEndsWith("/api/resep/{$resep->id}/foto", $fotoUrl);
        $this->assertStringNotContainsString('private/resep/', $fotoUrl);
        $this->assertStringNotContainsString('storage/app/', $fotoUrl);
        $this->assertStringNotContainsString('/storage/resep/', $fotoUrl);

        // 1. Pemilik dapat mengambil foto resep miliknya sendiri
        $photoRes = $this->actingAs($owner, 'sanctum')->get("/api/resep/{$resep->id}/foto");
        $photoRes->assertStatus(200);
        $photoRes->assertHeader('Content-Type', 'image/png');
        $photoRes->assertHeader('X-Content-Type-Options', 'nosniff');
        $cacheControl = (string) $photoRes->headers->get('Cache-Control');
        $this->assertStringContainsString('private', $cacheControl);
        $this->assertStringContainsString('no-store', $cacheControl);
    }

    public function test_authorization_blocks_other_buyer_admin_and_guest_while_allowing_staf_validation(): void
    {
        $owner = User::factory()->create(['username' => 'pembeli_a', 'role' => 'pembeli']);
        $otherBuyer = User::factory()->create(['username' => 'pembeli_b', 'role' => 'pembeli']);
        $staf = User::factory()->create(['username' => 'staf_apotek', 'role' => 'staf']);
        $admin = User::factory()->create(['username' => 'admin_apotek', 'role' => 'admin']);

        [$resep] = $this->uploadPrescriptionFor($owner);

        // Reset guard agar pengujian request anonim benar-benar tanpa sesi autentikasi
        $this->app['auth']->forgetGuards();

        // 5. Tanpa autentikasi -> 401
        $this->getJson("/api/resep/{$resep->id}/foto")->assertStatus(401);

        // 2. Pembeli lain -> 403
        $this->actingAs($otherBuyer, 'sanctum')
            ->getJson("/api/resep/{$resep->id}/foto")
            ->assertStatus(403);

        // 4. Admin tidak otomatis bisa membaca dokumen resep -> 403
        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/resep/{$resep->id}/foto")
            ->assertStatus(403);

        // 3. Staf dapat membaca foto resep dan memvalidasinya
        $this->actingAs($staf, 'sanctum')
            ->get("/api/resep/{$resep->id}/foto")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png');

        $this->actingAs($staf, 'sanctum')
            ->postJson("/api/resep/{$resep->id}/validate", ['status' => 'disetujui'])
            ->assertStatus(200)
            ->assertJsonPath('data.status', 'disetujui');
    }

    public function test_public_storage_route_rejects_resep_and_resources_never_leak_internal_paths(): void
    {
        $owner = User::factory()->create(['username' => 'pembeli_res', 'role' => 'pembeli']);
        [$resep] = $this->uploadPrescriptionFor($owner);
        $filename = basename($resep->foto_resep);

        // 6. Rute publik /storage/resep/... tidak melayani file resep (403/404)
        $this->assertContains($this->get("/storage/resep/{$filename}")->getStatusCode(), [403, 404]);

        // Bahkan jika ada file lama di public/resep, rute web publik tetap memblokirnya
        $legacyPng = UploadedFile::fake()->image('legacy-secret.png', 100, 100);
        Storage::disk('public')->putFileAs('resep', $legacyPng, 'legacy-secret.png');
        $this->assertContains($this->get('/storage/resep/legacy-secret.png')->getStatusCode(), [403, 404]);

        // Verifikasi ResepResource dan OrderResource tidak membocorkan path private/filesystem
        $kat = Kategori::create(['nama' => 'Antibiotik']);
        $obat = Obat::create([
            'kategori_id' => $kat->id,
            'nama' => 'Amoxicillin 500 mg',
            'harga' => 25000,
            'jenis' => 'keras',
            'is_active' => true,
        ]);
        $order = Order::create([
            'user_id' => $owner->id,
            'order_source' => 'mobile',
            'order_code' => 'ORD-PRV-001',
            'metode_pembayaran' => 'cash',
            'total_harga' => 25000,
            'status' => 'diproses',
            'payment_status' => 'unpaid',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'obat_id' => $obat->id,
            'harga' => 25000,
            'qty' => 1,
            'subtotal' => 25000,
        ]);
        $resep->order_id = $order->id;
        $resep->save();

        $req = Request::create('https://api.mediva.my.id/api/resep', 'GET');
        $resepPayload = (new ResepResource($resep->fresh(['user', 'order', 'validator'])))->toArray($req);
        $orderPayload = (new OrderResource($order->fresh(['items.obat', 'user', 'createdBy', 'resep', 'reservation'])))->toArray($req);

        $expectedUrl = "https://api.mediva.my.id/api/resep/{$resep->id}/foto";
        $this->assertSame($expectedUrl, $resepPayload['foto_resep']);
        $this->assertSame($expectedUrl, $orderPayload['resep_detail']['foto_resep']);
        $this->assertStringNotContainsString('private/', json_encode($resepPayload));
        $this->assertStringNotContainsString('storage/app', json_encode($orderPayload));
    }

    public function test_path_traversal_payloads_are_rejected_without_leaking_files(): void
    {
        $owner = User::factory()->create(['username' => 'pembeli_trav', 'role' => 'pembeli']);
        $traversalPaths = [
            'private/resep/../../.env',
            'storage/resep/../obat/public-item.png',
            '../../../etc/passwd',
            'private/resep/..%2f..%2f.env',
            'https://evil.example/secret.png',
            "private/resep/test.png\0.jpg",
        ];

        $publicObat = UploadedFile::fake()->image('public-item.png', 100, 100);
        Storage::disk('public')->putFileAs('obat', $publicObat, 'public-item.png');

        foreach ($traversalPaths as $badPath) {
            $resep = Resep::create([
                'user_id' => $owner->id,
                'foto_resep' => $badPath,
                'status' => 'menunggu_validasi',
            ]);

            $res = $this->actingAs($owner, 'sanctum')->getJson("/api/resep/{$resep->id}/foto");
            $res->assertStatus(404);
            $this->assertStringNotContainsString('private/', (string) $res->getContent());
            $this->assertStringNotContainsString('storage/app', (string) $res->getContent());
        }
    }

    public function test_medicine_photo_remains_public_and_accessible(): void
    {
        $service = app(SecureImageUploadService::class);
        $obatFile = UploadedFile::fake()->image('paracetamol.png', 120, 120);

        $storedPath = $service->storeUploadedImage($obatFile, 'obat');
        $this->assertStringStartsWith('storage/obat/', $storedPath);

        $relativePath = substr($storedPath, strlen('storage/'));
        Storage::disk('public')->assertExists($relativePath);
        Storage::disk('private')->assertMissing($relativePath);

        $this->get('/'.$storedPath)
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_legacy_migration_command_supports_dry_run_safe_copy_access_and_rollback(): void
    {
        $owner = User::factory()->create(['username' => 'pembeli_mig', 'role' => 'pembeli']);
        $legacyFile = UploadedFile::fake()->image('legacy-resep.png', 160, 160);
        Storage::disk('public')->putFileAs('resep', $legacyFile, 'legacy-resep.png');

        $resep = Resep::create([
            'user_id' => $owner->id,
            'foto_resep' => 'storage/resep/legacy-resep.png',
            'status' => 'menunggu_validasi',
        ]);
        $missingResep = Resep::create([
            'user_id' => $owner->id,
            'foto_resep' => 'storage/resep/does-not-exist.png',
            'status' => 'menunggu_validasi',
        ]);

        // Dry-run tidak boleh menyalin file atau mengubah database
        $dryExit = Artisan::call('resep:migrate-private-photos', ['--dry-run' => true]);
        $this->assertSame(0, $dryExit);
        $this->assertSame('storage/resep/legacy-resep.png', $resep->fresh()->foto_resep);
        Storage::disk('private')->assertMissing('resep/legacy-resep.png');
        $dryOut = Artisan::output();
        $this->assertStringContainsString((string) $missingResep->id, $dryOut);

        // Migrasi aktif (tanpa --delete-public): menyalin & memverifikasi ke private, backup public tetap ada
        $migExit = Artisan::call('resep:migrate-private-photos');
        $this->assertSame(0, $migExit);
        $this->assertSame('private/resep/legacy-resep.png', $resep->fresh()->foto_resep);
        Storage::disk('private')->assertExists('resep/legacy-resep.png');
        Storage::disk('public')->assertExists('resep/legacy-resep.png');

        // 10. File lama yang sudah dimigrasi tetap dapat diakses melalui endpoint terproteksi
        $this->actingAs($owner, 'sanctum')
            ->get("/api/resep/{$resep->id}/foto")
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png');

        // Rollback mengembalikan path DB ke backup disk public
        $rbExit = Artisan::call('resep:migrate-private-photos', ['--rollback' => true]);
        $this->assertSame(0, $rbExit);
        $this->assertSame('storage/resep/legacy-resep.png', $resep->fresh()->foto_resep);
    }

    public function test_failed_resep_creation_cleans_up_uploaded_private_file(): void
    {
        $owner = User::factory()->create(['username' => 'pembeli_cleanup', 'role' => 'pembeli']);
        $kat = Kategori::firstOrCreate(['nama' => 'Antibiotik']);
        $obat = Obat::firstOrCreate(
            ['nama' => 'Amoxicillin 500 mg'],
            [
                'kategori_id' => $kat->id,
                'harga' => 25000,
                'jenis' => 'keras',
                'is_active' => true,
            ]
        );

        $mockService = Mockery::mock(ResepService::class);
        $mockService->shouldReceive('createResep')
            ->once()
            ->andThrow(new RuntimeException('Simulated DB error'));
        $this->app->instance(ResepService::class, $mockService);

        $file = UploadedFile::fake()->image('resep-gagal.png', 200, 200);

        $response = $this->actingAs($owner, 'sanctum')
            ->post('/api/resep', [
                'obat_id' => $obat->id,
                'foto_resep' => $file,
            ], ['Accept' => 'application/json']);

        $response->assertStatus(500);
        $response->assertJson([
            'status' => 'error',
            'message' => 'Gagal membuat resep.',
        ]);

        $this->assertSame([], Storage::disk('private')->allFiles('resep'));
    }
}
