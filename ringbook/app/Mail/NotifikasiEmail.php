<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Mailable serbaguna untuk mengirim email notifikasi RingBook berbahasa Indonesia.
 */
class NotifikasiEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $penerima,
        public string $subjek,
        public string $pesan,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: '[RingBook] ' . $this->subjek,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.notifikasi',
        );
    }
}
