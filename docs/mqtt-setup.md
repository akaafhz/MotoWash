# Panduan Instalasi & Konfigurasi Mosquitto MQTT Broker

Dokumen ini menjelaskan cara memasang, mengonfigurasi, dan mengamankan Mosquitto MQTT Broker untuk MotoWash pada sistem operasi Windows dan Linux.

---

## 1. Instalasi Mosquitto Broker

### A. Windows
1. Unduh installer resmi Eclipse Mosquitto versi Windows (64-bit) dari situs resmi:
   [https://mosquitto.org/download/](https://mosquitto.org/download/)
2. Jalankan file `.exe` dan ikuti panduan instalasi hingga selesai (direktori default: `C:\Program Files\mosquitto`).
3. Tambahkan path `C:\Program Files\mosquitto` ke System Environment Variables `PATH` agar perintah `mosquitto`, `mosquitto_pub`, dan `mosquitto_sub` dapat dipanggil dari terminal mana saja.

### B. Linux (Ubuntu / Debian)
```bash
sudo apt update
sudo apt install -y mosquitto mosquitto-clients
sudo systemctl enable mosquitto
sudo systemctl start mosquitto
```

---

## 2. File Konfigurasi (`mosquitto.conf`)

Buat atau perbarui file konfigurasi Mosquitto (di Windows: `C:\Program Files\mosquitto\mosquitto.conf` atau direktori project Anda):

```ini
# Port Listener Default
listener 1883 0.0.0.0
protocol mqtt

# Nonaktifkan koneksi anonymous pada produksi
allow_anonymous false

# File password autentikasi
password_file /etc/mosquitto/passwd
# Pada Windows gunakan path Windows, contoh:
# password_file C:\Program Files\mosquitto\passwd

# File Access Control List (ACL)
acl_file /etc/mosquitto/acl
# Pada Windows gunakan path Windows, contoh:
# acl_file C:\Program Files\mosquitto\acl

# Logging
log_dest stdout
log_type error
log_type warning
log_type notice
log_type information
connection_messages true
log_timestamp true
```

---

## 3. Autentikasi Pengguna (`password_file`)

Buat akun pengguna untuk Laravel subscriber dan perangkat kamera ESP32:

```bash
# 1. Buat file password dan akun untuk Laravel subscriber
mosquitto_passwd -c /etc/mosquitto/passwd laravel_sub

# 2. Tambahkan akun untuk perangkat scanner CAM-001, CAM-002, CAM-003
mosquitto_passwd /etc/mosquitto/passwd esp32_cam_001
mosquitto_passwd /etc/mosquitto/passwd esp32_cam_002
mosquitto_passwd /etc/mosquitto/passwd esp32_cam_003
```
*(Ketik password ketika diminta oleh CLI prompt).*

---

## 4. Konfigurasi Access Control List (`acl_file`)

Batasi akses publish dan subscribe per pengguna agar setiap perangkat hanya dapat mem-publish ke topiknya sendiri:

```text
# Aturan untuk Laravel Subscriber Backend
user laravel_sub
topic read motowash/devices/+/scan
topic read motowash/devices/+/status
topic write motowash/devices/+/command

# Aturan untuk ESP32 Gate Masuk (CAM-001)
user esp32_cam_001
topic write motowash/devices/CAM-001/scan
topic write motowash/devices/CAM-001/status
topic read motowash/devices/CAM-001/command

# Aturan untuk ESP32 Bay Cuci (CAM-002)
user esp32_cam_002
topic write motowash/devices/CAM-002/scan
topic write motowash/devices/CAM-002/status
topic read motowash/devices/CAM-002/command

# Aturan untuk ESP32 Gate Keluar (CAM-003)
user esp32_cam_003
topic write motowash/devices/CAM-003/scan
topic write motowash/devices/CAM-003/status
topic read motowash/devices/CAM-003/command
```

---

## 5. Konfigurasi TLS / SSL (Rekomendasi Produksi)

Untuk penggunaan publik atau jaringan terbuka di luar LAN, gunakan port 8883 dengan sertifikat SSL/TLS:

```ini
listener 8883 0.0.0.0
protocol mqtt
cafile /etc/mosquitto/certs/ca.crt
certfile /etc/mosquitto/certs/server.crt
keyfile /etc/mosquitto/certs/server.key
require_certificate false
```

Pada konfigurasi `.env` Laravel:
```env
MQTT_PORT=8883
MQTT_TLS=true
MQTT_TLS_VERIFY_PEER=true
MQTT_TLS_CA_FILE=/path/to/ca.crt
```

---

## 6. Konfigurasi Environment MotoWash (`.env`)

Sesuaikan parameter berikut pada file `.env` Laravel MotoWash:

```env
MQTT_HOST=127.0.0.1
MQTT_PORT=1883
MQTT_USERNAME=laravel_sub
MQTT_PASSWORD=rahasia_subscriber_anda
MQTT_CLIENT_ID=motowash-backend-subscriber
MQTT_TLS=false
MQTT_TLS_VERIFY_PEER=true
MQTT_TLS_CA_FILE=
MQTT_SCAN_TOPIC=motowash/devices/+/scan
MQTT_KEEP_ALIVE=60
MQTT_CONNECT_TIMEOUT=10
MQTT_AUTO_RECONNECT=true
```

---

## 7. Menjalankan Broker

### Windows
Buka Terminal/PowerShell:
```powershell
mosquitto -c "C:\Program Files\mosquitto\mosquitto.conf" -v
```

### Linux
```bash
sudo systemctl restart mosquitto
sudo systemctl status mosquitto
```
