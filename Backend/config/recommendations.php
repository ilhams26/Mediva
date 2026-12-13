<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Time-Decay Popularity & Interaction Window
    |--------------------------------------------------------------------------
    | Formula: W(d) = 2^(-d / H), dengan d = umur aktivitas (hari) dan H = half-life (hari).
    | Aktivitas di luar popularity_window_days tidak diperhitungkan dalam skor popularity.
    */
    'popularity_window_days' => (int) env('RECOMMENDATION_POPULARITY_WINDOW_DAYS', 90),
    'half_life_days' => (float) env('RECOMMENDATION_HALF_LIFE_DAYS', 30),

    /*
    |--------------------------------------------------------------------------
    | Bobot Interaksi & Pembelian
    |--------------------------------------------------------------------------
    */
    'interaction_weights' => [
        'view' => 1.0,
        'add_to_cart' => 3.0,
        'purchase' => 5.0,
    ],

    /*
    |--------------------------------------------------------------------------
    | Bobot Sinyal Hybrid Ranking
    |--------------------------------------------------------------------------
    */
    'weights' => [
        'vector' => 5.0,
        'co_purchase' => 3.0,
        'category' => 2.0,
        'popularity' => 1.0,
        'interaction_boost_multiplier' => 0.25,
        'interaction_boost_cap' => 1.5,
    ],

    /*
    |--------------------------------------------------------------------------
    | Batas Candidate Pool (Fase 6)
    |--------------------------------------------------------------------------
    */
    'candidate_pool' => [
        'enabled_threshold' => (int) env('RECOMMENDATION_CANDIDATE_POOL_THRESHOLD', 60),
        'semantic_limit' => (int) env('RECOMMENDATION_SEMANTIC_CANDIDATES', 40),
        'co_purchase_limit' => (int) env('RECOMMENDATION_COPURCHASE_CANDIDATES', 40),
        'category_limit' => (int) env('RECOMMENDATION_CATEGORY_CANDIDATES', 40),
        'popularity_limit' => (int) env('RECOMMENDATION_POPULARITY_CANDIDATES', 40),
        'interaction_limit' => (int) env('RECOMMENDATION_INTERACTION_CANDIDATES', 30),
    ],
];
