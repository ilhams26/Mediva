<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menambahkan metode pembayaran 'qris' (QRIS statis manual untuk Offline POS)
 * pada CHECK constraint kolom orders.metode_pembayaran di PostgreSQL.
 *
 * CATATAN KEAMANAN:
 * File ini disiapkan sesuai rancangan bisnis Mediva.
 * JANGAN jalankan migration ini pada database bersama (Supabase) sebelum disetujui pemilik proyek.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_metode_pembayaran_check');
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_metode_pembayaran_check CHECK (metode_pembayaran IN ('midtrans', 'cash', 'qris'))");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE orders DROP CONSTRAINT IF EXISTS orders_metode_pembayaran_check');
            DB::statement("ALTER TABLE orders ADD CONSTRAINT orders_metode_pembayaran_check CHECK (metode_pembayaran IN ('midtrans', 'cash'))");
        }
    }
};
