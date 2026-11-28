<?php

namespace App\Services;

use App\Mail\NotifikasiEmail;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

/**
 * Implementasi konkret Notifikasi menggunakan Laravel Mail (SMTP).
 */
class EmailNotifikasi extends Notifikasi
{
    public function kirim(User $penerima, string $subjek, string $pesan): void
    {
        Mail::to($penerima->email)->send(new NotifikasiEmail($penerima, $subjek, $pesan));
    }
}
