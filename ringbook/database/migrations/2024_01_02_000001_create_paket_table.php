<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Tabel paket: menyimpan jenis paket langganan (Basic 4x, Standard 8x, Unlimited).
     * jumlah_kunjungan NULL untuk paket Unlimited.
     */
    public function up(): void
    {
        Schema::create('paket', function (Blueprint $table) {
            $table->id();
            $table->string('nama');
            $table->unsignedInteger('jumlah_kunjungan')->nullable(); // NULL = Unlimited
            $table->unsignedInteger('masa_berlaku'); // dalam hari
            $table->unsignedInteger('harga');
            $table->enum('status', ['aktif', 'nonaktif'])->default('aktif');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paket');
    }
};
