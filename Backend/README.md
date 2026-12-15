# Mediva Backend — Laravel 12 REST API

REST API untuk **Mediva — Smart Medicine Platform** (Web Admin/Staf dan Mobile Pembeli) berbasis **Laravel 12**, **Laravel Sanctum 4 (Bearer Token)**, dan **PostgreSQL (Supabase + pgvector)**.

> Lihat dokumen utama di root repository: [README.md](../README.md) · [PRD.md](../PRD.md) · [PROJECT_ROADMAP.md](../PROJECT_ROADMAP.md)

## Ringkasan Modul Aktual

- **Controllers (`app/Http/Controllers/`):** `AuthController`, `ForgotPasswordController`, `UserController`, `ObatController`, `KategoriController`, `BatchController`, `StockMovementController`, `OrdersController`, `KasirController`, `ResepController`, `PaymentController`, `AiAssistantController`, `RecommendationController`, `NotifikasiController`, `HealthController`
- **Services (`app/Services/`):** `AuthService`, `OtpService`, `FonteService`, `UserService`, `ObatService`, `SemanticSearchService`, `AiAssistantService`, `RecommendationService`, `SecureImageUploadService`, `StockService`, `StockReservationService`, `OrderService`, `ResepService`, `PaymentService`
- **Jobs (`app/Jobs/`):** `SyncObatEmbeddingJob` (`ShouldQueue`, `afterCommit`, retry & exponential backoff)
- **Models (`app/Models/`):** `User`, `Kategori`, `Obat`, `Batch`, `Order`, `OrderItem`, `PergerakanStok`, `Resep`, `StockReservation`, `StockReservationItem`, `Notifikasi`, `ObatEmbedding`, `InteraksiPengguna`
- **Middleware (`app/Http/Middleware/`):** `RoleMiddleware` (alias `role` di `bootstrap/app.php`)
- **Console Commands (`app/Console/Commands/`):** `ReleaseExpiredStockReservationsCommand`, `SyncObatEmbeddingsCommand` (`obat:sync-embeddings`)

## Menjalankan Server Lokal

```bash
composer install
cp .env.example .env
php artisan key:generate
<<<<<<< HEAD
# Lengkapi kredensial PostgreSQL, Fonnte, dan Midtrans di .env
php artisan serve
```

> **Peringatan Database Bersama:** Jangan jalankan `php artisan migrate:fresh` atau `db:wipe` pada database Supabase bersama tanpa persetujuan pemilik proyek.

## Pengujian

```bash
# Unit test non-destruktif (aman dijalankan tanpa menyentuh DB bersama)
php artisan test --testsuite=Unit
```

=======
# Lengkapi kredensial PostgreSQL, Fonnte, Midtrans, dan Gemini di .env
php artisan serve
```

> **Peringatan Database Bersama:** Jangan jalankan `php artisan migrate:fresh`, `db:wipe`, atau mutasi skema tanpa persetujuan pemilik proyek pada database Supabase bersama.

---

## Sistem Medicine Embedding & Semantic Search (`pgvector`)

Sistem pencarian semantik katalog (`/api/katalog/obats?search=...`), pengambilan konteks `AiAssistantService`, dan sinyal kemiripan produk pada `RecommendationService` menggunakan vektor **768 dimensi** (`vector(768)`) dari **Gemini Embedding API** (`GEMINI_EMBEDDING_MODEL`, default `gemini-embedding-001`) dengan operator cosine distance (`<=>`).

> **Catatan Status Data:** Keberadaan tabel `obat_embeddings` di kode tidak otomatis menjamin seluruh baris obat pada database aktif sudah memiliki embedding terkini. Selalu jalankan pemeriksaan `--dry-run` pada environment target untuk memverifikasi kelengkapan data aktual.

### 1. Konfigurasi Environment Terkait Embedding & Queue

Pastikan variabel berikut terkonfigurasi pada `.env` (tanpa mengekspos nilai kredensial rahasia ke repositori):

```dotenv
QUEUE_CONNECTION=database

