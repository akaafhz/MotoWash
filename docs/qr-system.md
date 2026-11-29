# Spesifikasi Sistem QR Code Tiket MotoWash

Dokumen ini menjelaskan standar implementasi QR Code pada aplikasi MotoWash, mulai dari pembuatan token di backend hingga perenderan pada antarmuka pengguna Vue 3 dan pemindaian oleh kamera fisik.

---

## 1. Standar QR Code (ISO/IEC 18004)

Sebelumnya, MotoWash menggunakan komponen `QRPlaceholder.vue` yang hanya menghasilkan pola SVG pseudo-random dekoratif. Pola tersebut **tidak dapat dibaca oleh kamera fisik atau scanner barcode**.

Sistem saat ini mengadopsi standar internasional **ISO/IEC 18004** menggunakan package Javascript `qrcode` (`^1.5.4`):
- **Matrix 2D Barcode**: Menghasilkan matrix modul data, finder patterns, alignment patterns, dan timing patterns yang valid.
- **Tingkat Koreksi Kesalahan (Error Correction Level)**: Menggunakan Level **M (Medium - 15%)** atau Level **H (High - 30%)**, sehingga QR tetap terbaca dengan baik meskipun layar ponsel pengguna memiliki pantulan cahaya atau goresan ringan.
- **Quiet Zone / Margin**: Margin minimal sebesar 4 modul di sekeliling kode QR untuk memastikan sensor kamera mengenali batas kode QR secara akurat.
- **Kontras Tinggi**: Warna modul murni `#000000` di atas latar belakang `#FFFFFF`.

---

## 2. Struktur Token QR (`qr_token`)

Token QR dihasilkan secara acak dan terjamin unik oleh Laravel Backend:

```text
MW1:<RANDOM_24_CHARACTERS>
```

Contoh:
```text
MW1:RPTO3OOHQXDEXUCBLYEY0ZAN
```

### Karakteristik Token:
1. **Awalan Standar `MW1:`**: Menandakan format protokol MotoWash Versi 1. Memudahkan parser ESP32-CAM memfilter kode barcode lain yang tidak relevan.
2. **Kerahasiaan Data (No PII)**: Token **TIDAK MENGANDUNG** data pribadi pengguna (seperti nomor telepon, email, atau plat nomor). Jika kode QR tertangkap kamera pihak ketiga, privasi customer tetap terlindungi.
3. **Panjang Karakter Optimal**: Panjang total 28 karakter menghasilkan ukuran QR yang kompak (Versi 2 atau 3), sehingga modul baris/kolom tidak terlalu rapat dan sangat mudah dibaca oleh sensor kamera berbiaya rendah seperti OV2640.

---

## 3. Penyimpanan & Hashing Database

Untuk menjamin performa tinggi dan keamanan:
- **`qr_token`**: Disimpan pada tabel `bookings` untuk ditampilkan kembali pada tiket customer.
- **`qr_token_hash`**: Disimpan dalam bentuk hash **SHA-256** berindeks (`INDEX`).
  ```php
  $hash = hash('sha256', $token);
  ```
- **Pencarian Cepat**: Saat scanner mengirim `qr_token`, backend mencari booking menggunakan:
  ```php
  $hash = hash('sha256', $qrToken);
  $booking = Booking::where('qr_token_hash', $hash)->first();
  ```
  Hal ini memanfaatkan indeks B-Tree database secara instan tanpa perlu query regex atau scan tabel penuh.
- **Masa Berlaku (`qr_token_expires_at`)**: Tanggal kedaluwarsa opsional (misal 24 jam setelah jadwal booking dibuat).

---

## 4. Komponen Vue 3 (`QRCodeDisplay.vue`)

Komponen `QRCodeDisplay.vue` (`resources/js/components/QRCodeDisplay.vue`) digunakan di seluruh dashboard customer dan admin:

### Contoh Penggunaan:
```vue
<template>
    <QRCodeDisplay
        :value="booking.qr_token"
        :size="200"
        :margin="2"
        error-correction-level="M"
    />
</template>

<script setup>
import QRCodeDisplay from '@/components/QRCodeDisplay.vue';
</script>
```

### Props Komponen:
| Prop | Tipe | Default | Keterangan |
| :--- | :--- | :--- | :--- |
| `value` | `String` | `''` | Isi data QR Token yang akan dienkode |
| `size` | `Number` | `200` | Dimensi lebar & tinggi canvas dalam pixel |
| `margin` | `Number` | `2` | Lebar quiet zone (margin luar) |
| `errorCorrectionLevel` | `String` | `'M'` | Koreksi error (`'L'`, `'M'`, `'Q'`, `'H'`) |
| `colorDark` | `String` | `'#000000'` | Warna modul QR |
| `colorLight` | `String` | `'#ffffff'` | Warna latar belakang QR |

---

## 5. Tips Pemindaian Layar Ponsel oleh ESP32-CAM

Agar kamera ESP32-CAM dengan sensor OV2640 dapat memindai QR Code dengan cepat di lapangan:
1. Pastikan kecerahan layar ponsel customer minimal 50%.
2. Jarak ideal kamera dengan layar HP adalah **15 cm hingga 25 cm**.
3. Gunakan pencahayaan yang cukup di area gate atau aktifkan LED flash bawaan ESP32 (GPIO 4) jika berada di tempat teduh/malam hari.
4. Hindari menutupi modul sudut QR (finder patterns).
