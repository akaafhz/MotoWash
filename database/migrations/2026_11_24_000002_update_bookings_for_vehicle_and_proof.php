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
        Schema::table('bookings', function (Blueprint $table) {
            $table->string('vehicle_type', 20)->default('motor')->after('user_id');
            $table->string('location')->nullable()->default('MotoWash Station')->change();
            $table->string('service_type', 50)->default('Cuci Biasa')->change();
            $table->text('payment_proof')->nullable()->after('payment_amount');
            $table->string('payment_rejection_reason')->nullable()->after('payment_proof');
            $table->boolean('barcode_active')->default(false)->after('payment_rejection_reason');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn([
                'vehicle_type',
                'payment_proof',
                'payment_rejection_reason',
                'barcode_active',
            ]);
        });
    }
};
