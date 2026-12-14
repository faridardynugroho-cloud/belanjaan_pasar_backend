# Dokumentasi API Customer — BelanjaanPasar

> **Base URL**: `/api`
> **Auth**: Laravel Sanctum — sertakan header `Authorization: Bearer {token}` pada setiap request yang memerlukan autentikasi.
> **Content-Type**: `application/json`
> **Format response error**: `{"error_code": "...", "message": "..."}` (error validasi Laravel memakai format `{"message": "...", "errors": {...}}`)

---

## Daftar Isi

1. [Alur Lengkap Customer](#1-alur-lengkap-customer)
2. [Cek Jangkauan Lokasi](#2-cek-jangkauan-lokasi)
3. [Registrasi & Verifikasi OTP](#3-registrasi--verifikasi-otp)
4. [Login, Google, Profil & Logout](#4-login-google-profil--logout)
5. [Lupa & Reset Password](#5-lupa--reset-password)
6. [Alamat](#6-alamat)
7. [Katalog](#7-katalog)
8. [Favorit](#8-favorit)
9. [Poin & Klaim Harian](#9-poin--klaim-harian)
10. [Voucher](#10-voucher)
11. [Proteksi Request](#11-proteksi-request)
12. [Referensi Error Code](#12-referensi-error-code)

---

## 1. Alur Lengkap Customer

```
[Cek Lokasi (opsional)] → [Register] → [Email OTP] → [Verify OTP → dapat token]
                                                              ↓
                      [Tambah Alamat (pasar & jarak ditentukan backend)]
                                                              ↓
                          [Katalog / Favorit / Poin / Voucher]
```

Jalur lain: **Login** (email/nomor HP + password) atau **Login Google** langsung menghasilkan token tanpa OTP.

### Ringkasan Endpoint

| Method | Endpoint | Auth | Keterangan |
|---|---|---|---|
| POST | `/api/location/check` | ❌ | Cek apakah titik dilayani pasar |
| POST | `/api/customer/register` | ❌ | Daftar + kirim OTP ke email |
| POST | `/api/customer/otp/verify` | ❌ | Verifikasi OTP, dapat token |
| POST | `/api/customer/otp/resend` | ❌ | Kirim ulang OTP |
| POST | `/api/customer/login` | ❌ | Login email/nomor HP |
| POST | `/api/customer/google` | ❌ | Login/daftar lewat Google |
| POST | `/api/customer/password/forgot` | ❌ | Kirim kode pemulihan |
| POST | `/api/customer/password/check` | ❌ | Cek kode pemulihan |
| POST | `/api/customer/password/reset` | ❌ | Ganti password |
| GET | `/api/customer/me` | ✅ | Profil customer |
| POST | `/api/customer/logout` | ✅ | Cabut token aktif |
| GET | `/api/customer/addresses` | ✅ | Daftar alamat |
| POST | `/api/customer/addresses` | ✅ | Tambah alamat |
| GET | `/api/customer/addresses/{address}` | ✅ | Detail alamat |
| PUT | `/api/customer/addresses/{address}` | ✅ | Ubah alamat |
| DELETE | `/api/customer/addresses/{address}` | ✅ | Hapus alamat |
| PATCH | `/api/customer/addresses/{address}/default` | ✅ | Jadikan alamat utama |
| GET | `/api/customer/catalog/banners` | ✅ | Banner |
| GET | `/api/customer/catalog/categories` | ✅ | Kategori |
| GET | `/api/customer/catalog/products` | ✅ | Daftar produk |
| GET | `/api/customer/catalog/products/{marketProduct}` | ✅ | Detail produk |
| GET | `/api/customer/favorites` | ✅ | Daftar favorit |
| PUT | `/api/customer/favorites/{product}` | ✅ | Tambah favorit |
| DELETE | `/api/customer/favorites/{product}` | ✅ | Hapus favorit |
| GET | `/api/customer/points` | ✅ | Saldo & status klaim harian |
| GET | `/api/customer/points/history` | ✅ | Riwayat poin |
| POST | `/api/customer/points/claim` | ✅ | Klaim hadiah harian |
| GET | `/api/customer/vouchers` | ✅ | Katalog tukar poin |
| GET | `/api/customer/vouchers/mine` | ✅ | Voucher saya |
| POST | `/api/customer/vouchers/{voucher}/redeem` | ✅ | Tukar poin dengan voucher |

> ℹ️ Semua endpoint ber-auth otomatis melewati middleware `customer`. Token milik driver/admin ditolak dengan `403 UNAUTHORIZED_ROLE`.

---

## 2. Cek Jangkauan Lokasi

### `POST /api/location/check`

Tidak perlu login. Dipakai sebelum customer mendaftar untuk memastikan titiknya dilayani minimal satu pasar. Pasar dihitung dari **jarak tempuh (rute jalan)**, maksimal **7 km** (`MARKET_MAX_ROUTE_KM`). Jika Mapbox tidak tersedia, sistem memakai jarak garis lurus sebagai cadangan.

Rate limit: **30 request/menit**.

**Request Body:**

| Field | Tipe | Wajib | Validasi |
|---|---|---|---|
| `latitude` | numeric | ✅ | -90 s/d 90 |
| `longitude` | numeric | ✅ | -180 s/d 180 |

**Response `200 OK`:**

```json
{
  "serviceable": true,
  "max_distance_km": 7,
  "method": "route",
  "requires_choice": false,
  "auto_selected_market_id": 1,
  "markets": [
    {
      "market_id": 1,
      "name": "Pasar Minggu",
      "address": "Jl. Pasar Minggu Raya No. 1",
      "latitude": -6.2,
      "longitude": 106.8,
      "distance_km": 2.35,
      "duration_min": 9
    }
  ]
}
```

| Field | Keterangan |
|---|---|
| `serviceable` | `false` jika `markets` kosong (di luar jangkauan) |
| `method` | `route` (jarak jalan) atau `straight_line` (cadangan, `duration_min` = `null`) |
| `requires_choice` | `true` jika ada **lebih dari 1** pasar, customer harus memilih |
| `auto_selected_market_id` | Terisi hanya jika tepat 1 pasar |

---

## 3. Registrasi & Verifikasi OTP

Akun dibuat dengan `email_verified_at = NULL`. Kode OTP **6 digit** dikirim ke email.

| Aturan OTP | Nilai |
|---|---|
| Panjang kode | 6 digit |
| Masa berlaku | 10 menit (`expires_in` = 600 detik) |
| Jeda kirim ulang | 60 detik (`resend_in`) |
| Maks salah input | 5 kali, setelah itu kode hangus |

### `POST /api/customer/register`

Rate limit: **10 request/menit**.

**Request Body:**

| Field | Tipe | Wajib | Validasi |
|---|---|---|---|
| `name` | string | ✅ | Maks 255 karakter |
| `email` | string | ✅ | Format email, maks 255, otomatis di-lowercase & di-trim |
| `password` | string | ✅ | Min 8 karakter |
| `phone` | string | ✅ | Maks 20 karakter |

> ℹ️ `email` dan `phone` dianggap terpakai hanya jika milik akun **yang sudah terverifikasi** atau milik akun non-customer. Customer yang belum menyelesaikan OTP **boleh mendaftar ulang** dengan email yang sama; data akun lamanya ditimpa.

**Response `201 Created`:**

```json
{
  "message": "Kode verifikasi dikirim ke email.",
  "email": "budi@example.com",
  "expires_in": 600,
  "resend_in": 60
}
```

**Error `422`** jika email/telepon sudah dipakai:
```json
{
  "message": "The email has already been taken.",
  "errors": { "email": ["The email has already been taken."] }
}
```

---

### `POST /api/customer/otp/verify`

Menandai email terverifikasi dan **langsung mengembalikan token**.

Rate limit: **10 request/menit**.

**Request Body:**

| Field | Tipe | Wajib | Validasi |
|---|---|---|---|
| `email` | string | ✅ | Format email |
| `code` | string | ✅ | Tepat 6 digit |
| `device_name` | string | ❌ | Maks 255 (default: `customer-app`) |

**Response `200 OK`:**

```json
{
  "message": "Email terverifikasi.",
  "token": "1|AbCdEfGhIjKlMnOpQrStUvWxYz...",
  "user": {
    "user_id": 7,
    "name": "Budi Santoso",
    "email": "budi@example.com",
    "phone": "081234567890",
    "gender": null,
    "birth_date": null,
    "email_verified": true
  }
}
```

**Error `422`** jika kode salah atau kedaluwarsa:
```json
{
  "message": "Kode OTP salah atau sudah kedaluwarsa.",
  "errors": { "code": ["Kode OTP salah atau sudah kedaluwarsa."] }
}
```

---

### `POST /api/customer/otp/resend`

Kirim ulang OTP. Respons **sama untuk email apa pun** (agar akun tidak bisa ditebak).

Rate limit: **10 request/menit**.

**Request Body:** `{ "email": "budi@example.com" }`

**Response `200 OK`:**

```json
{
  "message": "Jika email terdaftar dan belum terverifikasi, kode baru dikirim.",
  "resend_in": 60
}
```

**Error `429`** jika masih dalam jeda 60 detik:
```json
{
  "message": "Tunggu sebentar sebelum meminta kode lagi.",
  "resend_in": 60
}
```

---

## 4. Login, Google, Profil & Logout

### `POST /api/customer/login`

Login dengan **email atau nomor HP**. Jika `identifier` mengandung `@`, dicocokkan ke `email` (di-lowercase); selain itu dicocokkan ke `phone`.

Rate limit: **10 request/menit**.

**Request Body:**

```json
{
  "identifier": "budi@example.com",
  "password": "password123",
  "device_name": "customer-app-android"
}
```

| Field | Tipe | Wajib | Validasi |
|---|---|---|---|
| `identifier` | string | ✅ | Email atau nomor HP, maks 255 |
| `password` | string | ✅ | — |
| `device_name` | string | ❌ | Maks 255 (default: `customer-app`) |

**Response `200 OK`:**

```json
{
  "message": "Login berhasil.",
  "token": "2|AbCdEfGhIjKlMnOpQrStUvWxYz...",
  "user": { "user_id": 7, "name": "Budi Santoso", "email": "budi@example.com", "phone": "081234567890", "gender": null, "birth_date": null, "email_verified": true }
}
```

**Error `422`** jika kredensial salah:
```json
{
  "message": "Email/nomor telepon atau kata sandi salah.",
  "errors": { "identifier": ["Email/nomor telepon atau kata sandi salah."] }
}
```

**Error `403`** jika email belum diverifikasi (arahkan app ke layar OTP):
```json
{
  "error_code": "EMAIL_NOT_VERIFIED",
  "message": "Email belum diverifikasi.",
  "email": "budi@example.com"
}
```

---

### `POST /api/customer/google`

Masuk atau daftar lewat Google. Akun dibuat jika belum ada, email otomatis terverifikasi.

Rate limit: **10 request/menit**.

**Request Body:**

| Field | Tipe | Wajib | Keterangan |
|---|---|---|---|
| `id_token` | string | ✅ | ID token dari Google Sign-In |
| `mode` | string | ❌ | `login` atau `register` |
| `device_name` | string | ❌ | Maks 255 |

**Response `200 OK`:**

```json
{
  "message": "Login berhasil.",
  "token": "3|AbCdEfGhIjKlMnOpQrStUvWxYz...",
  "user": { "user_id": 8, "name": "Siti", "email": "siti@gmail.com", "phone": null, "gender": null, "birth_date": null, "email_verified": true },
  "is_new": true
}
```

`is_new = true` jika akun baru dibuat pada request ini.

**Error `409`** jika `mode = register` tetapi akun Google sudah terdaftar:
```json
{
  "error_code": "ACCOUNT_EXISTS",
  "message": "Akun Google ini sudah terdaftar. Silakan masuk."
}
```

**Error `422`** jika token tidak valid, atau email dipakai akun non-customer / terhubung ke Google ID lain:
```json
{
  "message": "Akun Google tidak dapat diverifikasi. Coba lagi.",
  "errors": { "id_token": ["Akun Google tidak dapat diverifikasi. Coba lagi."] }
}
```

> ⚠️ Akun daftar-manual yang belum terverifikasi lalu login via Google dengan email yang sama: **password lamanya dibuang** (diganti acak). Akun Google yang baru dibuat juga memakai password acak; customer bisa membuat password sendiri lewat alur *Lupa Password*.

---

### `GET /api/customer/me`

**Header**: `Authorization: Bearer {token}`

**Response `200 OK`:**

```json
{
  "user": {
    "user_id": 7,
    "name": "Budi Santoso",
    "email": "budi@example.com",
    "phone": "081234567890",
    "gender": null,
    "birth_date": null,
    "email_verified": true
  }
}
```

---

### `POST /api/customer/logout`

Mencabut **token yang sedang dipakai** saja (perangkat lain tetap login).

**Response `200 OK`:**

```json
{
  "message": "Berhasil keluar."
}
```

---

## 5. Lupa & Reset Password

Alur tiga langkah: **kirim kode → cek kode → ganti password**. Aturan kode sama dengan OTP registrasi (6 digit, 10 menit, jeda kirim ulang 60 detik, maks 5 kali salah). Hanya akun customer yang **sudah terverifikasi** yang bisa memakai alur ini.

```
[forgot] → email berisi kode → [check] (kode tetap berlaku) → [reset] (kode dihabiskan)
```

### `POST /api/customer/password/forgot`

Rate limit: **5 request/menit**. Respons **sama untuk email apa pun**.

**Request Body:** `{ "email": "budi@example.com" }`

**Response `200 OK`:**

```json
{
  "message": "Jika email terdaftar, kode pemulihan dikirim.",
  "expires_in": 600,
  "resend_in": 60
}
```

---

### `POST /api/customer/password/check`

Hanya memeriksa kode (**tidak** mengganti password dan **tidak** menghabiskan kode), supaya app bisa lanjut ke layar password baru.

Rate limit: **10 request/menit**.

**Request Body:**

```json
{ "email": "budi@example.com", "code": "123456" }
```

**Response `200 OK`:**

```json
{ "message": "Kode benar." }
```

**Error `422`:**
```json
{
  "message": "Kode salah atau sudah kedaluwarsa.",
  "errors": { "code": ["Kode salah atau sudah kedaluwarsa."] }
}
```

---

### `POST /api/customer/password/reset`

Rate limit: **10 request/menit**.

**Request Body:**

| Field | Tipe | Wajib | Validasi |
|---|---|---|---|
| `email` | string | ✅ | Format email |
| `code` | string | ✅ | Tepat 6 digit |
| `password` | string | ✅ | Min 8 karakter |

**Response `200 OK`:**

```json
{ "message": "Kata sandi berhasil diubah. Silakan masuk." }
```

> ⚠️ Setelah reset, **semua token lama dihapus** — customer harus login ulang di semua perangkat.

---

## 6. Alamat

> Semua endpoint di bagian ini memerlukan `Authorization: Bearer {token}` customer. Alamat milik customer lain diperlakukan seperti tidak ada (`404 ADDRESS_NOT_FOUND`).

### Aturan Alamat

- Alamat **pertama** otomatis menjadi alamat utama (`is_default = true`).
- **Pasar (`market_id`) dan jarak (`distance_km`) ditentukan backend** dari koordinat, bukan dikirim aplikasi. Aplikasi hanya mengirim `market_id` bila ada lebih dari satu pasar yang melayani titik itu.
- Jangkauan maksimal **7 km** jarak tempuh. Alamat di luar jangkauan **tidak bisa disimpan**.
- `full_address` **tidak diterima** dari aplikasi; backend menyusunnya dari `street_address, kelurahan, kecamatan, city + postal_code`. `landmark` tidak ikut (catatan untuk kurir).
- Menghapus alamat utama → alamat tertua yang tersisa otomatis menjadi alamat utama.

### `GET /api/customer/addresses`

**Response `200 OK`:**

```json
{
  "data": [
    {
      "address_id": 3,
      "label": "Rumah",
      "recipient_name": "Budi Santoso",
      "recipient_phone": "081234567890",
      "street_address": "Jl. Melati No. 14 RT 04/RW 02",
      "kelurahan": "Petukangan Utara",
      "kecamatan": "Pesanggrahan",
      "city": "Jakarta Selatan",
      "postal_code": "12260",
      "landmark": "Pagar hijau dekat warung",
      "full_address": "Jl. Melati No. 14 RT 04/RW 02, Petukangan Utara, Pesanggrahan, Jakarta Selatan 12260",
      "latitude": -6.2100000,
      "longitude": 106.8100000,
      "market_id": 1,
      "market_name": "Pasar Minggu",
      "distance_km": 2.35,
      "is_default": true
    }
  ]
}
```

---

### `POST /api/customer/addresses`

Menambah alamat. **Response `201 Created`** berisi satu objek alamat (bentuk sama seperti item di atas, dibungkus `data`).

### `PUT /api/customer/addresses/{address}`

Mengubah alamat. **Selalu kirim data lengkap** (validasi sama dengan tambah). Pasar dihitung ulang hanya jika titik berubah, pasar diganti, atau alamat lama belum punya pasar. **Response `200 OK`** berisi objek alamat.

**Request Body (POST & PUT):**

| Field | Tipe | Wajib | Validasi |
|---|---|---|---|
| `label` | string | ✅ | Maks 50 (mis. `Rumah`, `Kantor`) |
| `recipient_name` | string | ✅ | Maks 255 |
| `recipient_phone` | string | ✅ | Regex `^(\+62\|62\|0)8[0-9]{8,12}$`, maks 20. Contoh: `081234567890` |
| `street_address` | string | ✅ | Maks 500 |
| `kelurahan` | string | ✅ | Maks 100 |
| `kecamatan` | string | ✅ | Maks 100 |
| `city` | string | ✅ | Maks 100 (kota/kabupaten) |
| `postal_code` | string | ❌ | Maks 10 |
| `landmark` | string | ❌ | Maks 255 |
| `latitude` | numeric | ✅ | -90 s/d 90 |
| `longitude` | numeric | ✅ | -180 s/d 180 |
| `market_id` | integer | ❌ | Harus ada di tabel `markets`; wajib dikirim jika backend meminta pilihan pasar |
| `is_default` | boolean | ❌ | `true` menjadikan alamat ini utama |

**Error `404`** di luar jangkauan:
```json
{
  "error_code": "OUT_OF_COVERAGE",
  "message": "Belum ada pasar aktif yang bisa melayani lokasi ini."
}
```

**Error `422`** jika ada lebih dari satu pasar dan `market_id` belum dikirim (`markets` berisi pilihan):
```json
{
  "error_code": "MARKET_CHOICE_REQUIRED",
  "message": "Ada lebih dari satu pasar di sekitar lokasi ini, pilih salah satu.",
  "markets": [
    { "market_id": 1, "name": "Pasar Minggu", "address": "Jl. Pasar Minggu Raya No. 1", "latitude": -6.2, "longitude": 106.8, "distance_km": 2.35, "duration_min": 9 },
    { "market_id": 2, "name": "Pasar Jatinegara", "address": "Jl. Raya Jatinegara", "latitude": -6.21, "longitude": 106.87, "distance_km": 4.8, "duration_min": 17 }
  ]
}
```

**Error `422`** jika `market_id` yang dikirim tidak melayani titik itu: `error_code: MARKET_NOT_AVAILABLE` (body juga memuat `markets` yang valid).

---

### `GET /api/customer/addresses/{address}`

**Response `200 OK`:** satu objek alamat (dibungkus `data`). **Error `404`** `ADDRESS_NOT_FOUND` jika bukan milik customer.

### `DELETE /api/customer/addresses/{address}`

**Response `200 OK`:**

```json
{ "message": "Alamat dihapus." }
```

### `PATCH /api/customer/addresses/{address}/default`

Menjadikan alamat sebagai alamat utama (alamat lain otomatis `is_default = false`). **Response `200 OK`:** objek alamat.

**Error `404`:**
```json
{
  "error_code": "ADDRESS_NOT_FOUND",
  "message": "Alamat tidak ditemukan."
}
```

---

## 7. Katalog

> Endpoint katalog berada di bawah `/api/customer/catalog` dan **memerlukan login customer**.
> Pasar ditentukan oleh `CatalogMarketResolver`: otomatis jika hanya satu pasar yang melayani koordinat, atau customer memilih jika lebih dari satu (aturan error sama seperti alamat: `OUT_OF_COVERAGE`, `MARKET_CHOICE_REQUIRED`, `MARKET_NOT_AVAILABLE`).

### `GET /api/customer/catalog/banners`

**Query Params:**

| Param | Keterangan |
|---|---|
| `market_id` | (opsional) dipakai untuk memetakan banner produk ke `market_product_id` milik pasar customer |

**Response `200 OK`:**

```json
{
  "data": [
    {
      "banner_id": 1,
      "title": "Diskon Sayur Segar",
      "image_url": "/storage/banners/xxxx.png",
      "target_type": "category",
      "target_value": "3"
    }
  ]
}
```

| `target_type` | Arti `target_value` |
|---|---|
| `product` | `market_product_id` (pasar customer) |
| `category` | `category_id` |
| `url` | URL tujuan |
| `none` | `null`, banner hanya informasi |

> ℹ️ Banner `product` yang tidak tersedia di `market_id` terkirim otomatis turun menjadi `none`.

---

### `GET /api/customer/catalog/categories`

**Query Params:**

| Param | Keterangan |
|---|---|
| `latitude`, `longitude` | (opsional, harus berpasangan) jika dikirim, hanya kategori yang punya produk tersedia di pasar terpilih |
| `market_id` | (opsional) wajib bersama `latitude` & `longitude` |

**Response `200 OK`** tanpa koordinat:

```json
{
  "data": [
    { "category_id": 1, "name": "Sayur", "description": "Sayuran segar" }
  ]
}
```

**Response `200 OK`** dengan koordinat (ada `products_count` dan `market`):

```json
{
  "data": [
    { "category_id": 1, "name": "Sayur", "description": "Sayuran segar", "products_count": 24 }
  ],
  "market": { "market_id": 1, "name": "Pasar Minggu", "distance_km": 2.35, "duration_min": 9 }
}
```

---

### `GET /api/customer/catalog/products`

Daftar produk yang **tersedia** (`is_available` dan `stock > 0`) di pasar terpilih. Paginated.

**Query Params:**

| Param | Tipe | Wajib | Validasi |
|---|---|---|---|
| `latitude` | numeric | ✅ | -90 s/d 90 |
| `longitude` | numeric | ✅ | -180 s/d 180 |
| `market_id` | integer | ❌ | Pilihan pasar bila ada lebih dari satu |
| `category_id` | integer | ❌ | Harus ada di tabel `categories` |
| `search` | string | ❌ | Maks 100, pencarian nama produk (`LIKE`) |
| `per_page` | integer | ❌ | 1–50 (default: 15) |
| `page` | integer | ❌ | Nomor halaman |

**Response `200 OK`:**

```json
{
  "data": [
    {
      "market_product_id": 12,
      "product_id": 5,
      "name": "Bayam Hijau",
      "unit": "ikat",
      "weight_grams": 250,
      "image_url": "/storage/products/xxxx.png",
      "category": { "category_id": 1, "name": "Sayur" },
      "market": { "market_id": 1, "name": "Pasar Minggu" },
      "final_price": 4500,
      "original_price": 5000,
      "discount_amount": 500,
      "discount_percent": 10,
      "rating_avg": 4.7,
      "rating_count": 32,
      "stock": 40
    }
  ],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "last_page": 3, "per_page": 15, "total": 42 },
  "market": { "market_id": 1, "name": "Pasar Minggu", "distance_km": 2.35, "duration_min": 9 }
}
```

> ℹ️ `original_price` dan `discount_percent` bernilai `null` jika produk tidak sedang diskon. `final_price` sudah dikurangi diskon aktif.

---

### `GET /api/customer/catalog/products/{marketProduct}`

Detail satu produk (`{marketProduct}` = `market_product_id`). Bentuk response sama seperti item di atas, dibungkus `data`, **ditambah**:

| Field tambahan | Keterangan |
|---|---|
| `description` | Deskripsi produk |
| `discount_ends_at` | Waktu diskon berakhir (ISO 8601), `null` bila tidak ada diskon |

**Error `404`** jika produk tidak tersedia, pasar nonaktif, atau kategori nonaktif.

---

## 8. Favorit

Favorit disimpan per **produk** (`product_id`, bukan `market_product_id`). Operasi `PUT` dan `DELETE` bersifat **idempoten** dan dikecualikan dari proteksi request ganda, sehingga toggle cepat tidak kena `409`.

### `GET /api/customer/favorites`

Daftar `product_id` favorit, terbaru lebih dulu.

**Response `200 OK`:**

```json
{
  "data": [5, 12, 3]
}
```

---

### `PUT /api/customer/favorites/{product}`

Menambah produk ke favorit. Aman dipanggil berulang.

**Response `200 OK`:**

```json
{
  "message": "Ditambahkan ke favorit.",
  "product_id": 5
}
```

**Error `404`:**
```json
{
  "error_code": "PRODUCT_NOT_FOUND",
  "message": "Produk tidak ditemukan."
}
```

---

### `DELETE /api/customer/favorites/{product}`

**Response `200 OK`:**

```json
{
  "message": "Dihapus dari favorit.",
  "product_id": 5
}
```

---

## 9. Poin & Klaim Harian

Zona waktu klaim: **Asia/Jakarta (WIB)**. Siklus klaim **7 hari** berulang sejak klaim pertama customer.

| Hari | Poin | Keterangan |
|---|---|---|
| 1 | 10 | |
| 2 | 15 | |
| 3 | 20 | |
| 4 | 25 | |
| 5 | 30 | |
| 6 | 40 | |
| 7 | 100 | Bonus "Gratis Ngebelanjain" (+ voucher bonus bila `POIN_VOUCHER_BONUS_CODE` diisi) |

Hadiah ulasan produk: **30 poin** per ulasan (satu kali per ulasan).

### `GET /api/customer/points`

**Response `200 OK`:**

```json
{
  "data": {
    "total_points": 85,
    "today_day": 4,
    "tomorrow_day": 5,
    "phase": "bisa",
    "claimed_days": 3,
    "last_claim_date": "2026-12-13",
    "next_claim_in_minutes": null,
    "days": [
      { "day": 1, "points": 10,  "note": null, "bonus": false, "date": "2026-12-11", "status": "terklaim" },
      { "day": 2, "points": 15,  "note": null, "bonus": false, "date": "2026-12-12", "status": "terklaim" },
      { "day": 3, "points": 20,  "note": null, "bonus": false, "date": "2026-12-13", "status": "terklaim" },
      { "day": 4, "points": 25,  "note": null, "bonus": false, "date": "2026-12-14", "status": "siap" },
      { "day": 5, "points": 30,  "note": null, "bonus": false, "date": "2026-12-15", "status": "besok" },
      { "day": 6, "points": 40,  "note": null, "bonus": false, "date": "2026-12-16", "status": "terkunci" },
      { "day": 7, "points": 100, "note": "Gratis Ngebelanjain", "bonus": true, "date": "2026-12-17", "status": "terkunci" }
    ]
  }
}
```

| Field | Keterangan |
|---|---|
| `phase` | `bisa` (hari ini belum diklaim) atau `sudah` |
| `next_claim_in_minutes` | Menit sampai tengah malam WIB; hanya terisi saat `phase = sudah` |
| `days[].status` | `terklaim` · `siap` (hari ini, belum diklaim) · `terlewat` (tidak bisa diklaim) · `besok` · `terkunci` |

---

### `POST /api/customer/points/claim`

Klaim hadiah **hari ini saja**. Klaim ganda tidak mungkin (baris user dikunci).

**Response `200 OK`:** objek `data` yang sama seperti `GET /points` (status terbaru, `phase = "sudah"`).

**Error `422`:**
```json
{
  "error_code": "ALREADY_CLAIMED",
  "message": "Hadiah hari ini sudah diklaim."
}
```

---

### `GET /api/customer/points/history`

Riwayat mutasi poin, terbaru dulu, paginated **20 per halaman**. Query: `?page=1`.

**Response `200 OK`:**

```json
{
  "current_page": 1,
  "data": [
    {
      "point_transaction_id": 14,
      "user_id": 7,
      "type": "voucher_redeem",
      "product_review_id": null,
      "amount": -50,
      "balance_after": 35,
      "note": "Tukar voucher Gratis Ongkir",
      "created_at": "2026-12-14T03:10:00.000000Z",
      "updated_at": "2026-12-14T03:10:00.000000Z"
    }
  ],
  "per_page": 20,
  "total": 14,
  "last_page": 1
}
```

> ℹ️ Endpoint ini mengembalikan format paginasi bawaan Laravel (field `first_page_url`, `next_page_url`, dst. ikut disertakan), **bukan** format `links`/`meta` seperti endpoint lain.

**Nilai `type`:** `daily_checkin` · `voucher_redeem` · `review_reward` · `refund` · `adjustment`. `amount` positif = poin masuk, negatif = poin keluar.

---

## 10. Voucher

### `GET /api/customer/vouchers`

Katalog **"Tukar Poin"**: voucher yang aktif, dalam periode berlaku, dan punya harga poin; diurutkan dari `points_cost` terkecil.

**Response `200 OK`:**

```json
{
  "data": [
    {
      "voucher_id": 2,
      "name": "Gratis Ongkir",
      "description": "Gratis ongkir untuk satu pesanan",
      "applies_to": "delivery_fee",
      "type": "percent",
      "value": 100,
      "max_discount": 10000,
      "min_purchase": 50000,
      "points_cost": 50,
      "per_user_limit": 2,
      "limit_reached": false,
      "valid_until": "2026-12-31",
      "quota_left": 120
    }
  ]
}
```

| Field | Keterangan |
|---|---|
| `applies_to` | `subtotal` (potongan belanja) atau `delivery_fee` (potongan ongkir) |
| `type` | `percent` atau `fixed` |
| `limit_reached` | `true` jika customer sudah menukar voucher ini sebanyak `per_user_limit` |
| `quota_left` | `null` jika kuota tak terbatas |

---

### `GET /api/customer/vouchers/mine`

**"Voucher Saya"**: semua voucher yang pernah ditukar, terbaru dulu.

**Response `200 OK`:**

```json
{
  "data": [
    {
      "user_voucher_id": 9,
      "voucher_id": 2,
      "status": "aktif",
      "points_spent": 50,
      "redeemed_at": "2026-12-14T03:10:00+00:00",
      "used_at": null,
      "voucher": { "voucher_id": 2, "name": "Gratis Ongkir", "...": "..." }
    }
  ]
}
```

**Nilai `status`** (diturunkan, tidak disimpan): `terpakai` (sudah dipakai) > `kedaluwarsa` (melewati `ends_at`) > `aktif`.

---

### `POST /api/customer/vouchers/{voucher}/redeem`

Menukar poin dengan voucher. Berjalan dalam satu transaksi: baris voucher dikunci (kuota & batas per user aman dari race condition) dan poin dipotong bersamaan, jadi bila poin kurang tidak ada yang tersimpan.

**Response `201 Created`:**

```json
{
  "data": {
    "user_voucher_id": 9,
    "voucher_id": 2,
    "status": "aktif",
    "points_spent": 50,
    "redeemed_at": "2026-12-14T03:10:00+00:00",
    "used_at": null,
    "voucher": { "voucher_id": 2, "name": "Gratis Ongkir", "...": "..." }
  },
  "total_points": 35
}
```

**Kemungkinan error:**

| Error Code | HTTP | Keterangan |
|---|---|---|
| `VOUCHER_NOT_FOUND` | 404 | Voucher tidak ada atau tidak punya harga poin |
| `VOUCHER_EXPIRED` | 422 | Voucher nonaktif atau di luar periode berlaku |
| `VOUCHER_SOLD_OUT` | 422 | Kuota voucher habis |
| `VOUCHER_LIMIT_REACHED` | 422 | Sudah mencapai `per_user_limit` |
| `POINTS_INSUFFICIENT` | 422 | Saldo poin tidak cukup |

---

## 11. Proteksi Request

### Rate Limiting

| Endpoint | Batas |
|---|---|
| `POST /location/check` | 30/menit |
| `register`, `otp/verify`, `otp/resend`, `login`, `google`, `password/check`, `password/reset` | 10/menit |
| `password/forgot` | 5/menit |

Melebihi batas → `429 Too Many Requests`.

### Pencegahan Request Ganda (`cegah.ganda`)

Seluruh request yang **mengubah data** (POST/PUT/PATCH/DELETE) di route customer memakai middleware `cegah.ganda:3`: request yang **identik** (pemilik + method + path + isi) yang masuk lagi dalam **3 detik** ditolak:

```json
{
  "error_code": "DUPLICATE_REQUEST",
  "message": "Permintaan yang sama sedang atau baru saja diproses. Tunggu sebentar."
}
```

HTTP status **`409`**. Pemilik kunci = `user_id` bila sudah login, atau IP bila belum. Jika request gagal (status ≥ 400), kunci langsung dilepas sehingga bisa dicoba lagi. Pengecualian: `PUT/DELETE /favorites/{product}`.

> 💡 **Tips untuk mobile**: nonaktifkan tombol submit selama request berjalan, dan jangan menganggap `409 DUPLICATE_REQUEST` sebagai kegagalan bisnis; request pertama biasanya sedang diproses.

---

## 12. Referensi Error Code

| `error_code` | HTTP Status | Keterangan |
|---|---|---|
| `UNAUTHORIZED_ROLE` | 403 | Token bukan milik customer |
| `EMAIL_NOT_VERIFIED` | 403 | Login ditolak, email belum diverifikasi (response memuat `email`) |
| `ACCOUNT_EXISTS` | 409 | Daftar via Google tetapi akun sudah terdaftar |
| `DUPLICATE_REQUEST` | 409 | Request identik masuk dalam 3 detik |
| `ADDRESS_NOT_FOUND` | 404 | Alamat tidak ada / bukan milik customer |
| `PRODUCT_NOT_FOUND` | 404 | Produk favorit tidak ditemukan |
| `OUT_OF_COVERAGE` | 404 | Tidak ada pasar aktif dalam jangkauan 7 km |
| `MARKET_CHOICE_REQUIRED` | 422 | Lebih dari satu pasar, customer harus memilih (`markets` disertakan) |
| `MARKET_NOT_AVAILABLE` | 422 | `market_id` terpilih tidak melayani lokasi itu |
| `ALREADY_CLAIMED` | 422 | Hadiah harian sudah diklaim |
| `POINTS_INSUFFICIENT` | 422 | Poin tidak cukup |
| `VOUCHER_NOT_FOUND` | 404 | Voucher tidak ditemukan |
| `VOUCHER_EXPIRED` | 422 | Voucher tidak berlaku |
| `VOUCHER_SOLD_OUT` | 422 | Kuota habis |
| `VOUCHER_LIMIT_REACHED` | 422 | Batas tukar per customer tercapai |

> Error validasi form (`422`) memakai format Laravel: `{"message": "...", "errors": {"field": ["..."]}}` tanpa `error_code`. Ini berlaku untuk OTP salah, kredensial login salah, kode reset salah, dan validasi field lainnya.