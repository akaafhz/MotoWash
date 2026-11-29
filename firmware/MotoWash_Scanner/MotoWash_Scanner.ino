/**
 * ============================================================================
 * MotoWash IoT QR Scanner Firmware v2.0.0
 * ============================================================================
 * Target Hardware : ESP32-CAM (AI-Thinker module with OV2640 camera)
 * Decoding Engine : quirc library (real-time QR code decoder)
 * Protocol        : MQTT with TLS (MQTTS) over WiFi
 * Broker          : HiveMQ Cloud (Port 8883)
 * Publish Topic   : motowash/devices/{DEVICE_ID}/scan
 * Subscribe Topic : motowash/devices/{DEVICE_ID}/response
 *
 * Pin Assignments:
 * - Camera        : AI-Thinker standard OV2640 pinout
 * - Flash LED     : GPIO 4 (onboard high-brightness flash)
 * - Status LED    : GPIO 12 (Blink = connecting, Solid ON = ready, Flash = scan)
 * - Buzzer        : GPIO 13 (2 short beeps = success, 1 long beep = rejected)
 *
 * Dependencies (Install via Arduino Library Manager or GitHub):
 * - PubSubClient (by Nick O'Leary)
 * - ArduinoJson (by Benoît Blanchon) ^6.21.0 or ^7.0.0
 * - quirc (by dlbeer / Arduino Library Manager)
 * ============================================================================
 */

#include "esp_camera.h"
#include <WiFi.h>
#include <WiFiClientSecure.h>
#include <PubSubClient.h>
#include <ArduinoJson.h>
#include "quirc.h"

// ============================================================================
// 1. PIN & HARDWARE CONFIGURATION (ESP32-CAM AI-THINKER)
// ============================================================================
#define CAMERA_MODEL_AI_THINKER

#if defined(CAMERA_MODEL_AI_THINKER)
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
#endif

// External indicator pins
#define STATUS_LED_PIN      12   // Status indicator LED (Active HIGH)
#define BUZZER_PIN          13   // Piezo / Active Buzzer (Active HIGH)

// ============================================================================
// 2. NETWORK & HIVEMQ CLOUD MQTT CREDENTIALS
// ============================================================================
// WiFi Configuration
const char* WIFI_SSID       = "YOUR_WIFI_SSID";
const char* WIFI_PASSWORD   = "YOUR_WIFI_PASSWORD";

// HiveMQ Cloud MQTT Broker (TLS required on port 8883)
// Free cluster URL example: "xxxxxxxxxxxx.s1.eu.hivemq.cloud" or "broker.hivemq.cloud"
const char* MQTT_SERVER     = "broker.hivemq.cloud";
const int   MQTT_PORT       = 8883;
const char* MQTT_USER       = "your_hivemq_username";
const char* MQTT_PASS       = "your_hivemq_password";

// Device Identifier
const char* DEVICE_ID       = "CAM-001";
const char* FIRMWARE_VER    = "2.0.0";

// MQTT Topics
char mqtt_scan_topic[64];
char mqtt_resp_topic[64];

// ============================================================================
// 3. INTERNAL STATE & OBJECTS
// ============================================================================
WiFiClientSecure netClient;
PubSubClient mqttClient(netClient);

// quirc QR code recognizer instance
struct quirc *qrDecoder = NULL;

// Debouncing / anti-spam variables
String lastScannedToken = "";
unsigned long lastScanTimestamp = 0;
const unsigned long DEBOUNCE_INTERVAL_MS = 5000; // 5 seconds debounce for same token

// Exponential backoff variables
unsigned long wifiBackoffMs = 1000;
unsigned long lastWiFiAttempt = 0;
const unsigned long WIFI_MAX_BACKOFF_MS = 30000;

unsigned long mqttBackoffMs = 2000;
unsigned long lastMqttAttempt = 0;
const unsigned long MQTT_MAX_BACKOFF_MS = 60000;

