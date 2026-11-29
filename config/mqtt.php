<?php

return [
    'host' => env('MQTT_HOST', '127.0.0.1'),
    'port' => (int) env('MQTT_PORT', 1883),
    'username' => env('MQTT_USERNAME', null),
    'password' => env('MQTT_PASSWORD', null),
    'client_id' => env('MQTT_CLIENT_ID', 'motowash-laravel-subscriber'),
    'use_tls' => filter_var(env('MQTT_TLS', false), FILTER_VALIDATE_BOOLEAN),
    'scan_topic' => env('MQTT_SCAN_TOPIC', 'motowash/devices/+/scan'),
    'response_topic_prefix' => env('MQTT_RESPONSE_TOPIC_PREFIX', 'motowash/devices'),
    'keep_alive' => (int) env('MQTT_KEEP_ALIVE', 60),
    'connect_timeout' => (int) env('MQTT_CONNECT_TIMEOUT', 10),
    'socket_timeout' => (int) env('MQTT_SOCKET_TIMEOUT', 10),
    'ca_file' => env('MQTT_CA_FILE', null),
];
