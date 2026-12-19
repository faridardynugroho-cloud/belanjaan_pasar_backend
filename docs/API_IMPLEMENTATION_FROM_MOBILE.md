# API Implementation Specification — BelanjaanDriver

**Versi:** 1.0  
**Base URL:** `https://api.belanjaanpasar.id/v1` *(konfigurasi di `services/api.ts` menggunakan Axios)*  
**Autentikasi:** `Authorization: Bearer <accessToken>` (kecuali endpoint publik `/auth/*` dan master data `/master/*`)  
**Format Tanggal & Waktu:** ISO 8601 UTC (`YYYY-MM-DDTHH:mm:ssZ`) untuk timestamp sistem, dan `DD/MM/YYYY` untuk input tanggal dokumen sesuai form aplikasi.  
**Format Nomor HP:** Digit lokal tanpa awalan `0` atau `+62`, diawali `8`, panjang 9–12 digit (contoh: `"81234567890"`).

---

## 1. Konvensi Umum & Client Setup (`services/api.ts`)

### Standard Response Envelope
```json
{
  "success": true,
  "message": "OK",
  "data": {}
}
```

### Standard Error Response
```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Nomor HP harus diawali 8 dan 9-12 digit.",
    "fields": {
      "phone": "Format nomor HP tidak valid"
    }
  }
}
```

### Catatan Implementasi Client
- `services/api.ts`: Instance `axios` dengan interceptor untuk menyisipkan `Bearer token` dari `expo-secure-store`, refresh token otomatis pada HTTP `401`, dan mapping error ke pesan ramah pengguna.
- Upload foto (KTP, selfie, SIM, STNK, kendaraan, avatar, bukti pickup, bukti serah terima) disarankan menggunakan endpoint `POST /media/upload` (`multipart/form-data`) untuk mendapatkan `url`/`fileKey`, atau dikirim langsung sebagai `multipart/form-data`.

---

## 2. Media Upload

### `POST /media/upload`
Mengunggah gambar dokumen atau bukti pengantaran sebelum atau bersamaan dengan submit form.

- **Content-Type:** `multipart/form-data`
- **Form Fields:**
  - `file`: Binary image (`image/jpeg` / `image/png`)
  - `category`: `"ktp" | "selfie" | "sim" | "stnk" | "vehicle" | "avatar" | "pickup_proof" | "handover_proof"`
- **Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "fileKey": "driver-docs/ktp/81234567890-1734612000.jpg",
    "url": "https://cdn.belanjaanpasar.id/driver-docs/ktp/81234567890-1734612000.jpg"
  }
}
```

---

## 3. Autentikasi & Keamanan (`services/auth.ts`, `services/otp.ts`, `services/pin.ts`)

### 3.1 Request OTP
**`POST /auth/otp/request`**  
Menggantikan mock `requestOtp(phone)` di `services/otp.ts`.

- **Request Body:**
```json
{
  "phone": "81234567890"
}
```
- **Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "sentTo": "81234567890",
    "resendAfterSeconds": 60,
    "expiresInSeconds": 300
  }
}
```

### 3.2 Verifikasi OTP
**`POST /auth/otp/verify`**  
Menggantikan mock `verifyOtp(phone, code)` di `services/otp.ts`.

- **Request Body:**
```json
{
  "phone": "81234567890",
  "code": "582736"
}
```
- **Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "accessToken": "eyJhbGciOiJIUzI1NiIs...",
    "refreshToken": "def50200...",
    "hasAccountPin": false,
    "registrationStatus": "approved",
    "sopAcknowledged": true
  }
}
```
- **Error `400/422`:** `INVALID_OTP` atau `OTP_EXPIRED`.

### 3.3 Simpan / Atur PIN Keamanan Akun (6 Digit)
**`POST /auth/pin`**  
Menggantikan mock `saveAccountPin(pin)` di `services/pin.ts`.

- **Request Body:**
```json
{
  "pin": "123456"
}
```
- **Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "pinSet": true
  }
}
```

### 3.4 Logout
**`POST /auth/logout`**  
Dipanggil saat `doLogout()` di `app/(tabs)/profil.tsx`. Server memaksa status driver menjadi offline dan mencabut refresh token.

