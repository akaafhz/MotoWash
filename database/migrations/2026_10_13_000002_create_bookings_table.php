<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('queue_number', 10)->unique();
            $table->string('bike_model');
            $table->string('plat_nomor', 20);
            $table->string('scheduled_time', 10);
            $table->string('location');
            if (Schema::getConnection()->getDriverName() === 'sqlite') {
                $table->string('service_type', 50)->default('Cuci Motor');
                $table->string('status', 30)->default('menunggu');
            } else {
                $table->enum('service_type', ['Standard'])->default('Standard');
                $table->enum('status', ['menunggu', 'proses', 'selesai'])->default('menunggu');
            }
            $table->text('notes')->nullable();
            $table->string('washer_name')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
