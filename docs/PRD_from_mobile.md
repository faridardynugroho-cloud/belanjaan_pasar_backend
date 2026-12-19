# Product Requirements Document (PRD) — BelanjaanDriver

**Versi:** 1.0  
**Tanggal:** 19 Desember 2026  
**Platform:** Mobile App (Expo / React Native — iOS & Android)  
**Target Pengguna:** Mitra Driver BelanjaanPasar (`belanjaan-driver`)

---

## 1. Ringkasan Produk

**BelanjaanDriver** adalah aplikasi mobile untuk mitra pengemudi (kurir motor) yang mengantarkan pesanan bahan pangan segar dari toko/pedagang pasar ke alamat pelanggan. Aplikasi mencakup seluruh siklus kerja driver: pendaftaran & verifikasi dokumen, login aman (OTP + PIN), pengaturan status siap antar berbasis GPS, penerimaan & pengantaran pesanan (single maupun double/batch order) dengan bukti foto, pelacakan pendapatan, dompet digital (top up & transfer bank), serta pengelolaan profil dan pembaruan dokumen kendaraan.

### Kondisi Saat Ini (Codebase Baseline)
- UI dan navigasi sudah terbangun lengkap menggunakan **Expo Router** (`app/`).
- State sementara dikelola di sisi klien menggunakan **Zustand** (`store/*`) dengan data contoh (`constants/*`) dan layanan mock (`services/otp.ts`, `services/pin.ts`, `services/bank.ts`).
- File `services/api.ts`, `services/auth.ts`, `services/orders.ts`, dan `services/roadDistance.ts` disiapkan sebagai layer integrasi backend.

---

## 2. Tujuan & Metrik Keberhasilan

| Tujuan | Metrik Utama |
| --- | --- |
| Onboarding mitra driver terverifikasi | Tingkat penyelesaian pendaftaran 4 langkah & rasio dokumen lolos verifikasi admin |
| Kecepatan respons & pengantaran pesanan | Tingkat penerimaan order dalam jendela waktu (`responseWindowSeconds`), ketepatan waktu pickup & serah terima |
| Kepatuhan SOP kesegaran barang | 100% pesanan selesai dilengkapi foto bukti pengambilan di toko, foto serah terima, dan checklist SOP |
| Transparansi keuangan mitra | Akurasi pencatatan komisi (ongkir + insentif) ke pendapatan & saldo dompet secara real-time |

---

## 3. Ruang Lingkup Fitur (Feature Breakdown)

### 3.1 Autentikasi & Keamanan Akun
**Layar terkait:** `app/(auth)/welcome.tsx`, `login.tsx`, `verifikasi-otp.tsx`, `atur-pin.tsx`, `konfirmasi-pin.tsx`

1. **Login Nomor WhatsApp/HP**
   - Driver memasukkan nomor HP aktif (disimpan sebagai 9–12 digit tanpa awalan `0`/`+62`, harus diawali angka `8`).
   - Sistem mengirim kode OTP 6 digit (`OTP_LENGTH = 6`) dengan cooldown kirim ulang `60` detik (`RESEND_SECONDS = 60`).
2. **Verifikasi OTP**
   - Driver memasukkan 6 digit OTP; verifikasi otomatis berjalan saat 6 digit terisi.
   - Jika valid, sistem meneruskan ke pembuatan/pengaturan PIN atau langsung ke status akun/beranda (tergantung status registrasi & PIN).
3. **PIN Keamanan Akun (6 Digit)**
   - Driver membuat PIN keamanan 6 digit (`ACCOUNT_PIN_LENGTH = 6`) dan mengetik ulang untuk konfirmasi.
   - Digunakan untuk akses aplikasi dan keamanan sesi.
4. **Logout**
   - Mematikan status `isOnline`, membersihkan pesanan aktif, alur login, cache profil, dan menghapus token sesi.

---

