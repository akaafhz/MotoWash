# Spesifikasi Topic & Payload MQTT MotoWash

Dokumen ini mendefinisikan standar kontrak komunikasi data antara perangkat IoT (ESP32-CAM) dan Backend Laravel MotoWash melalui broker MQTT.

---

## 1. Desain Topic MQTT

Format topic mengikuti struktur hirarki hierarki RESTful yang bersih:

```text
motowash/devices/{device_id}/scan
```

### Aturan Topic:
- `{device_id}`: Pengenal unik perangkat dalam huruf kapital alfanumerik dan tanda hubung, contoh: `CAM-001`, `CAM-GATE-IN`, `CAM-BAY-02`.
- Laravel subscriber mendengarkan wildcard topic:
  ```text
  motowash/devices/+/scan
  ```
- **Karakteristik Transmisi**:
  - **QoS Level**: **1 (At least once delivery)**. Memastikan pesan scan tidak hilang meskipun terjadi fluktuasi sinyal WiFi sesaat.
  - **Retain Flag**: **`false` (WAJIB)**. Pesan scan berisi event waktu nyata; tidak boleh di-retain oleh broker agar broker tidak mengirim ulang data scan usang ketika subscriber baru terhubung.

---

## 2. Struktur Payload Scan (JSON)

Setiap pemindaian QR oleh ESP32-CAM harus dipublikasikan dalam format JSON berbobot ringan:

```json
{
  "event_id": "a5e8f4c2-9e58-48be-8f43-3bbfef2a54b9",
  "device_id": "CAM-001",
  "qr_token": "MW1:7KQ89EVXYZ1234567890ABCD",
  "scanned_at": "2026-11-17T08:30:00Z",
  "firmware_version": "1.0.0"
}
```

---

## 3. Definisi Field & Aturan Validasi

| Field Name | Type | Wajib? | Keterangan & Aturan |
| :--- | :--- | :--- | :--- |
| `event_id` | String (UUID v4) | **Ya** | UUID unik per event scan. Digunakan oleh Laravel untuk menjamin **idempotency**. Jika pesan berulang terkirim kembali oleh QoS 1, pesan kedua akan diabaikan. |
| `device_id` | String | **Ya** | Identifier perangkat scanner. Harus cocok persis dengan nama device yang terdaftar di database dan topic pemanggil. |
| `qr_token` | String | **Ya** | Token hasil pembacaan QR Code kamera. Format valid: diawali `MW1:` dengan panjang total minimal 28 karakter. |
| `scanned_at` | String (ISO 8601) | Opsional | Timestamp saat kamera membaca QR (`YYYY-MM-DDTHH:mm:ssZ`). Jika tidak disertakan, Laravel menggunakan waktu penerimaan server `now()`. |
| `firmware_version`| String | Opsional | Versi firmware ESP32-CAM (misal `"1.0.0"`). Disimpan untuk audit dan monitoring kesehatan firmware. |

---

## 4. Validasi Keamanan Backend

Saat payload diterima, `QueueScanService` menjalankan 8 tahap validasi sebelum memperbarui data antrean:

1. **Payload Structure Check**: Memastikan JSON valid dan memiliki `event_id`, `device_id`, dan `qr_token`.
2. **Idempotency Check**: Memeriksa apakah `event_id` sudah ada di tabel `scan_logs`. Jika ada, tolak sebagai `duplicate`.
3. **Device Registration & Status**: Memeriksa tabel `devices`. Jika tidak ditemukan $\rightarrow$ `unregistered`. Jika `is_active = false` $\rightarrow$ `disabled`.
4. **Topic Consistency**: Memeriksa apakah `{device_id}` pada topic cocok dengan `payload.device_id`.
5. **Token Verification**: Menghitung `hash('sha256', qr_token)` dan mencari pada kolom `qr_token_hash` tabel `bookings`.
6. **Booking Expiration & State**:
   - Jika `qr_token_expires_at` sudah lewat $\rightarrow$ `expired`.
   - Jika booking berstatus `selesai` $\rightarrow$ `already_finished`.
   - Jika booking berstatus `dilewati` $\rightarrow$ `skipped`.
7. **Transition Rule Check**: Memeriksa tabel `scan_rules` untuk `device_id` dan `from_status = booking.status`. Jika tidak ada aturan yang cocok $\rightarrow$ `invalid_transition`.
8. **Database Transaction**: Mengubah status antrean, memperbarui `last_seen_at` perangkat, mencatat riwayat pemindaian ke `scan_logs`, dan memancarkan event realtime ke frontend.

---

## 5. Contoh Respon Hasil Pemrosesan

### Berhasil (Status Accepted)
```json
{
  "success": true,
  "status": "accepted",
  "message": "Scan berhasil: status A-01 diperbarui menjadi dipanggil.",
  "previous_status": "menunggu",
  "new_status": "dipanggil",
  "booking": {
    "id": 1,
    "queue_number": "A-01",
    "status": "dipanggil"
  }
}
```

### Ditolak (Status Rejected)
```json
{
  "success": false,
  "status": "rejected",
  "message": "Booking nomor A-01 sudah berstatus selesai.",
  "rejection_reason": "Booking nomor A-01 sudah berstatus selesai."
}
```

### Duplikat (Status Duplicate)
```json
{
  "success": false,
  "status": "duplicate",
  "message": "Event scan duplikat telah diproses sebelumnya."
}
```
