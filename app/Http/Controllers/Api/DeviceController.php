<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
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
}