### 3.2 Pendaftaran Mitra Driver & Verifikasi Berkas
**Layar terkait:** `register.tsx`, `register-ktp.tsx`, `register-sim.tsx`, `register-motor.tsx`, `register-status.tsx`, `register-disetujui.tsx`, `register-ditolak.tsx`, `perbaiki-dokumen.tsx`, `perbaiki-konfirmasi.tsx`, `perbaikan-terkirim.tsx`, `sop-driver.tsx`

1. **Langkah 1 — Data Pribadi (`register.tsx`)**
   - Field: Nama lengkap, email, nomor HP, nomor rekening bank, jenis kelamin (`male` | `female`), tanggal lahir (`DD/MM/YYYY`, usia minimal 17 tahun), alamat lengkap (mendukung isi otomatis dari GPS), area operasional (`OPERATIONAL_REGIONS`), serta persetujuan syarat & ketentuan.
2. **Langkah 2 — Dokumen Identitas (`register-ktp.tsx`)**
   - Field: NIK (16 digit, validasi format tanggal lahir DDMMYY), foto e-KTP (kamera/galeri, rasio 86:54), dan foto selfie verifikasi wajah.
3. **Langkah 3 — Dokumen SIM C (`register-sim.tsx`)**
   - Field: Nomor SIM C (12 digit), tanggal kedaluwarsa (`DD/MM/YYYY`, harus >= hari ini), foto fisik SIM C.
   - Menampilkan badge dinamis `SIM Masih Aktif` atau `SIM Kedaluwarsa`.
4. **Langkah 4 — Kendaraan & STNK (`register-motor.tsx`)**
   - Field: Merek motor (`Honda`, `Yamaha`, `Suzuki`, `Kawasaki`, `Vespa`, `Lainnya`), tipe/model, plat nomor (format `^[A-Z]{1,2} \d{1,4} [A-Z]{1,3}$`), warna body, tahun pembuatan (4 digit, minimal `2014`, tidak boleh di masa depan), foto motor, foto STNK aktif.
5. **Langkah 5 — Status Peninjauan (`register-status.tsx`)**
   - Menampilkan status peninjauan per komponen (`personal`, `identity`, `license`, `vehicle`) dengan state `done` (Selesai), `queue` (Sedang Antrean), `waiting` (Menunggu), waktu kirim (`submittedAt`), estimasi selesai, dan catatan admin.
6. **Hasil Verifikasi:**
   - **Disetujui (`register-disetujui.tsx` -> `sop-driver.tsx`):** Menampilkan ID Driver (mis. `#SM-DRV-88219`), tanggal disetujui, dan daftar dokumen tervalidasi. Driver wajib membaca & menyetujui **4 SOP Wajib BelanjaanDriver** sebelum masuk ke tab utama.
   - **Ditolak (`register-ditolak.tsx` -> `perbaiki-dokumen.tsx` -> `perbaiki-konfirmasi.tsx` -> `perbaikan-terkirim.tsx`):** Menampilkan komponen yang lolos dan yang ditolak beserta alasan & catatan admin serta preview file lama. Driver mengunggah ulang dokumen yang ditolak (SIM C dan/atau STNK + nomor plat + masa berlaku pajak SKPD `taxExpiry`) dan mendapat nomor tiket perbaikan (mis. `#REV-SM-YYYYMMDD-001`), lalu status kembali ke `pending`.

---

### 3.3 Ketersediaan Driver, GPS & Penerimaan Pesanan
**Layar terkait:** `app/(tabs)/index.tsx`, `components/AppHeader.tsx`, `StartShiftBar.tsx`, `OrdersEmptyState.tsx`, `IncomingOrderModal.tsx`

1. **Status GPS & Toggle ON/OFF**
   - Aplikasi memantau izin lokasi dan layanan GPS perangkat (`checking` | `ready` | `off` | `denied`) secara real-time dan saat app kembali aktif.
   - Mode driver (`selectDriverMode`):
     - `gps-problem`: GPS mati atau izin ditolak (tombol aksi mengarahkan ke pengaturan perangkat).
     - `not-ready`: GPS siap, toggle masih OFF (`StartShiftBar` tampil untuk mulai shift).
     - `standby`: GPS siap dan toggle ON (driver siap menerima pesanan masuk).
