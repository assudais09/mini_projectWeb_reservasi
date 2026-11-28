<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model LogKuota: jejak audit perubahan kuota langganan (NFR-06).
 * jenis: aktivasi, ditahan, dikembalikan, terpakai, hangus.
 * dicatat_oleh NULL = dilakukan otomatis oleh sistem.
 * booking_id NULL = jenis 'aktivasi'.
 */
class LogKuota extends Model
{
    protected $table = 'log_kuota';

    protected $fillable = [
        'langganan_id',
        'booking_id',
        'dicatat_oleh',
        'jenis',
        'waktu',
    ];

    protected function casts(): array
    {
        return [
            'waktu' => 'datetime',
        ];
    }

    // ── Relasi ──

    /** Log ini terkait satu langganan */
    public function langganan(): BelongsTo
    {
        return $this->belongsTo(Langganan::class);
    }

    /** Log ini terkait satu booking (nullable) */
    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    /** Log ini dicatat oleh user tertentu (nullable, NULL = sistem) */
    public function pencatat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dicatat_oleh');
    }
}
