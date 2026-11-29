# MotoWash IoT QR Scanner Firmware (ESP32-CAM)

Firmware resmi untuk perangkat pemindai kode QR MotoWash berbasis mikrokontroler **ESP32-CAM (AI-Thinker)** dengan sensor kamera **OV2640**. Firmware ini menggunakan engine decoding QR **`quirc`** secara real-time, protokol **MQTT over TLS (MQTTS port 8883)** ke broker **HiveMQ Cloud**, serta indikator audio (**Buzzer**) dan visual (**Status LED & Flash LED**).

---

## 📋 Fitur Utama Firmware v2.0.0

1. **Decoding QR Real-Time**: Menggunakan engine C berkinerja tinggi `quirc` pada resolusi QVGA (320x240) grayscale.
2. **Validasi Format Token**: Hanya memproses token QR dengan prefix resmi MotoWash (`MW1:...`).
3. **MQTTS Berkeamanan Tinggi**: Koneksi terenkripsi TLS (Port 8883) langsung ke broker HiveMQ Cloud.
4. **Anti-Duplikat (Debouncing 5 Detik)**: Mencegah penembakan ganda saat pelanggan masih mengarahkan tiket QR ke kamera.
5. **Dua Arah (Pub/Sub Response)**:
   - Mengirim event scan ke `motowash/devices/{DEVICE_ID}/scan` (QoS 1).
   - Menerima umpan balik status dari server via `motowash/devices/{DEVICE_ID}/response`.
6. **Umpan Balik Audio Visual**:
   - **Buzzer (GPIO 13)**: 2 beep pendek saat scan sukses/diterima server; 1 beep panjang saat scan ditolak.
   - **Status LED (GPIO 12)**: Berkedip saat menyambung WiFi/MQTT; Solid ON saat standby & siap; Flash sekejap saat QR terbaca.
   - **Flash LED (GPIO 4)**: Menyala 80ms saat QR berhasil dideteksi.
   - **Startup Sequence**: Flash LED 3 kali saat booting sebagai self-test.
7. **Reconnection & Exponential Backoff**: Pemulihan otomatis saat jaringan WiFi atau broker terputus tanpa memblokir sistem.

---

## 🛠️ Kebutuhan Hardware & Wiring Diagram

### Komponen yang Diperlukan:
- 1x ESP32-CAM AI-Thinker Module + OV2640 Camera
- 1x USB-to-TTL FTDI Programmer (FT232RL / CP2102 / CH340)
- 1x Active Buzzer 3.3V / 5V
- 1x LED Indikator (Warna Hijau atau Biru) + Resistor 220Ω
- 1x Breadboard & Kabel Jumper
- Sumber Daya 5V minimal 1.5A–2A (ESP32-CAM membutuhkan arus puncak tinggi saat transmisi WiFi & Flash aktif)

### Tabel Pinout & Pengkabelan:

| Pin ESP32-CAM | Komponen / Perangkat | Catatan |
| :--- | :--- | :--- |
| **5V** | FTDI VCC (Atur jumper ke 5V) | Daya utama modul |
| **GND** | FTDI GND | Ground bersama |
| **U0TXD (GPIO 1)** | FTDI RX | Komunikasi Serial |
| **U0RXD (GPIO 3)** | FTDI TX | Komunikasi Serial |
| **GPIO 0** | FTDI GND *(Hanya saat Flashing)* | Hubungkan ke GND untuk masuk Flash Mode; lepas saat Run |
| **GPIO 12** | Anoda (+) Status LED via Resistor 220Ω | Katoda (-) LED ke GND. *Catatan: Jangan pull-up pin ini ke 3.3V saat boot* |
| **GPIO 13** | Positif (+) Buzzer | Negatif (-) Buzzer ke GND |
| **GPIO 4** | Flash LED (Internal On-board) | Flash putih bawaan modul |

---

## 💻 Persiapan Arduino IDE

