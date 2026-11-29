# MotoWash 🛵 — IoT QR Scanner & MQTT Integration

Platform antrean cuci dan servis motor digital terpadu yang dilengkapi sistem pemindai QR Code berbasis IoT (ESP32-CAM) dan integrasi protokol MQTT (Mosquitto).

MotoWash menggunakan Laravel 13 sebagai backend API & pemrosesan event antrean, serta Vue 3 sebagai Single Page Application (SPA) untuk antarmuka Customer, Washer, dan Admin.

---

## 📑 Daftar Isi Dokumentasi Lengkap

Untuk panduan teknis mendalam, silakan merujuk pada dokumentasi di direktori [`docs/`](docs/):

1. **[Arsitektur Sistem](docs/architecture.md)** — Alur end-to-end Customer $\rightarrow$ Laravel $\rightarrow$ QR Code $\rightarrow$ ESP32-CAM $\rightarrow$ Mosquitto $\rightarrow$ Subscriber $\rightarrow$ MySQL $\rightarrow$ Realtime UI.
2. **[Panduan Instalasi & Konfigurasi Mosquitto MQTT](docs/mqtt-setup.md)** — Instalasi broker di Windows/Linux, autentikasi, file ACL, dan konfigurasi SSL/TLS.
3. **[Spesifikasi Topic & Payload MQTT](docs/mqtt-topic-payload.md)** — Format topic `motowash/devices/{device_id}/scan`, JSON schema QoS 1, dan definisi field.
4. **[Sistem QR Code & Token Keamanan](docs/qr-system.md)** — Standar ISO/IEC 18004, format token `MW1:...`, SHA-256 hash lookup, dan komponen Vue 3.
5. **[Panduan Integrasi Hardware ESP32-CAM](docs/esp32-cam-integration.md)** — Integrasi kamera OV2640, pinout multi-board, anti-duplicate debounce, dan flashing firmware.
6. **[Panduan Pengujian & Simulasi Sistem](docs/testing.md)** — Uji coba melalui Artisan CLI, Web Admin Simulator, Mosquitto CLI, dan Automated PHPUnit tests.
7. **[Template Firmware Arduino ESP32-CAM](firmware/MotoWash_Scanner/MotoWash_Scanner.ino)** — Source code C++ siap upload ke modul ESP32-CAM.

---

## ✨ Fitur Utama

### 1. Customer
- Registrasi dan login akun dengan Laravel Sanctum.
- Booking Cuci Motor (Rp15.000, estimasi 15 menit) dan Service Motor (pengecekan awal Rp10.000, estimasi 20 menit).
- **Tiket QR Pass Standar (ISO/IEC 18004)**: Kode QR nyata berkontras tinggi dan margin cukup yang siap dipindai kamera ESP32-CAM dari layar smartphone.
- Pemantauan nomor antrean dan status pengerjaan secara berkala.

### 2. Washer
- Board antrean tugas masuk (`Cuci Motor` & `Service Motor`).
- Mendukung pemanggilan status `Dipanggil` hasil pemindaian kamera gerbang.
- Tombol mulai pencucian dengan timer otomatis dan visual progress ring.
- Penyelesaian pencucian motor dan pencatatan riwayat hari ini.

### 3. Admin & IoT Management
- **Dashboard Statistik**: Monitoring antrean, kapasitas bay, dan total pendapatan.
- **IoT Device Management (`/admin/iot`)**:
  - Pendaftaran dan pengelolaan modul ESP32-CAM.
  - Pengaturan nama, lokasi gate/bay, dan MQTT topic.
  - Switch aktivasi perangkat (aktif/nonaktif) dan status heartbeat online/offline.
  - Konfigurasi aturan transisi status (contoh: `menunggu` $\rightarrow$ `dipanggil`, `dipanggil` $\rightarrow$ `proses`, `proses` $\rightarrow$ `selesai`).
- **Monitoring Scan Realtime**: Log pemindaian lengkap (waktu, ID device, nomor antrean, status transisi, dan alasan penolakan jika gagal).
- **Simulator Scan Terintegrasi**: Fasilitas simulasi pemindaian QR langsung dari browser tanpa memerlukan hardware fisik saat tahap pengembangan.

