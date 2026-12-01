<?php

namespace Database\Seeders;

use App\Models\Resep;
use App\Models\User;
use Illuminate\Database\Seeder;

class ResepSeeder extends Seeder
{
    /**
     * Seed 1 data resep dummy berstatus menunggu_validasi untuk pengujian UI Validasi Resep.
     */
    public function run(): void
    {
        $pembeli = User::where('role', 'pembeli')->orderBy('id')->first();

        if (!$pembeli) {
            $pembeli = User::updateOrCreate(
                ['username' => 'ilham'],
                [
                    'no_hp' => '081234567892',
                    'password' => '12345',
                    'role' => 'pembeli',
                    'jenis_kelamin' => 'L',
                    'tanggal_lahir' => '2000-08-20',
                ]
            );
        }

        Resep::updateOrCreate(
            ['foto_resep' => 'storage/resep/resep-dummy-amoxicillin.png'],
            [
                'user_id' => $pembeli->id,
                'order_id' => null,
                'status' => 'menunggu_validasi',
                'validated_by' => null,
                'validated_at' => null,
            ]
        );
    }
}
