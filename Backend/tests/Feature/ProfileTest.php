<?php

namespace Tests\Feature;

use App\Models\User;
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
}