GEMINI_API_KEY=<isi-api-key-gemini>
GEMINI_EMBEDDING_MODEL=gemini-embedding-001
GEMINI_TIMEOUT=20
# Opsional: pengaturan batch & jeda rate-limit bulk sync
GEMINI_EMBEDDING_SYNC_CHUNK=100
GEMINI_EMBEDDING_SYNC_DELAY_MS=100
```

### 2. Mengetahui Apakah Embedding Obat Sudah Tersedia dan Valid

Suatu obat aktif (`is_active = true`) dinilai memiliki embedding **`valid`** oleh `SemanticSearchService::evaluateEmbeddingState()` apabila memenuhi seluruh syarat berikut:
1. Memiliki baris di `obat_embeddings` dan kolom `embedding` tidak `NULL`.
2. Dimensi vektor sesuai dengan kolom PostgreSQL yaitu **`768`** (`vector_dims(embedding) = 768`).
3. Nilai `embedding_model` sama dengan model aktif pada `config('services.gemini.embedding_model')`.
4. Fingerprint SHA-256 dari `obat_embeddings.content` cocok dengan dokumen obat terbaru hasil `buildObatDocument($obat)` (mencakup `nama`, nama `kategori`, `jenis`, dan `deskripsi`). Jika salah satu atribut tersebut berubah, status otomatis terdeteksi sebagai **`stale`**.

**Cara memeriksa status seluruh katalog tanpa memanggil API (`--dry-run`):**

```bash
php artisan obat:sync-embeddings --dry-run
```

**Cara memeriksa satu obat spesifik melalui Tinker:**

```bash
php artisan tinker --execute="dump(app(App\Services\SemanticSearchService::class)->evaluateEmbeddingState(App\Models\Obat::with('kategori')->findOrFail(1)));"
```

### 3. Menjalankan Sinkronisasi Embedding (Termasuk Setelah Seeding)

Proses `php artisan db:seed` (`ObatSeeder`) dirancang deterministik dan **tidak memanggil Gemini API secara otomatis** agar seeding tidak bergantung pada internet atau kuota API eksternal. Setelah seeding atau impor data obat selesai, jalankan sinkronisasi bertahap (`chunkById`):

```bash
# Sinkronisasi seluruh obat aktif yang embedding-nya belum ada (missing) atau kedaluwarsa (stale)
# Obat dengan embedding yang sudah valid akan otomatis dilewati (idempoten, tanpa duplikasi)
php artisan obat:sync-embeddings

# Mengatur ukuran batch chunkById dan jeda antar-request API (ms) untuk menjaga memori & rate limit
php artisan obat:sync-embeddings --chunk=100 --delay-ms=150
```

### 4. Memproses Hanya Embedding yang Belum Tersedia (`--only-missing`)

Untuk mengisi hanya obat aktif yang belum punya embedding sama sekali (melewati obat yang sudah `valid` maupun `stale`):

```bash
php artisan obat:sync-embeddings --only-missing --chunk=100
```

### 5. Menjalankan Queue Worker untuk Pemrosesan Asynchronous

Saat staf menambah atau memperbarui obat aktif melalui `ObatService::createObat()` / `updateObat()`, aplikasi menjadwalkan `App\Jobs\SyncObatEmbeddingJob` dengan mekanisme **`afterCommit`** agar request HTTP utama selesai seketika tanpa menunggu Gemini API.

- Apabila `QUEUE_CONNECTION=database`, jalankan worker berikut di latar belakang (atau kelola dengan Supervisor/systemd di server):
  ```bash
  php artisan queue:work --tries=3 --timeout=35
  ```
- Apabila `QUEUE_CONNECTION=sync`, job akan tetap dieksekusi secara synchronous dalam request yang sama. Pastikan menggunakan `database` (atau `redis`) beserta worker aktif untuk perilaku asynchronous penuh.

### 6. Memeriksa Kegagalan Job & Menjalankan Ulang Embedding yang Gagal

`SyncObatEmbeddingJob` memiliki `$tries = 3`, `$timeout = 30`, dan `backoff = [5, 15, 45]` detik. Jika seluruh percobaan gagal, detail error dan `obat_id` dicatat ke log aplikasi serta tabel `failed_jobs`.

**Memeriksa daftar job yang gagal:**

```bash
php artisan queue:failed
```

Periksa juga detail `obat_id` pada `storage/logs/laravel.log` (cari pesan `Job sinkronisasi embedding obat gagal` atau `Bulk sync embedding obat gagal`).

**Menjalankan ulang (retry) embedding yang gagal:**

```bash
# Opsi A — Retry job spesifik atau seluruh failed_jobs di antrean Laravel
php artisan queue:retry <UUID-JOB>
php artisan queue:retry all