// LED Blink state tracking for non-blocking animation
unsigned long lastLedBlinkTime = 0;
bool ledBlinkState = false;

// ============================================================================
// 4. FUNCTION DECLARATIONS
// ============================================================================
void setupHardwarePins();
void startupSequence();
void setupCamera();
void setupQuirc();
void handleWiFiReconnect();
void handleMqttReconnect();
void mqttCallback(char* topic, byte* payload, unsigned int length);
bool publishScanEvent(const String& qrToken);
void handleDetectedQR(const String& token);
String generateUUID();
void buzzerBeep(int durationMs);
void buzzerSuccess();
void buzzerRejected();
void updateStatusLedBlink(unsigned long intervalMs);

// ============================================================================
// 5. ARDUINO SETUP
// ============================================================================
void setup() {
  Serial.begin(115200);
  delay(100);
  Serial.println();
  Serial.println(F("===================================================="));
  Serial.println(F("   MotoWash IoT QR Scanner v2.0.0 (quirc + TLS)    "));
  Serial.println(F("===================================================="));
  Serial.printf("[INIT] Device ID: %s | Firmware: %s\n", DEVICE_ID, FIRMWARE_VER);

  // Initialize GPIO pins
  setupHardwarePins();

  // Startup sequence: flash status LED & flash 3 times
  startupSequence();

  // Format MQTT topics dynamically based on DEVICE_ID
  snprintf(mqtt_scan_topic, sizeof(mqtt_scan_topic), "motowash/devices/%s/scan", DEVICE_ID);
  snprintf(mqtt_resp_topic, sizeof(mqtt_resp_topic), "motowash/devices/%s/response", DEVICE_ID);
  Serial.printf("[INIT] Scan Publish Topic    : %s\n", mqtt_scan_topic);
  Serial.printf("[INIT] Response Sub Topic    : %s\n", mqtt_resp_topic);

  // Initialize Camera OV2640 (QVGA 320x240 Grayscale)
  setupCamera();

  // Initialize quirc QR decoder
  setupQuirc();

  // Configure TLS connection for HiveMQ Cloud
  // Disables root CA certificate verification while retaining full TLS 1.2/1.3 encryption
  netClient.setInsecure();

  // Configure MQTT client
  mqttClient.setServer(MQTT_SERVER, MQTT_PORT);
  mqttClient.setCallback(mqttCallback);
  mqttClient.setBufferSize(512); // Buffer size for JSON scan payload
  mqttClient.setKeepAlive(60);
  mqttClient.setSocketTimeout(15);

  // Initial WiFi Connection
  handleWiFiReconnect();
}

