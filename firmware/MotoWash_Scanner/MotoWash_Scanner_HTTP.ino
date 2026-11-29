/**
 * ============================================================================
 * MotoWash IoT QR Scanner Firmware - Direct HTTP Mode
 * ============================================================================
 * Hardware        : ESP32-CAM (AI-Thinker module + OV2640 camera)
 * Decoding Engine : quirc library
 * Konektivitas    : Langsung HTTP POST ke Web Server Laravel
 * Endpoint Web    : http://<IP_SERVER_LARAVEL>:8000/api/v1/iot/scan
 *
 * Indikator:
 * - Flash LED (GPIO 4)   : Menyala singkat saat QR terdeteksi
 * - Status LED (GPIO 12) : Kedip saat koneksi WiFi, Nyala solid saat Siap
 * - Buzzer (GPIO 13)     : 2 beep pendek = Sukses, 1 beep panjang = Gagal
 * ============================================================================
 */

#include "esp_camera.h"
#include <WiFi.h>
#include <HTTPClient.h>
#include <ArduinoJson.h>
#include "quirc.h"

// ============================================================================
// 1. PINOUT ESP32-CAM AI-THINKER
// ============================================================================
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

#define FLASH_LED_PIN      4
#define STATUS_LED_PIN    12
#define BUZZER_PIN        13

// ============================================================================
// 2. KONFIGURASI WIFI & ALAMAT SERVER WEB
// ============================================================================
// Masukkan SSID & Password WiFi (atau Hotspot HP yang menghubungkan Laptop & ESP32)
const char* WIFI_SSID     = "NAMA_WIFI_ATAU_HOTSPOT";
const char* WIFI_PASS     = "PASSWORD_WIFI";

// Masukkan IP Laptop / Server Laravel yang menjalankan 'php artisan serve'
// Contoh: "http://192.168.1.10:8000/api/v1/iot/scan"
const char* SERVER_URL    = "http://192.168.1.10:8000/api/v1/iot/scan";

const char* DEVICE_ID     = "CAM-001";
const char* FIRMWARE_VER  = "2.0.0-http";

// ============================================================================
// 3. VARIABEL ENGINE QR & DEBOUNCE
// ============================================================================
struct quirc *qrDecoder = NULL;
String lastScannedToken = "";
unsigned long lastScanTime = 0;
const unsigned long DEBOUNCE_MS = 5000; // 5 detik jeda untuk token yang sama

// Prototipe Fungsi
void setupCamera();
void setupWiFi();
void triggerBuzzerSuccess();
void triggerBuzzerRejected();
void sendScanToServer(const String& qrToken);
String generateUUID();

void setup() {
  Serial.begin(115200);
  Serial.println("\n--- MotoWash ESP32-CAM Direct HTTP Scanner ---");

  pinMode(FLASH_LED_PIN, OUTPUT);
  pinMode(STATUS_LED_PIN, OUTPUT);
  pinMode(BUZZER_PIN, OUTPUT);

  digitalWrite(FLASH_LED_PIN, LOW);
  digitalWrite(STATUS_LED_PIN, LOW);
  digitalWrite(BUZZER_PIN, LOW);

  // Startup Beep & Flash test
  for (int i = 0; i < 3; i++) {
    digitalWrite(STATUS_LED_PIN, HIGH);
    delay(100);
    digitalWrite(STATUS_LED_PIN, LOW);
    delay(100);
  }

  setupCamera();

  // Inisialisasi decoder quirc (QVGA 320x240)
  qrDecoder = quirc_new();
  if (!qrDecoder || quirc_resize(qrDecoder, 320, 240) < 0) {
    Serial.println("[ERROR] Gagal inisialisasi engine decoder quirc!");
    while (true) { delay(1000); }
  }
  Serial.println("[OK] Engine QR quirc siap.");

  setupWiFi();
  digitalWrite(STATUS_LED_PIN, HIGH); // LED solid tanda siap scan
}

void loop() {
  if (WiFi.status() != WL_CONNECTED) {
    digitalWrite(STATUS_LED_PIN, LOW);
    setupWiFi();
    digitalWrite(STATUS_LED_PIN, HIGH);
  }

  // Ambil frame dari kamera
  camera_fb_t *fb = esp_camera_fb_get();
  if (!fb) {
    Serial.println("[CAM] Gagal capture frame.");
    delay(100);
    return;
  }

  // Isi buffer quirc dengan frame grayscale
  int w, h;
  uint8_t *quircBuf = quirc_begin(qrDecoder, &w, &h);
  memcpy(quircBuf, fb->buf, fb->len);
  quirc_end(qrDecoder);

  // Cek apakah ada QR terdeteksi
  int numCodes = quirc_count(qrDecoder);
  for (int i = 0; i < numCodes; i++) {
    struct quirc_code code;
    struct quirc_data data;
    quirc_extract(qrDecoder, i, &code);

    quirc_decode_error_t err = quirc_decode(&code, &data);
    if (err == QUIRC_SUCCESS) {
      String token = String((char*)data.payload).substring(0, data.payload_len);
      token.trim();

      // Cek prefix MotoWash 'MW1:'
      if (token.startsWith("MW1:")) {
        unsigned long now = millis();
        bool isSame = (token == lastScannedToken);
        bool withinDebounce = (now - lastScanTime < DEBOUNCE_MS);

        if (!isSame || !withinDebounce) {
          Serial.printf("\n[SCAN] QR MotoWash Terdeteksi: %s\n", token.c_str());

          // Flash LED feedback
          digitalWrite(FLASH_LED_PIN, HIGH);
          delay(80);
          digitalWrite(FLASH_LED_PIN, LOW);

          lastScannedToken = token;
          lastScanTime = now;

          // Kirim langsung ke Server Web Laravel
          sendScanToServer(token);
        }
      }
    }
  }

  esp_camera_fb_return(fb);
  delay(120); // Jeda antar pemrosesan frame
}

