<?php

namespace App\Services;

use App\Models\User;

/**
 * Class abstrak Notifikasi (Strategy Pattern & ISP — §10 SPEC).
 * Hanya memiliki satu kontrak method: kirim(), agar mudah diperluas
 * ke saluran notifikasi lain di masa depan (OCP) tanpa mengubah BookingService.
 */
abstract class Notifikasi
{
    /**
     * Kirim pesan notifikasi ke penerima.
     */
    abstract public function kirim(User $penerima, string $subjek, string $pesan): void;
}
