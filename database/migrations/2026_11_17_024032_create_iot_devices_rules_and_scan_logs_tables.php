<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('devices', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 50)->unique();
            $table->string('device_name', 100);
            $table->string('location', 100);
            $table->string('mqtt_topic', 150);
            $table->enum('status', ['online', 'offline', 'disabled'])->default('offline');
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('firmware_version', 50)->nullable();
            $table->timestamps();

            $table->index(['is_active', 'status']);
        });

        Schema::create('scan_rules', function (Blueprint $table) {
            $table->id();
            $table->string('device_id', 50);
            $table->string('from_status', 30);
            $table->string('to_status', 30);
            $table->boolean('is_active')->default(true);
            $table->string('description', 255)->nullable();
            $table->string('success_message', 255)->nullable();
            $table->string('failure_message', 255)->nullable();
            $table->timestamps();

            $table->foreign('device_id')->references('device_id')->on('devices')->cascadeOnDelete();
            $table->index(['device_id', 'is_active']);
        });

        Schema::create('scan_logs', function (Blueprint $table) {
            $table->id();
            $table->string('event_id', 64)->unique();
            $table->string('device_id', 50)->index();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->string('qr_token', 100)->index();
            $table->timestamp('scanned_at');
            $table->string('from_status', 30)->nullable();
            $table->string('to_status', 30)->nullable();
            $table->boolean('is_valid')->default(false);
            $table->string('rejection_reason', 255)->nullable();
            $table->json('raw_payload')->nullable();
            $table->timestamps();

            $table->index(['device_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('scan_logs');
        Schema::dropIfExists('scan_rules');
        Schema::dropIfExists('devices');
    }
};