// ============================================================================
// 6. MAIN LOOP
// ============================================================================
void loop() {
  // 1. Maintain WiFi Connection
  if (WiFi.status() != WL_CONNECTED) {
    digitalWrite(STATUS_LED_PIN, LOW);
    handleWiFiReconnect();
    return;
  }

  // 2. Maintain MQTT Connection
  if (!mqttClient.connected()) {
    handleMqttReconnect();
    if (!mqttClient.connected()) {
      return; // Do not process frames while MQTT broker is disconnected
    }
  }

  // MQTT keep-alive & process incoming messages
  mqttClient.loop();

  // Status LED: Solid ON when fully connected and operational
  digitalWrite(STATUS_LED_PIN, HIGH);

  // 3. Check quirc recognizer validity
  if (qrDecoder == NULL) {
    Serial.println(F("[ERROR] quirc recognizer not initialized. Re-attempting..."));
    setupQuirc();
    delay(1000);
    return;
  }

  // 4. Capture camera frame (QVGA 320x240 Grayscale)
  camera_fb_t *fb = esp_camera_fb_get();
  if (!fb) {
    Serial.println(F("[CAMERA] Frame capture failed!"));
    delay(100);
    return;
  }

  // 5. Feed frame data into quirc decoder
  int w = 0, h = 0;
  uint8_t *qrBuffer = quirc_begin(qrDecoder, &w, &h);
  if (qrBuffer != NULL) {
    // Copy grayscale pixels into quirc's internal processing buffer
    size_t copyBytes = (fb->len < (size_t)(w * h)) ? fb->len : (size_t)(w * h);
    memcpy(qrBuffer, fb->buf, copyBytes);

    // Return the frame buffer immediately to free camera DMA memory
    esp_camera_fb_return(fb);
    fb = NULL;

    // Run QR code detection algorithms
    quirc_end(qrDecoder);

    int numCodes = quirc_count(qrDecoder);
    for (int i = 0; i < numCodes; i++) {
      struct quirc_code code;
      struct quirc_data data;

      quirc_extract(qrDecoder, i, &code);
      quirc_decode_error_t err = quirc_decode(&code, &data);

      if (err == QUIRC_SUCCESS) {
        // Extract decoded text payload safely
        int len = data.payload_len;
        if (len > 255) len = 255;
        char tokenBuf[256];
        memcpy(tokenBuf, data.payload, len);
        tokenBuf[len] = '\0';
        String detectedToken = String(tokenBuf);

        Serial.printf("[QR] Successfully decoded %d bytes: '%s'\n", data.payload_len, detectedToken.c_str());
        handleDetectedQR(detectedToken);
      } else {
        Serial.printf("[QR] Identified QR grid, decode failed: %s\n", quirc_strerror(err));
      }
    }
  }

  // Ensure camera frame buffer is always returned
  if (fb != NULL) {
    esp_camera_fb_return(fb);
  }

  // Yield briefly to let WiFi and TLS background stacks execute
  delay(30);
}

// ============================================================================
// 7. QR CODE PROCESSING & DEBOUNCING
// ============================================================================
void handleDetectedQR(const String& token) {
  // Validate MotoWash prefix "MW1:"
  if (!token.startsWith("MW1:")) {
    Serial.printf("[SCAN] Ignored QR token (does not match 'MW1:' prefix): %s\n", token.c_str());
    return;
  }

  // Debouncing: prevent duplicate scans if scanned within DEBOUNCE_INTERVAL_MS
  unsigned long now = millis();
  bool isSameToken = (token == lastScannedToken);
  bool withinDebounce = (now - lastScanTimestamp < DEBOUNCE_INTERVAL_MS);

  if (isSameToken && withinDebounce) {
    Serial.printf("[SCAN] Debounced token '%s' (wait %lums)\n", token.c_str(), DEBOUNCE_INTERVAL_MS - (now - lastScanTimestamp));
    return;
  }

  Serial.printf("[SCAN] >>> Valid MotoWash QR Detected: %s <<<\n", token.c_str());

  // Visual feedback: Flash LED briefly (80ms)
  #ifdef FLASH_LED_PIN
    digitalWrite(FLASH_LED_PIN, HIGH);
  #endif
  digitalWrite(STATUS_LED_PIN, LOW); // Brief dip on status LED
  delay(80);
  #ifdef FLASH_LED_PIN
    digitalWrite(FLASH_LED_PIN, LOW);
  #endif
  digitalWrite(STATUS_LED_PIN, HIGH);

  // Publish event to MQTT broker
  if (publishScanEvent(token)) {
    lastScannedToken = token;
    lastScanTimestamp = now;
  }
}

/**
 * Publish Scan Event payload to MQTT topic with QoS 1
 */