- **Response `200 OK`:** `{ "success": true, "data": null }`

---

## 4. Pendaftaran Driver & Verifikasi Berkas (`store/registerStore.ts`)

### 4.1 Master Data Area & Kendaraan
- **`GET /master/regions`** -> Menggantikan `OPERATIONAL_REGIONS` di `constants/regions.ts`.
  ```json
  {
    "success": true,
    "data": [
      { "id": "reg-kramat-jati", "name": "Pasar Induk Kramat Jati & Sekitarnya" },
      { "id": "reg-alfa-indah", "name": "Pasar Alfa Indah, Kembangan & Sekitarnya" }
    ]
  }
  ```
- **`GET /master/vehicle-config`** -> Menggantikan `constants/vehicles.ts`.
  ```json
  {
    "success": true,
    "data": {
      "brands": ["Honda", "Yamaha", "Suzuki", "Kawasaki", "Vespa", "Lainnya"],
      "minVehicleYear": 2014
    }
  }
  ```

### 4.2 Submit Pendaftaran Lengkap (4 Langkah)
**`POST /driver/registration`**  
Dipanggil di akhir `app/(auth)/register-motor.tsx` saat `markSubmitted()`.

- **Request Body:**
```json
{
  "personal": {
    "fullName": "Budi Santoso",
    "email": "budi@example.com",
    "phone": "81234567890",
    "bankAccount": "5410982312",
    "gender": "male",
    "birthDate": "08/12/1994",
    "address": "Jl. Alfa Indah Raya No. 10, Kembangan",
    "region": "Pasar Alfa Indah, Kembangan & Sekitarnya",
    "agreedToTerms": true
  },
  "identity": {
    "nik": "3173080812940001",
    "ktpUrl": "https://cdn.belanjaanpasar.id/.../ktp.jpg",
    "selfieUrl": "https://cdn.belanjaanpasar.id/.../selfie.jpg"
  },
  "sim": {
    "simNumber": "123456789012",
    "simExpiry": "31/12/2027",
    "simPhotoUrl": "https://cdn.belanjaanpasar.id/.../sim.jpg"
  },
  "vehicle": {
    "brand": "Honda",
    "model": "Vario 160 CBS",
    "plate": "B 4821 TZF",
    "color": "Hitam",
    "year": "2022",
    "vehiclePhotoUrl": "https://cdn.belanjaanpasar.id/.../motor.jpg",
    "stnkPhotoUrl": "https://cdn.belanjaanpasar.id/.../stnk.jpg"
  }
}
```
- **Response `201 Created`:**
```json
{
  "success": true,
  "data": {
    "registrationId": "REG-20261219-001",
    "reviewStatus": "pending",
    "submittedAt": "2026-12-19T01:30:00Z"
  }
}
```

### 4.3 Cek Status Peninjauan Pendaftaran
**`GET /driver/registration/status`**  
Dipanggil oleh `app/(auth)/register-status.tsx`, `register-disetujui.tsx`, dan `register-ditolak.tsx`.

- **Response `200 OK` (contoh `pending` / `approved` / `rejected`):**
```json
{
  "success": true,
  "data": {
    "reviewStatus": "rejected",
    "submittedAt": "2026-12-19T01:30:00Z",
    "estimatedCompletion": "Hari ini sebelum pukul 13:00 WIB",
    "adminNote": "",
    "driverId": "#SM-DRV-88219",
    "approvedAt": null,
    "rejectedAt": "2026-12-19T04:15:00Z",
    "reviewItems": [
      { "id": "personal", "title": "Data Pribadi", "description": "Terisi lengkap & tervalidasi sistem", "status": "done" },
      { "id": "identity", "title": "Dokumen Identitas", "description": "Sedang diperiksa", "status": "queue" },
      { "id": "license", "title": "Dokumen SIM", "description": "Pengecekan masa aktif & legalitas", "status": "waiting" },
      { "id": "vehicle", "title": "Kendaraan & STNK Motor", "description": "Verifikasi fisik plat motor & Masa berlaku pajak", "status": "waiting" }
    ],
    "rejectedDocs": [
      {
        "id": "license",
        "auditTitle": "Dokumen SIM C",
        "rejectReason": "Silau & Terpotong",
        "note": "Foto fisik SIM C terpotong bagian masa berlaku dan sinar terkena pantulan cahaya flash.",
        "previousFile": "sim_c_lama_unggah.jpg"
      },
      {
        "id": "vehicle",
        "auditTitle": "Data Kendaraan",
        "rejectReason": "Pajak Habis (Agustus 2024)",
        "note": "Masa berlaku pajak STNK habis. Harap unggah lembar SKPD terbaru yang masih aktif.",
        "previousFile": "stnk_motor_lama.jpg"
      }
    ]
  }
}
```

