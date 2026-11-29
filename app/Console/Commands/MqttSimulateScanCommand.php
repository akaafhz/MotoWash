<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\Device;
use App\Services\QueueScanService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use PhpMqtt\Client\ConnectionSettings;
use PhpMqtt\Client\MqttClient;

class MqttSimulateScanCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'mqtt:simulate-scan
                            {--device=CAM-001 : Device ID of the scanner}
                            {--token= : QR Token to scan (defaults to first active booking token)}
                            {--event-id= : Unique event UUID}
                            {--publish : Publish message over MQTT broker instead of direct local invocation}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Simulate an ESP32-CAM QR code scan event';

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
        $deviceId = $this->option('device');
        $device = Device::where('device_id', $deviceId)->first();

        if (! $device) {
            $this->error("Device dengan ID '{$deviceId}' tidak ditemukan dalam database.");

            return Command::FAILURE;
        }

        $qrToken = $this->option('token');
        if (! $qrToken) {
            // Find an active booking
            $booking = Booking::whereIn('status', ['menunggu', 'dipanggil', 'proses'])
                ->whereNotNull('qr_token')
                ->latest()
                ->first();

            if (! $booking) {
                $this->error('Tidak ditemukan booking aktif dengan qr_token. Silakan tentukan --token=');

                return Command::FAILURE;
            }

            $qrToken = $booking->qr_token;
            $this->line("Menggunakan token booking antrean: <fg=yellow>{$booking->queue_number}</> (Status: {$booking->status})");
        }

        $eventId = $this->option('event-id') ?: (string) Str::uuid();
        $topic = "motowash/devices/{$deviceId}/scan";

        $payload = [
            'event_id' => $eventId,
            'device_id' => $deviceId,
            'qr_token' => $qrToken,
            'scanned_at' => now()->toIso8601String(),
            'firmware_version' => $device->firmware_version ?: '1.0.0',
        ];

        $payloadJson = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

        $this->info('=== Simulasi Scan ESP32-CAM ===');
        $this->line("Topic: {$topic}");
        $this->line("Payload:\n{$payloadJson}");

        if ($this->option('publish')) {
            $host = config('mqtt.host', '127.0.0.1');
            $port = (int) config('mqtt.port', 1883);
            $clientId = 'motowash-sim-'.uniqid();

            $this->comment("Mempublikasikan ke MQTT broker {$host}:{$port}...");

            try {
                $mqtt = new MqttClient($host, $port, $clientId);
                $settings = (new ConnectionSettings)
                    ->setKeepAliveInterval(10)
                    ->setConnectTimeout(5)
                    ->setUseTls(config('mqtt.use_tls', false));

                if (config('mqtt.username')) {
                    $settings = $settings
                        ->setUsername(config('mqtt.username'))
                        ->setPassword(config('mqtt.password'));
                }

                $mqtt->connect($settings, true);
                $mqtt->publish($topic, json_encode($payload), 1);
                $mqtt->disconnect();
                $this->info('✓ Pesan MQTT berhasil dikirim (QoS 1) ke broker!');

                return Command::SUCCESS;
            } catch (\Throwable $e) {
                $this->error('Gagal mengirim ke broker MQTT: '.$e->getMessage());
                $this->warn('Tip: Pastikan Mosquitto broker berjalan, atau jalankan simulasi tanpa flag --publish.');

                return Command::FAILURE;
            }
        }

        // Direct service execution
        $this->comment('Memproses scan langsung melalui QueueScanService...');
        $result = $this->scanService->processScan($payload, $topic);

        if ($result['success']) {
            $this->info('✓ HASIL: DITERIMA');
            $this->line("Pesan: {$result['message']}");
            if (isset($result['booking'])) {
                $this->line("Antrean: {$result['booking']->queue_number} | Status Baru: {$result['booking']->status}");
            }

            return Command::SUCCESS;
        }

        if (! empty($result['is_duplicate'])) {
            $this->warn('! HASIL: DUPLIKAT');
            $this->line("Pesan: {$result['message']}");

            return Command::SUCCESS;
        }

        $this->error('✗ HASIL: DITOLAK');
        $this->line("Alasan: {$result['message']}");

        return Command::FAILURE;
    }
}
