<?php

namespace Database\Seeders;

use App\Models\Batch;
use App\Models\Kategori;
use App\Models\Obat;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class ObatSeeder extends Seeder
{
    /**
     * Salin gambar seed dari `database/seeders/assets/obat/` ke disk `public`
     * menggunakan nama file ter-hash deterministik (SHA-256) agar aman & idempoten.
     */
    private function syncSeededImage(?string $slug): ?string
    {
        if (! $slug) {
            return null;
        }

        $assetDir = database_path('seeders/assets/obat');
        $sourcePath = null;

        foreach (['png', 'jpg', 'jpeg'] as $ext) {
            $candidate = $assetDir.DIRECTORY_SEPARATOR.$slug.'.'.$ext;
            if (is_file($candidate)) {
                $sourcePath = $candidate;
                break;
            }
        }

        if ($sourcePath === null) {
            return null;
        }

        $imageInfo = @getimagesize($sourcePath);
        $canonicalExt = match ($imageInfo[2] ?? null) {
            IMAGETYPE_JPEG => 'jpg',
            IMAGETYPE_PNG => 'png',
            default => null,
        };

        if ($canonicalExt === null) {
            $this->command?->warn("Gambar seed dilewati karena format tidak valid: {$sourcePath}");

            return null;
        }

        $hash = substr((string) hash_file('sha256', $sourcePath), 0, 16);
        $relativeDiskPath = "obat/{$hash}.{$canonicalExt}";

        if (! Storage::disk('public')->exists($relativeDiskPath)) {
            $contents = file_get_contents($sourcePath);
            if ($contents === false) {
                return null;
            }
            Storage::disk('public')->put($relativeDiskPath, $contents);
        }

        return 'storage/'.$relativeDiskPath;
    }

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $katBebas = Kategori::where('nama', 'Obat Bebas')->first()?->id ?? 1;
        $katTerbatas = Kategori::where('nama', 'Obat Bebas Terbatas')->first()?->id ?? 2;
        $katKeras = Kategori::where('nama', 'Obat Keras')->first()?->id ?? 3;
        $katVitamin = Kategori::where('nama', 'Vitamin & Suplemen')->first()?->id ?? 4;
        $katHerbal = Kategori::where('nama', 'Herbal & Tradisional')->first()?->id ?? 5;

        $daftarObat = [
            // ── 15 Data Obat Utama ─────────────────────────────────────────────
            [
                'kategori_id' => $katBebas,
                'nama' => 'Paracetamol 500 mg',
                'asset_slug' => 'paracetamol',
                'deskripsi' => 'Analgesik dan antipiretik yang digunakan untuk meredakan demam, sakit kepala, sakit gigi, dan nyeri ringan hingga sedang.',
                'harga' => 12000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 20,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'PCT-2026-A1', 'expired_date' => '2026-12-15', 'jumlah_awal' => 50, 'jumlah_sisa' => 50],
                    ['batch_number' => 'PCT-2027-B2', 'expired_date' => '2027-08-20', 'jumlah_awal' => 100, 'jumlah_sisa' => 100],
                ],
            ],
            [
                'kategori_id' => $katTerbatas,
                'nama' => 'Ibuprofen 400 mg',
                'asset_slug' => 'ibu-profen',
                'deskripsi' => 'Obat antiinflamasi nonsteroid (OAINS) untuk mengurangi rasa sakit, radang, demam, dismenore, serta nyeri otot atau sendi.',
                'harga' => 18000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 15,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'IBU-2026-01', 'expired_date' => '2026-11-30', 'jumlah_awal' => 40, 'jumlah_sisa' => 40],
                    ['batch_number' => 'IBU-2027-02', 'expired_date' => '2027-06-15', 'jumlah_awal' => 80, 'jumlah_sisa' => 80],
                ],
            ],
            [
                'kategori_id' => $katKeras,
                'nama' => 'Amoxicillin 500 mg',
                'asset_slug' => 'amoxcilin',
                'deskripsi' => 'Antibiotik penisilin berspektrum luas untuk mengobati berbagai infeksi bakteri pada telinga, hidung, tenggorokan, saluran kemih, dan kulit. Memerlukan resep dokter.',
                'harga' => 25000.00,
                'jenis' => 'keras',
                'stok_minimum' => 20,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'AMX-2026-11', 'expired_date' => '2026-10-31', 'jumlah_awal' => 60, 'jumlah_sisa' => 60],
                    ['batch_number' => 'AMX-2027-12', 'expired_date' => '2027-09-10', 'jumlah_awal' => 100, 'jumlah_sisa' => 100],
                ],
            ],
            [
                'kategori_id' => $katKeras,
                'nama' => 'Cetirizine 10 mg',
                'asset_slug' => 'citirezine',
                'deskripsi' => 'Antihistamin generasi kedua untuk mengatasi gejala rinitis alergi, bersin-bersin, mata berair, hidung tersumbat, dan biduran (urtikaria).',
                'harga' => 15000.00,
                'jenis' => 'keras',
                'stok_minimum' => 10,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'CTZ-2027-A', 'expired_date' => '2027-03-25', 'jumlah_awal' => 50, 'jumlah_sisa' => 50],
                ],
            ],
            [
                'kategori_id' => $katBebas,
                'nama' => 'Antasida Doen Tablet Kunyah',
                'asset_slug' => 'antasida',
                'deskripsi' => 'Kombinasi aluminium hidroksida dan magnesium hidroksida untuk menetralkan asam lambung, meringankan sakit maag, nyeri ulu hati, dan kembung.',
                'harga' => 9000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 25,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'ATD-2026-05', 'expired_date' => '2026-12-01', 'jumlah_awal' => 100, 'jumlah_sisa' => 100],
                    ['batch_number' => 'ATD-2027-08', 'expired_date' => '2027-11-20', 'jumlah_awal' => 100, 'jumlah_sisa' => 100],
                ],
            ],
            [
                'kategori_id' => $katBebas,
                'nama' => 'Betadine Antiseptic Solution 30 ml',
                'asset_slug' => 'betadine',
                'deskripsi' => 'Antiseptik luka dengan povidone-iodine 10% untuk mencegah infeksi pada luka iris, luka lecet, luka bakar ringan, dan khitanan.',
                'harga' => 28000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 10,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'BTD-2027-X', 'expired_date' => '2027-12-31', 'jumlah_awal' => 30, 'jumlah_sisa' => 30],
                ],
            ],
            [
                'kategori_id' => $katVitamin,
                'nama' => 'Vitamin C 500 mg Tablet',
                'asset_slug' => 'vitaminC-500mg',
                'deskripsi' => 'Suplemen vitamin C (asam askorbat) untuk menjaga daya tahan tubuh, mempercepat pemulihan tubuh setelah sakit, dan antioksidan.',
                'harga' => 15000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 30,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'VTC-2026-99', 'expired_date' => '2026-11-15', 'jumlah_awal' => 70, 'jumlah_sisa' => 70],
                    ['batch_number' => 'VTC-2027-01', 'expired_date' => '2027-10-10', 'jumlah_awal' => 120, 'jumlah_sisa' => 120],
                ],
            ],
            [
                'kategori_id' => $katVitamin,
                'nama' => 'Vitamin D3 1000 IU',
                'asset_slug' => 'vitamin_D3-1000-IU',
                'deskripsi' => 'Suplemen vitamin D3 (cholecalciferol) untuk penyerapan kalsium, kesehatan tulang dan gigi, serta fungsi kekebalan tubuh yang optimal.',
                'harga' => 35000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 15,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'VTD-2027-03', 'expired_date' => '2027-05-18', 'jumlah_awal' => 50, 'jumlah_sisa' => 50],
                ],
            ],
            [
                'kategori_id' => $katVitamin,
                'nama' => 'Curcuma Plus Sirup 120 ml',
                'asset_slug' => 'curcuma-plus-sirup',
                'deskripsi' => 'Sirup multivitamin dengan ekstrak temulawak dan minyak ikan kod untuk membantu meningkatkan nafsu makan serta mendukung perkembangan anak.',
                'harga' => 22000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 10,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'CRC-2027-04', 'expired_date' => '2027-07-22', 'jumlah_awal' => 40, 'jumlah_sisa' => 40],
                ],
            ],
            [
                'kategori_id' => $katHerbal,
                'nama' => 'Tolak Angin Cair Herbal',
                'asset_slug' => 'tolak_angin',
                'deskripsi' => 'Obat herbal terstandar dengan ekstrak jahe, mint, adas, kayu ules, dan madu untuk meredakan masuk angin, perut mual, kembung, dan pusing.',
                'harga' => 24000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 25,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'TLK-2026-08', 'expired_date' => '2026-12-28', 'jumlah_awal' => 80, 'jumlah_sisa' => 80],
                    ['batch_number' => 'TLK-2027-09', 'expired_date' => '2027-11-30', 'jumlah_awal' => 120, 'jumlah_sisa' => 120],
                ],
            ],
            [
                'kategori_id' => $katKeras,
                'nama' => 'Omeprazole 20 mg',
                'asset_slug' => 'Omeprazole-20mg',
                'deskripsi' => 'Obat golongan PPI (Proton Pump Inhibitor) yang bekerja menghambat sekresi asam lambung, efektif untuk GERD dan tukak lambung kronis.',
                'harga' => 32000.00,
                'jenis' => 'keras',
                'stok_minimum' => 15,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'OMZ-2027-01', 'expired_date' => '2027-04-12', 'jumlah_awal' => 60, 'jumlah_sisa' => 60],
                ],
            ],
            [
                'kategori_id' => $katKeras,
                'nama' => 'Salbutamol 2 mg',
                'asset_slug' => 'salbutamol',
                'deskripsi' => 'Bronkodilator kerja cepat untuk mengatasi bronkospasme pada asma bronkial, bronkitis kronis, dan emfisema. Memerlukan resep dokter.',
                'harga' => 14000.00,
                'jenis' => 'keras',
                'stok_minimum' => 10,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'SBT-2027-02', 'expired_date' => '2027-09-01', 'jumlah_awal' => 50, 'jumlah_sisa' => 50],
                ],
            ],
            [
                'kategori_id' => $katBebas,
                'nama' => 'Oralit Sachet',
                'asset_slug' => 'oralit',
                'deskripsi' => 'Bubuk rehidrasi oral berisi campuran natrium klorida, kalium klorida, dan glukosa untuk mencegah serta mengatasi dehidrasi akibat diare dan muntaber.',
                'harga' => 3000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 50,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'ORL-2026-07', 'expired_date' => '2026-11-20', 'jumlah_awal' => 150, 'jumlah_sisa' => 150],
                    ['batch_number' => 'ORL-2028-01', 'expired_date' => '2028-01-15', 'jumlah_awal' => 200, 'jumlah_sisa' => 200],
                ],
            ],
            [
                'kategori_id' => $katTerbatas,
                'nama' => 'CTM (Chlorpheniramine Maleate) 4 mg',
                'asset_slug' => 'CTM(Chlorpheniramine Maleate)4 mg',
                'deskripsi' => 'Antihistamin generasi pertama untuk mengatasi reaksi alergi seperti urtikaria, gatal-gatal pada kulit, bersin, dan hidung tersumbat. Menyebabkan kantuk.',
                'harga' => 5000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 30,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'CTM-2027-05', 'expired_date' => '2027-08-30', 'jumlah_awal' => 100, 'jumlah_sisa' => 100],
                ],
            ],
            [
                'kategori_id' => $katKeras,
                'nama' => 'Dexamethasone 0.5 mg',
                'asset_slug' => 'Dexamethasone5mg',
                'deskripsi' => 'Kortikosteroid potensi tinggi untuk mengatasi reaksi peradangan parah, penyakit alergi berat, penyakit rematik, dan imunosupresan. Wajib resep dokter.',
                'harga' => 11000.00,
                'jenis' => 'keras',
                'stok_minimum' => 20,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'DEX-2026-10', 'expired_date' => '2026-12-10', 'jumlah_awal' => 60, 'jumlah_sisa' => 60],
                    ['batch_number' => 'DEX-2027-11', 'expired_date' => '2027-10-25', 'jumlah_awal' => 100, 'jumlah_sisa' => 100],
                ],
            ],

            // ── 20 Data Obat Tambahan (Batch Gambar 1: 5 pertama sudah digenerate) ──
            [
                'kategori_id' => $katTerbatas,
                'nama' => 'OBH Combi Batuk Berdahak 100 ml',
                'asset_slug' => 'obh-combi-batuk-berdahak-100ml',
                'deskripsi' => 'Sirup obat batuk hitam untuk meredakan batuk berdahak dan membantu mengencerkan dahak pada tenggorokan serta gejala flu ringan.',
                'harga' => 21000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 15,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'OBH-2027-01', 'expired_date' => '2027-11-30', 'jumlah_awal' => 60, 'jumlah_sisa' => 60],
                ],
            ],
            [
                'kategori_id' => $katBebas,
                'nama' => 'Bodrex Extra 4 Kaplet',
                'asset_slug' => 'bodrex-extra-4-kaplet',
                'deskripsi' => 'Kombinasi paracetamol, ibuprofen, dan kafein untuk meredakan sakit kepala mencengkeram, migrain, dan nyeri kepala sebelah dengan cepat.',
                'harga' => 4000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 30,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'BDX-2027-04', 'expired_date' => '2027-12-15', 'jumlah_awal' => 100, 'jumlah_sisa' => 100],
                ],
            ],
            [
                'kategori_id' => $katBebas,
                'nama' => 'Promag Tablet Kunyah',
                'asset_slug' => 'promag-tablet-kunyah',
                'deskripsi' => 'Tablet kunyah dengan hydrotalcite, magnesium hidroksida, dan simethicone untuk meredakan sakit maag, nyeri ulu hati, mual, dan perut kembung.',
                'harga' => 11000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 25,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'PMG-2027-06', 'expired_date' => '2027-10-31', 'jumlah_awal' => 80, 'jumlah_sisa' => 80],
                ],
            ],
            [
                'kategori_id' => $katBebas,
                'nama' => 'Mylanta Sirup 150 ml',
                'asset_slug' => 'mylanta-sirup-150ml',
                'deskripsi' => 'Suspensi antasida dan simethicone untuk mengatasi gejala kelebihan asam lambung, gastritis, tukak lambung, perih ulu hati, dan kembung.',
                'harga' => 52000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 10,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'MLT-2027-09', 'expired_date' => '2027-09-30', 'jumlah_awal' => 40, 'jumlah_sisa' => 40],
                ],
            ],
            [
                'kategori_id' => $katBebas,
                'nama' => 'Panadol Extra 10 Kaplet',
                'asset_slug' => 'panadol-extra-10-kaplet',
                'deskripsi' => 'Kaplet mengandung paracetamol dan kafein untuk meredakan sakit kepala membandel, sakit gigi, nyeri otot, serta menurunkan demam.',
                'harga' => 16000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 20,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'PND-2027-03', 'expired_date' => '2027-08-25', 'jumlah_awal' => 90, 'jumlah_sisa' => 90],
                ],
            ],
            [
                'kategori_id' => $katTerbatas,
                'nama' => 'Decolgen 4 Tablet',
                'asset_slug' => 'decolgen-4-tablet',
                'deskripsi' => 'Obat flu kombinasi paracetamol, phenylpropanolamine, dan chlorpheniramine untuk meredakan demam, sakit kepala, hidung tersumbat, dan bersin.',
                'harga' => 3500.00,
                'jenis' => 'biasa',
                'stok_minimum' => 30,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'DCL-2027-02', 'expired_date' => '2027-11-15', 'jumlah_awal' => 100, 'jumlah_sisa' => 100],
                ],
            ],
            [
                'kategori_id' => $katTerbatas,
                'nama' => 'Neozep Forte 4 Tablet',
                'asset_slug' => 'neozep-forte-4-tablet',
                'deskripsi' => 'Obat untuk meringankan gejala flu dan pilek seperti demam, sakit kepala, hidung tersumbat, dan bersin-bersin.',
                'harga' => 4000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 25,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'NZP-2027-05', 'expired_date' => '2027-10-20', 'jumlah_awal' => 80, 'jumlah_sisa' => 80],
                ],
            ],
            [
                'kategori_id' => $katTerbatas,
                'nama' => 'Woods Peppermint Antitussive 100 ml',
                'asset_slug' => 'woods-peppermint-antitussive-100ml',
                'deskripsi' => 'Sirup pereda batuk kering tidak berdahak dengan sensasi peppermint yang membantu menenangkan tenggorokan gatal dan alergi.',
                'harga' => 27000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 12,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'WDS-2027-07', 'expired_date' => '2027-12-20', 'jumlah_awal' => 50, 'jumlah_sisa' => 50],
                ],
            ],
            [
                'kategori_id' => $katHerbal,
                'nama' => 'Diapet Kapsul 10 Kapsul',
                'asset_slug' => 'diapet-kapsul-10',
                'deskripsi' => 'Obat herbal dengan ekstrak daun jambu biji, kunyit, dan buah mojokeling untuk membantu mengurangi frekuensi buang air besar akibat diare ringan.',
                'harga' => 7500.00,
                'jenis' => 'biasa',
                'stok_minimum' => 20,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'DPT-2027-08', 'expired_date' => '2027-11-10', 'jumlah_awal' => 70, 'jumlah_sisa' => 70],
                ],
            ],
            [
                'kategori_id' => $katBebas,
                'nama' => 'Entrostop 12 Tablet',
                'asset_slug' => 'entrostop-12-tablet',
                'deskripsi' => 'Tablet mengandung attapulgite dan pectin untuk menyerap racun dan bakteri penyebab diare serta membantu memadatkan feses.',
                'harga' => 10500.00,
                'jenis' => 'biasa',
                'stok_minimum' => 20,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'ENT-2027-03', 'expired_date' => '2027-09-18', 'jumlah_awal' => 60, 'jumlah_sisa' => 60],
                ],
            ],
            [
                'kategori_id' => $katHerbal,
                'nama' => 'Lelap 4 Kaplet',
                'asset_slug' => 'lelap-4-kaplet',
                'deskripsi' => 'Obat herbal dengan ekstrak akar valerian, biji pala, dan eleutherococcus untuk membantu meringankan gangguan tidur atau insomnia ringan.',
                'harga' => 12000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 15,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'LLP-2027-01', 'expired_date' => '2027-10-05', 'jumlah_awal' => 50, 'jumlah_sisa' => 50],
                ],
            ],
            [
                'kategori_id' => $katTerbatas,
                'nama' => 'Antimo 10 Tablet',
                'asset_slug' => 'antimo-10-tablet',
                'deskripsi' => 'Obat anti mabuk perjalanan mengandung dimenhydrinate untuk mencegah dan meredakan mual, muntah, dan pusing saat berkendara.',
                'harga' => 7000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 25,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'ATM-2027-06', 'expired_date' => '2027-12-01', 'jumlah_awal' => 90, 'jumlah_sisa' => 90],
                ],
            ],
            [
                'kategori_id' => $katHerbal,
                'nama' => 'Minyak Kayu Putih Cap Lang 60 ml',
                'asset_slug' => 'minyak-kayu-putih-cap-lang-60ml',
                'deskripsi' => 'Minyak gosok herbal alami untuk membantu menghangatkan tubuh, meredakan perut kembung, masuk angin, mual, dan gatal akibat gigitan serangga.',
                'harga' => 25000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 15,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'MKP-2028-01', 'expired_date' => '2028-02-28', 'jumlah_awal' => 60, 'jumlah_sisa' => 60],
                ],
            ],
            [
                'kategori_id' => $katBebas,
                'nama' => 'Hansaplast Plester Luka 10 Lembar',
                'asset_slug' => 'hansaplast-plester-luka-10',
                'deskripsi' => 'Plester perekat elastis dengan bantalan antiseptik untuk melindungi luka gores, luka lecet, dan luka kecil dari kotoran serta bakteri.',
                'harga' => 9500.00,
                'jenis' => 'biasa',
                'stok_minimum' => 20,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'HSP-2028-03', 'expired_date' => '2028-06-30', 'jumlah_awal' => 80, 'jumlah_sisa' => 80],
                ],
            ],
            [
                'kategori_id' => $katVitamin,
                'nama' => 'Imboost Force 10 Kaplet',
                'asset_slug' => 'imboost-force-10-kaplet',
                'deskripsi' => 'Suplemen daya tahan tubuh dengan echinacea purpurea, black elderberry, dan zinc picolinate untuk membantu menjaga imunitas dan pemulihan.',
                'harga' => 89000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 10,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'IMB-2027-09', 'expired_date' => '2027-11-30', 'jumlah_awal' => 40, 'jumlah_sisa' => 40],
                ],
            ],
            [
                'kategori_id' => $katVitamin,
                'nama' => 'Enervon-C 4 Tablet',
                'asset_slug' => 'enervon-c-4-tablet',
                'deskripsi' => 'Multivitamin kombinasi vitamin C dan vitamin B kompleks untuk membantu memulihkan stamina, menjaga daya tahan tubuh, dan mengurangi kelelahan.',
                'harga' => 6500.00,
                'jenis' => 'biasa',
                'stok_minimum' => 25,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'ENV-2027-05', 'expired_date' => '2027-10-15', 'jumlah_awal' => 90, 'jumlah_sisa' => 90],
                ],
            ],
            [
                'kategori_id' => $katVitamin,
                'nama' => 'Sangobion 10 Kapsul',
                'asset_slug' => 'sangobion-10-kapsul',
                'deskripsi' => 'Suplemen penambah darah dengan zat besi, asam folat, vitamin B12, dan mineral untuk mencegah serta mengatasi gejala anemia seperti lemas dan pusing.',
                'harga' => 24000.00,
                'jenis' => 'biasa',
                'stok_minimum' => 15,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'SGB-2027-08', 'expired_date' => '2027-12-10', 'jumlah_awal' => 60, 'jumlah_sisa' => 60],
                ],
            ],
            [
                'kategori_id' => $katKeras,
                'nama' => 'Asam Mefenamat 500 mg',
                'asset_slug' => 'asam-mefenamat-500mg',
                'deskripsi' => 'Obat pereda nyeri golongan OAINS untuk mengatasi sakit gigi berat, nyeri haid, nyeri otot, dan nyeri pasca tindakan. Wajib resep dokter.',
                'harga' => 10000.00,
                'jenis' => 'keras',
                'stok_minimum' => 20,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'AMF-2027-07', 'expired_date' => '2027-09-20', 'jumlah_awal' => 80, 'jumlah_sisa' => 80],
                ],
            ],
            [
                'kategori_id' => $katKeras,
                'nama' => 'Amlodipine 5 mg',
                'asset_slug' => 'amlodipine-5mg',
                'deskripsi' => 'Obat antihipertensi golongan penghambat kanal kalsium untuk menurunkan tekanan darah tinggi dan menjaga kesehatan jantung. Wajib resep dokter.',
                'harga' => 12000.00,
                'jenis' => 'keras',
                'stok_minimum' => 15,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'AML-2027-11', 'expired_date' => '2027-11-25', 'jumlah_awal' => 60, 'jumlah_sisa' => 60],
                ],
            ],
            [
                'kategori_id' => $katKeras,
                'nama' => 'Loratadine 10 mg',
                'asset_slug' => 'loratadine-10mg',
                'deskripsi' => 'Antihistamin generasi kedua yang tidak menyebabkan kantuk untuk meredakan gejala alergi seperti bersin, hidung berair, gatal, dan biduran. Wajib resep dokter.',
                'harga' => 14000.00,
                'jenis' => 'keras',
                'stok_minimum' => 15,
                'is_active' => true,
                'batches' => [
                    ['batch_number' => 'LRT-2027-10', 'expired_date' => '2027-10-30', 'jumlah_awal' => 60, 'jumlah_sisa' => 60],
                ],
            ],
        ];

        $fotoSyncedCount = 0;

        foreach ($daftarObat as $item) {
            $batches = $item['batches'];
            $assetSlug = $item['asset_slug'] ?? null;
            unset($item['batches'], $item['asset_slug']);

            $seededFoto = $this->syncSeededImage($assetSlug);
            if ($seededFoto !== null) {
                $item['foto'] = $seededFoto;
                $fotoSyncedCount++;
            }

            $obat = Obat::firstOrCreate(
                ['nama' => $item['nama']],
                $item
            );

            // Isi foto pada obat lama jika kosong atau file lama di disk sudah tidak ada (broken path),
            // tanpa menimpa foto upload manual staf yang masih aktif tersedia.
            if ($seededFoto !== null) {
                $currentFoto = (string) ($obat->foto ?? '');
                $currentDiskPath = str_starts_with($currentFoto, 'storage/')
                    ? substr($currentFoto, strlen('storage/'))
                    : '';
                $currentFileExists = $currentDiskPath !== '' && Storage::disk('public')->exists($currentDiskPath);

                if ($currentFoto === '' || ! $currentFileExists) {
                    $obat->foto = $seededFoto;
                    $obat->save();
                }
            }

            foreach ($batches as $batchData) {
                Batch::firstOrCreate(
                    [
                        'obat_id' => $obat->id,
                        'batch_number' => $batchData['batch_number'],
                    ],
                    $batchData
                );
            }
        }

        $totalObat = count($daftarObat);
        $this->command?->info(
            "Data obat selesai di-seed ({$totalObat} produk, {$fotoSyncedCount} gambar terhubung). Jalankan \"php artisan obat:sync-embeddings --only-missing\" untuk menyinkronkan vector embedding."
        );
    }
}
