<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Model Langganan: paket yang diaktifkan untuk satu member.
 * sisa_kuota NULL = paket Unlimited (cek kuota dilewati).
 */
class Langganan extends Model
{
    protected $table = 'langganan';

    protected $fillable = [
        'user_id',
        'paket_id',
        'sisa_kuota',
        'tanggal_berakhir',
        'status',
        'notif_kuota_satu_terkirim',
    ];

    protected function casts(): array
    {
        return [
            'sisa_kuota' => 'integer',
            'tanggal_berakhir' => 'date',
            'notif_kuota_satu_terkirim' => 'boolean',
        ];
    }

    // ── Relasi ──

    /** Langganan milik satu member */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Langganan mengacu ke satu paket */
    public function paket(): BelongsTo
    {
        return $this->belongsTo(Paket::class);
    }

    /** Satu langganan punya banyak booking */
    public function booking(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /** Satu langganan punya banyak log kuota */
    public function logKuota(): HasMany
    {
        return $this->hasMany(LogKuota::class);
    }

    // ── Method domain (§10 SPEC) ──

    /**
     * Apakah langganan ini aktif (status aktif DAN belum kedaluwarsa)?
     */
    public function aktif(): bool
    {
        return $this->status === 'aktif'
            && $this->tanggal_berakhir->gte(now()->startOfDay());
    }

    /**
     * Apakah langganan bertipe Unlimited?
     */
    public function isUnlimited(): bool
    {
        return is_null($this->sisa_kuota);
    }

    /**
     * Kuota tersedia = sisa_kuota − jumlah booking yang menahan kuota.
     * Untuk Unlimited: return PHP_INT_MAX (selalu tersedia).
     */
    public function kuotaTersedia(): int
    {
        if ($this->isUnlimited()) {
            return PHP_INT_MAX;
        }

        $kuotaDitahan = $this->booking()
            ->whereIn('status', ['terdaftar', 'menunggu_konfirmasi'])
            ->count();

        return max(0, $this->sisa_kuota - $kuotaDitahan);
    }

    /**
     * Pakai kuota: kurangi sisa_kuota saat check-in (ditahan → terpakai).
     * Untuk Unlimited: tidak ada yang dikurangi.
     */
    public function pakaiKuota(): void
    {
        if (!$this->isUnlimited()) {
            $this->decrement('sisa_kuota');
        }
    }

    /**
     * Hanguskan kuota: kurangi sisa_kuota saat no-show atau batal telat.
     * Untuk Unlimited: tidak ada yang dikurangi.
     */
    public function hanguskanKuota(): void
    {
        if (!$this->isUnlimited()) {
            $this->decrement('sisa_kuota');
        }
    }
}
