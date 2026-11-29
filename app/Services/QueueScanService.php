<?php

namespace App\Services;

use App\Events\DeviceStatusUpdated;
use App\Events\QrScanProcessed;
use App\Events\QueueStatusUpdated;
use App\Models\Booking;
use App\Models\Device;
use App\Models\ScanLog;
use App\Models\ScanRule;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class QueueScanService
{
    /**
     * Process an incoming QR scan payload from MQTT or HTTP simulator.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function processScan(array $payload, ?string $topic = null): array
    {
        $eventId = $payload['event_id'] ?? null;
        $deviceId = $payload['device_id'] ?? null;
        $qrToken = $payload['qr_token'] ?? null;
        $scannedAtRaw = $payload['scanned_at'] ?? now()->toIso8601String();
        $firmwareVersion = $payload['firmware_version'] ?? null;

        // 1. Validate basic payload structure
        if (blank($eventId) || blank($deviceId) || blank($qrToken)) {
            return [
                'success' => false,
                'status' => 'rejected',
                'message' => 'Payload tidak valid: event_id, device_id, dan qr_token wajib ada.',
                'rejection_reason' => 'Payload tidak lengkap',
            ];
        }

        try {
            $scannedAt = Carbon::parse($scannedAtRaw);
        } catch (\Throwable) {
            $scannedAt = now();
        }

        // 2. Idempotency check: prevent duplicate execution
        $existingLog = ScanLog::where('event_id', $eventId)->first();
        if ($existingLog) {
            Log::info("Duplicate scan event detected: {$eventId}");

            return [
                'success' => false,
                'is_duplicate' => true,
                'status' => 'duplicate',
                'message' => 'Event scan duplikat telah diproses sebelumnya.',
                'log' => $existingLog,
                'booking' => $existingLog->booking,
            ];
        }

        // 3. Validate device registration & active status
        $device = Device::where('device_id', $deviceId)->first();
        if (! $device || ! $device->is_active) {
            $reason = ! $device
                ? "Perangkat '{$deviceId}' tidak terdaftar."
                : "Perangkat '{$deviceId}' sedang dinonaktifkan.";

            $log = $this->recordRejectedLog($eventId, $deviceId, $qrToken, $scannedAt, $reason, $payload);

            return [
                'success' => false,
                'status' => 'rejected',
                'message' => $reason,
                'rejection_reason' => $reason,
                'log' => $log,
            ];
        }

        // 4. Validate MQTT topic matching device_id
        if ($topic !== null) {
            // Expected topic: motowash/devices/{device_id}/scan
            $expectedPattern = '#motowash/devices/'.preg_quote($deviceId, '#').'/scan#';
            if (! preg_match($expectedPattern, $topic)) {
                $reason = "Topic MQTT '{$topic}' tidak cocok dengan device_id '{$deviceId}'.";
                $log = $this->recordRejectedLog($eventId, $deviceId, $qrToken, $scannedAt, $reason, $payload);

                return [
                    'success' => false,
                    'status' => 'rejected',
                    'message' => $reason,
                    'rejection_reason' => $reason,
                    'log' => $log,
                ];
            }
        }

        // 5. Validate QR Token & find booking
        $tokenHash = hash('sha256', $qrToken);
        $booking = Booking::where('qr_token', $qrToken)
            ->orWhere('qr_token_hash', $tokenHash)
            ->first();

        if (! $booking) {
            $reason = 'Token QR tidak ditemukan dalam sistem.';
            $log = $this->recordRejectedLog($eventId, $deviceId, $qrToken, $scannedAt, $reason, $payload);

            return [
                'success' => false,
                'status' => 'rejected',
                'message' => $reason,
                'rejection_reason' => $reason,
                'log' => $log,
            ];
        }

        // Check token expiration
        if ($booking->qr_token_expires_at && now()->gt($booking->qr_token_expires_at)) {
            $reason = 'Token QR telah kedaluwarsa.';
            $log = $this->recordRejectedLog($eventId, $deviceId, $qrToken, $scannedAt, $reason, $payload, $booking->id);

            return [
                'success' => false,
                'status' => 'rejected',
                'message' => $reason,
                'rejection_reason' => $reason,
                'booking' => $booking,
                'log' => $log,
            ];
        }

        // 6. Check booking status validity
        if ($booking->status === 'selesai') {
            $reason = 'Booking sudah berstatus selesai dan tidak dapat diproses lagi.';
            $log = $this->recordRejectedLog($eventId, $deviceId, $qrToken, $scannedAt, $reason, $payload, $booking->id, $booking->status);

            return [
                'success' => false,
                'status' => 'rejected',
                'message' => $reason,
                'rejection_reason' => $reason,
                'booking' => $booking,
                'log' => $log,
            ];
        }

        if ($booking->status === 'dilewati') {
            $reason = 'Booking berstatus dilewati dan tidak dapat diproses melalui scan otomatis.';
            $log = $this->recordRejectedLog($eventId, $deviceId, $qrToken, $scannedAt, $reason, $payload, $booking->id, $booking->status);

            return [
                'success' => false,
                'status' => 'rejected',
                'message' => $reason,
                'rejection_reason' => $reason,
                'booking' => $booking,
                'log' => $log,
            ];
        }

        // 7. Check device scan rules for transition
        $rule = ScanRule::where('device_id', $device->device_id)
            ->where('from_status', $booking->status)
            ->where('is_active', true)
            ->first();

        if (! $rule) {
            $reason = "Perangkat '{$device->device_name}' tidak memiliki aturan untuk transisi dari status '{$booking->status}'.";
            $log = $this->recordRejectedLog($eventId, $deviceId, $qrToken, $scannedAt, $reason, $payload, $booking->id, $booking->status);

            return [
                'success' => false,
                'status' => 'rejected',
                'message' => $reason,
                'rejection_reason' => $reason,
                'booking' => $booking,
                'log' => $log,
            ];
        }

        // 8. Execute status transition within Database Transaction
        $fromStatus = $booking->status;
        $toStatus = $rule->to_status;

        $scanLog = DB::transaction(function () use (
            $booking, $device, $eventId, $deviceId, $qrToken, $scannedAt, $fromStatus, $toStatus, $firmwareVersion, $payload
        ) {
            // Update booking
            $updates = ['status' => $toStatus];
            if ($toStatus === 'proses') {
                $updates['started_at'] = now();
                if (blank($booking->washer_name)) {
                    $updates['washer_name'] = $device->device_name;
                }
            } elseif ($toStatus === 'selesai') {
                $updates['finished_at'] = now();
            }

            $booking->update($updates);

            // Update device heartbeat and status
            $deviceUpdates = [
                'last_seen_at' => now(),
                'status' => 'online',
            ];
            if ($firmwareVersion) {
                $deviceUpdates['firmware_version'] = $firmwareVersion;
            }
            $device->update($deviceUpdates);

            // Create valid scan log
            return ScanLog::create([
                'event_id' => $eventId,
                'device_id' => $deviceId,
                'booking_id' => $booking->id,
                'qr_token' => $qrToken,
                'scanned_at' => $scannedAt,
                'from_status' => $fromStatus,
                'to_status' => $toStatus,
                'is_valid' => true,
                'rejection_reason' => null,
                'raw_payload' => $payload,
            ]);
        });

        // 9. Dispatch Realtime Events after successful transaction
        try {
            QueueStatusUpdated::dispatch($booking->fresh(), $fromStatus, $deviceId);
            DeviceStatusUpdated::dispatch($device->fresh());
            QrScanProcessed::dispatch($scanLog, $booking->fresh());
        } catch (\Throwable $e) {
            Log::warning('Gagal dispatch event broadcasting MQTT scan: '.$e->getMessage());
        }

        $successMsg = $rule->success_message ?: "Scan berhasil: status {$booking->queue_number} diperbarui menjadi {$toStatus}.";

        return [
            'success' => true,
            'status' => 'accepted',
            'message' => $successMsg,
            'previous_status' => $fromStatus,
            'new_status' => $toStatus,
            'booking' => $booking->fresh(),
            'device' => $device->fresh(),
            'rule' => $rule,
            'log' => $scanLog,
        ];
    }

    /**
     * Record rejected scan attempt in scan_logs table.
     */
    private function recordRejectedLog(
        string $eventId,
        string $deviceId,
        string $qrToken,
        Carbon $scannedAt,
        string $reason,
        array $payload,
        ?int $bookingId = null,
        ?string $fromStatus = null
    ): ScanLog {
        $log = ScanLog::create([
            'event_id' => $eventId,
            'device_id' => $deviceId,
            'booking_id' => $bookingId,
            'qr_token' => $qrToken,
            'scanned_at' => $scannedAt,
            'from_status' => $fromStatus,
            'to_status' => null,
            'is_valid' => false,
            'rejection_reason' => $reason,
            'raw_payload' => $payload,
        ]);

        try {
            QrScanProcessed::dispatch($log);
        } catch (\Throwable) {
            // Ignore broadcasting failure for rejected log
        }

        return $log;
    }
}