### 4.4 Submit Perbaikan Dokumen (Revisi)
**`POST /driver/registration/revision`**  
Dipanggil dari `app/(auth)/perbaiki-dokumen.tsx` -> `perbaiki-konfirmasi.tsx`.

- **Request Body:**
```json
{
  "simPhotoUrl": "https://cdn.belanjaanpasar.id/.../sim-rev.jpg",
  "simNumber": "123456789012",
  "simExpiry": "31/12/2028",
  "stnkPhotoUrl": "https://cdn.belanjaanpasar.id/.../stnk-rev.jpg",
  "plate": "B 4821 TKV",
  "taxExpiry": "20/08/2027"
}
```
- **Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "revisionTicket": "#REV-SM-20261219-001",
    "revisionSubmittedAt": "2026-12-19T05:00:00Z",
    "reviewStatus": "pending"
  }
}
```

### 4.5 SOP Driver
- **`GET /driver/sop`** -> Mengembalikan daftar item SOP (`id`, `title`, `points`, `tone`).
- **`POST /driver/sop/acknowledge`** -> Menyimpan persetujuan driver atas 4 SOP wajib (`{ "agreed": true }`).

---

## 5. Status Shift, Lokasi & Pesanan (`services/orders.ts`)

### 5.1 Update Status Online/Standby
**`PATCH /driver/status`**  
Dipanggil saat driver mengubah `StatusSwitch` di `AppHeader.tsx` atau menekan `StartShiftBar.tsx`.

- **Request Body:**
```json
{
  "isOnline": true,
  "latitude": -6.226327,
  "longitude": 106.754831
}
```
- **Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "isOnline": true,
    "updatedAt": "2026-12-19T06:00:00Z"
  }
}
```

### 5.2 Heartbeat Lokasi Driver
**`POST /driver/location`**  
Dikirim berkala saat `isOnline = true` atau sedang mengerjakan order aktif.

- **Request Body:**
```json
{
  "latitude": -6.226327,
  "longitude": 106.754831,
  "heading": 90,
  "speed": 8.5,
  "timestamp": "2026-12-19T06:01:00Z"
}
```

### 5.3 Real-time Pesanan Masuk (WebSocket Event)
Event dari backend ke client (menggantikan `MOCK_INCOMING_ORDER` / `MOCK_DOUBLE_ORDER`):
- **Event Name:** `order:incoming_batch`
- **Payload:**
```json
{
  "batchId": "BATCH-20261219-01",
  "responseWindowSeconds": 10,
  "orders": [
    {
      "id": "BP-1",
      "sequence": 1,
      "fare": 10000,
      "distanceKm": 1.8,
      "bonus": 2000,
      "responseWindowSeconds": 10,
      "pickup": {
        "name": "Toko BelanjaanPasar",
        "address": "Blok D12 Pasar Alfa Indah",
        "coordinate": { "latitude": -6.226327, "longitude": 106.754831 }
      },
      "dropoff": {
        "name": "Komplek Grand Surya Blok C No. 12",
        "address": "Joglo, Kembangan",
        "coordinate": { "latitude": -6.2015, "longitude": 106.7335 }
      },
      "detail": {
        "code": "#SM-98450",
        "buyerName": "Ibu Hj. Siti",
        "buyerPhone": "081234567890",
        "buyerNote": "Cantolkan di pagar putih",
        "pickupName": "Toko Mas Rizal - Blok D12 Pasar Alfa Indah",
        "pickupAddress": "Jl. Alfa Indah Raya No. 4, Kembangan",
        "dropoffAddress": "Komplek Grand Surya Blok C No. 12, Kel. Sukamaju",
        "items": [
          { "name": "2 Ekor Ayam Pejantan", "price": 30000 },
          { "name": "1 kg Fillet Dada Segar", "price": 25000 }
        ]
      }
    }
  ]
}
```