### 1. Board Package ESP32
1. Buka Arduino IDE -> **File** -> **Preferences**.
2. Pada kolom **Additional Boards Manager URLs**, tambahkan URL resmi Espressif:
   ```text
   https://raw.githubusercontent.com/espressif/arduino-esp32/gh-pages/package_esp32_index.json
   ```
3. Buka **Tools** -> **Board** -> **Boards Manager...**
4. Cari `esp32` oleh **Espressif Systems** dan install versi terbaru (**v2.0.14** atau **v3.x**).

### 2. Library yang Wajib Diinstall
Buka **Sketch** -> **Include Library** -> **Manage Libraries...** lalu cari dan install:

1. **`PubSubClient`** oleh Nick O'Leary
2. **`ArduinoJson`** oleh Benoît Blanchon (Mendukung versi 6.x atau 7.x)
3. **`quirc`** Library QR:
   - Dapat diinstall melalui Library Manager dengan mencari `quirc` (oleh dlbeer atau ricky).
   - Atau unduh ZIP dari repository GitHub [dlbeer/quirc](https://github.com/dlbeer/quirc) dan tambahkan melalui **Sketch** -> **Include Library** -> **Add .ZIP Library...**.

### 3. Pengaturan Board (Tools Menu)
Konfigurasikan menu **Tools** persis seperti tabel berikut:

| Parameter | Nilai Pengaturan |
| :--- | :--- |
| **Board** | **ESP32 Wrover Module** (atau *AI Thinker ESP32-CAM*) |
| **Upload Speed** | `115200` (atau `921600` untuk upload cepat jika kabel stabil) |
| **Flash Frequency** | `80MHz` |
| **Flash Mode** | `QIO` |
| **Partition Scheme** | **Huge APP (3MB No OTA/1MB SPIFFS)** *(Wajib agar binary quirc + TLS muat)* |
| **Core Debug Level** | `None` (atau `Info` untuk debugging) |
| **PSRAM** | **Enabled** *(Sangat penting untuk buffer decode gambar QVGA)* |
| **CPU Frequency** | `240MHz (WiFi/BT)` |
| **Port** | Pilih Port COM USB FTDI Anda |

---

## ☁️ Konfigurasi HiveMQ Cloud MQTT Broker

1. Daftar akun gratis di [HiveMQ Cloud](https://console.hivemq.cloud/) (Tersedia Free Tier hingga 100 perangkat).
2. Buat Cluster baru (Serverless).
3. Salin **Cluster URL** (contoh: `d86f7b12345678.s1.eu.hivemq.cloud`).
4. Port default TLS adalah **`8883`**.
5. Buka tab **Access Management** pada konsol HiveMQ, buat user kredensial:
   - **Username**: misal `motowash_cam01`
   - **Password**: password yang kuat dan aman.
6. Buka file `MotoWash_Scanner.ino` dan sesuaikan nilai konstanta:
   ```cpp
   // WiFi
   const char* WIFI_SSID       = "WiFi_Bengkel_MotoWash";
   const char* WIFI_PASSWORD   = "password1234";

   // HiveMQ Cloud
   const char* MQTT_SERVER     = "d86f7b12345678.s1.eu.hivemq.cloud";
   const int   MQTT_PORT       = 8883;
   const char* MQTT_USER       = "motowash_cam01";
   const char* MQTT_PASS       = "password_anda";

   // Device ID
   const char* DEVICE_ID       = "CAM-001";
   ```

---

## ⚡ Langkah-Langkah Flashing ke ESP32-CAM

1. **Hubungkan FTDI ke ESP32-CAM**:
   - `FTDI 5V` ➔ `ESP32-CAM 5V`
   - `FTDI GND` ➔ `ESP32-CAM GND`
   - `FTDI RX` ➔ `ESP32-CAM U0TXD`
   - `FTDI TX` ➔ `ESP32-CAM U0RXD`
2. **Masuk Flash Mode**:
   - Pasang jumper antara **`GPIO 0`** ke **`GND`**.
   - Colokkan kabel USB FTDI ke komputer.
   - Tekan tombol **RST (Reset)** pada bagian bawah modul ESP32-CAM sekali.
3. **Upload Firmware**:
   - Buka `firmware/MotoWash_Scanner/MotoWash_Scanner.ino` di Arduino IDE.
   - Klik tombol **Upload** (panah kanan).
   - Tunggu hingga progress menunjukkan *Writing at 0x00010000... (100%)* dan *Hash of data verified*.
4. **Jalankan Firmware (Run Mode)**:
   - **Cabut jumper `GPIO 0` dari `GND`** (biarkan GPIO 0 mengambang).
   - Buka **Serial Monitor** pada baud rate **`115200`**.
   - Tekan tombol **RST (Reset)** pada ESP32-CAM.
   - Amati log booting pada Serial Monitor.

---

## 🔊 Status Indikator & Umpan Balik

### LED Status (GPIO 12):
- **Berkedip Cepat (150ms - 300ms)**: Sedang proses menghubungkan ke WiFi atau broker MQTT HiveMQ.
- **Menyala Terus (Solid ON)**: Sistem terhubung online ke HiveMQ Cloud dan siap memindai QR code.
- **Mati Sekejap & Flash LED 4 Menyala (80ms)**: Kode QR berhasil dibaca oleh modul.

### Buzzer (GPIO 13):
- **2 Beep Pendek (Pip-Pip)**: Scan diterima dan berhasil divalidasi oleh backend MotoWash.
- **1 Beep Panjang (Beeeep)**: Scan ditolak / QR kedaluwarsa / QR tidak terdaftar / Broker tidak tersambung.

---

## 📡 Format Payload MQTT

### 1. Publish: Scan Event
- **Topic**: `motowash/devices/{DEVICE_ID}/scan` (Contoh: `motowash/devices/CAM-001/scan`)
- **QoS**: `1`
- **Format JSON**:
  ```json
  {
    "event_id": "c1f7b889-4a3e-4d5f-9271-89a1b0234567",
    "device_id": "CAM-001",
    "qr_token": "MW1:YAH3-K92X-V4P1-T7QL-9921",
    "scanned_at": "",
    "firmware_version": "2.0.0"
  }
  ```

### 2. Subscribe: Scan Response
- **Topic**: `motowash/devices/{DEVICE_ID}/response` (Contoh: `motowash/devices/CAM-001/response`)
- **Format JSON**:
  ```json
  {
    "event_id": "c1f7b889-4a3e-4d5f-9271-89a1b0234567",
    "device_id": "CAM-001",
    "success": true,
    "status": "accepted",
    "message": "Scan berhasil: status A-01 diperbarui menjadi dipanggil.",
    "queue_number": "A-01",
    "new_status": "dipanggil",
    "timestamp": "2026-11-24T08:00:00+07:00"
  }
  ```

---

## ❓ Troubleshooting

| Masalah | Kemungkinan Penyebab | Solusi |
| :--- | :--- | :--- |
| **`Brownout detector was triggered`** | Arus daya tidak mencukupi saat radio WiFi menyala. | Gunakan adaptor 5V 2A tersendiri. Pasang kapasitor elektrolit 100uF - 470uF antara 5V dan GND ESP32-CAM. |
| **`Camera init failed with error 0x20003`** | Kabel pita kamera longgar atau tidak terkunci rapat. | Buka klip konektor FPC hitam, pasang ulang kabel pita kamera OV2640 hingga lurus, lalu kunci kembali. |
| **`quirc: out of memory`** | PSRAM belum diaktifkan pada Arduino IDE. | Pastikan menu **Tools -> PSRAM -> Enabled** sudah dipilih dan Partition Scheme adalah **Huge APP**. |
| **MQTT `rc=-2` / Gagal Konek HiveMQ** | Kredensial cluster salah atau TLS terblokir firewall. | Cek kembali Cluster Host URL, port 8883, serta username & password pada HiveMQ Cloud Console. |
| **Upload gagal: `Timed out waiting for packet header`** | GPIO 0 belum terhubung ke GND saat reset. | Pastikan GPIO 0 di-jumper ke GND sebelum modul di-reset, lalu ulangi upload. |