### 4. IoT & MQTT Backend Engine
- **MQTT QoS 1 Subscriber**: Command artisan `php artisan mqtt:subscribe` dengan penanganan reconnect otomatis dan pemrosesan asinkron.
- **Idempotency Berbasis `event_id`**: Menjamin pesan MQTT berulang akibat network retransmission tidak menggandakan perubahan antrean.
- **Keamanan Data**: ESP32-CAM tidak pernah mengakses database langsung; seluruh validasi hak akses dan status dilakukan oleh `QueueScanService` di Laravel.

---

## 🛠️ Tech Stack

| Layer | Teknologi |
| :--- | :--- |
| **Backend** | Laravel 13, PHP 8.3+, Laravel Sanctum, `php-mqtt/client` |
| **Frontend** | Vue 3 (Composition API), Pinia, Vue Router, `qrcode` |
| **Styling** | Tailwind CSS v4, Custom CSS Variables (Dark/Light mode) |
| **Build Tool** | Vite 8 |
| **IoT / Protokol** | ESP32-CAM (OV2640), Mosquitto MQTT Broker (QoS 1) |
| **Database** | MySQL (Produksi & Local) / SQLite (Unit & Feature Testing) |
| **Testing** | PHPUnit (Feature Tests) |

---

## 🚀 Panduan Memulai Cepat

### 1. Clone & Setup Dependency
```bash
git clone https://github.com/akaafhz/MotoWash.git
cd MotoWash

# Install PHP dependencies
composer install

# Install Frontend dependencies
npm install
```

### 2. Konfigurasi Environment (`.env`)
Salin file `.env.example`:
```bash
# Windows
copy .env.example .env

# Linux / macOS
cp .env.example .env

php artisan key:generate
```

Sesuaikan database MySQL dan broker MQTT di `.env`:
```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=motowash
DB_USERNAME=root
DB_PASSWORD=

MQTT_HOST=127.0.0.1
MQTT_PORT=1883
MQTT_USERNAME=
MQTT_PASSWORD=
MQTT_CLIENT_ID=motowash-subscriber
MQTT_SCAN_TOPIC=motowash/devices/+/scan
```

### 3. Migrasi & Seeder Database
```bash
php artisan migrate
php artisan db:seed
```
*Seeder akan membuat akun demo, daftar booking contoh dengan token QR valid, serta default perangkat IoT (`CAM-001`, `CAM-002`, `CAM-003`) beserta aturan transisinya.*

### 4. Menjalankan Aplikasi

Jalankan service berikut pada terminal terpisah:

- **Terminal 1 (Backend Web Server)**:
  ```bash
  php artisan serve
  ```
- **Terminal 2 (Frontend Vite)**:
  ```bash
  npm run dev
  ```
- **Terminal 3 (MQTT Subscriber)** *(opsional saat menguji hardware)*:
  ```bash
  php artisan mqtt:subscribe
  ```

Buka browser pada: `http://localhost:8000`

---

## 🧪 Simulasi & Pengujian

### A. Uji Coba Cepat dengan Simulator CLI
Untuk menguji alur transisi tanpa perangkat keras fisik:
```bash
# Menjalankan pemindaian otomatis pada antrean yang sedang menunggu
php artisan mqtt:simulate-scan

# Simulasi dengan parameter spesifik
php artisan mqtt:simulate-scan --queue=A-01 --device=CAM-001
```

### B. Menjalankan Automated Feature Tests
```bash
# Jalankan seluruh test suite IoT & MQTT
php artisan test --filter=IotMqttQrTest

# Jalankan seluruh test suite aplikasi
php artisan test
```

---

## 👤 Akun Pengguna Demo

| Role | Email | Password | Akses Halaman |
| :--- | :--- | :--- | :--- |
| **Customer** | `customer@motowash.id` | `password` | Buat Booking, Tiket QR Pass, Cek Status |
| **Washer** | `washer@motowash.id` | `password` | Board Pengerjaan Cuci & Servis, Timer |
| **Admin** | `admin@motowash.id` | `password` | Statistik Bay, Panggil Antrean, IoT Management |

---

## 🔒 Lisensi
Proyek ini dikembangkan di bawah lisensi MIT.
