<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Device;
use App\Models\ScanLog;
use App\Models\ScanRule;
use App\Models\User;
use App\Services\QueueScanService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class IotMqttQrTest extends TestCase
{
    use RefreshDatabase;

    protected QueueScanService $scanService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->scanService = app(QueueScanService::class);
    }

    /**
     * Test QR token generation produces valid MW1 format, unique tokens, and SHA-256 hash.
     */
    public function test_booking_creation_generates_valid_qr_token_and_hash(): void
    {
        $tokenData1 = Booking::generateUniqueToken();
        $tokenData2 = Booking::generateUniqueToken();

        $this->assertStringStartsWith('MW1:', $tokenData1['token']);
        $this->assertStringStartsWith('MW1:', $tokenData2['token']);
        $this->assertNotEquals($tokenData1['token'], $tokenData2['token']);
        $this->assertGreaterThanOrEqual(28, strlen($tokenData1['token']));

        $user = User::factory()->create(['role' => 'customer']);

        $response = $this->actingAs($user)->postJson('/api/v1/bookings', [
            'bike_model' => 'Yamaha NMAX',
            'plat_nomor' => 'AB 1234 CD',
            'location' => 'Parkir Depan Kantin',
            'scheduled_time' => '10:00',
            'service_type' => 'Cuci Motor',
        ]);

        $response->assertStatus(201)
            ->assertJsonStructure([
                'id',
                'queue_number',
                'qr_token',
                'status',
            ]);

        $booking = Booking::latest()->first();
        $this->assertNotNull($booking->qr_token);
        $this->assertStringStartsWith('MW1:', $booking->qr_token);
        $this->assertEquals(hash('sha256', $booking->qr_token), $booking->qr_token_hash);
        $this->assertEquals('menunggu', $booking->status);
    }

    /**
     * Test QueueScanService successfully processes valid scan and transitions queue state.
     */
    public function test_queue_scan_service_processes_valid_scan(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-001',
            'device_name' => 'Kamera Gate Masuk',
            'location' => 'Gate Masuk',
            'mqtt_topic' => 'motowash/devices/CAM-001/scan',
            'is_active' => true,
            'status' => 'online',
        ]);

        ScanRule::create([
            'device_id' => $device->device_id,
            'from_status' => 'menunggu',
            'to_status' => 'dipanggil',
            'success_message' => 'Nomor antrean berhasil dipanggil.',
            'is_active' => true,
        ]);

        $user = User::factory()->create();
        $tokenData = Booking::generateUniqueToken();
        $booking = Booking::create([
            'user_id' => $user->id,
            'queue_number' => 'A-01',
            'qr_token' => $tokenData['token'],
            'qr_token_hash' => $tokenData['hash'],
            'bike_model' => 'Honda Vario',
            'plat_nomor' => 'AB 9999 ZZ',
            'location' => 'Yogyakarta',
            'scheduled_time' => '11:00',
            'service_type' => 'Cuci Motor',
            'status' => 'menunggu',
        ]);

        $payload = [
            'event_id' => (string) Str::uuid(),
            'device_id' => 'CAM-001',
            'qr_token' => $booking->qr_token,
            'scanned_at' => now()->toIso8601String(),
            'firmware_version' => '1.0.0',
        ];

        $result = $this->scanService->processScan($payload, 'motowash/devices/CAM-001/scan');

        $this->assertTrue($result['success']);
        $this->assertEquals('dipanggil', $result['new_status']);
        $this->assertEquals('menunggu', $result['previous_status']);

        $booking->refresh();
        $this->assertEquals('dipanggil', $booking->status);

        $this->assertDatabaseHas('scan_logs', [
            'event_id' => $payload['event_id'],
            'device_id' => 'CAM-001',
            'is_valid' => true,
            'to_status' => 'dipanggil',
        ]);
    }

    /**
     * Test idempotency: re-sending the same event_id is rejected as duplicate without re-transitioning.
     */
    public function test_queue_scan_service_prevents_duplicate_scan_idempotency(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-001',
            'device_name' => 'Kamera Gate Masuk',
            'location' => 'Gate Masuk',
            'mqtt_topic' => 'motowash/devices/CAM-001/scan',
            'is_active' => true,
            'status' => 'online',
        ]);

        ScanRule::create([
            'device_id' => $device->device_id,
            'from_status' => 'menunggu',
            'to_status' => 'dipanggil',
            'success_message' => 'Dipanggil.',
            'is_active' => true,
        ]);

        $user = User::factory()->create();
        $tokenData = Booking::generateUniqueToken();
        $booking = Booking::create([
            'user_id' => $user->id,
            'queue_number' => 'A-02',
            'qr_token' => $tokenData['token'],
            'qr_token_hash' => $tokenData['hash'],
            'bike_model' => 'Yamaha Aerox',
            'plat_nomor' => 'AB 5555 XY',
            'location' => 'Yogyakarta',
            'scheduled_time' => '12:00',
            'service_type' => 'Cuci Motor',
            'status' => 'menunggu',
        ]);

        $eventId = (string) Str::uuid();
        $payload = [
            'event_id' => $eventId,
            'device_id' => 'CAM-001',
            'qr_token' => $tokenData['token'],
            'scanned_at' => now()->toIso8601String(),
            'firmware_version' => '1.0.0',
        ];

        // First attempt succeeds
        $first = $this->scanService->processScan($payload, 'motowash/devices/CAM-001/scan');
        $this->assertTrue($first['success']);

        // Duplicate attempt with same event_id
        $second = $this->scanService->processScan($payload, 'motowash/devices/CAM-001/scan');
        $this->assertFalse($second['success']);
        $this->assertStringContainsString('duplikat', strtolower($second['message']));

        // Verify only 1 log exists for this event_id
        $this->assertEquals(1, ScanLog::where('event_id', $eventId)->count());
    }

    /**
     * Test QueueScanService rejects unregistered or inactive devices.
     */
    public function test_queue_scan_service_rejects_inactive_or_unregistered_device(): void
    {
        $payload1 = [
            'event_id' => (string) Str::uuid(),
            'device_id' => 'UNKNOWN-DEV',
            'qr_token' => 'MW1:RANDOMTOKENNOTFOUND00000',
            'scanned_at' => now()->toIso8601String(),
        ];

        $res = $this->scanService->processScan($payload1, 'motowash/devices/UNKNOWN-DEV/scan');
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('tidak terdaftar', strtolower($res['message']));

        // Inactive device
        Device::create([
            'device_id' => 'CAM-OFF',
            'device_name' => 'Kamera Nonaktif',
            'location' => 'Bay 3',
            'mqtt_topic' => 'motowash/devices/CAM-OFF/scan',
            'is_active' => false,
            'status' => 'offline',
        ]);

        $payload2 = [
            'event_id' => (string) Str::uuid(),
            'device_id' => 'CAM-OFF',
            'qr_token' => 'MW1:RANDOMTOKENNOTFOUND00000',
            'scanned_at' => now()->toIso8601String(),
        ];

        $res2 = $this->scanService->processScan($payload2, 'motowash/devices/CAM-OFF/scan');
        $this->assertFalse($res2['success']);
        $this->assertStringContainsString('dinonaktifkan', strtolower($res2['message']));
    }

    /**
     * Test QueueScanService rejects scans on finished or skipped bookings.
     */
    public function test_queue_scan_service_rejects_finished_booking(): void
    {
        $device = Device::create([
            'device_id' => 'CAM-001',
            'device_name' => 'Kamera',
            'location' => 'Gate',
            'mqtt_topic' => 'motowash/devices/CAM-001/scan',
            'is_active' => true,
            'status' => 'online',
        ]);

        ScanRule::create([
            'device_id' => $device->device_id,
            'from_status' => 'menunggu',
            'to_status' => 'dipanggil',
            'is_active' => true,
        ]);

        $tokenData = Booking::generateUniqueToken();
        $user = User::factory()->create();
        Booking::create([
            'user_id' => $user->id,
            'queue_number' => 'A-10',
            'qr_token' => $tokenData['token'],
            'qr_token_hash' => $tokenData['hash'],
            'bike_model' => 'Honda Beat',
            'plat_nomor' => 'AB 1111 AA',
            'location' => 'Yogyakarta',
            'scheduled_time' => '08:00',
            'service_type' => 'Cuci Motor',
            'status' => 'selesai',
        ]);

        $payload = [
            'event_id' => (string) Str::uuid(),
            'device_id' => 'CAM-001',
            'qr_token' => $tokenData['token'],
            'scanned_at' => now()->toIso8601String(),
        ];

        $res = $this->scanService->processScan($payload, 'motowash/devices/CAM-001/scan');
        $this->assertFalse($res['success']);
        $this->assertStringContainsString('selesai', strtolower($res['message']));
    }

    /**
     * Test Admin IoT endpoints for device CRUD, rules, scan logs, and scan simulation.
     */
    public function test_admin_iot_management_endpoints(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        // 1. Create Device
        $res = $this->actingAs($admin)->postJson('/api/v1/admin/devices', [
            'device_id' => 'CAM-GATE-NORTH',
            'device_name' => 'Gate Utara',
            'location' => 'Pintu Masuk Utara',
            'mqtt_topic' => 'motowash/devices/CAM-GATE-NORTH/scan',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('device_id', 'CAM-GATE-NORTH');

        $deviceId = $res->json('id');

        // 2. Add Scan Rule to Device
        $resRule = $this->actingAs($admin)->postJson("/api/v1/admin/devices/{$deviceId}/rules", [
            'from_status' => 'menunggu',
            'to_status' => 'dipanggil',
            'success_message' => 'Kendaraan terdeteksi di gerbang utara.',
            'is_active' => true,
        ]);

        $resRule->assertStatus(201)
            ->assertJsonPath('from_status', 'menunggu')
            ->assertJsonPath('to_status', 'dipanggil');

        // 3. List Devices
        $resList = $this->actingAs($admin)->getJson('/api/v1/admin/devices');
        $resList->assertStatus(200)
            ->assertJsonStructure([['id', 'device_id', 'device_name']]);

        // 4. Create booking to simulate scan
        $tokenData = Booking::generateUniqueToken();
        $user = User::factory()->create();
        Booking::create([
            'user_id' => $user->id,
            'queue_number' => 'A-77',
            'qr_token' => $tokenData['token'],
            'qr_token_hash' => $tokenData['hash'],
            'bike_model' => 'Honda CBR',
            'plat_nomor' => 'AB 7777 BB',
            'location' => 'Parkir Depan Kantin',
            'scheduled_time' => '13:00',
            'service_type' => 'Cuci Motor',
            'status' => 'menunggu',
        ]);

        // 5. Simulate scan via admin API
        $resSim = $this->actingAs($admin)->postJson('/api/v1/admin/simulate-scan', [
            'device_id' => 'CAM-GATE-NORTH',
            'qr_token' => $tokenData['token'],
        ]);

        $resSim->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('new_status', 'dipanggil');

        // 6. View Scan Logs
        $resLogs = $this->actingAs($admin)->getJson('/api/v1/admin/scan-logs');
        $resLogs->assertStatus(200)
            ->assertJsonStructure(['data', 'current_page']);
    }

    /**
     * Test non-admin user cannot access IoT management endpoints.
     */
    public function test_customer_cannot_access_iot_endpoints(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);

        $this->actingAs($customer)->getJson('/api/v1/admin/devices')
            ->assertStatus(403);

        $this->actingAs($customer)->getJson('/api/v1/admin/scan-logs')
            ->assertStatus(403);

        $this->actingAs($customer)->postJson('/api/v1/admin/simulate-scan', [])
            ->assertStatus(403);
    }
}
