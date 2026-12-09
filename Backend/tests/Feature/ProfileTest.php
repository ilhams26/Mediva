<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\UsesIsolatedTestDatabase;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use UsesIsolatedTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpIsolatedSchema();
    }

    public function test_unauthenticated_user_cannot_access_profile_endpoints(): void
    {
        $this->getJson('/api/profile')->assertStatus(401);
        $this->putJson('/api/profile', ['username' => 'guest_edit'])->assertStatus(401);
    }

    public function test_authenticated_users_from_all_roles_can_view_own_profile(): void
    {
        $pembeli = User::factory()->create(['username' => 'pembeli_satu', 'role' => 'pembeli']);
        $staf = User::factory()->staf()->create(['username' => 'staf_satu']);
        $admin = User::factory()->admin()->create(['username' => 'admin_satu']);

        $this->actingAs($pembeli, 'sanctum')
            ->getJson('/api/profile')
            ->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'data' => [
                    'id' => $pembeli->id,
                    'username' => 'pembeli_satu',
                    'role' => 'Pembeli',
                ],
            ]);

        $this->actingAs($staf, 'sanctum')
            ->getJson('/api/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.role', 'Staf');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/profile')
            ->assertStatus(200)
            ->assertJsonPath('data.role', 'Admin');
    }

    public function test_pembeli_can_update_own_profile(): void
    {
        $pembeli = User::factory()->create([
            'username' => 'pembeli_lama',
            'jenis_kelamin' => null,
            'tanggal_lahir' => null,
        ]);

        $response = $this->actingAs($pembeli, 'sanctum')->putJson('/api/profile', [
            'username' => 'pembeli_baru',
            'tanggal_lahir' => '1998-05-10',
            'jenis_kelamin' => 'P',
        ]);

        $response->assertStatus(200)
            ->assertJson([
                'status' => 'success',
                'message' => 'Profil pengguna berhasil diperbarui.',
                'data' => [
                    'id' => $pembeli->id,
                    'username' => 'pembeli_baru',
                    'jenis_kelamin' => 'P',
                ],
            ]);

        $pembeli->refresh();
        $this->assertSame('pembeli_baru', $pembeli->username);
        $this->assertSame('P', $pembeli->jenis_kelamin);
        $this->assertSame('1998-05-10', $pembeli->tanggal_lahir?->toDateString());
    }

    public function test_user_can_update_profile_while_keeping_same_username(): void
    {
        $pembeli = User::factory()->create([
            'username' => 'pembeli_tetap',
            'jenis_kelamin' => 'L',
        ]);

        $response = $this->actingAs($pembeli, 'sanctum')->putJson('/api/profile', [
            'username' => 'pembeli_tetap',
            'tanggal_lahir' => '1999-01-20',
            'jenis_kelamin' => 'P',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.username', 'pembeli_tetap')
            ->assertJsonPath('data.jenis_kelamin', 'P');
    }

    public function test_update_profile_validates_duplicate_username_and_invalid_fields(): void
    {
        User::factory()->create(['username' => 'dipakai_orang']);
        $pembeli = User::factory()->create(['username' => 'pembeli_uji']);

        // Username duplikat milik user lain
        $this->actingAs($pembeli, 'sanctum')
            ->putJson('/api/profile', ['username' => 'dipakai_orang'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['username']);

        // Jenis kelamin tidak valid & tanggal lahir masa depan
        $this->actingAs($pembeli, 'sanctum')
            ->putJson('/api/profile', [
                'username' => 'pembeli_uji',
                'jenis_kelamin' => 'X',
                'tanggal_lahir' => now()->addDay()->toDateString(),
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['jenis_kelamin', 'tanggal_lahir']);

        // Username kosong
        $this->actingAs($pembeli, 'sanctum')
            ->putJson('/api/profile', ['username' => ''])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['username']);
    }

    public function test_update_profile_cannot_modify_role_or_is_active(): void
    {
        $pembeli = User::factory()->create([
            'username' => 'pembeli_aman',
            'role' => 'pembeli',
            'is_active' => true,
        ]);

        $response = $this->actingAs($pembeli, 'sanctum')->putJson('/api/profile', [
            'username' => 'pembeli_aman_edit',
            'role' => 'admin',
            'is_active' => false,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.role', 'Pembeli')
            ->assertJsonPath('data.is_active', true);

        $this->assertDatabaseHas('users', [
            'id' => $pembeli->id,
            'username' => 'pembeli_aman_edit',
            'role' => 'pembeli',
            'is_active' => 1,
        ]);
    }

    public function test_authenticated_user_can_upload_replace_and_delete_avatar(): void
    {
        Storage::fake('public');

        $pembeli = User::factory()->create(['username' => 'pembeli_avatar']);

        // Unauthenticated tidak boleh upload avatar
        $this->postJson('/api/profile/avatar')->assertStatus(401);

        // Upload avatar pertama (PNG valid)
        $firstFile = UploadedFile::fake()->image('foto1.png', 200, 200);
        $firstResponse = $this->actingAs($pembeli, 'sanctum')
            ->post('/api/profile/avatar', ['avatar' => $firstFile], ['Accept' => 'application/json']);

        $firstResponse->assertStatus(200)
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('message', 'Foto profil berhasil diperbarui.');

        $pembeli->refresh();
        $firstStoredPath = $pembeli->avatar;
        $this->assertNotNull($firstStoredPath);
        $this->assertStringStartsWith('storage/avatar/', $firstStoredPath);
        $firstDiskPath = substr($firstStoredPath, strlen('storage/'));
        Storage::disk('public')->assertExists($firstDiskPath);

        // Pastikan route publik /storage/avatar/{filename} melayani file gambar yang baru diunggah
        $this->get('/' . $firstStoredPath)
            ->assertStatus(200)
            ->assertHeader('Content-Type', 'image/png');

        // Replace avatar dengan JPG valid — file lama harus terhapus
        $secondFile = UploadedFile::fake()->image('foto2.jpg', 200, 200);
        $secondResponse = $this->actingAs($pembeli, 'sanctum')
            ->post('/api/profile/avatar', ['avatar' => $secondFile], ['Accept' => 'application/json']);

        $secondResponse->assertStatus(200);
        $pembeli->refresh();
        $secondStoredPath = $pembeli->avatar;
        $this->assertNotSame($firstStoredPath, $secondStoredPath);
        Storage::disk('public')->assertMissing($firstDiskPath);
        Storage::disk('public')->assertExists(substr($secondStoredPath, strlen('storage/')));

        // Hapus avatar
        $deleteResponse = $this->actingAs($pembeli, 'sanctum')
            ->deleteJson('/api/profile/avatar');

        $deleteResponse->assertStatus(200)
            ->assertJsonPath('data.avatar', null);

        $pembeli->refresh();
        $this->assertNull($pembeli->avatar);
        Storage::disk('public')->assertMissing(substr($secondStoredPath, strlen('storage/')));
    }

    public function test_upload_avatar_rejects_non_image_file(): void
    {
        Storage::fake('public');

        $pembeli = User::factory()->create(['username' => 'pembeli_invalid_avatar']);
        $fakePdf = UploadedFile::fake()->create('dokumen.pdf', 100, 'application/pdf');

        $this->actingAs($pembeli, 'sanctum')
            ->post('/api/profile/avatar', ['avatar' => $fakePdf], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['avatar']);
    }
}
