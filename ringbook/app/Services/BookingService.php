<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\Kehadiran;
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

    /**
     * Pembatalan booking oleh member (FR-06, NFR-06, Keputusan #5).
     * - ≥ 3 jam sebelum sesi: status 'batal', kuota ditahan dikembalikan (tidak kurangi sisa_kuota),
     *   dicatat di log_kuota sebagai 'dikembalikan'.
     * - < 3 jam sebelum sesi: status 'batal', kuota hangus (sisa_kuota berkurang 1),
     *   dicatat di log_kuota sebagai 'hangus', dan cek pengingat sisa kuota tinggal 1.
     * - Waitlist ('Tinggalkan Antrean'): status 'batal', tanpa mengubah kuota/log_kuota.
     */
    public function batalkan(User $user, Booking $booking): array
    {
        if ($booking->user_id !== $user->id) {
            throw new RuntimeException('Anda tidak berhak membatalkan booking ini.');
        }

        $kirimNotifKuotaSatu = false;
        $langgananNotif = null;
        $kuotaDikembalikan = null;
        $sesiTerbuka = null;

        DB::transaction(function () use (
            $user,
            $booking,
            &$kirimNotifKuotaSatu,
            &$langgananNotif,
            &$kuotaDikembalikan,
            &$sesiTerbuka
        ) {
            $bookingTerkunci = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if (!in_array($bookingTerkunci->status, ['terdaftar', 'menunggu_konfirmasi', 'waitlist'])) {
                throw new RuntimeException('Booking ini sudah dibatalkan atau telah selesai.');
            }

            $sesiTerkunci = Sesi::where('id', $bookingTerkunci->sesi_id)->lockForUpdate()->firstOrFail();

            if ($sesiTerkunci->waktuMulai()->lte(now())) {
                throw new RuntimeException('Sesi kelas sudah dimulai atau berlalu, booking tidak dapat dibatalkan.');
            }

            $statusSebelumnya = $bookingTerkunci->status;

            // Jika batal dari waitlist: cukup ubah status ke batal tanpa mengubah kuota
            if ($statusSebelumnya === 'waitlist') {
                $bookingTerkunci->update([
                    'status' => 'batal',
                    'nomor_antrean' => null,
                    'batas_konfirmasi' => null,
                ]);
                return;
            }

            $langganan = Langganan::where('id', $bookingTerkunci->langganan_id)
                ->lockForUpdate()
                ->firstOrFail();

            // Cek batas waktu minimal 3 jam sebelum sesi dimulai (tepat 3 jam = memenuhi)
            $batasPengembalian = $sesiTerkunci->waktuMulai()->subHours(3);
            $kuotaDikembalikan = now()->lte($batasPengembalian);

            $bookingTerkunci->update([
                'status' => 'batal',
                'batas_konfirmasi' => null,
            ]);

            if (!$langganan->isUnlimited()) {
                if ($kuotaDikembalikan) {
                    LogKuota::create([
                        'langganan_id' => $langganan->id,
                        'booking_id' => $bookingTerkunci->id,
                        'dicatat_oleh' => $user->id,
                        'jenis' => 'dikembalikan',
                        'waktu' => now(),
                    ]);
                } else {
                    // Batal < 3 jam → kuota hangus
                    $langganan->hanguskanKuota();
                    LogKuota::create([
                        'langganan_id' => $langganan->id,
                        'booking_id' => $bookingTerkunci->id,
                        'dicatat_oleh' => $user->id,
                        'jenis' => 'hangus',
                        'waktu' => now(),
                    ]);

                    // Cek pengingat sisa kuota tinggal 1 (Keputusan #5)
                    $langganan->refresh();
                    if ($langganan->sisa_kuota === 1 && !$langganan->notif_kuota_satu_terkirim) {
                        $langganan->update(['notif_kuota_satu_terkirim' => true]);
                        $kirimNotifKuotaSatu = true;
                        $langgananNotif = $langganan;
                    }
                }
            }

            $sesiTerbuka = $sesiTerkunci;
        });

        if ($kirimNotifKuotaSatu && $langgananNotif) {
            $this->kirimPengingatKuotaTinggalSatu($user, $langgananNotif);
        }

        // Promosikan antrean waitlist berikutnya jika slot terbuka dan belum H-1 jam
        if ($sesiTerbuka) {
            $this->naikkanWaitlist($sesiTerbuka);
        }

        return [
            'kuota_dikembalikan' => $kuotaDikembalikan,
        ];
    }

    /**
     * Pindah jadwal (reschedule) booking ke sesi lain (FR-07).
     * Syarat:
     * - Hanya booking berstatus 'terdaftar' milik user
     * - Minimal 6 jam sebelum sesi asal dimulai
     * - Maksimal 1 kali per booking (jumlah_reschedule < 1)
     * - Sesi tujuan aktif, belum mulai, berbeda dari sesi asal, dan punya slot kosong
     * - Tanpa tambahan pemakaian kuota (booking tetap satu)
     */
    public function reschedule(User $user, Booking $booking, Sesi $sesiTujuan): Booking
    {
        if ($booking->user_id !== $user->id) {
            throw new RuntimeException('Anda tidak berhak mengubah jadwal booking ini.');
        }

        if ($booking->sesi_id === $sesiTujuan->id) {
            throw new RuntimeException('Sesi tujuan harus berbeda dengan sesi saat ini.');
        }

        $sesiAsalUntukWaitlist = null;

        $hasilBooking = DB::transaction(function () use ($user, $booking, $sesiTujuan, &$sesiAsalUntukWaitlist) {
            $bookingTerkunci = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($bookingTerkunci->status !== 'terdaftar') {
                throw new RuntimeException('Hanya booking berstatus terdaftar yang dapat di-reschedule.');
            }

            if (!$bookingTerkunci->bisaReschedule()) {
                throw new RuntimeException('Booking ini sudah pernah di-reschedule (maksimal 1 kali per booking).');
            }

            $langganan = Langganan::find($bookingTerkunci->langganan_id);
            if (!$langganan || !$langganan->aktif()) {
                throw new RuntimeException('Langganan Anda sudah tidak aktif.');
            }

            // Kunci dua baris sesi dengan urutan ID menaik untuk mencegah deadlock
            $idPertama = min($bookingTerkunci->sesi_id, $sesiTujuan->id);
            $idKedua = max($bookingTerkunci->sesi_id, $sesiTujuan->id);
            $sesiMap = Sesi::whereIn('id', [$idPertama, $idKedua])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $sesiAsal = $sesiMap->get($bookingTerkunci->sesi_id);
            $sesiTujuanTerkunci = $sesiMap->get($sesiTujuan->id);

            if (!$sesiAsal || !$sesiTujuanTerkunci) {
                throw new RuntimeException('Data sesi tidak ditemukan.');
            }

            // Cek minimal 6 jam sebelum sesi asal (tepat 6 jam = memenuhi)
            $batasReschedule = $sesiAsal->waktuMulai()->subHours(6);
            if (now()->gt($batasReschedule)) {
                throw new RuntimeException('Reschedule minimal dilakukan 6 jam sebelum sesi asal dimulai.');
            }

            // Validasi sesi tujuan
            if ($sesiTujuanTerkunci->status !== 'aktif') {
                throw new RuntimeException('Sesi tujuan telah dibatalkan.');
            }

            if ($sesiTujuanTerkunci->waktuMulai()->lte(now())) {
                throw new RuntimeException('Sesi tujuan sudah dimulai atau telah berlalu.');
            }

            if ($sesiTujuanTerkunci->penuh()) {
                throw new RuntimeException('Sesi tujuan sudah penuh, tidak ada slot kosong.');
            }

            $sudahAdaDiTujuan = Booking::where('user_id', $user->id)
                ->where('sesi_id', $sesiTujuanTerkunci->id)
                ->whereIn('status', ['terdaftar', 'menunggu_konfirmasi', 'waitlist', 'hadir'])
                ->exists();

            if ($sudahAdaDiTujuan) {
                throw new RuntimeException('Anda sudah memiliki booking atau antrean pada sesi tujuan tersebut.');
            }

            $bookingTerkunci->update([
                'sesi_id' => $sesiTujuanTerkunci->id,
                'jumlah_reschedule' => $bookingTerkunci->jumlah_reschedule + 1,
            ]);

            $sesiAsalUntukWaitlist = $sesiAsal;

            return $bookingTerkunci->fresh();
        });

        // Slot di sesi asal terbuka → promosikan antrean waitlist berikutnya bila memenuhi syarat
        if ($sesiAsalUntukWaitlist) {
            $this->naikkanWaitlist($sesiAsalUntukWaitlist);
        }

        return $hasilBooking;
    }

    /**
     * Promosikan member pertama di waitlist yang kuotanya tersedia (FR-08 & FR-11c).
     * Aturan:
     * - Promosi dihentikan 1 jam sebelum sesi dimulai.
     * - Melewati member yang langganannya tidak aktif atau kuotanya habis.
     * - Member yang naik berubah ke status 'menunggu_konfirmasi' dengan batas 30 menit,
     *   1 kuotanya ditahan (dicatat di log_kuota sebagai sistem), dan email dikirim.
     */
    public function naikkanWaitlist(Sesi $sesi): ?Booking
    {
        $dipromosikan = null;

        DB::transaction(function () use ($sesi, &$dipromosikan) {
            $sesiTerkunci = Sesi::with('pelatih')->where('id', $sesi->id)->lockForUpdate()->first();

            if (!$sesiTerkunci || $sesiTerkunci->status !== 'aktif') {
                return;
            }

            // Promosi waitlist dihentikan 1 jam sebelum sesi dimulai
            if (now()->gte($sesiTerkunci->waktuMulai()->subHour())) {
                return;
            }

            if ($sesiTerkunci->penuh()) {
                return;
            }

            $antreanWaitlist = $sesiTerkunci->booking()
                ->with('user')
                ->where('status', 'waitlist')
                ->orderBy('nomor_antrean')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($antreanWaitlist as $kandidat) {
                $langganan = Langganan::where('id', $kandidat->langganan_id)
                    ->lockForUpdate()
                    ->first();

                // Jika langganan tidak aktif atau kuota tersedia 0 → lewati kandidat ini (Skenario #9)
                if (!$langganan || !$langganan->aktif()) {
                    continue;
                }

                if (!$langganan->isUnlimited() && $langganan->kuotaTersedia() <= 0) {
                    continue;
                }

                $kandidat->update([
                    'status' => 'menunggu_konfirmasi',
                    'nomor_antrean' => null,
                    'batas_konfirmasi' => now()->addMinutes(30),
                ]);

                if (!$langganan->isUnlimited()) {
                    LogKuota::create([
                        'langganan_id' => $langganan->id,
                        'booking_id' => $kandidat->id,
                        'dicatat_oleh' => null, // otomatis oleh sistem
                        'jenis' => 'ditahan',
                        'waktu' => now(),
                    ]);
                }

                $kandidat->setRelation('sesi', $sesiTerkunci);
                $dipromosikan = $kandidat;
                break;
            }
        });

        if ($dipromosikan) {
            $sesiInfo = $dipromosikan->sesi;
            $tanggal = $sesiInfo->tanggal->translatedFormat('j M Y');
            $jam = substr($sesiInfo->jam_mulai, 0, 5) . ' - ' . substr($sesiInfo->jam_selesai, 0, 5) . ' WIB';
            $batas = $dipromosikan->batas_konfirmasi->format('H:i');

            $this->notifikasi->kirim(
                $dipromosikan->user,
                'Slot Kelas Tersedia! Konfirmasi dalam 30 Menit',
                "Kabar baik! Ada slot kosong pada sesi kelas yang Anda tunggu:\n"
                . "Jadwal: {$tanggal} pukul {$jam}\n"
                . "Pelatih: {$sesiInfo->pelatih->nama}\n\n"
                . "Silakan buka menu Booking Saya dan tekan tombol \"Konfirmasi Slot\" sebelum pukul {$batas} WIB (batas 30 menit).\n"
                . 'Jika tidak dikonfirmasi tepat waktu, slot akan dialihkan ke member berikutnya.'
            );
        }

        return $dipromosikan;
    }

    /**
     * Member mengonfirmasi slot waitlist yang dipromosikan dalam batas waktu 30 menit (FR-08).
     * Mengubah status menjadi 'terdaftar' dan menerbitkan kode QR check-in.
     */
    public function konfirmasiWaitlist(User $user, Booking $booking): Booking
    {
        if ($booking->user_id !== $user->id) {
            throw new RuntimeException('Anda tidak berhak mengonfirmasi booking ini.');
        }

        return DB::transaction(function () use ($booking) {
            $bookingTerkunci = Booking::where('id', $booking->id)->lockForUpdate()->firstOrFail();

            if ($bookingTerkunci->status !== 'menunggu_konfirmasi') {
                throw new RuntimeException('Booking ini tidak berada dalam status menunggu konfirmasi.');
            }

            if (!$bookingTerkunci->batas_konfirmasi || now()->gt($bookingTerkunci->batas_konfirmasi)) {
                throw new RuntimeException('Batas waktu konfirmasi 30 menit telah berakhir.');
            }

            $sesi = Sesi::where('id', $bookingTerkunci->sesi_id)->lockForUpdate()->firstOrFail();
            if ($sesi->status !== 'aktif' || $sesi->waktuMulai()->lte(now())) {
                throw new RuntimeException('Sesi kelas tidak aktif atau sudah dimulai.');
            }

            $bookingTerkunci->status = 'terdaftar';
            $bookingTerkunci->batas_konfirmasi = null;
            $bookingTerkunci->terbitkanQR();
            $bookingTerkunci->save();

            return $bookingTerkunci->fresh();
        });
    }

    /**
     * Proses booking 'menunggu_konfirmasi' yang melewati batas 30 menit (FR-08, NFR-05, Keputusan #3).
     * Booking berubah menjadi 'batal', kuota ditahan dilepas tanpa penalti (dicatat sistem),
     * dan slot langsung ditawarkan ke antrean berikutnya.
     */
    public function prosesWaitlistKedaluwarsa(): int
    {
        $kandidatIds = Booking::where('status', 'menunggu_konfirmasi')
            ->where('batas_konfirmasi', '<', now())
            ->pluck('id');

        $sesiIdsUntukPromosi = [];
        $jumlahDiproses = 0;

        foreach ($kandidatIds as $bookingId) {
            $sesiId = null;

            DB::transaction(function () use ($bookingId, &$sesiId, &$jumlahDiproses) {
                $bookingTerkunci = Booking::with('langganan')
                    ->where('id', $bookingId)
                    ->lockForUpdate()
                    ->first();

                if (
                    !$bookingTerkunci
                    || $bookingTerkunci->status !== 'menunggu_konfirmasi'
                    || !$bookingTerkunci->batas_konfirmasi
                    || now()->lte($bookingTerkunci->batas_konfirmasi)
                ) {
                    return;
                }

                // Keputusan #3: booking berubah menjadi 'batal' (keluar dari antrean)
                $bookingTerkunci->update([
                    'status' => 'batal',
                    'nomor_antrean' => null,
                    'batas_konfirmasi' => null,
                ]);

                // Kuota yang sebelumnya ditahan dilepas tanpa penalti
                if (!$bookingTerkunci->langganan->isUnlimited()) {
                    LogKuota::create([
                        'langganan_id' => $bookingTerkunci->langganan_id,
                        'booking_id' => $bookingTerkunci->id,
                        'dicatat_oleh' => null, // otomatis oleh sistem
                        'jenis' => 'dikembalikan',
                        'waktu' => now(),
                    ]);
                }

                $sesiId = $bookingTerkunci->sesi_id;
                $jumlahDiproses++;
            });

            if ($sesiId) {
                $sesiIdsUntukPromosi[$sesiId] = true;
            }
        }

        // Tawarkan slot yang dilepas ke antrean berikutnya
        foreach (array_keys($sesiIdsUntukPromosi) as $sesiId) {
            $sesi = Sesi::find($sesiId);
            if ($sesi) {
                $this->naikkanWaitlist($sesi);
            }
        }

        return $jumlahDiproses;
    }

    /**
     * Kirim email pengingat 1 jam sebelum sesi dimulai (FR-11a & NFR-05).
     * Menggunakan atomic update pada notif_pengingat_terkirim agar tidak terkirim ganda.
     */
    public function kirimPengingatSesiSatuJam(): int
    {
        $sekarang = now();
        $satuJamLagi = $sekarang->copy()->addHour();

        $kandidatBooking = Booking::with(['user', 'sesi.pelatih'])
            ->where('status', 'terdaftar')
            ->where('notif_pengingat_terkirim', false)
            ->whereHas('sesi', function ($q) use ($sekarang, $satuJamLagi) {
                $q->where('status', 'aktif')
                    ->whereDate('tanggal', '>=', $sekarang->toDateString())
                    ->whereDate('tanggal', '<=', $satuJamLagi->toDateString());
            })
            ->get();

        $jumlahTerkirim = 0;

        foreach ($kandidatBooking as $booking) {
            $waktuMulai = $booking->sesi->waktuMulai();

            // Hanya sesi yang dimulai dalam <= 60 menit ke depan dan belum dimulai
            if ($waktuMulai->lte($sekarang) || $waktuMulai->gt($satuJamLagi)) {
                continue;
            }

            $berhasilTandai = Booking::where('id', $booking->id)
                ->where('notif_pengingat_terkirim', false)
                ->update(['notif_pengingat_terkirim' => true]);

            if ($berhasilTandai) {
                $tanggal = $booking->sesi->tanggal->translatedFormat('j M Y');
                $jam = substr($booking->sesi->jam_mulai, 0, 5) . ' - ' . substr($booking->sesi->jam_selesai, 0, 5) . ' WIB';

                $this->notifikasi->kirim(
                    $booking->user,
                    'Pengingat Kelas Boxing 1 Jam Lagi',
                    "Sesi kelas boxing Anda akan segera dimulai dalam kurang dari 1 jam:\n"
                    . "Jadwal: {$tanggal} pukul {$jam}\n"
                    . "Pelatih: {$booking->sesi->pelatih->nama}\n"
                    . "Kode Tiket QR: {$booking->kode_qr}\n\n"
                    . 'Harap hadir minimal 10 menit sebelum sesi dimulai dan tunjukkan QR code Anda ke pelatih.'
                );
                $jumlahTerkirim++;
            }
        }

        return $jumlahTerkirim;
    }

    /**
     * Check-in kehadiran member oleh pelatih via QR code atau tombol Hadir manual (FR-09).
     * Mengubah status booking menjadi 'hadir', mencatat di tabel kehadiran,
     * mengurangi sisa_kuota (ditahan -> terpakai), mencatat log_kuota,
     * serta mengirim pengingat jika sisa_kuota turun menjadi tepat 1.
     */
    public function checkIn(
        User $pelatih,
        string|Booking $target,
        string $metode = 'qr',
        ?Sesi $sesiKonteks = null
    ): Kehadiran {
        if (!$pelatih->isPelatih()) {
            throw new RuntimeException('Hanya pelatih yang dapat mencatat kehadiran peserta.');
        }

        if (!in_array($metode, ['qr', 'manual'])) {
            throw new RuntimeException('Metode check-in tidak valid.');
        }

        $kirimNotifKuotaSatu = false;
        $memberNotif = null;
        $langgananNotif = null;

        $kehadiran = DB::transaction(function () use (
            $pelatih,
            $target,
            $metode,
            $sesiKonteks,
            &$kirimNotifKuotaSatu,
            &$memberNotif,
            &$langgananNotif
        ) {
            if ($target instanceof Booking) {
                $booking = Booking::with('user')->where('id', $target->id)->lockForUpdate()->first();
            } else {
                $kode = trim($target);
                $booking = $kode !== ''
                    ? Booking::with('user')->where('kode_qr', $kode)->lockForUpdate()->first()
                    : null;
            }

            if (!$booking) {
                throw new RuntimeException('QR tidak valid: booking tidak ditemukan.');
            }

            if ($sesiKonteks !== null && $booking->sesi_id !== $sesiKonteks->id) {
                throw new RuntimeException('QR tidak valid: booking bukan milik sesi yang dipilih.');
            }

            $sesi = Sesi::where('id', $booking->sesi_id)->lockForUpdate()->firstOrFail();

            if ($sesi->pelatih_id !== $pelatih->id) {
                throw new RuntimeException('Anda bukan pelatih pengampu untuk sesi kelas ini.');
            }

            if ($sesi->status !== 'aktif') {
                throw new RuntimeException('Check-in ditolak: sesi kelas telah dibatalkan.');
            }

            // Skenario #12 SPEC: QR bukan hari sesi -> ditolak
            if (!$sesi->tanggal->isSameDay(now())) {
                throw new RuntimeException('QR tidak valid: bukan sesi hari ini.');
            }

            // Edge case #4 SPEC: QR dipindai dua kali -> check-in kedua ditolak
            if ($booking->status === 'hadir') {
                throw new RuntimeException('Member sudah melakukan check-in sebelumnya.');
            }

            if ($booking->status !== 'terdaftar') {
                throw new RuntimeException('Check-in ditolak: booking berstatus ' . $booking->status . '.');
            }

            $langganan = Langganan::where('id', $booking->langganan_id)->lockForUpdate()->firstOrFail();

            $booking->update(['status' => 'hadir']);

            $kehadiran = Kehadiran::catat($booking->id, $pelatih->id, $metode);

            if (!$langganan->isUnlimited()) {
                // Kuota berubah dari ditahan -> terpakai (sisa_kuota berkurang 1)
                $langganan->pakaiKuota();

                LogKuota::create([
                    'langganan_id' => $langganan->id,
                    'booking_id' => $booking->id,
                    'dicatat_oleh' => $pelatih->id,
                    'jenis' => 'terpakai',
                    'waktu' => now(),
                ]);

                $langganan->refresh();
                if ($langganan->sisa_kuota === 1 && !$langganan->notif_kuota_satu_terkirim) {
                    $langganan->update(['notif_kuota_satu_terkirim' => true]);
                    $kirimNotifKuotaSatu = true;
                    $memberNotif = $booking->user;
                    $langgananNotif = $langganan;
                }
            }

            return $kehadiran;
        });

        if ($kirimNotifKuotaSatu && $memberNotif && $langgananNotif) {
            $this->kirimPengingatKuotaTinggalSatu($memberNotif, $langgananNotif);
        }

        return $kehadiran;
    }

    /**
     * Tandai no-show otomatis untuk semua booking 'terdaftar' tanpa check-in
     * pada sesi yang telah berakhir (FR-10, Keputusan #1 & #5).
     * Kuota ditahan menjadi hangus (sisa_kuota berkurang 1, dicatat di log_kuota oleh sistem).
     */
    public function tandaiNoShow(): int
    {
        $sekarang = now();

        $kandidatBookingIds = Booking::whereIn('status', ['terdaftar', 'menunggu_konfirmasi', 'waitlist'])
            ->whereHas('sesi', function ($q) use ($sekarang) {
                $q->where('status', 'aktif')
                    ->whereDate('tanggal', '<=', $sekarang->toDateString());
            })
            ->with('sesi')
            ->get()
            ->filter(fn (Booking $b) => $b->sesi->waktuSelesai()->lte($sekarang))
            ->pluck('id');

        $jumlahNoShow = 0;
        $daftarNotifKuotaSatu = [];

        foreach ($kandidatBookingIds as $bookingId) {
            DB::transaction(function () use ($bookingId, $sekarang, &$jumlahNoShow, &$daftarNotifKuotaSatu) {
                $booking = Booking::with(['sesi', 'user'])->where('id', $bookingId)->lockForUpdate()->first();

                if (!$booking || $booking->sesi->waktuSelesai()->gt($sekarang)) {
                    return;
                }

                // Bersihkan sisa waitlist/menunggu_konfirmasi setelah sesi berakhir
                if (in_array($booking->status, ['waitlist', 'menunggu_konfirmasi'])) {
                    $menahan = $booking->status === 'menunggu_konfirmasi';
                    $booking->update([
                        'status' => 'batal',
                        'nomor_antrean' => null,
                        'batas_konfirmasi' => null,
                    ]);
                    if ($menahan) {
                        $langganan = Langganan::where('id', $booking->langganan_id)->lockForUpdate()->first();
                        if ($langganan && !$langganan->isUnlimited()) {
                            LogKuota::create([
                                'langganan_id' => $langganan->id,
                                'booking_id' => $booking->id,
                                'dicatat_oleh' => null,
                                'jenis' => 'dikembalikan',
                                'waktu' => $sekarang,
                            ]);
                        }
                    }
                    return;
                }

                if ($booking->status !== 'terdaftar') {
                    return;
                }

                $booking->update(['status' => 'no_show']);
                $jumlahNoShow++;

                $langganan = Langganan::where('id', $booking->langganan_id)->lockForUpdate()->first();
                if ($langganan && !$langganan->isUnlimited()) {
                    $langganan->hanguskanKuota();

                    LogKuota::create([
                        'langganan_id' => $langganan->id,
                        'booking_id' => $booking->id,
                        'dicatat_oleh' => null, // otomatis oleh sistem
                        'jenis' => 'hangus',
                        'waktu' => $sekarang,
                    ]);

                    $langganan->refresh();
                    if ($langganan->sisa_kuota === 1 && !$langganan->notif_kuota_satu_terkirim) {
                        $langganan->update(['notif_kuota_satu_terkirim' => true]);
                        $daftarNotifKuotaSatu[] = [
                            'user' => $booking->user,
                            'langganan' => $langganan,
                        ];
                    }
                }
            });
        }

        foreach ($daftarNotifKuotaSatu as $item) {
            $this->kirimPengingatKuotaTinggalSatu($item['user'], $item['langganan']);
        }

        return $jumlahNoShow;
    }

    /**
     * Kirim email pengingat saat sisa_kuota turun menjadi tepat 1 kunjungan (FR-11b & Keputusan #5).
     */
    protected function kirimPengingatKuotaTinggalSatu(User $user, Langganan $langganan): void
    {
        $langganan->loadMissing('paket');
        $this->notifikasi->kirim(
            $user,
            'Pengingat: Sisa Kuota Langganan Tinggal 1 Kunjungan',
            "Sisa kuota pada paket {$langganan->paket->nama} Anda saat ini tinggal 1 kunjungan (berlaku hingga "
            . $langganan->tanggal_berakhir->translatedFormat('j M Y') . ").\n\n"
            . 'Jika ingin memperpanjang paket langganan, silakan hubungi admin gym RingBook.'
        );
    }
}
