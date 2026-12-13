<?php

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

beforeEach(function () {
    Cache::flush();

    Route::post('/api/_tes-ganda', fn () => response()->json(['ok' => true]))
        ->middleware('cegah.ganda:3');
});

it('menolak request identik yang masuk berturut-turut', function () {
    $this->postJson('/api/_tes-ganda', ['a' => 1])->assertOk();

    $this->postJson('/api/_tes-ganda', ['a' => 1])
        ->assertStatus(409)
        ->assertJson(['error_code' => 'DUPLICATE_REQUEST']);
});

it('mengizinkan request dengan isi berbeda', function () {
    $this->postJson('/api/_tes-ganda', ['a' => 1])->assertOk();
    $this->postJson('/api/_tes-ganda', ['a' => 2])->assertOk();
});

it('tidak memblokir request GET', function () {
    Route::get('/api/_tes-get', fn () => response()->json(['ok' => true]))
        ->middleware('cegah.ganda:3');

    $this->getJson('/api/_tes-get')->assertOk();
    $this->getJson('/api/_tes-get')->assertOk();
});