<?php

namespace Tests\Concerns;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

trait UsesIsolatedTestDatabase
{
    /**
     * Siapkan skema SQLite in-memory yang terisolasi agar test tidak pernah menyentuh Supabase.
     */
    protected function setUpIsolatedSchema(): void
    {
        $driver = DB::getDriverName();
        $host = (string) config('database.connections.pgsql.host', '');

        if ($driver === 'pgsql' && str_contains($host, 'supabase')) {
            throw new RuntimeException(
                'SAFETY ABORT: Pengujian diblokir karena koneksi masih mengarah ke Supabase bersama.'
            );
        }

        if ($driver !== 'sqlite') {
            return;
        }

        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('jobs');
        Schema::dropIfExists('interaksi_penggunas');
        Schema::dropIfExists('obat_embeddings');
        Schema::dropIfExists('stock_reservation_items');
        Schema::dropIfExists('stock_reservations');
        Schema::dropIfExists('pergerakan_stok');
        Schema::dropIfExists('resep');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('batches');
        Schema::dropIfExists('obats');
        Schema::dropIfExists('kategoris');
        Schema::dropIfExists('notifikasis');
        Schema::dropIfExists('personal_access_tokens');
        Schema::dropIfExists('users');

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('username')->unique();
            $table->string('no_hp', 20)->unique();
            $table->string('password');
            $table->string('role')->default('pembeli');
            $table->string('jenis_kelamin', 1)->nullable();
            $table->date('tanggal_lahir')->nullable();
            $table->text('avatar')->nullable();
            $table->string('otp', 255)->nullable();
            $table->timestamp('otp_verified_at')->nullable();
            $table->timestamp('otp_expired_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->morphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('notifikasis', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->string('title');
            $table->text('message');
            $table->string('tipe');
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->unsignedBigInteger('obat_id')->nullable();
            $table->boolean('is_read')->default(false);
            $table->timestamps();
        });

        Schema::create('kategoris', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->timestamps();
        });

        Schema::create('obats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('kategori_id')->constrained('kategoris')->onDelete('cascade');
            $table->string('nama');
            $table->text('deskripsi')->nullable();
            $table->decimal('harga', 10, 2);
            $table->string('jenis')->default('biasa');
            $table->integer('stok_minimum')->default(0);
            $table->string('foto')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('obat_id')->constrained('obats')->onDelete('cascade');
            $table->string('batch_number');
            $table->date('expired_date');
            $table->integer('jumlah_awal');
            $table->integer('jumlah_sisa');
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->onDelete('set null');
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->string('order_source')->default('mobile');
            $table->string('order_code')->unique();
            $table->string('metode_pembayaran')->default('cash');
            $table->decimal('total_harga', 10, 2);
            $table->string('status')->default('diproses');
            $table->string('payment_status')->default('unpaid');
            $table->string('snap_token')->nullable();
            $table->string('midtrans_transaction_id')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders')->onDelete('cascade');
            $table->foreignId('obat_id')->constrained('obats')->onDelete('restrict');
            $table->decimal('harga', 10, 2);
            $table->integer('qty');
            $table->decimal('subtotal', 10, 2);
            $table->timestamps();
        });

        Schema::create('resep', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('obat_id')->nullable()->constrained('obats')->onDelete('set null');
            $table->foreignId('order_id')->nullable()->constrained('orders')->onDelete('set null');
            $table->string('foto_resep');
            $table->string('status')->default('menunggu_validasi');
            $table->foreignId('validated_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamp('validated_at')->nullable();
            $table->timestamps();
        });

        Schema::create('pergerakan_stok', function (Blueprint $table) {
            $table->id();
            $table->foreignId('obat_id')->constrained('obats')->onDelete('cascade');
            $table->foreignId('batch_id')->nullable()->constrained('batches')->onDelete('set null');
            $table->string('tipe');
            $table->integer('jumlah');
            $table->string('sumber');
            $table->unsignedBigInteger('referensi_id')->nullable();
            $table->text('keterangan')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->onDelete('set null');
            $table->timestamps();
        });

        Schema::create('stock_reservations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->unique()->constrained('orders')->onDelete('restrict');
            $table->string('status')->default('reserved');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_reservation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reservation_id')->constrained('stock_reservations')->onDelete('cascade');
            $table->foreignId('batch_id')->constrained('batches')->onDelete('restrict');
            $table->integer('jumlah');
            $table->timestamps();
        });

        Schema::create('obat_embeddings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('obat_id')->unique()->constrained('obats')->onDelete('cascade');
            $table->text('content');
            $table->string('embedding_model')->default('gemini-embedding-001');
            $table->text('embedding')->nullable();
            $table->timestamps();
        });

        Schema::create('interaksi_penggunas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('obat_id')->constrained('obats')->onDelete('cascade');
            $table->string('event_type');
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->text('connection');
            $table->text('queue');
            $table->longText('payload');
            $table->longText('exception');
            $table->timestamp('failed_at')->useCurrent();
        });
    }
}
