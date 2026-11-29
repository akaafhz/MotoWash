# Panduan Pengujian & Simulasi Sistem IoT MotoWash

Dokumen ini menyediakan panduan langkah demi langkah untuk menguji seluruh komponen sistem IoT MotoWash, mulai dari MQTT Subscriber, validasi bisnis antrean, dashboard admin, hingga pengujian otomatis.

---

## 1. Metode Pengujian yang Tersedia

MotoWash menyediakan 4 lapis metode pengujian:
1. **Artisan Command CLI**: Simulasi scan langsung dari command line (`php artisan mqtt:simulate-scan`).
2. **Web Admin IoT Simulator**: Antarmuka visual simulator pemindaian di dashboard admin web.
3. **Mosquitto Client CLI (`mosquitto_pub`)**: Pengujian publish MQTT nyata melalui broker.
4. **Automated Feature Test (PHPUnit)**: Uji regresi otomatis mencakup 100% jalur kode (`php artisan test`).

---

## 2. Pengujian dengan Artisan Command CLI

### Langkah 1: Jalankan Subscriber MQTT (Background / Terminal 1)
Jika broker Mosquitto sedang aktif:
```bash
php artisan mqtt:subscribe
```
Command ini akan mendengarkan topic `motowash/devices/+/scan` secara terus-menerus.

### Langkah 2: Jalankan Simulasi Pemindaian (Terminal 2)
Gunakan perintah simulasi bawaan MotoWash:
```bash
# Menjalankan pemindaian interaktif
php artisan mqtt:simulate-scan
```

Argumen & Opsi yang Didukung:
```bash
# Simulasi dengan nomor antrean dan device tertentu
php artisan mqtt:simulate-scan --queue=A-01 --device=CAM-001

# Simulasi dengan event_id manual (untuk menguji de-duplikasi)
php artisan mqtt:simulate-scan --queue=A-01 --device=CAM-001 --event-id=UUID-12345

# Simulasi token acak yang tidak valid (menguji penolakan sistem)
php artisan mqtt:simulate-scan --token=MW1:INVALIDTOKEN99999999999999
```

Output terminal akan menampilkan detail transisi status dan hasil pencatatan ke tabel `scan_logs`.

---

## 3. Pengujian via Web Admin IoT Simulator

1. Buka browser dan login sebagai akun **Admin**:
   - URL: `http://localhost:8000/login`
   - Email: `admin@motowash.com`
   - Password: `password` (atau password default Anda)
2. Buka menu navigasi **IoT Management** atau akses URL:
   `http://localhost:8000/admin/iot`
3. Klik tab **Simulator Scan**:
   - Pilih perangkat (contoh: `CAM-001 - Gate Masuk`).
   - Pilih nomor antrean yang aktif atau masukkan QR Token manual.
   - Klik tombol **⚡ Kirim Simulasi Scan**.
4. Hasil pemrosesan akan langsung muncul seketika:
   - Status sebelum scan vs setelah scan.
   - Pesan keberhasilan atau alasan penolakan.
   - Tab **Monitoring Scan** akan otomatis terisi baris log baru.

---

## 4. Pengujian dengan Mosquitto CLI (`mosquitto_pub`)

Jika ingin menguji broker Mosquitto secara riil menggunakan terminal:

```bash
mosquitto_pub -h 127.0.0.1 -p 1883 -q 1 \
  -t "motowash/devices/CAM-001/scan" \
  -m "{\"event_id\":\"e1234567-89ab-4cde-0123-456789abcdef\",\"device_id\":\"CAM-001\",\"qr_token\":\"MW1:N3T6L9D0P2Q1V4X7Z8K3M5J2\",\"scanned_at\":\"2026-11-17T10:00:00Z\",\"firmware_version\":\"1.0.0\"}"
```

Amati terminal subscriber `php artisan mqtt:subscribe` untuk melihat penerimaan dan hasil pemrosesan pesan tersebut.

---

## 5. Skenario Pengujian Validasi & Hasil yang Diharapkan

| Skenario | Aksi | Ekspektasi Hasil |
| :--- | :--- | :--- |
| **Skenario 1**: Scan Valid di Gate Masuk | `CAM-001` memindai booking berstatus `menunggu` | Status booking berubah menjadi `dipanggil`. Tabel `scan_logs` mencatat `is_valid = true`. |
| **Skenario 2**: Scan Valid di Bay Cuci | `CAM-002` memindai booking berstatus `dipanggil` | Status booking berubah menjadi `proses`. Kolom `started_at` terisi timestamp pengerjaan. |
| **Skenario 3**: Scan Valid di Gate Keluar | `CAM-003` memindai booking berstatus `proses` | Status booking berubah menjadi `selesai`. Kolom `finished_at` terisi timestamp. |
| **Skenario 4**: Duplikasi Scan (Idempotency) | Kirim payload dengan `event_id` yang sama persis untuk kedua kalinya | Backend menolak scan (`status: duplicate`) tanpa mengubah status booking kembali. |
| **Skenario 5**: Perangkat Dinonaktifkan | Nonaktifkan switch `is_active` perangkat di menu IoT, lalu kirim scan | Backend menolak scan dengan alasan perangkat dinonaktifkan. |
| **Skenario 6**: Booking Selesai Dipindai Ulang | Memindai QR dari booking yang sudah berstatus `selesai` | Backend menolak dengan alasan booking sudah selesai. |
| **Skenario 7**: QR Token Tidak Dikenal | Memindai token palsu `MW1:BUKAN_TOKEN_VALID_DATABASE` | Backend menolak dengan alasan token QR tidak ditemukan atau tidak valid. |

---

## 6. Menjalankan Automated Feature Test Suite

MotoWash menyertakan test suite lengkap dengan SQLite in-memory untuk pengujian regresi:

```bash
# Menjalankan seluruh test feature IoT & MQTT
php artisan test --filter=IotMqttQrTest

# Menjalankan seluruh test pada repository
php artisan test
```

### Hasil yang Diharapkan:
```text
PASS  Tests\Feature\IotMqttQrTest
✓ booking creation generates valid qr token and hash
✓ queue scan service processes valid scan
✓ queue scan service prevents duplicate scan idempotency
✓ queue scan service rejects inactive or unregistered device
✓ queue scan service rejects finished booking
✓ admin iot management endpoints
✓ customer cannot access iot endpoints

Tests:    7 passed (48 assertions)
Duration: 0.65s
```