2. **Popup Pesanan Masuk (`IncomingOrderModal`)**
   - Menerima **single order** atau **batch / double order** secara real-time.
   - Menampilkan: ID pesanan (digabung jika batch, mis. `#BP-1 - #BP-2`), total biaya pengantaran (`fare`), estimasi jarak (`distanceKm`), lokasi jemput (`pickup`), lokasi antar (`dropoff`), dan countdown timer (`responseWindowSeconds`, mis. 10 detik).
   - Aksi driver:
     - **Terima:** Mengunci batch pesanan sebagai pesanan aktif dan membuka layar `order/[id]`.
     - **Tolak / Waktu Habis (`onReject` / `onExpire`):** Menutup modal dan melaporkan penolakan/timeout ke backend agar dialihkan ke driver lain.

---

### 3.4 Alur Pengerjaan Pesanan Aktif (Single & Double Order)
**Layar terkait:** `app/order/[id].tsx`, `daftar-pesanan.tsx`, `bukti-pesanan/[id].tsx`, `selesaikan-pesanan.tsx`, `serah-terima/[id].tsx`, `components/ActiveOrderView.tsx`

1. **Menuju Toko (`order/[id].tsx`)**
   - Menampilkan rute jemput -> antar, nama & catatan pembeli, tombol telepon pembeli/admin, dan tombol **Lihat Rute** (membuka Google Maps eksternal).
   - Tombol utama **Ambil Pesanan** membawa driver ke `daftar-pesanan`.
2. **Daftar Pesanan & Bukti Pengambilan (`daftar-pesanan.tsx` -> `bukti-pesanan/[id].tsx`)**
   - Menampilkan setiap pesanan dalam batch beserta nama pembeli dan status foto bukti pengambilan.
   - Pada `bukti-pesanan/[id]`, driver memotret bukti barang sudah diambil di toko sambil mengecek rincian produk (`items`: nama & harga) dengan tombol *Lihat Selengkapnya*, lalu pratinjau/zoom dan **Konfirmasi**.
   - Jika single order -> langsung ke `selesaikan-pesanan`. Jika double/multi order -> kembali ke `daftar-pesanan` hingga semua pesanan memiliki bukti pengambilan.
3. **Pengantaran ke Customer (`selesaikan-pesanan.tsx`)**
   - Tahap 1: Tombol **Antarkan Pesanan** mengubah status pesanan menjadi sedang diantar dan menyorot titik antar (rumah customer).
   - Tahap 2: Tombol **Selesaikan Pesanan** membuka layar `serah-terima/[id]` untuk pesanan pertama yang belum selesai.
4. **Serah Terima & Penyelesaian (`serah-terima/[id].tsx`)**
   - Menampilkan info rumah customer, kode order, dan `buyerNote`.
   - Driver wajib:
     1. Mengambil foto bukti serah terima barang (`handoverProofUri`).
     2. Mencentang 2 item SOP (*Barang dan jumlah sesuai dengan pesanan*, *Kondisi barang sudah diperiksa*).
   - Konfirmasi akhir mengirimkan bukti ke backend, menandai pesanan selesai, dan menampilkan modal ringkasan:
     - Untuk batch order, komisi (`fare + bonus`) dan jarak (`distanceKm`) diakumulasikan pada penyelesaian pesanan terakhir.
     - Menampilkan progres target harian (mis. `completedToday / DAILY_ORDER_TARGET`).
     - Jika masih ada pesanan berikutnya dalam batch, tombol mengarahkan kembali ke pengantaran pesanan berikutnya; jika selesai semua, driver dapat kembali ke Beranda atau melihat Pendapatan.

---

### 3.5 Pendapatan & Riwayat Pesanan
**Layar terkait:** `app/(tabs)/pendapatan.tsx`, `app/rincian-pendapatan/[id].tsx`, `app/riwayat-pesanan.tsx`

