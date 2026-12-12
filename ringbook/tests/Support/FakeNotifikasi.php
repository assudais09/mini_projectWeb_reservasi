<?php

namespace Tests\Support;

use App\Models\User;
use App\Services\Notifikasi;

/**
 * Implementasi palsu Notifikasi untuk Unit Test (§12 SPEC).
 * Menyimpan pesan ke array memori tanpa mengirim email sungguhan.
 */
class FakeNotifikasi extends Notifikasi
{
    /** @var array<int, array{penerima: User, subjek: string, pesan: string}> */
    public array $terkirim = [];

    public function kirim(User $penerima, string $subjek, string $pesan): void
    {
        $this->terkirim[] = [
            'penerima' => $penerima,
            'subjek' => $subjek,
            'pesan' => $pesan,
        ];
    }
}
