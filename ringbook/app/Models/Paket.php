<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model Paket: jenis paket langganan boxing gym.
 * Contoh: Basic 4x (4 kunjungan/30 hari), Standard 8x, Unlimited.
 * jumlah_kunjungan NULL = paket Unlimited.
 */
class Paket extends Model
{
    protected $table = 'paket';

    protected $fillable = [
        'nama',
        'jumlah_kunjungan',
        'masa_berlaku',
        'harga',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'jumlah_kunjungan' => 'integer',
            'masa_berlaku' => 'integer',
            'harga' => 'integer',
        ];
    }

    // ── Relasi ──

    /** Satu paket dipakai di banyak langganan */
    public function langganan(): HasMany
    {
        return $this->hasMany(Langganan::class);
    }

    // ── Helper ──

    /** Apakah paket ini tipe Unlimited (tanpa batas kunjungan)? */
    public function isUnlimited(): bool
    {
        return is_null($this->jumlah_kunjungan);
    }
}
