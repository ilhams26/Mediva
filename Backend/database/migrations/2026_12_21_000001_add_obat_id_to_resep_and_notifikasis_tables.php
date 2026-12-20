<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Menambahkan relasi produk obat keras (obat_id) ke tabel `resep` dan `notifikasis`
 * agar setiap resep terikat pada obat keras yang spesifik dan notifikasi persetujuan
 * resep membawa referensi produk terkait.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('resep', function (Blueprint $table) {
            if (!Schema::hasColumn('resep', 'obat_id')) {
                $table->foreignId('obat_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('obats')
                    ->onDelete('set null');
                $table->index('obat_id');
            }
        });

        Schema::table('notifikasis', function (Blueprint $table) {
            if (!Schema::hasColumn('notifikasis', 'obat_id')) {
                $table->foreignId('obat_id')
                    ->nullable()
                    ->after('reference_id')
                    ->constrained('obats')
                    ->onDelete('set null');
                $table->index('obat_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('notifikasis', function (Blueprint $table) {
            if (Schema::hasColumn('notifikasis', 'obat_id')) {
                $table->dropForeign(['obat_id']);
                $table->dropIndex(['obat_id']);
                $table->dropColumn('obat_id');
            }
        });

        Schema::table('resep', function (Blueprint $table) {
            if (Schema::hasColumn('resep', 'obat_id')) {
                $table->dropForeign(['obat_id']);
                $table->dropIndex(['obat_id']);
                $table->dropColumn('obat_id');
            }
        });
    }
};
