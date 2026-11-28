<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel langganan: paket yang diaktifkan untuk satu member.
     * sisa_kuota NULL untuk paket Unlimited.
     */
    public function up(): void
    {
        Schema::create('langganan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('paket_id')->constrained('paket')->cascadeOnDelete();
            $table->unsignedInteger('sisa_kuota')->nullable(); // NULL = Unlimited
            $table->date('tanggal_berakhir');
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->boolean('notif_kuota_satu_terkirim')->default(false); // pengingat sisa kuota 1
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('langganan');
    }
};