1. **Ringkasan Pendapatan (`pendapatan.tsx`)**
   - Menampilkan total pendapatan hari ini, rincian **Ongkos Kirim (`shipping`)** dan **Insentif (`incentive`)**.
   - Daftar riwayat pendapatan dengan filter periode **Harian (`daily`)** dan **Mingguan (`weekly`)**, menampilkan label tanggal, jumlah order, dan nominal.
2. **Rincian Pendapatan (`rincian-pendapatan/[id].tsx`)**
   - Menampilkan detail pendapatan periode terpilih beserta daftar pesanan yang diselesaikan pada periode tersebut (`orderCode`, `customerName`, `total`, `completedAt`).
3. **Riwayat Pesanan (`riwayat-pesanan.tsx`)**
   - Menampilkan daftar seluruh pesanan yang telah diselesaikan driver.

---

### 3.6 Dompet Driver (Wallet, Top Up & Transfer Bank)
**Layar terkait:** `app/(tabs)/dompet.tsx`, `isi-saldo.tsx`, `konfirmasi-isi-saldo.tsx`, `isi-saldo-berhasil.tsx`, `transfer.tsx`, `konfirmasi-transfer.tsx`, `pin-transfer.tsx`, `transfer-berhasil.tsx`

1. **Saldo & Riwayat Transaksi (`dompet.tsx`)**
   - Menampilkan saldo aktif (`balance`), rekening utama terdaftar (`mainAccount`), tombol **Isi Saldo** dan **Transfer**.
   - Daftar riwayat transaksi dengan filter `Semua` (`all`), `Masuk` (`in`), `Keluar` (`out`). Jenis transaksi: `payment`, `refund`, `withdraw`, `topup`, `transfer`.
2. **Isi Saldo / Top Up**
   - Driver memilih nominal instan (`10rb`–`1jt`) atau input manual (minimal `Rp 10.000`, `MIN_TOPUP = 10_000`) dan metode pembayaran (`BCA Transfer` / Virtual Account atau `QRIS`).
   - Layar konfirmasi menampilkan nominal, nomor VA (dengan tombol salin) atau QRIS, saldo saat ini, dan proyeksi saldo setelah top up.
   - Tombol cek status pembayaran memverifikasi ke backend sebelum mencatat transaksi masuk dan menampilkan layar berhasil.
3. **Transfer / Pencairan Dana ke Bank**
   - Driver memilih bank tujuan (`BCA`, `BRI`, `Mandiri`, `BNI`), memasukkan nomor rekening (10–16 digit, mendukung tombol Paste), lalu menekan **Cek Rekening** untuk memvalidasi nama pemilik rekening (`lookupAccountName`).
   - Memasukkan nominal transfer (minimal `Rp 10.000`, `MIN_TRANSFER = 10_000`, maksimal sebesar `balance`) dan catatan opsional.
   - Layar konfirmasi menampilkan ringkasan penerima, sumber dana, estimasi waktu, dan sisa saldo.
   - Verifikasi **PIN Transfer 4 digit** (`pin-transfer.tsx`) sebelum saldo dipotong dan menampilkan bukti transfer berhasil.

---

### 3.7 Profil, Kendaraan & Pengajuan Perubahan Dokumen
**Layar terkait:** `app/(tabs)/profil.tsx`, `edit-profil.tsx`, `edit-kendaraan.tsx`, `perbarui-sim.tsx`, `perbarui-tahun-kendaraan.tsx`

1. **Halaman Profil (`profil.tsx`)**
   - Menampilkan avatar, nama, nomor HP, status aktif, info kendaraan (merek, model, warna, plat, tahun), status SIM C (`verified`, tahun berlaku, badge `Menunggu Verifikasi` jika ada pengajuan), dan statistik (`rating`, `ratingCount`, `successDeliveries`).
   - Switch **Auto-Accept Pesanan** (`autoAccept`).
   - Menu informasi: *Poin Pelanggaran*, *Syarat Ketentuan*, *Tentang Kami*, *Kebijakan Privasi*, *Lapor Bug & Kirim Masukan*.
