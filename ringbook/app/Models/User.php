<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Model User: pengguna sistem dengan role member, pelatih, atau admin.
 * Kolom spesialisasi hanya diisi untuk pelatih.
 */
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = [
        'nama',
        'email',
        'password',
        'role',
        'spesialisasi',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // ── Relasi ──

    /** Satu user (member) punya banyak langganan */
    public function langganan(): HasMany
    {
        return $this->hasMany(Langganan::class);
    }

    /** Satu user (member) punya banyak booking */
    public function booking(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Satu user (pelatih) mengampu banyak sesi */
    public function sesi(): HasMany
    {
        return $this->hasMany(Sesi::class, 'pelatih_id');
    }

    /** Satu user (pelatih) mencatat banyak kehadiran */
    public function kehadiranDicatat(): HasMany
    {
        return $this->hasMany(Kehadiran::class, 'dicatat_oleh');
    }

    // ── Helper ──

    public function isMember(): bool
    {
        return $this->role === 'member';
    }

    public function isPelatih(): bool
    {
        return $this->role === 'pelatih';
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /**
     * Ambil langganan aktif pertama milik member.
     * Return null jika tidak ada.
     */
    public function langgananAktif(): ?Langganan
    {
        return $this->langganan()
            ->where('status', 'aktif')
            ->where('tanggal_berakhir', '>=', now()->toDateString())
            ->latest('id')
            ->first();
    }
}
