<?php

namespace App\Models;

use App\Services\QrCodeGenerator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * Model Booking: reservasi member ke sesi kelas.
 * Status: terdaftar, waitlist, menunggu_konfirmasi, batal, hadir, no_show.
 * Waitlist = booking berstatus 'waitlist' dengan nomor_antrean.
 * kode_qr unik per booking untuk check-in.
 */
class Booking extends Model
{
    protected $table = 'booking';

    protected $fillable = [
        'user_id',
        'sesi_id',
        'langganan_id',
        'status',
        'nomor_antrean',
        'batas_konfirmasi',
        'kode_qr',
        'jumlah_reschedule',
        'notif_pengingat_terkirim',
    ];

    protected function casts(): array
    {
        return [
            'nomor_antrean' => 'integer',
            'batas_konfirmasi' => 'datetime',
            'jumlah_reschedule' => 'integer',
            'notif_pengingat_terkirim' => 'boolean',
        ];
    }

    // ── Relasi ──

    /** Booking milik satu member */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Booking untuk satu sesi */
    public function sesi(): BelongsTo
    {
        return $this->belongsTo(Sesi::class);
    }

    /** Booking memakai satu langganan */
    public function langganan(): BelongsTo
    {
        return $this->belongsTo(Langganan::class);
    }

    /** Booking punya 0 atau 1 kehadiran */
    public function kehadiran(): HasOne
    {
        return $this->hasOne(Kehadiran::class);
    }

    // ── Method domain (§10 SPEC) ──

    /**
     * Terbitkan kode QR unik: format "RB-XXXXX-XXX".
     */
    public function terbitkanQR(): void
    {
        $this->kode_qr = 'RB-' . strtoupper(Str::random(5)) . '-' . strtoupper(Str::random(3));
    }

    /**
     * Hasilkan markup SVG QR code di sisi server dari kode_qr booking.
     */
    public function svgQrCode(int $ukuran = 100): string
    {
        if (!$this->kode_qr) {
            return '';
        }

        return app(QrCodeGenerator::class)->toSvg($this->kode_qr, $ukuran);
    }

    /**
     * Ubah status booking.
     */
    public function ubahStatus(string $statusBaru): void
    {
        $this->status = $statusBaru;
        $this->save();
    }

    /**
     * Apakah booking ini masih bisa di-reschedule?
     * Syarat: belum pernah reschedule (jumlah_reschedule < 1).
     */
    public function bisaReschedule(): bool
    {
        return $this->jumlah_reschedule < 1;
    }
}
