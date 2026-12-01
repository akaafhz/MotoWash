<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BookingPaymentFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_booking_avoids_duplicate_queue_number_across_days(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $tokenData = Booking::generateUniqueToken();

        // Simulate an existing C-01 booking from a previous day
        $oldBooking = Booking::create([
            'user_id' => $customer->id,
            'vehicle_type' => 'motor',
            'queue_number' => 'C-01',
            'qr_token' => $tokenData['token'],
            'qr_token_hash' => $tokenData['hash'],
            'bike_model' => 'Honda Beat',
            'plat_nomor' => 'AB 1111 CC',
            'scheduled_time' => '09:00',
            'location' => 'MotoWash Station',
            'service_type' => 'Cuci Biasa',
            'status' => 'selesai',
            'payment_status' => 'paid',
            'payment_amount' => 15000,
            'barcode_active' => true,
        ]);
        $oldBooking->forceFill(['created_at' => now()->subDay()])->save();

        $res = $this->actingAs($customer)->postJson('/api/v1/bookings', [
            'vehicle_type' => 'motor',
            'bike_model' => 'Yamaha MX King',
            'plat_nomor' => 'AB 120 AB',
            'scheduled_time' => '16:00',
            'service_type' => 'Detailing',
            'notes' => 'Vleg',
        ]);

        $res->assertStatus(201)
            ->assertJsonPath('queue_number', 'C-02')
            ->assertJsonPath('payment_status', 'unpaid')
            ->assertJsonPath('payment_amount', 50000)
            ->assertJsonPath('barcode_active', false);
    }

    public function test_qr_barcode_unlocks_only_after_admin_approval(): void
    {
        $customer = User::factory()->create(['role' => 'customer']);
        $admin = User::factory()->create(['role' => 'admin']);

        $createRes = $this->actingAs($customer)->postJson('/api/v1/bookings', [
            'vehicle_type' => 'mobil',
            'bike_model' => 'Honda Brio',
            'plat_nomor' => 'AB 8888 XY',
            'scheduled_time' => '10:00',
            'service_type' => 'Steam',
        ]);

        $createRes->assertStatus(201);
        $bookingId = $createRes->json('id');
        $queueNumber = $createRes->json('queue_number');

        // Upload proof (base64 sample 1x1 png)
        $samplePng = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';
        $uploadRes = $this->actingAs($customer)->postJson("/api/v1/bookings/{$bookingId}/upload-proof", [
            'proof' => $samplePng,
        ]);

        $uploadRes->assertStatus(200)
            ->assertJsonPath('booking.payment_status', 'pending_verification')
            ->assertJsonPath('booking.barcode_active', false);

        // Check-in must fail before admin approval
        $this->actingAs($customer)->postJson('/api/v1/queue/check-in', [
            'queue_number' => $queueNumber,
        ])->assertStatus(422);

        // Admin approves payment proof
        $verifyRes = $this->actingAs($admin)->postJson("/api/v1/bookings/{$bookingId}/verify-payment", [
            'is_valid' => true,
        ]);

        $verifyRes->assertStatus(200)
            ->assertJsonPath('booking.payment_status', 'paid')
            ->assertJsonPath('booking.barcode_active', true);

        // Check-in succeeds after approval
        $checkInRes = $this->actingAs($customer)->postJson('/api/v1/queue/check-in', [
            'queue_number' => $queueNumber,
        ]);

        $checkInRes->assertStatus(200)
            ->assertJsonPath('booking.status', 'proses');
    }
}