bool publishScanEvent(const String& qrToken) {
  if (!mqttClient.connected()) {
    Serial.println(F("[MQTT] Error: Cannot publish, broker disconnected!"));
    buzzerRejected();
    return false;
  }

  #if ARDUINOJSON_VERSION_MAJOR >= 7
    JsonDocument doc;
  #else
    StaticJsonDocument<384> doc;
  #endif

  String eventId = generateUUID();

  doc["event_id"] = eventId;
  doc["device_id"] = DEVICE_ID;
  doc["qr_token"] = qrToken;
  doc["scanned_at"] = ""; // Left blank so backend records exact server timestamp
  doc["firmware_version"] = FIRMWARE_VER;

  char payloadBuffer[384];
  serializeJson(doc, payloadBuffer, sizeof(payloadBuffer));

  Serial.printf("[MQTT] Publishing scan to topic: %s\n", mqtt_scan_topic);
  Serial.printf("[MQTT] Payload: %s\n", payloadBuffer);

  boolean published = mqttClient.publish(mqtt_scan_topic, payloadBuffer, false);
  if (published) {
    Serial.println(F("[MQTT] Scan event successfully published. Awaiting server response..."));
    return true;
  } else {
    Serial.println(F("[MQTT] Failed to publish scan event!"));
    buzzerRejected();
    return false;
  }
}

// ============================================================================
// 8. MQTT INCOMING RESPONSE HANDLER (SERVER FEEDBACK)
// ============================================================================
void mqttCallback(char* topic, byte* payload, unsigned int length) {
  Serial.printf("\n[MQTT RX] Received message on topic: %s (length: %u)\n", topic, length);

  char messageBuffer[512];
  if (length >= sizeof(messageBuffer)) {
    length = sizeof(messageBuffer) - 1;
  }
  memcpy(messageBuffer, payload, length);
  messageBuffer[length] = '\0';
  Serial.printf("[MQTT RX] Payload: %s\n", messageBuffer);

  #if ARDUINOJSON_VERSION_MAJOR >= 7
    JsonDocument doc;
  #else
    StaticJsonDocument<512> doc;
  #endif

  DeserializationError err = deserializeJson(doc, messageBuffer);
  if (err) {
    Serial.printf("[JSON] Deserialization error: %s\n", err.c_str());
    return;
  }

  // Parse server response fields
  bool isSuccess = false;
  if (doc["success"].is<bool>()) {
    isSuccess = doc["success"].as<bool>();
  } else if (doc["status"].is<const char*>()) {
    const char* status = doc["status"].as<const char*>();
    isSuccess = (strcmp(status, "accepted") == 0 || strcmp(status, "success") == 0);
  }

  const char* message = doc["message"] | "";
  const char* queueNumber = doc["queue_number"] | "";
  const char* newStatus = doc["new_status"] | "";

  if (isSuccess) {
    Serial.println(F("===================================================="));
    Serial.printf(" [SUCCESS] Scan Accepted by Server!\n");
    if (strlen(queueNumber) > 0) {
      Serial.printf(" Queue: %s | New Status: %s\n", queueNumber, newStatus);
    }
    Serial.printf(" Message: %s\n", message);
    Serial.println(F("===================================================="));
    buzzerSuccess(); // 2 short beeps
  } else {
    Serial.println(F("===================================================="));
    Serial.printf(" [REJECTED] Scan Rejected by Server!\n");
    Serial.printf(" Reason: %s\n", message);
    Serial.println(F("===================================================="));
    buzzerRejected(); // 1 long beep
  }
}

// ============================================================================
// 9. RECONNECTION LOGIC WITH EXPONENTIAL BACKOFF
// ============================================================================
void handleWiFiReconnect() {
  unsigned long now = millis();
  if (now - lastWiFiAttempt < wifiBackoffMs && lastWiFiAttempt != 0) {
    updateStatusLedBlink(250);
    return;
  }

  lastWiFiAttempt = now;
  Serial.printf("[WIFI] Connecting to SSID: '%s' (backoff: %lums)...\n", WIFI_SSID, wifiBackoffMs);

  WiFi.mode(WIFI_STA);
  WiFi.disconnect();
  delay(50);
  WiFi.begin(WIFI_SSID, WIFI_PASSWORD);

  // Wait up to 5 seconds while blinking LED
  unsigned long start = millis();
  while (WiFi.status() != WL_CONNECTED && millis() - start < 5000) {
    updateStatusLedBlink(150);
    delay(50);
  }

  if (WiFi.status() == WL_CONNECTED) {
    Serial.println(F("[WIFI] Connected successfully!"));
    Serial.print(F("[WIFI] IP Address: "));
    Serial.println(WiFi.localIP());
    Serial.printf("[WIFI] RSSI Signal: %d dBm\n", WiFi.RSSI());
    wifiBackoffMs = 1000; // Reset backoff on success
  } else {
    Serial.println(F("[WIFI] Connection failed. Backing off..."));
    wifiBackoffMs = min(wifiBackoffMs * 2, WIFI_MAX_BACKOFF_MS);
  }
}

