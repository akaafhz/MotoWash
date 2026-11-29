# Panduan Integrasi Hardware ESP32-CAM (IoT Scanner)

Dokumen ini menjelaskan integrasi perangkat keras ESP32-CAM dengan sensor OV2640 ke sistem MotoWash melalui jaringan WiFi dan MQTT.

---

## 1. Filosofi Hardware-Agnostik

Karena terdapat berbagai varian modul ESP32-CAM di pasaran (AI-Thinker, TTGO T-Camera, M5Stack Timer Camera, ESP-EYE, Wrover-KIT) dengan pemetaan GPIO pinout yang berbeda-beda, sistem MotoWash mengadopsi prinsip **Hardware-Agnostik**:
- **Tidak ada hardcoding pinout kamera di sisi backend**.
- Backend hanya menetapkan **kontrak payload MQTT**:
  ```text
  Topic: motowash/devices/{DEVICE_ID}/scan
  QoS  : 1
  ```
- Firmware modular (`firmware/MotoWash_Scanner/MotoWash_Scanner.ino`) memungkinkan pengguna memilih model modul kamera cukup dengan mengubah satu baris `#define CAMERA_MODEL_...`.

---

## 2. Pemetaan Pinout Kamera Populer

### A. AI-Thinker ESP32-CAM (Paling Umum & Terjangkau)
```c
#define PWDN_GPIO_NUM     32
#define RESET_GPIO_NUM    -1
#define XCLK_GPIO_NUM      0
#define SIOD_GPIO_NUM     26
#define SIOC_GPIO_NUM     27
#define Y9_GPIO_NUM       35
#define Y8_GPIO_NUM       34
#define Y7_GPIO_NUM       39
#define Y6_GPIO_NUM       36
#define Y5_GPIO_NUM       21
#define Y4_GPIO_NUM       19
#define Y3_GPIO_NUM       18
#define Y2_GPIO_NUM        5
#define VSYNC_GPIO_NUM    25
#define HREF_GPIO_NUM     23
#define PCLK_GPIO_NUM     22
#define LED_FLASH_PIN      4
```

### B. TTGO T-Camera
```c
#define PWDN_GPIO_NUM     26
#define RESET_GPIO_NUM    -1
#define XCLK_GPIO_NUM     32
#define SIOD_GPIO_NUM     13
#define SIOC_GPIO_NUM     12
#define Y9_GPIO_NUM       39
#define Y8_GPIO_NUM       36
#define Y7_GPIO_NUM       23
#define Y6_GPIO_NUM       18
#define Y5_GPIO_NUM       15
#define Y4_GPIO_NUM        4
#define Y3_GPIO_NUM       14
#define Y2_GPIO_NUM        5
#define VSYNC_GPIO_NUM    27
#define HREF_GPIO_NUM     25
#define PCLK_GPIO_NUM     19
```

---

## 3. Fitur Utama Firmware Scanner

File firmware lengkap tersedia pada:
[`firmware/MotoWash_Scanner/MotoWash_Scanner.ino`](file:///D:/STM%20PEMBANGUNAN%20YOGYAKARTA/CLASS%20XII/SEMESTER%201/Kejuruan/KIK%20%28selasa%29/Tugas/Project/MotoWash/firmware/MotoWash_Scanner/MotoWash_Scanner.ino)

### A. Debounce / Anti-Spam Timer
Kamera OV2640 membaca frame hingga 10-15 frame per detik. Jika customer menahan layar ponsel selama 3 detik, kamera dapat mendeteksi kode QR yang sama puluhan kali.
Firmware MotoWash menerapkan debounce:
```cpp
const unsigned long DEBOUNCE_INTERVAL_MS = 5000; // 5 detik
if (detectedToken == lastScannedToken && (millis() - lastScanTimestamp < DEBOUNCE_INTERVAL_MS)) {
    // Abaikan scan yang berulang dalam rentang 5 detik
    return;
}
```

### B. Pembangkitan UUID Acak (`event_id`)
Setiap kali QR baru dibaca, ESP32 membangkitkan UUID v4 acak melalui fungsi `generateUUID()` menggunakan generator angka acak hardware chip ESP32 (`esp_random()`).

### C. Transmisi MQTT QoS 1
Publikasi dilakukan menggunakan `PubSubClient`:
```cpp
mqttClient.publish(mqtt_scan_topic, payloadBuffer, false);
```
Dengan parameter retain = `false`.

### D. Indikator Visual (LED Flash / Buzzer)
Saat token berawalan `MW1:` berhasil dibaca dan dipublikasikan, GPIO 4 (LED flash) menyala selama 80 milidetik sebagai feedback visual kepada pengguna bahwa tiket telah terbaca.

---

## 4. Panduan Flashing Firmware ke ESP32-CAM

### Kebutuhan:
1. Modul ESP32-CAM + Kamera OV2640.
2. Modul USB to TTL Serial (FTDI FT232RL atau CP2102) dengan jumper tegangan disetel ke **5V**.
3. Kabel jumper.

### Wiring Flash Mode (USB-TTL ke ESP32-CAM):
| Pin USB-TTL | Pin ESP32-CAM | Keterangan |
| :--- | :--- | :--- |
| **5V / VCC** | **5V** | Sumber daya utama |
| **GND** | **GND** | Ground bersama |
| **TX** | **U0R (GPIO 3)** | Serial RX ESP32 |
| **RX** | **U0T (GPIO 1)** | Serial TX ESP32 |
| - | **GPIO 0 dihubungkan ke GND** | **WAJIB untuk masuk Flash/Bootloader Mode** |

### Langkah Flashing via Arduino IDE:
1. Buka Arduino IDE (versi 2.x disarankan).
2. Install board **ESP32 by Espressif Systems** via Board Manager.
3. Install library berikut via Library Manager:
   - `PubSubClient` by Nick O'Leary
   - `ArduinoJson` by Benoît Blanchon
4. Pilih board: **AI Thinker ESP32-CAM**.
5. Sesuaikan parameter pada kode:
   - `WIFI_SSID` dan `WIFI_PASSWORD`
   - `MQTT_SERVER` (IP komputer host broker)
   - `DEVICE_ID` (misal `CAM-001`, `CAM-002`, `CAM-003`)
6. Hubungkan GPIO 0 ke GND, lalu tekan tombol **RST (Reset)** pada ESP32-CAM.
7. Klik tombol **Upload** di Arduino IDE.
8. Setelah pesan *Leaving... Hard resetting via RTS pin...*, lepas kabel jumper antara GPIO 0 dan GND.
9. Tekan tombol **RST** sekali lagi.
10. Buka Serial Monitor pada baud rate **115200** untuk melihat status koneksi WiFi dan MQTT.
