<?php

namespace App\Services;

use App\Models\Langganan;
use App\Models\LogKuota;
use App\Models\Paket;
use App\Models\Sesi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Facade Service Layer untuk seluruh aturan bisnis RingBook (§1 & §10 SPEC).
 * Controller cukup memanggil method pada service ini; seluruh validasi kuota,
 * kapasitas, transaksi, penguncian baris, dan log_kuota terpusat di sini.
 */
class BookingService
{
    public function __construct(
        protected Notifikasi $notifikasi
    ) {}

    /**
     * Aktivasi langganan member oleh admin (FR-03).
     * Mengisi sisa_kuota dari paket, menghitung tanggal_berakhir dari masa_berlaku,
     * dan mencatat log_kuota jenis 'aktivasi'.
     */
    public function aktifkanLangganan(User $member, Paket $paket, string $tanggalMulai, User $admin): Langganan
    {
        if (!$member->isMember()) {
            throw new RuntimeException('Hanya akun dengan peran member yang dapat diaktifkan langganannya.');
        }

        if ($paket->status !== 'aktif') {
            throw new RuntimeException('Paket yang dipilih sudah tidak aktif.');
        }

        $langganan = DB::transaction(function () use ($member, $paket, $tanggalMulai, $admin) {
            // Cek langganan aktif yang mungkin sudah ada
            $langgananLama = $member->langganan()
                ->where('status', 'aktif')
                ->lockForUpdate()
                ->get();

            foreach ($langgananLama as $lama) {
                $masihBerlaku = $lama->tanggal_berakhir->gte(now()->startOfDay());
                $masihPunyaKuota = $lama->isUnlimited() || $lama->sisa_kuota > 0;

                if ($masihBerlaku && $masihPunyaKuota) {
                    throw new RuntimeException(
                        'Member ini masih memiliki langganan aktif (' . $lama->paket->nama . ') hingga '
                        . $lama->tanggal_berakhir->translatedFormat('j M Y') . '.'
                    );
                }

                // Nonaktifkan langganan lama yang sudah kedaluwarsa atau kuotanya 0
                $lama->update(['status' => 'nonaktif']);
            }

            $tanggalBerakhir = Carbon::parse($tanggalMulai)
                ->addDays($paket->masa_berlaku)
                ->toDateString();

            $langgananBaru = Langganan::create([
                'user_id' => $member->id,
                'paket_id' => $paket->id,
                'sisa_kuota' => $paket->jumlah_kunjungan, // NULL untuk Unlimited
                'tanggal_berakhir' => $tanggalBerakhir,
                'status' => 'aktif',
                'notif_kuota_satu_terkirim' => false,
            ]);

            // Catat di log_kuota (NFR-06)
            LogKuota::create([
                'langganan_id' => $langgananBaru->id,
                'booking_id' => null,
                'dicatat_oleh' => $admin->id,
                'jenis' => 'aktivasi',
                'waktu' => now(),
            ]);

            return $langgananBaru;
        });

        // Kirim email pemberitahuan aktivasi ke member
        $infoKuota = $paket->isUnlimited()
            ? 'Unlimited (tanpa batas kunjungan)'
            : $paket->jumlah_kunjungan . ' sesi kunjungan';

        $this->notifikasi->kirim(
            $member,
            'Langganan ' . $paket->nama . ' Telah Aktif',
            "Langganan paket {$paket->nama} Anda telah diaktifkan oleh admin.\n"
            . "Alokasi Kuota: {$infoKuota}\n"
            . 'Berlaku sampai: ' . $langganan->tanggal_berakhir->translatedFormat('j M Y') . ".\n\n"
            . 'Silakan login ke RingBook untuk mulai memesan jadwal kelas boxing Anda.'
        );

        return $langganan;
    }

    /**
     * Pembatalan sesi kelas oleh admin (FR-04 & Keputusan Pertanyaan Terbuka #2).
     * Semua booking pada sesi (terdaftar, menunggu_konfirmasi, waitlist) otomatis menjadi 'batal',
     * kuota ditahan dikembalikan tanpa penalti dan dicatat di log_kuota atas nama admin,
     * serta seluruh member terdampak diberitahu lewat email.
     */
    public function batalkanSesiOlehAdmin(Sesi $sesi, User $admin): void
    {
        $pemberitahuan = [];

        DB::transaction(function () use ($sesi, $admin, &$pemberitahuan) {
            $sesiTerkunci = Sesi::with('pelatih')->where('id', $sesi->id)->lockForUpdate()->firstOrFail();

            if ($sesiTerkunci->status === 'dibatalkan') {
                throw new RuntimeException('Sesi ini sudah dibatalkan sebelumnya.');
            }

            $sesi->setRelation('pelatih', $sesiTerkunci->pelatih);

            $sesiTerkunci->update(['status' => 'dibatalkan']);

            $bookingAktif = $sesiTerkunci->booking()
                ->with(['user', 'langganan'])
                ->whereIn('status', ['terdaftar', 'menunggu_konfirmasi', 'waitlist'])
                ->get();

            foreach ($bookingAktif as $booking) {
                $statusSebelumnya = $booking->status;

                $booking->update([
                    'status' => 'batal',
                    'nomor_antrean' => null,
                    'batas_konfirmasi' => null,
                ]);

                // Kuota yang sebelumnya ditahan dikembalikan tanpa penalti & dicatat di log_kuota
                $menahanKuota = in_array($statusSebelumnya, ['terdaftar', 'menunggu_konfirmasi']);
                if ($menahanKuota && !$booking->langganan->isUnlimited()) {
                    LogKuota::create([
                        'langganan_id' => $booking->langganan_id,
                        'booking_id' => $booking->id,
                        'dicatat_oleh' => $admin->id,
                        'jenis' => 'dikembalikan',
                        'waktu' => now(),
                    ]);
                }

                $pemberitahuan[] = [
                    'user' => $booking->user,
                    'menahanKuota' => $menahanKuota && !$booking->langganan->isUnlimited(),
                ];
            }
        });

        // Kirim email pemberitahuan ke semua member terdampak setelah transaksi sukses
        $tanggalSesi = $sesi->tanggal->translatedFormat('j M Y');
        $jamSesi = substr($sesi->jam_mulai, 0, 5) . ' - ' . substr($sesi->jam_selesai, 0, 5) . ' WIB';

        foreach ($pemberitahuan as $item) {
            $catatanKuota = $item['menahanKuota']
                ? 'Kuota kelas Anda yang ditahan untuk sesi ini telah dikembalikan sepenuhnya tanpa penalti.'
                : 'Reservasi/antrean Anda pada sesi ini telah dibatalkan.';

            $this->notifikasi->kirim(
                $item['user'],
                'Pembatalan Sesi Kelas oleh Gym',
                "Mohon maaf, sesi kelas boxing pada {$tanggalSesi} pukul {$jamSesi} bersama {$sesi->pelatih->nama} telah dibatalkan oleh pihak gym.\n\n"
                . $catatanKuota . "\n"
                . 'Silakan pilih jadwal kelas lain yang tersedia di RingBook.'
            );
        }
    }
}