### 5.4 Terima / Tolak / Timeout Batch Pesanan
- **`POST /orders/batches/{batchId}/accept`**
  - Request: `{ "orderIds": ["BP-1", "BP-2"] }`
  - Response `200 OK`: `{ "success": true, "data": { "batchId": "BATCH-20261219-01", "status": "accepted", "orders": [...] } }`
  - Error `409 Conflict`: `ORDER_ALREADY_TAKEN` (jika jendela waktu habis atau diambil driver lain).
- **`POST /orders/batches/{batchId}/reject`**
  - Request: `{ "reason": "rejected" | "expired" }`
  - Response `200 OK`: `{ "success": true, "data": null }`

### 5.5 Ambil Pesanan & Upload Bukti Pengambilan di Toko
- **`POST /orders/{orderId}/pickup-proof`** (`app/bukti-pesanan/[id].tsx`)
  - Request:
    ```json
    {
      "proofUrl": "https://cdn.belanjaanpasar.id/.../pickup-bp1.jpg",
      "takenAt": "2026-12-19T06:10:00Z"
    }
    ```
  - Response `200 OK`: `{ "success": true, "data": { "orderId": "BP-1", "status": "picked_up" } }`

### 5.6 Mulai Pengantaran ke Customer
- **`PATCH /orders/batches/{batchId}/delivering`** (`app/selesaikan-pesanan.tsx`)
  - Request: `{ "orderIds": ["BP-1", "BP-2"] }`
  - Response `200 OK`: `{ "success": true, "data": { "status": "delivering" } }`

### 5.7 Serah Terima & Selesaikan Pesanan
- **`POST /orders/{orderId}/complete`** (`app/serah-terima/[id].tsx`)
  - Request:
    ```json
    {
      "handoverProofUrl": "https://cdn.belanjaanpasar.id/.../handover-bp1.jpg",
      "sopConfirmed": true,
      "completedAt": "2026-12-19T06:28:00Z"
    }
    ```
  - Response `200 OK`:
    ```json
    {
      "success": true,
      "data": {
        "orderId": "BP-1",
        "status": "completed",
        "commissionEarned": 12000,
        "walletBalance": 354500,
        "dailyProgress": {
          "completedToday": 10,
          "dailyTarget": 10
        }
      }
    }
    ```

### 5.8 Get Pesanan Aktif (Recovery saat App Restart)
- **`GET /orders/active`**
  - Mengembalikan batch pesanan aktif beserta `proofs` dan `completedIds` jika driver menutup/membuka ulang aplikasi di tengah pengantaran.

---

## 6. Pendapatan & Riwayat Pesanan

### 6.1 Ringkasan Pendapatan Hari Ini
**`GET /driver/income/summary`** (`app/(tabs)/pendapatan.tsx`)

- **Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "dateLabel": "Hari Ini, Rabu 02 Nov",
    "total": 110000,
    "shipping": 100000,
    "incentive": 10000
  }
}
```

### 6.2 Riwayat Pendapatan (Harian / Mingguan)
**`GET /driver/income/history?period=daily`** (`period`: `"daily" | "weekly"`)

- **Response `200 OK`:**
```json
{
  "success": true,
  "data": [
    {
      "id": "daily-1",
      "dateLabel": "Sabtu, 27 Okt",
      "orderCount": 8,
      "amount": 15000,
      "shipping": 15000,
      "incentive": 0
    }
  ]
}
```

### 6.3 Rincian Pendapatan per Periode
**`GET /driver/income/history/{id}`** (`app/rincian-pendapatan/[id].tsx`)

- **Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "summary": {
      "id": "daily-1",
      "dateLabel": "Sabtu, 27 Okt",
      "orderCount": 8,
      "amount": 15000,
      "shipping": 15000,
      "incentive": 0
    },
    "orders": [
      {
        "id": "1",
        "orderCode": "#BP-1",
        "customerName": "Ibu Hj. Siti Rahmawati",
        "total": 14500,
        "completedAt": "05:49 WIB"
      }
    ]
  }
}
```

