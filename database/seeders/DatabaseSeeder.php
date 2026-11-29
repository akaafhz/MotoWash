<?php

namespace Database\Seeders;

use App\Models\Booking;
use App\Models\Device;
use App\Models\ScanRule;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Create demo users
        $customer = User::firstOrCreate(
            ['email' => 'customer@motowash.id'],
            ['name' => 'Budi Santoso', 'password' => Hash::make('password'), 'role' => 'customer']
        );

        $washer = User::firstOrCreate(
            ['email' => 'washer@motowash.id'],
            ['name' => 'Agus Washer', 'password' => Hash::make('password'), 'role' => 'washer']
        );

        User::firstOrCreate(
            ['email' => 'admin@motowash.id'],
            ['name' => 'Admin Lapak', 'password' => Hash::make('password'), 'role' => 'admin']
        );

        // Create sample bookings
        $bookings = [
            [
                'user_id' => $customer->id,
                'queue_number' => 'A-01',
                'bike_model' => 'Honda Vario 125',
                'plat_nomor' => 'B 1234 XY',
                'location' => 'Parkir Depan Kantin',
                'scheduled_time' => '09:00',
                'service_type' => 'Cuci Motor',
                'status' => 'selesai',
                'washer_name' => 'Agus Washer',
                'started_at' => now()->subHours(2),
                'finished_at' => now()->subHours(1),
            ],
            [
                'user_id' => $customer->id,
                'queue_number' => 'A-02',
                'bike_model' => 'Yamaha NMAX',
                'plat_nomor' => 'D 5678 AB',
                'location' => 'Parkir Basement B2',
                'scheduled_time' => '10:00',
                'service_type' => 'Cuci Motor',
                'status' => 'proses',
                'washer_name' => 'Budi',
                'started_at' => now()->subMinutes(15),
            ],
            [
                'user_id' => $customer->id,
                'queue_number' => 'A-03',
                'bike_model' => 'Honda PCX 160',
                'plat_nomor' => 'F 9012 CD',
                'location' => 'Parkir Timur Lt. 2',
                'scheduled_time' => '10:30',
                'service_type' => 'Cuci Motor',
                'status' => 'menunggu',
            ],
        ];

        foreach ($bookings as $b) {
            $tokenData = Booking::generateUniqueToken();
            Booking::firstOrCreate(
                ['queue_number' => $b['queue_number']],
                [
                    ...$b,
                    'qr_token' => $tokenData['token'],
                    'qr_token_hash' => $tokenData['hash'],
                    'qr_token_expires_at' => now()->addDay(),
                ]
            );
        }

        // Create default IoT devices
        $cam1 = Device::firstOrCreate(
            ['device_id' => 'CAM-001'],
            [
                'device_name' => 'ESP32-CAM Gate Masuk',
                'location' => 'Gerbang Masuk Lapak',
                'mqtt_topic' => 'motowash/devices/CAM-001/scan',
                'status' => 'online',
                'is_active' => true,
                'last_seen_at' => now(),
                'firmware_version' => '1.0.0',
            ]
        );

        $cam2 = Device::firstOrCreate(
            ['device_id' => 'CAM-002'],
            [
                'device_name' => 'ESP32-CAM Washing Bay',
                'location' => 'Washing Bay 1',
                'mqtt_topic' => 'motowash/devices/CAM-002/scan',
                'status' => 'online',
                'is_active' => true,
                'last_seen_at' => now(),
                'firmware_version' => '1.0.0',
            ]
        );

        $cam3 = Device::firstOrCreate(
            ['device_id' => 'CAM-003'],
            [
                'device_name' => 'ESP32-CAM Check-out Point',
                'location' => 'Pos Keluar',
                'mqtt_topic' => 'motowash/devices/CAM-003/scan',
                'status' => 'online',
                'is_active' => true,
                'last_seen_at' => now(),
                'firmware_version' => '1.0.0',
            ]
        );

        // Scan rules
        ScanRule::firstOrCreate(
            ['device_id' => $cam1->device_id, 'from_status' => 'menunggu'],
            [
                'to_status' => 'dipanggil',
                'is_active' => true,
                'description' => 'Scan gerbang masuk mengubah status dari menunggu menjadi dipanggil',
                'success_message' => 'Antrean dipanggil! Silakan arahkan motor ke area pencucian.',
                'failure_message' => 'Scan ditolak: status bukan menunggu.',
            ]
        );

        ScanRule::firstOrCreate(
            ['device_id' => $cam2->device_id, 'from_status' => 'dipanggil'],
            [
                'to_status' => 'proses',
                'is_active' => true,
                'description' => 'Scan washing bay memulai proses pencucian',
                'success_message' => 'Pencucian dimulai!',
                'failure_message' => 'Scan ditolak: antrean belum dipanggil.',
            ]
        );

        ScanRule::firstOrCreate(
            ['device_id' => $cam3->device_id, 'from_status' => 'proses'],
            [
                'to_status' => 'selesai',
                'is_active' => true,
                'description' => 'Scan pos keluar menyelesaikan booking',
                'success_message' => 'Cuci motor selesai. Terima kasih!',
                'failure_message' => 'Scan ditolak: motor belum dalam proses cuci.',
            ]
        );
    }
}
