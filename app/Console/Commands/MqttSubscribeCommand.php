<?php

namespace App\Console\Commands;

use App\Services\QueueScanService;
use Illuminate\Console\Command;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\Exceptions\MqttClientException;
use PhpMqtt\Client\MqttClient;

class MqttSubscribeCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mqtt:subscribe
                            {--topic= : Topic to subscribe to (defaults to config mqtt.scan_topic)}
                            {--timeout=0 : Timeout in seconds before exiting loop (0 = run indefinitely)}
                            {--once : Exit after processing first received message}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Subscribe to MQTT broker topics for ESP32-CAM QR scanner events';

    public function __construct(
        protected QueueScanService $scanService
    ) {
        parent::__construct();
    }

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $host = config('mqtt.host', '127.0.0.1');
        $port = (int) config('mqtt.port', 1883);
        $clientId = config('mqtt.client_id', 'motowash-subscriber').'-'.uniqid();
        $topic = $this->option('topic') ?: config('mqtt.scan_topic', 'motowash/devices/+/scan');
        $timeout = (int) $this->option('timeout');
        $once = (bool) $this->option('once');

        $useTls = (bool) config('mqtt.use_tls', false);

        $this->info('=== MotoWash MQTT Subscriber ===');
        $this->info("Broker: {$host}:{$port}");
        $this->info("TLS: ".($useTls ? 'Enabled' : 'Disabled'));
        $this->info("Topic: {$topic}");
        $this->info("Client ID: {$clientId}");

        $connectionSettings = (new ConnectionSettings)
            ->setKeepAliveInterval(config('mqtt.keep_alive', 60))
            ->setConnectTimeout(config('mqtt.connect_timeout', 10))
            ->setSocketTimeout(config('mqtt.socket_timeout', 10))
            ->setUseTls($useTls);

        if ($useTls) {
            $connectionSettings = $connectionSettings
                ->setTlsSelfSignedAllowed(true)
                ->setTlsVerifyPeer(true);

            $caFile = config('mqtt.ca_file');
            if (! empty($caFile)) {
                if (file_exists($caFile)) {
                    $connectionSettings = $connectionSettings
                        ->setTlsCertificateAuthorityFile($caFile);
                } else {
                    $this->warn("File CA certificate tidak ditemukan pada: {$caFile}");
                }
            }
        }

        if (config('mqtt.username')) {
            $connectionSettings = $connectionSettings
                ->setUsername(config('mqtt.username'))
                ->setPassword(config('mqtt.password'));
        }

        $maxRetries = 10;
        $retryDelay = 3;
        $attempt = 0;

        while ($attempt < $maxRetries) {
            $attempt++;
            try {
                $this->comment("Mencoba menghubungkan ke broker MQTT (Percobaan {$attempt}/{$maxRetries})...");
                $mqtt = new MqttClient($host, $port, $clientId);
                $mqtt->connect($connectionSettings, true);
                $this->info('✓ Berhasil terhubung ke broker MQTT!');

                $messagesProcessed = 0;

                $mqtt->subscribe($topic, function (string $receivedTopic, string $message) use ($mqtt, $once, &$messagesProcessed) {
                    $this->line("\n[MQTT MSG] Topic: <fg=cyan>{$receivedTopic}</>");
                    $this->line("[MQTT RAW] {$message}");

                    $payload = json_decode($message, true);
                    if (! is_array($payload)) {
                        $this->error('Payload bukan JSON yang valid.');

                        return;
                    }

                    $result = $this->scanService->processScan($payload, $receivedTopic);

                    if ($result['success']) {
                        $this->info("✓ Scan Diterima: {$result['message']}");
                        if (isset($result['booking'])) {
                            $this->line("  Queue: {$result['booking']->queue_number} | Status baru: {$result['booking']->status}");
                        }
                    } elseif (! empty($result['is_duplicate'])) {
                        $this->warn("! Duplikat: {$result['message']}");
                    } else {
                        $this->error("✗ Scan Ditolak: {$result['message']}");
                    }

                    // Publish scan response back to ESP32 device response topic
                    $deviceId = $payload['device_id'] ?? null;
                    if (! $deviceId && preg_match('#devices/([^/]+)/scan#', $receivedTopic, $matches)) {
                        $deviceId = $matches[1];
                    }

                    if ($deviceId) {
                        $responsePrefix = rtrim(config('mqtt.response_topic_prefix', 'motowash/devices'), '/');
                        $responseTopic = "{$responsePrefix}/{$deviceId}/response";

                        $responsePayload = [
                            'event_id' => $payload['event_id'] ?? null,
                            'device_id' => $deviceId,
                            'success' => $result['success'] ?? false,
                            'status' => $result['status'] ?? ($result['success'] ? 'success' : 'rejected'),
                            'message' => $result['message'] ?? '',
                            'queue_number' => $result['booking']->queue_number ?? null,
                            'new_status' => $result['new_status'] ?? null,
                            'timestamp' => now()->toIso8601String(),
                        ];

                        try {
                            $mqtt->publish($responseTopic, json_encode($responsePayload), 1);
                            $this->info("✓ Respons scan dipublikasikan ke topic: {$responseTopic}");
                        } catch (\Throwable $publishError) {
                            $this->warn("! Gagal mempublikasikan respons MQTT: {$publishError->getMessage()}");
                        }
                    }

                    $messagesProcessed++;

                    if ($once) {
                        $this->info('Opsi --once aktif, menghentikan loop.');
                        $mqtt->interrupt();
                    }
                }, 1);

                $this->info("Mendengarkan event scan pada topic: {$topic} (QoS 1)...");

                $startTime = time();
                $mqtt->loop(true, true, 100);

                if ($timeout > 0 && (time() - $startTime) >= $timeout) {
                    $this->info("Batas waktu loop ({$timeout}s) tercapai.");
                    $mqtt->disconnect();
                    break;
                }

                if ($once && $messagesProcessed > 0) {
                    $mqtt->disconnect();
                    break;
                }
            } catch (MqttClientException $e) {
                $this->error('Koneksi MQTT terputus atau gagal: '.$e->getMessage());
                if ($attempt >= $maxRetries) {
                    $this->error('Mencapai batas maksimum percobaan reconnect. Keluar.');

                    return Command::FAILURE;
                }
                $this->warn("Menunggu {$retryDelay} detik sebelum mencoba reconnect...");
                sleep($retryDelay);
            } catch (\Throwable $e) {
                $this->error('Terjadi error tak terduga: '.$e->getMessage());

                return Command::FAILURE;
            }
        }

        return Command::SUCCESS;
    }
}
