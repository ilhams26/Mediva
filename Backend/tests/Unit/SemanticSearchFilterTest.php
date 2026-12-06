<?php

namespace Tests\Unit;

use App\Services\SemanticSearchService;
use Tests\TestCase;

class SemanticSearchFilterTest extends TestCase
{
    public function test_headache_query_keeps_relevant_analgesics_and_rejects_dummy_noise(): void
    {
        $service = new SemanticSearchService();

        // Distribusi skor aktual query "obat sakit kepala" terhadap 16 produk katalog
        $scores = [
            1  => 0.7364, // Paracetamol 500 mg
            2  => 0.6869, // Ibuprofen 400 mg
            10 => 0.6813, // Tolak Angin Cair Herbal
            5  => 0.6697, // Antasida Doen
            16 => 0.6688, // test ajja (dummy)
            4  => 0.6688, // Cetirizine 10 mg
            14 => 0.6681, // CTM 4 mg
            13 => 0.6593, // Oralit Sachet
            11 => 0.6492, // Omeprazole 20 mg
            3  => 0.6481, // Amoxicillin 500 mg
            15 => 0.6466, // Dexamethasone 0.5 mg
            7  => 0.6462, // Vitamin C 500 mg
            12 => 0.6381, // Salbutamol 2 mg
            8  => 0.6342, // Vitamin D3 1000 IU
            9  => 0.6298, // Curcuma Plus
            6  => 0.6177, // Betadine
        ];

        $result = $service->filterRelevantScores($scores);

        $this->assertSame([1, 2], array_keys($result));
        $this->assertArrayNotHasKey(16, $result);
    }

    public function test_maag_query_keeps_stomach_medicines_and_rejects_unrelated_items(): void
    {
        $service = new SemanticSearchService();

        $scores = [
            5  => 0.7503, // Antasida Doen
            11 => 0.7201, // Omeprazole 20 mg
            10 => 0.6968, // Tolak Angin Cair Herbal
            1  => 0.6666, // Paracetamol
            9  => 0.6596, // Curcuma Plus
            13 => 0.6593, // Oralit
            2  => 0.6514, // Ibuprofen
            16 => 0.6501, // test ajja (dummy)
            8  => 0.6488, // Vitamin D3
            14 => 0.6485, // CTM
            4  => 0.6426, // Cetirizine
            7  => 0.6415, // Vitamin C
            3  => 0.6389, // Amoxicillin
            15 => 0.6358, // Dexamethasone
            6  => 0.6317, // Betadine
            12 => 0.6291, // Salbutamol
        ];

        $result = $service->filterRelevantScores($scores);

        $this->assertSame([5, 11, 10], array_keys($result));
        $this->assertArrayNotHasKey(16, $result);
    }

    public function test_low_confidence_or_flat_noise_distribution_returns_empty(): void
    {
        $service = new SemanticSearchService();

        // Semua skor di bawah ambang minimum (mis. query "luka")
        $lowScores = [
            16 => 0.5793,
            6  => 0.5533,
            4  => 0.5383,
            9  => 0.5321,
        ];
        $this->assertSame([], $service->filterRelevantScores($lowScores));

        // Distribusi datar tanpa kandidat yang menonjol
        $flatNoise = [
            1 => 0.660,
            2 => 0.659,
            3 => 0.658,
            4 => 0.657,
            5 => 0.656,
        ];
        $this->assertSame([], $service->filterRelevantScores($flatNoise));
    }

    public function test_allergy_and_fever_queries_exclude_dummy_item(): void
    {
        $service = new SemanticSearchService();

        $feverScores = [
            1  => 0.6895, // Paracetamol
            2  => 0.6645, // Ibuprofen
            13 => 0.6432, // Oralit
            16 => 0.6409, // test ajja
            15 => 0.6390, // Dexamethasone
            10 => 0.6267, // Tolak Angin
            14 => 0.6254, // CTM
            8  => 0.6163, // Vitamin D3
            9  => 0.6157, // Curcuma Plus
            4  => 0.6122, // Cetirizine
            7  => 0.6117, // Vitamin C
            11 => 0.6091, // Omeprazole
            12 => 0.6051, // Salbutamol
            5  => 0.6005, // Antasida
            3  => 0.5939, // Amoxicillin
            6  => 0.5863, // Betadine
        ];
        $this->assertSame([1, 2], array_keys($service->filterRelevantScores($feverScores)));

        $allergyScores = [
            14 => 0.6879, // CTM
            4  => 0.6758, // Cetirizine
            15 => 0.6595, // Dexamethasone
            16 => 0.6295, // test ajja
            12 => 0.6274, // Salbutamol
            1  => 0.6125, // Paracetamol
            9  => 0.6102, // Curcuma Plus
            10 => 0.6082, // Tolak Angin
            11 => 0.6060, // Omeprazole
            3  => 0.6059, // Amoxicillin
            5  => 0.5995, // Antasida
            7  => 0.5988, // Vitamin C
            8  => 0.5960, // Vitamin D3
            2  => 0.5908, // Ibuprofen
            13 => 0.5876, // Oralit
            6  => 0.5777, // Betadine
        ];
        $this->assertSame([14, 4, 15], array_keys($service->filterRelevantScores($allergyScores)));
    }
}