void handleMqttReconnect() {
  unsigned long now = millis();
  if (now - lastMqttAttempt < mqttBackoffMs && lastMqttAttempt != 0) {
    updateStatusLedBlink(300);
    return;
  }

  lastMqttAttempt = now;
  Serial.printf("[MQTT] Connecting to HiveMQ broker %s:%d via TLS (backoff: %lums)...\n",
                MQTT_SERVER, MQTT_PORT, mqttBackoffMs);

  updateStatusLedBlink(100);

  // Generate randomized client identifier
  String clientId = "ESP32Cam-" + String(DEVICE_ID) + "-" + String(random(0xffff), HEX);

  if (mqttClient.connect(clientId.c_str(), MQTT_USER, MQTT_PASS)) {
    Serial.println(F("[MQTT] Connected successfully to HiveMQ Cloud broker!"));
    mqttBackoffMs = 2000; // Reset backoff on success

    // Subscribe to response topic
    boolean subscribed = mqttClient.subscribe(mqtt_resp_topic, 1);
    if (subscribed) {
      Serial.printf("[MQTT] Subscribed to topic: %s (QoS 1)\n", mqtt_resp_topic);
    } else {
      Serial.printf("[MQTT] WARNING: Failed to subscribe to: %s\n", mqtt_resp_topic);
    }

    digitalWrite(STATUS_LED_PIN, HIGH); // Solid ON when fully ready
  } else {
    Serial.printf("[MQTT] Connection failed, rc=%d. Next attempt in %lums\n",
                  mqttClient.state(), mqttBackoffMs);
    mqttBackoffMs = min(mqttBackoffMs * 2, MQTT_MAX_BACKOFF_MS);
    digitalWrite(STATUS_LED_PIN, LOW);
  }
}

// ============================================================================
// 10. HARDWARE INITIALIZATION
// ============================================================================
void setupHardwarePins() {
  // Initialize status LED
  pinMode(STATUS_LED_PIN, OUTPUT);
  digitalWrite(STATUS_LED_PIN, LOW);

  // Initialize Buzzer
  pinMode(BUZZER_PIN, OUTPUT);
  digitalWrite(BUZZER_PIN, LOW);

  // Initialize Camera Flash LED
  #ifdef FLASH_LED_PIN
    pinMode(FLASH_LED_PIN, OUTPUT);
    digitalWrite(FLASH_LED_PIN, LOW);
  #endif

  Serial.println(F("[INIT] GPIO pins configured (Status LED: 12, Buzzer: 13, Flash: 4)."));
}

