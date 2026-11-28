<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel booking: reservasi member ke sesi kelas.
     * Status: terdaftar, waitlist, menunggu_konfirmasi, batal, hadir, no_show.
     * Waitlist tidak punya tabel sendiri (booking berstatus 'waitlist').
     * kode_qr: string unik per booking untuk check-in.
     */
    public function up(): void
    {
        Schema::create('booking', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('sesi_id')->constrained('sesi')->cascadeOnDelete();
            $table->foreignId('langganan_id')->constrained('langganan')->cascadeOnDelete();
            $table->enum('status', [
                'terdaftar',
                'waitlist',
                'menunggu_konfirmasi',
                'batal',
                'hadir',
                'no_show',
            ])->default('terdaftar');
            $table->unsignedInteger('nomor_antrean')->nullable(); // hanya untuk waitlist
            $table->dateTime('batas_konfirmasi')->nullable();     // hanya untuk menunggu_konfirmasi
            $table->string('kode_qr')->nullable()->unique();      // unik per booking
            $table->unsignedInteger('jumlah_reschedule')->default(0); // maks 1
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking');
    }
};
