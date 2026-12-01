<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Device;
use App\Models\ScanLog;
use App\Models\ScanRule;
use App\Services\QueueScanService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DeviceController extends Controller
{
    public function __construct(
        protected QueueScanService $scanService
    ) {}

    /**
     * List all IoT devices with stats.
     */
    public function index(): JsonResponse
    {
        $devices = Device::with(['rules'])->withCount([
            'logs as total_scans',
            'logs as successful_scans' => fn ($q) => $q->where('is_valid', true),
            'logs as rejected_scans' => fn ($q) => $q->where('is_valid', false),
        ])->latest()->get();

        return response()->json($devices);
    }

    /**
     * Register a new ESP32-CAM device.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => 'required|string|max:50|unique:devices,device_id',
            'device_name' => 'required|string|max:100',
            'location' => 'required|string|max:100',
            'mqtt_topic' => 'nullable|string|max:150',
            'is_active' => 'boolean',
        ]);

        $deviceId = strtoupper(trim($validated['device_id']));
        $topic = $validated['mqtt_topic'] ?? "motowash/devices/{$deviceId}/scan";

        $device = Device::create([
            'device_id' => $deviceId,
            'device_name' => $validated['device_name'],
            'location' => $validated['location'],
            'mqtt_topic' => $topic,
            'status' => 'offline',
            'is_active' => $validated['is_active'] ?? true,
        ]);

        return response()->json($device->load('rules'), 201);
    }

    /**
     * Show device details with recent logs and rules.
     */
    public function show(Device $device): JsonResponse
    {
        $device->load(['rules', 'logs' => fn ($q) => $q->with('booking.user')->latest()->limit(20)]);
        $device->total_scans = $device->logs()->count();
        $device->successful_scans = $device->logs()->where('is_valid', true)->count();
        $device->rejected_scans = $device->logs()->where('is_valid', false)->count();

        return response()->json($device);
    }

    /**
     * Update device properties or toggle status.
     */
    public function update(Request $request, Device $device): JsonResponse
    {
        $validated = $request->validate([
            'device_name' => 'sometimes|required|string|max:100',
            'location' => 'sometimes|required|string|max:100',
            'mqtt_topic' => 'sometimes|required|string|max:150',
            'is_active' => 'sometimes|boolean',
            'status' => 'sometimes|in:online,offline,disabled',
        ]);

        $device->update($validated);

        return response()->json($device->fresh(['rules']));
    }

    /**
     * Remove an IoT device.
     */
    public function destroy(Device $device): JsonResponse
    {
        $device->delete();

        return response()->json(['message' => 'Perangkat berhasil dihapus.']);
    }

    /**
     * Save or update a scan transition rule for a device.
     */
    public function saveRule(Request $request, Device $device): JsonResponse
    {
        $validated = $request->validate([
            'from_status' => 'required|in:menunggu,dipanggil,proses,selesai,dilewati',
            'to_status' => 'required|in:menunggu,dipanggil,proses,selesai,dilewati',
            'is_active' => 'boolean',
            'description' => 'nullable|string|max:255',
            'success_message' => 'nullable|string|max:255',
            'failure_message' => 'nullable|string|max:255',
        ]);

        $rule = ScanRule::updateOrCreate(
            [
                'device_id' => $device->device_id,
                'from_status' => $validated['from_status'],
            ],
            [
                'to_status' => $validated['to_status'],
                'is_active' => $validated['is_active'] ?? true,
                'description' => $validated['description'] ?? null,
                'success_message' => $validated['success_message'] ?? null,
                'failure_message' => $validated['failure_message'] ?? null,
            ]
        );

        return response()->json($rule, 201);
    }

    /**
     * Delete a scan rule.
     */
    public function deleteRule(Device $device, ScanRule $rule): JsonResponse
    {
        abort_unless($rule->device_id === $device->device_id, 404);
        $rule->delete();

        return response()->json(['message' => 'Aturan scan berhasil dihapus.']);
    }

    /**
     * Get scan monitoring logs with filters.
     */
    public function scanLogs(Request $request): JsonResponse
    {
        $query = ScanLog::with(['device', 'booking.user'])->latest();

        if ($request->filled('device_id')) {
            $query->where('device_id', $request->device_id);
        }

        if ($request->has('is_valid')) {
            $query->where('is_valid', filter_var($request->is_valid, FILTER_VALIDATE_BOOLEAN));
        }

        $logs = $query->paginate($request->integer('per_page', 25));

        return response()->json($logs);
    }

    /**
     * Simulate scan execution directly from admin interface.
     */
    public function simulateScan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => 'required|string|exists:devices,device_id',
            'qr_token' => 'required|string',
            'event_id' => 'nullable|string',
        ]);

        $payload = [
            'event_id' => ($validated['event_id'] ?? null) ?: (string) Str::uuid(),
            'device_id' => $validated['device_id'],
            'qr_token' => $validated['qr_token'],
            'scanned_at' => now()->toIso8601String(),
            'firmware_version' => 'simulated-admin-1.0',
        ];

        $topic = "motowash/devices/{$validated['device_id']}/scan";
        $result = $this->scanService->processScan($payload, $topic);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Process direct HTTP QR scan from ESP32-CAM.
     */
    public function publicScan(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'device_id' => 'required|string|exists:devices,device_id',
            'qr_token' => 'required|string',
            'event_id' => 'nullable|string',
            'scanned_at' => 'nullable|string',
            'firmware_version' => 'nullable|string',
        ]);

        $payload = [
            'event_id' => ($validated['event_id'] ?? null) ?: (string) Str::uuid(),
            'device_id' => $validated['device_id'],
            'qr_token' => $validated['qr_token'],
            'scanned_at' => $validated['scanned_at'] ?? now()->toIso8601String(),
            'firmware_version' => $validated['firmware_version'] ?? 'esp32-http-2.0.0',
        ];

        $topic = "motowash/devices/{$validated['device_id']}/scan";
        $result = $this->scanService->processScan($payload, $topic);

        return response()->json($result, $result['success'] ? 200 : 422);
    }

    /**
     * Validate X-Device-Key header from IoT bridge / scanner.
     */
    private function hasValidDeviceKey(Request $request): bool
    {
        $expectedKey = (string) config('iot.device_key', '');
        $providedKey = (string) $request->header('X-Device-Key', '');

        return $expectedKey !== '' && $providedKey !== '' && hash_equals($expectedKey, $providedKey);
    }

    /**
     * Handle QR scan from Flask Python bridge (POST /api/v1/device/scan).
     */
    public function deviceScan(Request $request): JsonResponse
    {
        if (! $this->hasValidDeviceKey($request)) {
            return response()->json([
                'valid' => false,
                'message' => 'Device key tidak valid',
            ], 401);
        }

        $qr = trim((string) (
            $request->input('qr')
            ?? $request->input('qr_token')
            ?? $request->input('queue_number')
            ?? $request->getContent()
        ));

        if ($qr === '') {
            return response()->json([
                'valid' => false,
                'message' => 'QR tidak boleh kosong',
            ], 422);
        }

        $booking = Booking::with('user')
            ->where(function ($q) use ($qr) {
                $q->where('qr_token', $qr)
                    ->orWhere('qr_token_hash', hash('sha256', $qr))
                    ->orWhere('queue_number', strtoupper($qr))
                    ->orWhere('queue_number', $qr);
            })
            ->latest()
            ->first();

        if (! $booking) {
            ScanLog::create([
                'event_id' => (string) Str::uuid(),
                'device_id' => 'IOT-BRIDGE',
                'booking_id' => null,
                'qr_token' => Str::limit($qr, 100, ''),
                'scanned_at' => now(),
                'from_status' => null,
                'to_status' => null,
                'is_valid' => false,
                'rejection_reason' => 'QR tidak ditemukan',
                'raw_payload' => ['qr' => $qr],
            ]);

            return response()->json([
                'valid' => false,
                'message' => 'QR tidak ditemukan',
            ], 404);
        }

        if ($booking->qr_token_expires_at && now()->gt($booking->qr_token_expires_at)) {
            return response()->json([
                'valid' => false,
                'queue_number' => $booking->queue_number,
                'plat_nomor' => $booking->plat_nomor,
                'message' => 'QR kedaluwarsa',
            ], 422);
        }

        if (! $booking->barcode_active || $booking->payment_status !== 'paid') {
            ScanLog::create([
                'event_id' => (string) Str::uuid(),
                'device_id' => 'IOT-BRIDGE',
                'booking_id' => $booking->id,
                'qr_token' => Str::limit($qr, 100, ''),
                'scanned_at' => now(),
                'from_status' => $booking->status,
                'to_status' => null,
                'is_valid' => false,
                'rejection_reason' => 'Pembayaran belum disetujui admin',
                'raw_payload' => ['qr' => $qr],
            ]);

            return response()->json([
                'valid' => false,
                'queue_number' => $booking->queue_number,
                'plat_nomor' => $booking->plat_nomor,
                'message' => 'Belum disetujui admin',
            ], 422);
        }

        if ($booking->status === 'selesai') {
            return response()->json([
                'valid' => false,
                'queue_number' => $booking->queue_number,
                'plat_nomor' => $booking->plat_nomor,
                'message' => 'Antrean sudah selesai',
            ], 422);
        }

        if ($booking->status === 'dilewati') {
            return response()->json([
                'valid' => false,
                'queue_number' => $booking->queue_number,
                'plat_nomor' => $booking->plat_nomor,
                'message' => 'Antrean dilewati',
            ], 422);
        }

        if ($booking->status === 'proses') {
            return response()->json([
                'valid' => true,
                'already_checked_in' => true,
                'queue_number' => $booking->queue_number,
                'plat_nomor' => $booking->plat_nomor,
                'bike_model' => $booking->bike_model,
                'vehicle_type' => $booking->vehicle_type,
                'service_type' => $booking->service_type,
                'status' => $booking->status,
                'message' => "Antrean {$booking->queue_number} sudah masuk cuci",
                'booking' => $booking,
            ]);
        }

        $previousStatus = $booking->status;
        $booking->update([
            'status' => 'proses',
            'washer_name' => $booking->washer_name ?: 'Scanner IoT',
            'started_at' => now(),
        ]);

        ScanLog::create([
            'event_id' => (string) Str::uuid(),
            'device_id' => 'IOT-BRIDGE',
            'booking_id' => $booking->id,
            'qr_token' => Str::limit($qr, 100, ''),
            'scanned_at' => now(),
            'from_status' => $previousStatus,
            'to_status' => 'proses',
            'is_valid' => true,
            'rejection_reason' => null,
            'raw_payload' => ['qr' => $qr],
        ]);

        return response()->json([
            'valid' => true,
            'already_checked_in' => false,
            'queue_number' => $booking->queue_number,
            'plat_nomor' => $booking->plat_nomor,
            'bike_model' => $booking->bike_model,
            'vehicle_type' => $booking->vehicle_type,
            'service_type' => $booking->service_type,
            'status' => 'proses',
            'message' => "Antrean {$booking->queue_number} masuk cuci",
            'booking' => $booking->fresh(['user']),
        ]);
    }

    /**
     * Return live queue summary for ESP32 LCD display (GET /api/v1/device/queue).
     */
    public function deviceQueue(Request $request): JsonResponse
    {
        if (! $this->hasValidDeviceKey($request)) {
            return response()->json([
                'message' => 'Device key tidak valid',
            ], 401);
        }

        $servingBooking = Booking::where('status', 'proses')
            ->whereDate('created_at', today())
            ->latest('started_at')
            ->first();

        $nextBooking = Booking::whereIn('status', ['menunggu', 'dipanggil'])
            ->whereDate('created_at', today())
            ->where('barcode_active', true)
            ->orderBy('scheduled_time')
            ->orderBy('created_at')
            ->first();

        if (! $nextBooking) {
            $nextBooking = Booking::whereIn('status', ['menunggu', 'dipanggil'])
                ->whereDate('created_at', today())
                ->orderBy('scheduled_time')
                ->orderBy('created_at')
                ->first();
        }

        $waitingCount = Booking::whereIn('status', ['menunggu', 'dipanggil'])
            ->whereDate('created_at', today())
            ->count();

        return response()->json([
            'serving' => $servingBooking?->queue_number ?? '-',
            'next' => $nextBooking?->queue_number ?? '-',
            'waiting' => $waitingCount,
        ]);
    }
}
