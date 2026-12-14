# BelanjaanPasar — Backend

REST API dan panel admin untuk BelanjaanPasar, aplikasi belanja pasar tradisional dengan layanan titip belanja dan pengantaran oleh driver.

Aplikasi mobile: [faridardynugroho-cloud/belanjaan_pasar](https://github.com/faridardynugroho-cloud/belanjaan_pasar)

## Latar Belakang

BelanjaanPasar membawa belanja pasar tradisional ke aplikasi. Customer dapat memilih produk dari pasar terdekat, atau memakai layanan **Ngebelanjain**: menulis daftar kebutuhan untuk dibelikan oleh helper. Pesanan kemudian diantar oleh driver yang sudah diverifikasi.

Project ini dikerjakan secara tim dan masih dalam tahap pengembangan.

## Peran Saya

**[FullStack Developer]**

**Responsibilities & Contributions**

- **Application Architecture & Business Logic**: Merancang arsitektur, alur bisnis, serta logika dan aturan operasional (business rules) untuk aplikasi Marketplace dan Driver.

- **UI/UX Design Tahap Awal**: Merancang antarmuka dan pengalaman pengguna (UI/UX) aplikasi secara kasar sebelum di implementasikan menggunakan Figma oleh desainer UI/UX Tim.

- **Database Design**: Merancang struktur dan relasi database untuk mendukung kebutuhan sistem Marketplace dan Driver.

- **Marketplace Development**: Mengembangkan fitur, logika bisnis, dan fungsionalitas utama aplikasi Marketplace.

- **Admin Dashboard Development**: Membangun dashboard administrasi menggunakan Laravel Filament untuk mengelola operasional dan data aplikasi.

- **Containerization & Deployment**: Mengimplementasikan Docker untuk proses containerization dan mempersiapkan deployment aplikasi ke VPS.

- **Server Configuration**: Melakukan provisioning dan konfigurasi server menggunakan AWS.

- **Domain & DNS Management**: Mengonfigurasi domain dan DNS melalui Cloudflare untuk mendukung aksesibilitas serta keamanan aplikasi.

- **Email Service Integration**: Mengintegrasikan layanan email menggunakan Brevo untuk mendukung kebutuhan pengiriman email aplikasi.

- **Maps Integration**: Mengintegrasikan layanan peta dan geolocation menggunakan Mapbox.

- **API Development**: Merancang dan mengembangkan RESTful API untuk kebutuhan komunikasi antara aplikasi Marketplace dan backend.

- **Authentication & Authorization**: Mengimplementasikan sistem autentikasi customer menggunakan Laravel Sanctum serta mengintegrasikan Google OAuth untuk mendukung proses registrasi dan login menggunakan akun Google.

- **Application Testing**: Melakukan pengujian logika bisnis dan fungsionalitas API menggunakan Pest melalui Feature Testing.

## Cakupan Sistem

### Customer
- Registrasi dengan OTP email, login email atau Google, dan reset password
- Pengecekan jangkauan layanan dan pemilihan pasar
- Katalog, kategori, dan banner sesuai pasar terpilih
- Pengelolaan alamat dan produk favorit
- Poin klaim harian dan penukaran voucher

### Driver
- Registrasi dan verifikasi dokumen sebelum dapat bertugas
- Status ketersediaan dan pembaruan lokasi
- Menerima atau menolak pesanan, lalu menyelesaikannya satu per satu
- Riwayat pengiriman

### Admin
- Operasional: pesanan, Ngebelanjain, pengiriman, dan pembayaran
- Data master: pasar, produk, kategori, customer, driver, dan helper
- Driver: verifikasi pendaftaran, pelanggaran, dan sanksi
- Promo: banner, diskon produk, dan voucher
- Ulasan serta laporan

## Arsitektur

```mermaid
flowchart LR
    A[Aplikasi Mobile] -->|REST API| B[Laravel]
    C[Admin] --> D[Panel Filament]
    D --> B
    B --> E[(MySQL)]
    B --> F[Queue Worker]
    B --> G[Mapbox]
    B --> H[Google Identity]
    B --> I[SMTP]
```

## Aturan Bisnis

| Area | Ketentuan |
|---|---|
| Jangkauan pasar | Maksimal 7 km jarak tempuh (dapat dikonfigurasi) |
| Kapasitas driver | Maksimal 3 pesanan dan 50 kg per perjalanan |
| Tarif jarak | Rp10.000 untuk 3 km pertama, Rp2.500 per km berikutnya |
| Tarif berat | Tambahan Rp5.000 per 10 kg di atas 20 kg |
| Pembayaran | Pesanan dibatalkan otomatis jika melewati batas waktu bayar |

Ketentuan berikut merupakan aturan bisnis yang diterapkan pada versi pengembangan saat ini dan beberapa parameter dapat disesuaikan melalui konfigurasi sistem.

## Keputusan Teknis

**Pencarian pasar dua tahap.** Kandidat disaring dengan jarak garis lurus sebelum dihitung jarak tempuhnya lewat Mapbox. Cara ini mengurangi panggilan API. Hasil disimpan di cache, dan ada perhitungan cadangan bila Mapbox tidak dapat diakses.

**Pencegahan request ganda.** Middleware menolak request identik yang dikirim berulang dalam jeda singkat, sehingga tombol yang ditekan dua kali tidak diproses dua kali.

**Konsistensi data.** Pengiriman, voucher, dan poin diproses dalam database transaction dengan row locking.

**Keamanan OTP.** Kode disimpan sebagai hash, berlaku 10 menit, dibatasi 5 percobaan, dan memiliki jeda kirim ulang 60 detik.

**Logika bisnis terpisah.** Aturan utama berada di `app/Services`, terpisah dari controller dan panel admin.

## Teknologi

| Kebutuhan | Teknologi |
|---|---|
| Framework | Laravel 13, PHP 8.3 |
| Panel admin | Filament 5 |
| Autentikasi | Laravel Sanctum, Google Sign-In |
| Database | MySQL 8.4 |
| Peta dan jarak | Mapbox |
| Export laporan | DomPDF, OpenSpout |
| Testing | Pest |
| Deployment | Docker, Nginx |

## Struktur Kode

```
app/
├── Console/     perintah terjadwal
├── Filament/    panel admin
├── Http/        controller, middleware, request, resource
├── Jobs/        proses antrean
├── Models/      model Eloquent
└── Services/    logika bisnis
```

## Tampilan

 <!-- Simpan screenshot di docs/screenshots/, lalu hapus tanda komentar ini -->
![Dashboard admin](docs/screenshots/dashboard.png)
![Pesanan Customer](docs/screenshots/pesanan.png)
![Verifikasi driver](docs/screenshots/verifikasi.png)


## Menjalankan Project

Kebutuhan: PHP 8.3, Composer, Node.js, dan database.

```bash
git clone https://github.com/faridardynugroho-cloud/belanjaan_pasar_backend.git
cd belanjaan_pasar_backend
composer install && npm install
cp .env.example .env
php artisan key:generate
```

Lengkapi `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `MAPBOX_TOKEN`, `GOOGLE_CLIENT_ID`, dan `MAIL_*` di `.env`.

```bash
php artisan migrate
php artisan db:seed --class=AdminSeeder
php artisan storage:link
npm run build
php artisan serve
```

Jalankan `php artisan queue:work` dan `php artisan schedule:work` di terminal terpisah. Panel admin tersedia di `http://localhost:8000/admin`.

## Testing

Tersedia lebih dari 120 skenario test, antara lain untuk autentikasi, pemilihan pasar, dispatch driver, siklus pengiriman, konkurensi, dan pembayaran kedaluwarsa.

```bash
php artisan test
```

Gunakan database khusus testing agar data development tidak terhapus.

## Dokumentasi API

- [Dokumentasi API Driver](docs/api_driver.md)
- [Dokumentasi API Customer](docs/api_customer.md)
- [Koleksi Postman](docs/BelanjaanPasar_Driver_API.postman_collection.json)

## Rencana Pengembangan

- API keranjang, checkout, dan pesanan
- Integrasi payment gateway
- API Ngebelanjain dan ulasan untuk customer
- Penyempurnaan dispatch driver otomatis

## Tim

| Nama | Peran |
|---|---|
| [Shofy] | [Frontend] |
| [Nabil] | [Backend Driver] |
| [Adji] | [UI/UX Desain] |

## Kontak

[Farid Ardy Nugroho] — [faridardynugroho@gmail.com] 