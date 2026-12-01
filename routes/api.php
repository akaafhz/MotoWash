<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\QueueController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    // Auth Routes
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);

    // Direct IoT Scan endpoint (HTTP direct from ESP32-CAM)
    Route::post('/iot/scan', [DeviceController::class, 'publicScan']);

    // Flask Bridge / Device Key authenticated IoT endpoints
    Route::post('/device/scan', [DeviceController::class, 'deviceScan']);
    Route::get('/device/queue', [DeviceController::class, 'deviceQueue']);

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [AuthController::class, 'me']);

        Route::get('/bookings', [BookingController::class, 'index'])
            ->middleware('role:customer,washer,admin');
        Route::post('/bookings', [BookingController::class, 'store'])
            ->middleware('role:customer');
        Route::get('/bookings/{booking}', [BookingController::class, 'show'])
            ->middleware('role:customer,washer,admin');
        Route::patch('/bookings/{booking}', [BookingController::class, 'update'])
            ->middleware('role:customer,admin');
        Route::delete('/bookings/{booking}', [BookingController::class, 'destroy'])
            ->middleware('role:customer,admin');
        Route::patch('/bookings/{booking}/start', [BookingController::class, 'startWash'])
            ->middleware('role:customer,washer,admin');
        Route::patch('/bookings/{booking}/finish', [BookingController::class, 'finishWash'])
            ->middleware('role:washer,admin');
        Route::patch('/bookings/{booking}/complete-wash', [BookingController::class, 'completeWash'])
            ->middleware('role:admin,washer');
        Route::post('/bookings/{booking}/pay', [BookingController::class, 'pay'])
            ->middleware('role:customer,admin');
        Route::post('/bookings/{booking}/upload-proof', [BookingController::class, 'uploadProof'])
            ->middleware('role:customer,admin');
        Route::post('/bookings/{booking}/verify-payment', [BookingController::class, 'verifyPayment'])
            ->middleware('role:admin');
        Route::patch('/bookings/{booking}/confirm-payment', [BookingController::class, 'confirmPayment'])
            ->middleware('role:washer,admin');

        Route::get('/queue/live', [QueueController::class, 'live'])
            ->middleware('role:customer,washer,admin');
        Route::post('/queue/call-next', [QueueController::class, 'callNext'])
            ->middleware('role:washer,admin');
        Route::post('/queue/check-in', [QueueController::class, 'checkIn'])
            ->middleware('role:customer,washer,admin');
        Route::post('/queue/{booking}/skip', [QueueController::class, 'skip'])
            ->middleware('role:washer,admin');
        Route::get('/queue/stats', [QueueController::class, 'stats'])
            ->middleware('role:washer,admin');

        // IoT Management & Scan Monitoring Routes (Admin)
        Route::get('/admin/devices', [DeviceController::class, 'index'])
            ->middleware('role:admin');
        Route::post('/admin/devices', [DeviceController::class, 'store'])
            ->middleware('role:admin');
        Route::get('/admin/devices/{device}', [DeviceController::class, 'show'])
            ->middleware('role:admin');
        Route::patch('/admin/devices/{device}', [DeviceController::class, 'update'])
            ->middleware('role:admin');
        Route::delete('/admin/devices/{device}', [DeviceController::class, 'destroy'])
            ->middleware('role:admin');
        Route::post('/admin/devices/{device}/rules', [DeviceController::class, 'saveRule'])
            ->middleware('role:admin');
        Route::delete('/admin/devices/{device}/rules/{rule}', [DeviceController::class, 'deleteRule'])
            ->middleware('role:admin');
        Route::get('/admin/scan-logs', [DeviceController::class, 'scanLogs'])
            ->middleware('role:admin');
        Route::post('/admin/simulate-scan', [DeviceController::class, 'simulateScan'])
            ->middleware('role:admin');
    });
});