2. **Edit Profil (`edit-profil.tsx`)**
   - Ubah foto profil (kamera/galeri/hapus), nama lengkap (min 3 huruf), nomor HP (9–12 digit, diawali `8`).
3. **Edit Data Kendaraan (`edit-kendaraan.tsx`)**
   - Ubah merek, tipe/model, plat nomor, warna body (tanpa mengubah tahun kendaraan).
4. **Perbarui SIM C (`perbarui-sim.tsx`)**
   - Mengajukan perubahan nomor SIM C (12 digit), tanggal kedaluwarsa (`DD/MM/YYYY`), dan foto SIM C.
   - Menghasilkan tiket pengajuan (mis. `#UPD-SIM-YYYYMMDD-001`). Data SIM lama tetap berlaku & ditampilkan sampai admin menyetujui.
5. **Perbarui Tahun Kendaraan & STNK (`perbarui-tahun-kendaraan.tsx`)**
   - Merek, model, plat, dan warna tersimpan langsung.
   - Jika tahun kendaraan (>= `2014`, <= tahun berjalan) atau foto STNK berubah, sistem membuat pengajuan verifikasi admin dengan tiket (mis. `#UPD-THN-YYYYMMDD-001`). Data tahun lama tetap ditampilkan sampai disetujui admin.

---

## 4. Ringkasan Data yang Dikirim (POST/PATCH) & Ditampilkan (GET)

| Domain | Data Ditampilkan (GET / Realtime) | Data Dikirim (POST / PATCH) |
| --- | --- | --- |
| **Auth** | Status sesi, status registrasi driver | Nomor HP, kode OTP 6 digit, PIN akun 6 digit |
| **Registrasi** | Daftar region, merek motor, status audit 4 komponen, alasan penolakan, ID Driver, SOP | Data pribadi, NIK + foto KTP + selfie, data & foto SIM C, data & foto motor + STNK, dokumen revisi + pajak SKPD, persetujuan SOP |
| **Order & Shift** | Status GPS/online, batch order masuk (`IncomingOrder[]`), rincian produk, catatan pembeli, target harian | Status online/offline, koordinat GPS berkala, terima/tolak/timeout order, foto bukti pickup, update status antar, foto bukti serah terima + centang SOP |
| **Pendapatan** | Ringkasan hari ini, riwayat harian/mingguan, rincian order per periode, riwayat pesanan | *(Read-only / query filter periode & paginasi)* |
| **Dompet** | Saldo, rekening utama, daftar transaksi (`all`/`in`/`out`), info VA/QRIS, nama pemilik rekening | Nominal & metode top up, cek status top up, cek rekening bank (`bankId`, `accountNumber`), eksekusi transfer + PIN 4 digit |
| **Profil** | Profil lengkap, statistik rating & pengiriman, status pending SIM / tahun kendaraan | Edit nama/HP/avatar, edit kendaraan, pengajuan update SIM C, pengajuan update tahun kendaraan + STNK, preferensi `autoAccept` |

---

## 5. Kebutuhan Non-Fungsional

1. **Keamanan & Penyimpanan Lokal:** Token autentikasi wajib disimpan di `expo-secure-store`, bukan di memori saja (`authStore.ts` saat ini masih in-memory).
2. **Idempotensi Transaksi:** Top up dan transfer wajib menggunakan `idempotencyKey` / `txId` unik agar tidak terjadi pencatatan ganda (sesuai guard di `walletStore.ts`).
3. **Upload Media:** Foto dokumen (KTP, selfie, SIM, STNK, kendaraan, avatar) dan bukti order (pickup & handover) dikompresi (`quality: 0.7–0.8`) dan diunggah via `multipart/form-data` atau presigned URL.
4. **Resiliensi Jaringan & Realtime:** Penerimaan order masuk membutuhkan WebSocket/Socket.IO dengan fallback Push Notification (`expo-notifications`) agar tidak terlewat saat aplikasi di background.
