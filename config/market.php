<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Jangkauan layanan pasar
    |--------------------------------------------------------------------------
    | Customer hanya dilayani pasar yang jarak TEMPUH (rute jalan) dari
    | alamatnya tidak lebih dari max_route_km. Bukan jarak garis lurus.
    |
    | candidate_limit: berapa pasar terdekat (garis lurus) yang dikirim ke Mapbox.
    | Jarak jalan selalu >= garis lurus, jadi pasar yang garis lurusnya sudah
    | melewati batas langsung dibuang tanpa memanggil Mapbox.
    */

    'max_route_km' => (float) env('MARKET_MAX_ROUTE_KM', 7),

    'candidate_limit' => (int) env('MARKET_CANDIDATE_LIMIT', 8),

    'cache_minutes' => (int) env('MARKET_LOCATOR_CACHE_MINUTES', 360),

];