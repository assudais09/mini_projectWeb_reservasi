<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model Sesi: jadwal kelas boxing. Durasi selalu 60 menit.
 * jam_selesai = jam_mulai + 60 menit (disimpan eksplisit sesuai ERD).
 */
class Sesi extends Model
{
    protected $table = 'sesi';

    protected $fillable = [
        'pelatih_id',
        'tanggal',
        'jam_mulai',
        'jam_selesai',
        'kapasitas',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'kapasitas' => 'integer',
        ];
    }

    // ── Relasi ──

    /** Sesi diampu oleh satu pelatih */
    public function pelatih(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pelatih_id');
    }

    /** Sesi punya banyak booking */
    public function booking(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    // ── Method domain (§10 SPEC) ──

    /**
     * Hitung slot tersisa = kapasitas − booking terdaftar/hadir/menunggu_konfirmasi.
     * (Booking batal, no_show, dan waitlist tidak menempati slot.)
     */
    public function slotTersisa(): int
    {
        $terisi = $this->booking()
            ->whereIn('status', ['terdaftar', 'hadir', 'menunggu_konfirmasi'])
            ->count();

        return max(0, $this->kapasitas - $terisi);
    }

    /** Apakah sesi sudah penuh? */
    public function penuh(): bool
    {
        return $this->slotTersisa() <= 0;
    }

    /** Dapatkan datetime mulai sesi */
    public function waktuMulai(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse($this->tanggal->format('Y-m-d') . ' ' . $this->jam_mulai);
    }

    /** Dapatkan datetime selesai sesi */
    public function waktuSelesai(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse($this->tanggal->format('Y-m-d') . ' ' . $this->jam_selesai);
    }
}
