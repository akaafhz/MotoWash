# Arsitektur Sistem MotoWash IoT QR Scanner & MQTT

Dokumen ini menjelaskan arsitektur menyeluruh sistem digital antrean cuci motor MotoWash yang terintegrasi dengan pemindai QR berbasis perangkat IoT (ESP32-CAM) dan protokol MQTT.

---

## 1. Diagram Alur Data Sistem

```text
[ CUSTOMER ]
     │
     │ 1. Buat Booking Cuci/Service via Website
     ▼
[ LARAVEL BACKEND (API) ]
     │
     │ 2. Simpan Booking ke Database
     │ 3. Generate QR Token Unik ("MW1:...") & SHA-256 Hash
     ▼
[ VUE 3 FRONTEND ]
     │
     │ 4. Render QR Code Standar (ISO/IEC 18004)
     ▼
[ LAYAR HP CUSTOMER ]
     │
     │ 5. Tunjukkan QR Code pada gate masuk / bay cuci
     ▼
[ ESP32-CAM + OV2640 ]
     │
     │ 6. Ambil Gambar & Decode Barcode/QR
     │ 7. Ekstrak QR Token
     │ 8. Format JSON Payload (event_id, device_id, qr_token, scanned_at)
     ▼
[ MOSQUITTO MQTT BROKER ] (QoS 1)
     │
     │ Topic: motowash/devices/{device_id}/scan
     ▼
[ LARAVEL MQTT SUBSCRIBER ] (`php artisan mqtt:subscribe`)
     │
     │ 9. Terima Pesan MQTT QoS 1
     │ 10. Validasi Struktur Payload & Event ID
     ▼
[ QUEUE SCAN VALIDATION SERVICE ] (`QueueScanService`)
     │
     ├─► a. Cek Idempotency Event ID (cegah duplikasi)
     ├─► b. Validasi Device Terdaftar & Aktif
     ├─► c. Verifikasi Topic cocok dengan device_id
     ├─► d. Cari Booking berdasarkan SHA-256 hash dari QR Token
     ├─► e. Validasi Status Booking & Masa Berlaku
     ├─► f. Cek Aturan Transisi Status Perangkat (ScanRule)
     │
     ▼
[ DATABASE TRANSACTION (MySQL) ]
     │
     ├─► Update Status Booking (menunggu -> dipanggil -> proses -> selesai)
     ├─► Update Heartbeat & Status Device (online, last_seen_at)
     └─► Simpan Audit Log ke tabel `scan_logs`
     │
     ▼
[ LARAVEL BROADCASTING / WEBSOCKET ]
     │
     ├─► Event `QueueStatusUpdated`
     ├─► Event `DeviceStatusUpdated`
     └─► Event `QrScanProcessed`
     │
     ▼
[ DASHBOARD REALTIME ]
     ├─► Admin Dashboard (IoT Device Monitor & Scan Logs)
     ├─► Customer Dashboard (Status Tiket & Nomor Antrean)
     └─► Washer Dashboard (Tugas Siap Dicuci & Timer Pengerjaan)
```

---

## 2. Prinsip Keamanan & Desain Arsitektur

1. **Backend sebagai Single Source of Truth**:
   - ESP32-CAM tidak pernah diberikan akses langsung ke database MySQL.
   - ESP32-CAM hanya bertindak sebagai input sensor (membaca QR dan mem-publish payload ke broker MQTT).
   - Seluruh logika bisnis, otorisasi, dan validasi transisi antrean berada di Laravel backend.

2. **Idempotency Berbasis `event_id`**:
   - Setiap pemindaian oleh kamera diberi UUID unik (`event_id`).
   - Jika terjadi network retransmit atau pengiriman ulang karena QoS 1, Laravel memeriksa apakah `event_id` tersebut sudah pernah diproses. Jika sudah, pesan diabaikan tanpa mengubah status antrean lagi.

3. **QR Token Hashing**:
   - Token asli berbentuk string unik berawalan `MW1:` (misal `MW1:7KQ89E...`).
   - Token di-hash menggunakan SHA-256 dan disimpan pada kolom `qr_token_hash` yang terindeks di database. Pencarian record booking dilakukan melalui hash untuk memastikan query berkecepatan tinggi $O(1)$ dan aman.

4. **Transisi Status Terkendali Berbasis Aturan (Scan Rules)**:
   - Admin menentukan aturan transisi per perangkat di database (`scan_rules`), misalnya:
     - `CAM-001` (Gerbang Masuk): `menunggu` $\rightarrow$ `dipanggil`
     - `CAM-002` (Bay Cuci 1): `dipanggil` $\rightarrow$ `proses`
     - `CAM-003` (Pintu Keluar): `proses` $\rightarrow$ `selesai`
   - ESP32-CAM tidak menentukan status baru secara bebas; status ditentukan murni oleh konfigurasi perangkat di backend.

5. **Isolasi Kegagalan & Resiliensi**:
   - Kegagalan pengiriman pesan realtime (Broadcasting) tidak membatalkan transaksi perubahan status antrean di database.
   - Jika subscriber MQTT terputus dari broker, terdapat mekanisme auto-reconnect berkala tanpa mematikan aplikasi.
