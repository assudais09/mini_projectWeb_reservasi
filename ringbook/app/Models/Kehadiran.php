<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Kehadiran: catatan check-in member (1 booking → 0..1 kehadiran).
 * metode: 'qr' (scan QR code) atau 'manual' (tombol Hadir oleh pelatih).
 */
class Kehadiran extends Model
{
    protected $table = 'kehadiran';

    protected $fillable = [
        'booking_id',
        'dicatat_oleh',
        'waktu_checkin',
        'metode',
    ];

    protected function casts(): array
    {
        return [
            'waktu_checkin' => 'datetime',
        ];
    }

    // ── Relasi ──

    /** Kehadiran terkait satu booking */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** Kehadiran dicatat oleh satu pelatih */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }

    // ── Method domain (§10 SPEC) ──

    /**
     * Catat kehadiran (factory method dipanggil dari BookingService).
     */
    public static function catat(int $bookingId, int $pelatihId, string $metode): self
    {
        return self::create([
            'booking_id' => $bookingId,
            'dicatat_oleh' => $pelatihId,
            'waktu_checkin' => now(),
            'metode' => $metode,
        ]);
    }
}
