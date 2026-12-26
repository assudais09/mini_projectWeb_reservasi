<?php

namespace Tests\Unit;

use App\Mail\NotifikasiEmail;
use App\Models\User;
use App\Services\EmailNotifikasi;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Unit Test EmailNotifikasi menggunakan Mail::fake() (§12 SPEC).
 * Memastikan strategi notifikasi email mengirim Mailable NotifikasiEmail
 * ke penerima dengan subjek berprefix [RingBook] dan isi pesan sesuai.
 */
class EmailNotifikasiTest extends TestCase
{
    public function test_email_notifikasi_mengirim_mailable_dengan_subjek_dan_isi_yang_benar(): void
    {
        Mail::fake();

        $penerima = new User([
            'nama' => 'Andi Pratama',
            'email' => 'andi.pratama@gmail.com',
            'role' => 'member',
        ]);

        $notifikasi = new EmailNotifikasi();
        $notifikasi->kirim(
            $penerima,
            'Slot Kelas Tersedia',
            'Silakan konfirmasi slot Anda dalam 30 menit.'
        );

        Mail::assertSent(NotifikasiEmail::class, function (NotifikasiEmail $mail) use ($penerima) {
            $envelope = $mail->envelope();
            $rendered = $mail->render();

            return $mail->hasTo($penerima->email)
                && $envelope->subject === '[RingBook] Slot Kelas Tersedia'
                && str_contains($rendered, 'Andi Pratama')
                && str_contains($rendered, 'Silakan konfirmasi slot Anda dalam 30 menit.');
        });
    }
}