### 6.4 Riwayat Pesanan Selesai
**`GET /driver/orders/history?page=1&limit=20`** (`app/riwayat-pesanan.tsx`)

- **Response `200 OK`:** List item `{ id, orderCode, customerName, total, completedAt }`.

---

## 7. Dompet Driver (`store/walletStore.ts`, `services/bank.ts`, `services/pin.ts`)

### 7.1 Ringkasan Saldo & Riwayat Transaksi
**`GET /driver/wallet`** & **`GET /driver/wallet/transactions?filter=all`** (`filter`: `"all" | "in" | "out"`)

- **Response `GET /driver/wallet`:**
```json
{
  "success": true,
  "data": {
    "balance": 342500,
    "mainAccount": "BCA •••• 8821 (Budi S.)",
    "ownerName": "Budi Santoso"
  }
}
```
- **Response `GET /driver/wallet/transactions`:**
```json
{
  "success": true,
  "data": [
    {
      "id": "t1",
      "title": "Pembayaran",
      "createdAt": 1734588900000,
      "amount": 87500,
      "kind": "payment",
      "status": "success"
    },
    {
      "id": "t2",
      "title": "Dana dikembalikan",
      "createdAt": 1734502500000,
      "amount": -150000,
      "kind": "refund",
      "status": "success"
    }
  ]
}
```

### 7.2 Isi Saldo (Top Up)
1. **Buat Permintaan Top Up:** **`POST /driver/wallet/topup`** (`app/isi-saldo.tsx`)
   - Request: `{ "amount": 50000, "method": "bca" }` (`method`: `"bca" | "qris"`, minimal `10000`)
   - Response `201 Created`:
     ```json
     {
       "success": true,
       "data": {
         "txId": "TOP-BCA-20261219-8821",
         "amount": 50000,
         "method": "bca",
         "vaNumber": "8271081288997712",
         "qrisString": null,
         "expiresAt": "2026-12-20T06:00:00Z"
       }
     }
     ```
2. **Cek Status Pembayaran Top Up:** **`GET /driver/wallet/topup/{txId}/status`** (`app/konfirmasi-isi-saldo.tsx`)
   - Response `200 OK`:
     ```json
     {
       "success": true,
       "data": {
         "txId": "TOP-BCA-20261219-8821",
         "status": "paid",
         "paidAt": "2026-12-19T06:05:00Z",
         "newBalance": 392500
       }
     }
     ```

### 7.3 Transfer / Pencairan Dana ke Bank
1. **Cek Rekening Tujuan:** **`POST /driver/wallet/bank-lookup`** (`services/bank.ts`)
   - Request: `{ "bankId": "bca", "accountNumber": "5410982312" }`
   - Response `200 OK`: `{ "success": true, "data": { "ownerName": "BUDI SANTOSO" } }`
   - Response `404 Not Found`: Rekening tidak ditemukan.
2. **Eksekusi Transfer (dengan PIN 4 Digit):** **`POST /driver/wallet/transfer`** (`app/pin-transfer.tsx`)
   - Request:
     ```json
     {
       "idempotencyKey": "TRF-BCA-20261219-1234",
       "bankId": "bca",
       "accountNumber": "5410982312",
       "ownerName": "BUDI SANTOSO",
       "amount": 100000,
       "note": "Tarik mingguan",
       "pin": "1234"
     }
     ```
   - Response `200 OK`:
     ```json
     {
       "success": true,
       "data": {
         "txId": "TRF-BCA-20261219-1234",
         "status": "success",
         "amount": 100000,
         "newBalance": 242500,
         "createdAt": "2026-12-19T06:12:00Z"
       }
     }
     ```
   - Error `401/403`: `INVALID_PIN`; Error `400`: `INSUFFICIENT_BALANCE` atau `BELOW_MINIMUM_TRANSFER`.

---

## 8. Profil, Kendaraan & Pembaruan Dokumen (`store/profileStore.ts`)

### 8.1 Get Profil Lengkap
**`GET /driver/profile`** (`hooks/useDriverProfile.ts`)

