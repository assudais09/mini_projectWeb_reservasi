<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Menambahkan kolom notif_pengingat_terkirim untuk melacak pengiriman
     * email pengingat 1 jam sebelum sesi (FR-11a) agar tidak terkirim berulang.
     */
    public function up(): void
    {
        Schema::table('booking', function (Blueprint $table) {
            $table->boolean('notif_pengingat_terkirim')->default(false)->after('jumlah_reschedule');
        });
    }

    public function down(): void
    {
        Schema::table('booking', function (Blueprint $table) {
            $table->dropColumn('notif_pengingat_terkirim');
        });
    }
};