# Opsi B — Jalankan ulang bulk sync (aman & idempoten: hanya memproses obat yang masih missing/stale/gagal)
php artisan obat:sync-embeddings --chunk=100
```

### 7. Menerapkan Migration Vector Index (`HNSW`) Setelah Persetujuan

Migration `database/migrations/2026_12_13_000001_add_vector_index_to_obat_embeddings_table.php` menyiapkan indeks **`HNSW`** dengan operator class **`vector_cosine_ops`** (selaras dengan operator `<=>` pada query pencarian semantik), dilengkapi pengecekan versi `pgvector >= 0.5.0`, pencegahan indeks duplikat, fallback `ivfflat` untuk `pgvector < 0.5.0`, serta rollback `DROP INDEX IF EXISTS`.

1. **Verifikasi kesiapan PostgreSQL & `pgvector` pada database target (read-only):**
   ```sql
   SELECT version();
   SELECT extname, extversion FROM pg_extension WHERE extname = 'vector';
   SELECT indexname, indexdef FROM pg_indexes WHERE tablename = 'obat_embeddings';
   ```
2. **Jalankan migration setelah memperoleh persetujuan pemilik database:**
   ```bash
   php artisan migrate --path=database/migrations/2026_12_13_000001_add_vector_index_to_obat_embeddings_table.php
   ```
3. **Evaluasi rencana query (`EXPLAIN ANALYZE`):**
   ```sql
   EXPLAIN (ANALYZE, BUFFERS)
   SELECT o.id, (1 - (e.embedding <=> (SELECT embedding FROM obat_embeddings WHERE embedding IS NOT NULL LIMIT 1))) AS similarity
   FROM obat_embeddings e
   INNER JOIN obats o ON o.id = e.obat_id
   WHERE o.is_active = true
     AND e.embedding IS NOT NULL
     AND e.embedding_model = 'gemini-embedding-001'
   ORDER BY e.embedding <=> (SELECT embedding FROM obat_embeddings WHERE embedding IS NOT NULL LIMIT 1) ASC
   LIMIT 50;
   ```
   > **Catatan Planner PostgreSQL:** Pada tabel yang masih berukuran sangat kecil (misalnya puluhan baris dalam 1–2 halaman heap), query planner PostgreSQL secara normal tetap dapat memilih `Seq Scan` karena biayanya lebih murah daripada pembacaan halaman indeks. Ketika jumlah data obat bertumbuh hingga ratusan/ribuan baris, planner otomatis beralih menggunakan `Index Scan using obat_embeddings_embedding_cosine_hnsw_idx`.

---

## Pengujian

```bash
# Unit test non-destruktif (aman dijalankan tanpa menyentuh DB bersama)
php artisan test --testsuite=Unit

# Pengujian sistem embedding & fitur terisolasi menggunakan SQLite in-memory (tanpa menyentuh Supabase)
DB_CONNECTION=sqlite DB_DATABASE=:memory: php vendor/phpunit/phpunit/phpunit tests/Unit tests/Feature/MedicineEmbeddingSystemTest.php tests/Feature/AiAssistantTest.php tests/Feature/RecommendationTest.php
```

>>>>>>> 52750915b22fe8739f5fd4e4bfe566d17d26ab7f
Panduan pengujian manual dan integrasi lainnya:
- [FONNTE_SETUP.md](./FONNTE_SETUP.md) — Konfigurasi OTP WhatsApp Fonnte
- [TESTING_OTP_REGISTRATION.md](./TESTING_OTP_REGISTRATION.md) — Pengujian OTP registrasi
- [TESTING_OTP_CHANGE_PASSWORD.md](./TESTING_OTP_CHANGE_PASSWORD.md) — Pengujian OTP lupa sandi & ganti password
- [TESTING_ORDER_RESEP.md](./TESTING_ORDER_RESEP.md) — Pengujian Order & Resep