void startupSequence() {
  Serial.println(F("[SYSTEM] Running startup sequence: 3 LED flashes..."));
  for (int i = 0; i < 3; i++) {
    digitalWrite(STATUS_LED_PIN, HIGH);
    #ifdef FLASH_LED_PIN
      digitalWrite(FLASH_LED_PIN, HIGH);
    #endif
    delay(150);
    digitalWrite(STATUS_LED_PIN, LOW);
    #ifdef FLASH_LED_PIN
      digitalWrite(FLASH_LED_PIN, LOW);
    #endif
    delay(150);
  }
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
  config.pixel_format = PIXFORMAT_GRAYSCALE; // 8-bit Grayscale optimal for quirc QR decoding
  config.frame_size   = FRAMESIZE_QVGA;        // 320x240 provides sharp edges and rapid decode
  config.jpeg_quality = 12;
  config.fb_count     = 1;                     // Frame buffer management: 1 frame at a time

  // Check PSRAM availability
  if (psramFound()) {
    Serial.printf("[CAMERA] PSRAM detected: %d bytes available\n", ESP.getPsramSize());
  } else {
    Serial.println(F("[CAMERA] Notice: PSRAM not detected, using internal DRAM."));
  }

  esp_err_t err = esp_camera_init(&config);
  if (err != ESP_OK) {
    Serial.printf("[CAMERA] FATAL ERROR: Camera init failed with error 0x%x\n", err);
    buzzerRejected();
    while (true) {
      digitalWrite(STATUS_LED_PIN, !digitalRead(STATUS_LED_PIN));
      delay(200);
    }
  }

  // Optimize camera sensor settings for QR barcode detection
  sensor_t *s = esp_camera_sensor_get();
  if (s != NULL) {
    s->set_brightness(s, 1);     // Increase brightness slightly
    s->set_contrast(s, 2);       // Boost contrast (+2) for sharper QR black/white edges
    s->set_sharpness(s, 1);      // Sharpen edges
    s->set_whitebal(s, 1);       // Enable auto white balance
    s->set_special_effect(s, 0); // No color filter
  }

  Serial.println(F("[CAMERA] OV2640 camera initialized successfully (QVGA 320x240 Grayscale)."));
}

void setupQuirc() {
  if (qrDecoder != NULL) {
    quirc_destroy(qrDecoder);
    qrDecoder = NULL;
  }

  Serial.println(F("[QUIRC] Allocating quirc decoder..."));
  qrDecoder = quirc_new();
  if (qrDecoder == NULL) {
    Serial.println(F("[QUIRC] FATAL ERROR: Failed to allocate quirc structure (out of memory)!"));
    return;
  }

  // Resize internal quirc image buffer to match QVGA resolution (320x240)
  if (quirc_resize(qrDecoder, 320, 240) < 0) {
    Serial.println(F("[QUIRC] FATAL ERROR: Failed to allocate quirc image buffer (320x240)!"));
    quirc_destroy(qrDecoder);
    qrDecoder = NULL;
    return;
  }

  Serial.println(F("[QUIRC] quirc decoder initialized successfully (320x240 buffer ready)."));
}

// ============================================================================
// 11. AUDIO & VISUAL FEEDBACK HELPERS
// ============================================================================
void buzzerBeep(int durationMs) {
  digitalWrite(BUZZER_PIN, HIGH);
  delay(durationMs);
  digitalWrite(BUZZER_PIN, LOW);
}

/**
 * Audio feedback: 2 short beeps for scan success / accepted
 */
void buzzerSuccess() {
  Serial.println(F("[AUDIO] Feedback: 2 short beeps (SUCCESS)"));
  buzzerBeep(100);
  delay(80);
  buzzerBeep(100);
}

/**
 * Audio feedback: 1 long beep for scan failed / rejected
 */
void buzzerRejected() {
  Serial.println(F("[AUDIO] Feedback: 1 long beep (REJECTED)"));
  buzzerBeep(600);
}

/**
 * Non-blocking status LED blinker for connection phases
 */
void updateStatusLedBlink(unsigned long intervalMs) {
  unsigned long now = millis();
  if (now - lastLedBlinkTime >= intervalMs) {
    lastLedBlinkTime = now;
    ledBlinkState = !ledBlinkState;
    digitalWrite(STATUS_LED_PIN, ledBlinkState ? HIGH : LOW);
  }
}

// ============================================================================
// 12. UTILITY FUNCTIONS
// ============================================================================
/**
 * Generate compliant RFC4122 Version 4 Pseudo-UUID using hardware TRNG
 */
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
