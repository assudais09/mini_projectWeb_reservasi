<?php

namespace App\Services;

use App\Models\Booking;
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

    /**
     * Reservasi sesi kelas oleh member (FR-05 & NFR-03).
     * Memakai transaksi + row locking pada baris sesi & langganan untuk mencegah
     * booking melebihi kapasitas maupun kuota saat permintaan bersamaan.
     *
     * @return array{status: string, tawarkan_waitlist: bool, nomor_antrean: ?int, booking: ?Booking}
     */
    public function reservasi(User $user, Sesi $sesi): array
    {
        if (!$user->isMember()) {
            throw new RuntimeException('Hanya member yang dapat melakukan reservasi kelas.');
        }

        return DB::transaction(function () use ($user, $sesi) {
            // Kunci baris sesi (NFR-03)
            $sesiTerkunci = Sesi::where('id', $sesi->id)->lockForUpdate()->firstOrFail();

            if ($sesiTerkunci->status !== 'aktif') {
                throw new RuntimeException('Sesi kelas ini sudah dibatalkan.');
            }

            if ($sesiTerkunci->waktuMulai()->lte(now())) {
                throw new RuntimeException('Sesi kelas ini sudah dimulai atau telah berlalu.');
            }

            // Kunci langganan aktif milik user agar kuota aman dari race condition
            $langganan = $user->langganan()
                ->where('status', 'aktif')
                ->whereDate('tanggal_berakhir', '>=', now()->toDateString())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (!$langganan || !$langganan->aktif()) {
                throw new RuntimeException('Langganan tidak aktif atau kuota habis.');
            }

            if (!$langganan->isUnlimited() && $langganan->kuotaTersedia() <= 0) {
                throw new RuntimeException('Langganan tidak aktif atau kuota habis.');
            }

            // Tolak jika sudah punya booking aktif/waitlist di sesi yang sama
            $sudahBooking = Booking::where('user_id', $user->id)
                ->where('sesi_id', $sesiTerkunci->id)
                ->whereIn('status', ['terdaftar', 'menunggu_konfirmasi', 'waitlist', 'hadir'])
                ->exists();

            if ($sudahBooking) {
                throw new RuntimeException('Anda sudah memiliki booking atau berada di daftar tunggu sesi ini.');
            }

            // Jika sesi penuh → jangan buat booking, tawarkan waitlist dengan nomor antrean
            if ($sesiTerkunci->penuh()) {
                $antreanTerakhir = (int) $sesiTerkunci->booking()
                    ->where('status', 'waitlist')
                    ->max('nomor_antrean');

                return [
                    'status' => 'sesi_penuh',
                    'tawarkan_waitlist' => true,
                    'nomor_antrean' => $antreanTerakhir + 1,
                    'booking' => null,
                ];
            }

            // Slot tersedia → buat booking terdaftar, tahan 1 kuota, terbitkan QR unik
            $booking = new Booking([
                'user_id' => $user->id,
                'sesi_id' => $sesiTerkunci->id,
                'langganan_id' => $langganan->id,
                'status' => 'terdaftar',
                'jumlah_reschedule' => 0,
            ]);
            $booking->terbitkanQR();
            $booking->save();

            // Catat di log_kuota (NFR-06), kecuali paket Unlimited
            if (!$langganan->isUnlimited()) {
                LogKuota::create([
                    'langganan_id' => $langganan->id,
                    'booking_id' => $booking->id,
                    'dicatat_oleh' => $user->id,
                    'jenis' => 'ditahan',
                    'waktu' => now(),
                ]);
            }

            return [
                'status' => 'berhasil',
                'tawarkan_waitlist' => false,
                'nomor_antrean' => null,
                'booking' => $booking,
            ];
        });
    }

    /**
     * Daftarkan member ke daftar tunggu (waitlist) saat sesi penuh (FR-08).
     * Waitlist tidak menahan kuota dan belum menerbitkan QR sampai dikonfirmasi.
     */
    public function masukWaitlist(User $user, Sesi $sesi): Booking
    {
        if (!$user->isMember()) {
            throw new RuntimeException('Hanya member yang dapat masuk daftar tunggu.');
        }

        return DB::transaction(function () use ($user, $sesi) {
            $sesiTerkunci = Sesi::where('id', $sesi->id)->lockForUpdate()->firstOrFail();

            if ($sesiTerkunci->status !== 'aktif') {
                throw new RuntimeException('Sesi kelas ini sudah dibatalkan.');
            }

            if ($sesiTerkunci->waktuMulai()->lte(now())) {
                throw new RuntimeException('Sesi kelas ini sudah dimulai atau telah berlalu.');
            }

            $langganan = $user->langganan()
                ->where('status', 'aktif')
                ->whereDate('tanggal_berakhir', '>=', now()->toDateString())
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if (!$langganan || !$langganan->aktif()) {
                throw new RuntimeException('Langganan tidak aktif atau sudah berakhir.');
            }

            if (!$langganan->isUnlimited() && $langganan->kuotaTersedia() <= 0) {
                throw new RuntimeException('Kuota tersedia Anda habis, tidak dapat masuk waitlist.');
            }

            $sudahBooking = Booking::where('user_id', $user->id)
                ->where('sesi_id', $sesiTerkunci->id)
                ->whereIn('status', ['terdaftar', 'menunggu_konfirmasi', 'waitlist', 'hadir'])
                ->exists();

            if ($sudahBooking) {
                throw new RuntimeException('Anda sudah terdaftar atau berada di waitlist sesi ini.');
            }

            if (!$sesiTerkunci->penuh()) {
                throw new RuntimeException('Slot sesi ini masih tersedia! Silakan langsung lakukan Booking.');
            }

            $antreanTerakhir = (int) $sesiTerkunci->booking()
                ->where('status', 'waitlist')
                ->max('nomor_antrean');

            return Booking::create([
                'user_id' => $user->id,
                'sesi_id' => $sesiTerkunci->id,
                'langganan_id' => $langganan->id,
                'status' => 'waitlist',
                'nomor_antrean' => $antreanTerakhir + 1,
                'jumlah_reschedule' => 0,
            ]);
        });
    }
}
