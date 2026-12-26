<?php

namespace App\Console\Commands;

use App\Services\BookingService;
use Illuminate\Console\Command;

/**
 * Perintah otomatis RingBook yang dijalankan oleh Laravel Scheduler setiap menit (NFR-05).
 * Menangani:
 * 1. Kedaluwarsa konfirmasi waitlist (batas 30 menit) & promosi antrean berikutnya (FR-08)
 * 2. Pengingat email 1 jam sebelum sesi dimulai (FR-11a)
 * 3. Penandaan no-show otomatis setelah sesi berakhir (FR-10 — Tahap 7)
 */
class ProsesOtomatisRingbook extends Command
{
    protected $signature = 'ringbook:proses-otomatis';

    protected $description = 'Menjalankan proses otomatis RingBook (waitlist kedaluwarsa, pengingat 1 jam, no-show)';

    public function handle(BookingService $bookingService): int
    {
        $expiredCount = $bookingService->prosesWaitlistKedaluwarsa();
        $noShowCount = $bookingService->tandaiNoShow();
        $reminderCount = $bookingService->kirimPengingatSesiSatuJam();

        $this->info("Selesai: {$expiredCount} waitlist kedaluwarsa, {$noShowCount} no-show, {$reminderCount} pengingat dikirim.");

        return self::SUCCESS;
    }
}