- **Response `200 OK`:**
```json
{
  "success": true,
  "data": {
    "driverId": "#SM-DRV-88219",
    "name": "Budi Santoso",
    "phone": "81298432211",
    "phoneActive": true,
    "avatarUrl": null,
    "autoAccept": false,
    "vehicle": {
      "brand": "Honda",
      "model": "Vario 160 CBS",
      "color": "Hitam",
      "plate": "B 4821 TZF",
      "year": "2022"
    },
    "simStatus": {
      "label": "SIM C Driver",
      "verified": true,
      "simNumber": "123456789012",
      "simExpiry": "31/12/2027",
      "expiryYear": "2027",
      "pending": false
    },
    "vehicleYearPending": false,
    "pendingSim": null,
    "pendingVehicleYear": null,
    "stats": {
      "rating": 4.98,
      "ratingCount": 1420,
      "successDeliveries": 3284
    }
  }
}
```

### 8.2 Update Profil & Preferensi
- **`PATCH /driver/profile`** (`app/edit-profil.tsx`)
  - Request: `{ "name": "Budi Santoso", "phone": "81298432211", "avatarUrl": "https://..." }`
- **`PATCH /driver/preferences`** (`app/(tabs)/profil.tsx`)
  - Request: `{ "autoAccept": true }`

### 8.3 Update Data Kendaraan (Langsung)
- **`PATCH /driver/vehicle`** (`app/edit-kendaraan.tsx` & `app/perbarui-tahun-kendaraan.tsx`)
  - Request: `{ "brand": "Honda", "model": "Vario 160 CBS", "plate": "B 4821 TZF", "color": "Hitam" }`

### 8.4 Pengajuan Pembaruan SIM C (Perlu Verifikasi Admin)
- **`POST /driver/profile/sim-update`** (`app/perbarui-sim.tsx`)
  - Request: `{ "simNumber": "123456789012", "simExpiry": "31/12/2030", "simPhotoUrl": "https://..." }`
  - Response `202 Accepted`:
    ```json
    {
      "success": true,
      "data": {
        "ticket": "#UPD-SIM-20261219-001",
        "submittedAt": "2026-12-19T06:20:00Z",
        "status": "pending"
      }
    }
    ```

### 8.5 Pengajuan Pembaruan Tahun Kendaraan & STNK (Perlu Verifikasi Admin)
- **`POST /driver/profile/vehicle-year-update`** (`app/perbarui-tahun-kendaraan.tsx`)
  - Request: `{ "year": "2024", "stnkPhotoUrl": "https://..." }`
  - Response `202 Accepted`:
    ```json
    {
      "success": true,
      "data": {
        "ticket": "#UPD-THN-20261219-001",
        "submittedAt": "2026-12-19T06:25:00Z",
        "status": "pending"
      }
    }
    ```

---

## 9. Ringkasan Mapping File `services/` ke Endpoint

| File Service | Fungsi Utama | Endpoint Backend |
| --- | --- | --- |
| `services/api.ts` | Axios instance, auth header, refresh token, media upload | `POST /media/upload` |
| `services/otp.ts` | `requestOtp`, `verifyOtp` | `POST /auth/otp/request`, `POST /auth/otp/verify` |
| `services/pin.ts` | `saveAccountPin`, `verifyPin` | `POST /auth/pin`, `POST /driver/wallet/transfer` |
| `services/auth.ts` | Registrasi, status review, revisi, SOP, logout | `POST /driver/registration`, `GET /driver/registration/status`, `POST /driver/registration/revision`, `POST /driver/sop/acknowledge`, `POST /auth/logout` |
| `services/orders.ts` | Status online, lokasi, accept/reject batch, bukti pickup, status antar, complete, history | `PATCH /driver/status`, `POST /driver/location`, `POST /orders/batches/{id}/accept`, `POST /orders/{id}/pickup-proof`, `PATCH /orders/batches/{id}/delivering`, `POST /orders/{id}/complete`, `GET /orders/active`, `GET /driver/orders/history` |
| `services/bank.ts` | `lookupAccountName` | `POST /driver/wallet/bank-lookup` |
| `services/roadDistance.ts` | Perhitungan jarak antar titik (opsional jika dihitung backend/Google Directions) | `GET /orders/route-distance` *(opsional)* |