/**
 * Kirim hasil scan ke Server Web Laravel via HTTP POST
 */
void sendScanToServer(const String& qrToken) {
  if (WiFi.status() != WL_CONNECTED) {
    Serial.println("[HTTP] Tidak ada koneksi WiFi.");
    triggerBuzzerRejected();
    return;
  }

  HTTPClient http;
  http.begin(SERVER_URL);
  http.addHeader("Content-Type", "application/json");
  http.setTimeout(8000);

  StaticJsonDocument<256> doc;
  doc["event_id"] = generateUUID();
  doc["device_id"] = DEVICE_ID;
  doc["qr_token"] = qrToken;
  doc["firmware_version"] = FIRMWARE_VER;

  String requestBody;
  serializeJson(doc, requestBody);

  Serial.printf("[HTTP] Mengirim ke %s\n", SERVER_URL);
  Serial.printf("[HTTP] Payload: %s\n", requestBody.c_str());

  int httpCode = http.POST(requestBody);
  String response = http.getString();
  Serial.printf("[HTTP] Response Code: %d\n", httpCode);
  Serial.printf("[HTTP] Response Body: %s\n", response.c_str());

  if (httpCode >= 200 && httpCode < 300) {
    Serial.println("[OK] Scan Sukses Diterima Web!");
    triggerBuzzerSuccess();
  } else {
    Serial.println("[FAIL] Scan Ditolak / Gagal!");
    triggerBuzzerRejected();
  }

  http.end();
}

void triggerBuzzerSuccess() {
  digitalWrite(BUZZER_PIN, HIGH);
  delay(100);
  digitalWrite(BUZZER_PIN, LOW);
  delay(80);
  digitalWrite(BUZZER_PIN, HIGH);
  delay(100);
  digitalWrite(BUZZER_PIN, LOW);
}

void triggerBuzzerRejected() {
  digitalWrite(BUZZER_PIN, HIGH);
  delay(600);
  digitalWrite(BUZZER_PIN, LOW);
}

void setupCamera() {
  camera_config_t config;
  config.ledc_channel = LEDC_CHANNEL_0;
  config.ledc_timer   = LEDC_TIMER_0;
  config.pin_d0       = Y2_GPIO_NUM;
  config.pin_d1       = Y3_GPIO_NUM;
  config.pin_d2       = Y4_GPIO_NUM;
  config.pin_d3       = Y5_GPIO_NUM;
  config.pin_d4       = Y6_GPIO_NUM;
  config.pin_d5       = Y7_GPIO_NUM;
  config.pin_d6       = Y8_GPIO_NUM;
  config.pin_d7       = Y9_GPIO_NUM;
  config.pin_xclk     = XCLK_GPIO_NUM;
  config.pin_pclk     = PCLK_GPIO_NUM;
  config.pin_vsync    = VSYNC_GPIO_NUM;
  config.pin_href     = HREF_GPIO_NUM;
  config.pin_sccb_sda = SIOD_GPIO_NUM;
  config.pin_sccb_scl = SIOC_GPIO_NUM;
  config.pin_pwdn     = PWDN_GPIO_NUM;
  config.pin_reset    = RESET_GPIO_NUM;
  config.xclk_freq_hz = 20000000;
  config.pixel_format = PIXFORMAT_GRAYSCALE; // Format abu-abu optimal untuk QR
  config.frame_size   = FRAMESIZE_QVGA;        // 320x240 resolusi pas untuk decoder
  config.jpeg_quality = 12;
  config.fb_count     = 1;

  esp_err_t err = esp_camera_init(&config);
  if (err != ESP_OK) {
    Serial.printf("[ERROR] Inisialisasi kamera gagal (0x%x)\n", err);
    while (true) { delay(1000); }
  }

  // Kalibrasi sensor agar kontras QR tajam
  sensor_t *s = esp_camera_sensor_get();
  if (s) {
    s->set_contrast(s, 2);
    s->set_brightness(s, 1);
    s->set_whitebal(s, 1);
  }

  Serial.println("[OK] Kamera OV2640 terkalibrasi.");
}

void setupWiFi() {
  Serial.printf("\nMenghubungkan ke WiFi: %s ", WIFI_SSID);
  WiFi.mode(WIFI_STA);
  WiFi.begin(WIFI_SSID, WIFI_PASS);

  int attempts = 0;
  while (WiFi.status() != WL_CONNECTED && attempts < 30) {
    digitalWrite(STATUS_LED_PIN, !digitalRead(STATUS_LED_PIN)); // Blink
    delay(500);
    Serial.print(".");
    attempts++;
  }

  if (WiFi.status() == WL_CONNECTED) {
    Serial.println("\n[OK] WiFi Terhubung!");
    Serial.print("IP ESP32-CAM: ");
    Serial.println(WiFi.localIP());
  } else {
    Serial.println("\n[WARN] Gagal konek WiFi, mengulang...");
  }
}

String generateUUID() {
  char uuid[37];
  uint32_t r1 = esp_random();
  uint32_t r2 = esp_random();
  uint32_t r3 = esp_random();
  uint32_t r4 = esp_random();

  snprintf(uuid, sizeof(uuid),
    "%08x-%04x-4%03x-%04x-%04x%08x",
    r1,
    (r2 >> 16) & 0xFFFF,
    (r2 & 0x0FFF),
    ((r3 >> 16) & 0x3FFF) | 0x8000,
    (r3 & 0xFFFF),
    r4
  );
  return String(uuid);
}
