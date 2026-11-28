<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel log_kuota: jejak audit setiap perubahan kuota langganan (NFR-06).
     * jenis: aktivasi, ditahan, dikembalikan, terpakai, hangus.
     * dicatat_oleh NULL jika dilakukan otomatis oleh sistem (scheduler).
     * booking_id NULL untuk jenis 'aktivasi'.
     */
    public function up(): void
    {
        Schema::create('log_kuota', function (Blueprint $table) {
            $table->id();
            $table->foreignId('langganan_id')->constrained('langganan')->cascadeOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('booking')->nullOnDelete();
            $table->foreignId('dicatat_oleh')->nullable()->constrained('users')->nullOnDelete();
            $table->enum('jenis', ['aktivasi', 'ditahan', 'dikembalikan', 'terpakai', 'hangus']);
            $table->dateTime('waktu');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('log_kuota');
    }
};
