<?php

return [
    'timezone' => 'Asia/Jakarta',

    'hadiah_harian' => [
        ['hari' => 1, 'poin' => 10],
        ['hari' => 2, 'poin' => 15],
        ['hari' => 3, 'poin' => 20],
        ['hari' => 4, 'poin' => 25],
        ['hari' => 5, 'poin' => 30],
        ['hari' => 6, 'poin' => 40],
        ['hari' => 7, 'poin' => 100, 'keterangan' => 'Gratis Ngebelanjain', 'bonus' => true],
    ],

    'hadiah_ulasan' => 30,

    // Kode voucher (gratis ongkir) yang diberikan di hari ke-7. Kosong = hanya poin.
    'voucher_bonus_hari_7' => env('POIN_VOUCHER_BONUS_CODE'),
];