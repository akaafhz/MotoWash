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
            $table->string('qr_token', 64)->nullable()->unique()->after('queue_number');
            $table->string('qr_token_hash', 64)->nullable()->index()->after('qr_token');
            $table->timestamp('qr_token_expires_at')->nullable()->after('qr_token_hash');
        });

        if (Schema::getConnection()->getDriverName() === 'mysql') {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->enum('status', ['menunggu', 'dipanggil', 'proses', 'selesai', 'dilewati'])
                    ->default('menunggu')
                    ->change();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            Schema::table('bookings', function (Blueprint $table): void {
                $table->enum('status', ['menunggu', 'proses', 'selesai', 'dilewati'])
                    ->default('menunggu')
                    ->change();
            });
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['qr_token', 'qr_token_hash', 'qr_token_expires_at']);
        });
    }
};
