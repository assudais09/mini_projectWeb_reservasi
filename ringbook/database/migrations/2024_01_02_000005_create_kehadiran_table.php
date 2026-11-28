<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel kehadiran: catatan check-in member (1 booking → 0..1 kehadiran).
     * metode: 'qr' (scan QR code) atau 'manual' (tombol Hadir oleh pelatih).
     */
    public function up(): void
    {
        Schema::create('kehadiran', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->constrained('booking')->cascadeOnDelete();
            $table->foreignId('dicatat_oleh')->constrained('users')->cascadeOnDelete(); // pelatih
            $table->dateTime('waktu_checkin');
            $table->enum('metode', ['qr', 'manual']);
            $table->timestamps();

            $table->unique('booking_id'); // 1 booking maksimal 1 kehadiran
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kehadiran');
    }
};
