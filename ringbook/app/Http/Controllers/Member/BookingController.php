<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\LogKuota;
use App\Models\Sesi;
use App\Services\BookingService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Controller Member untuk melihat booking/QR, riwayat latihan, serta melakukan reservasi & masuk waitlist.
 * Seluruh aturan bisnis booking dipusatkan di BookingService.
 */
class BookingController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $langganan = $user->langgananAktif()
            ?? $user->langganan()->with('paket')->latest('id')->first();

        if ($langganan) {
            $langganan->load('paket');
        }

        // Hitung ringkasan kuota untuk panel atas (sesuai mockup member panel.png)
        $ringkasan = null;
        if ($langganan) {
            $ditahan = $langganan->booking()
                ->whereIn('status', ['terdaftar', 'menunggu_konfirmasi'])
                ->count();

            if ($langganan->isUnlimited()) {
                $digunakan = $langganan->booking()->where('status', 'hadir')->count();
                $tersedia = 'Unlimited';
                $persenSisa = 100;
            } else {
                $totalPaket = max(1, $langganan->paket->jumlah_kunjungan ?? 1);
                $digunakan = max(0, $totalPaket - $langganan->sisa_kuota);
                $tersedia = $langganan->kuotaTersedia();
                $persenSisa = round(($langganan->sisa_kuota / $totalPaket) * 100, 1);
            }

            $ringkasan = [
                'digunakan' => $digunakan,
                'ditahan' => $ditahan,
                'tersedia' => $tersedia,
                'masa_aktif' => $langganan->paket->masa_berlaku . ' Hari',
                'persen_sisa' => $persenSisa,
            ];
        }

        $kehadiranTotal = Booking::where('user_id', $user->id)
            ->where('status', 'hadir')
            ->count();

        // Sesi mendatang (terdaftar, menunggu_konfirmasi, waitlist)
        $bookingMendatang = Booking::with(['sesi.pelatih'])
            ->where('user_id', $user->id)
            ->whereIn('status', ['terdaftar', 'menunggu_konfirmasi', 'waitlist'])
            ->get()
            ->sortBy(fn ($b) => $b->sesi->tanggal->format('Y-m-d') . ' ' . $b->sesi->jam_mulai)
            ->values();

        // Daftar sesi lain yang tersedia sebagai pilihan tujuan reschedule
        $sesiSudahDibookingIds = Booking::where('user_id', $user->id)
            ->whereIn('status', ['terdaftar', 'menunggu_konfirmasi', 'waitlist', 'hadir'])
            ->pluck('sesi_id');

        $sesiTujuanReschedule = Sesi::with('pelatih')
            ->withCount([
                'booking as terisi_count' => fn ($q) => $q->whereIn('status', ['terdaftar', 'hadir', 'menunggu_konfirmasi']),
            ])
            ->where('status', 'aktif')
            ->whereDate('tanggal', '>=', now()->toDateString())
            ->whereNotIn('id', $sesiSudahDibookingIds)
            ->orderBy('tanggal')
            ->orderBy('jam_mulai')
            ->get()
            ->filter(fn (Sesi $s) => $s->waktuMulai()->gt(now()) && $s->terisi_count < $s->kapasitas)
            ->values();

        // Riwayat latihan (hadir, no_show, batal) dengan filter semua / hadir / bulan_ini (FR-12)
        $filterRiwayat = $request->query('riwayat', 'semua');
        if (!in_array($filterRiwayat, ['semua', 'hadir', 'bulan_ini'])) {
            $filterRiwayat = 'semua';
        }

        $riwayatQuery = Booking::with(['sesi.pelatih', 'kehadiran'])
            ->where('user_id', $user->id)
            ->whereIn('status', ['hadir', 'no_show', 'batal']);

        if ($filterRiwayat === 'hadir') {
            $riwayatQuery->where('status', 'hadir');
        } elseif ($filterRiwayat === 'bulan_ini') {
            $riwayatQuery->whereHas('sesi', function ($q) {
                $q->whereYear('tanggal', now()->year)
                  ->whereMonth('tanggal', now()->month);
            });
        }

        $riwayatLatihan = $riwayatQuery->get()
            ->sortByDesc(fn (Booking $b) => $b->sesi->tanggal->format('Y-m-d') . ' ' . $b->sesi->jam_mulai . '-' . str_pad((string) $b->id, 8, '0', STR_PAD_LEFT))
            ->values();

        // Ambil jenis log_kuota terakhir per booking (untuk bedakan batal dikembalikan vs hangus)
        $logPerBooking = LogKuota::whereIn('booking_id', $riwayatLatihan->pluck('id'))
            ->orderByDesc('id')
            ->get()
            ->groupBy('booking_id')
            ->map(fn ($logs) => $logs->first()->jenis);

        return view('member.booking', compact(
            'langganan',
            'ringkasan',
            'kehadiranTotal',
            'bookingMendatang',
            'sesiTujuanReschedule',
            'riwayatLatihan',
            'logPerBooking',
            'filterRiwayat',
        ));
    }

    public function reservasi(Request $request, Sesi $sesi, BookingService $bookingService)
    {
        try {
            $hasil = $bookingService->reservasi($request->user(), $sesi);

            if ($hasil['status'] === 'sesi_penuh') {
                return redirect()->route('member.jadwal', ['tanggal' => $sesi->tanggal->format('Y-m-d')])
                    ->with('tawarkan_waitlist', [
                        'sesi_id' => $sesi->id,
                        'nomor_antrean' => $hasil['nomor_antrean'],
                        'jam' => substr($sesi->jam_mulai, 0, 5) . ' - ' . substr($sesi->jam_selesai, 0, 5) . ' WIB',
                        'pelatih' => $sesi->pelatih->nama,
                    ])
                    ->with('error', "Sesi ini baru saja penuh. Anda dapat masuk daftar tunggu pada antrean #{$hasil['nomor_antrean']}.");
            }

            return redirect()->route('member.booking')
                ->with('success', 'Booking berhasil! Tiket check-in QR Anda: ' . $hasil['booking']->kode_qr);
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function masukWaitlist(Request $request, Sesi $sesi, BookingService $bookingService)
    {
        try {
            $booking = $bookingService->masukWaitlist($request->user(), $sesi);

            return redirect()->route('member.booking')
                ->with('success', "Berhasil masuk daftar tunggu (Waitlist #{$booking->nomor_antrean}). Kami akan mengirim email jika ada slot kosong.");
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }
    }

    public function batalkan(Request $request, Booking $booking, BookingService $bookingService)
    {
        try {
            $hasil = $bookingService->batalkan($request->user(), $booking);

            if ($hasil['kuota_dikembalikan'] === null) {
                $pesan = 'Anda telah keluar dari daftar tunggu sesi tersebut.';
            } elseif ($hasil['kuota_dikembalikan']) {
                $pesan = 'Booking berhasil dibatalkan. Kuota Anda telah dikembalikan.';
            } else {
                $pesan = 'Booking dibatalkan kurang dari 3 jam sebelum sesi, sehingga kuota hangus.';
            }

            return redirect()->route('member.booking')->with('success', $pesan);
        } catch (RuntimeException $e) {
            return redirect()->route('member.booking')->with('error', $e->getMessage());
        }
    }

    public function reschedule(Request $request, Booking $booking, BookingService $bookingService)
    {
        $validated = $request->validate([
            'sesi_tujuan_id' => ['required', 'exists:sesi,id'],
        ], [
            'sesi_tujuan_id.required' => 'Pilih sesi tujuan reschedule terlebih dahulu.',
            'sesi_tujuan_id.exists' => 'Sesi tujuan tidak ditemukan.',
        ]);

        $sesiTujuan = Sesi::findOrFail($validated['sesi_tujuan_id']);

        try {
            $bookingService->reschedule($request->user(), $booking, $sesiTujuan);

            return redirect()->route('member.booking')->with(
                'success',
                'Reschedule berhasil! Jadwal dipindahkan ke '
                . $sesiTujuan->tanggal->translatedFormat('j M Y') . ' pukul '
                . substr($sesiTujuan->jam_mulai, 0, 5) . ' WIB tanpa tambahan kuota.'
            );
        } catch (RuntimeException $e) {
            return redirect()->route('member.booking')->with('error', $e->getMessage());
        }
    }

    public function konfirmasiWaitlist(Request $request, Booking $booking, BookingService $bookingService)
    {
        try {
            $hasil = $bookingService->konfirmasiWaitlist($request->user(), $booking);

            return redirect()->route('member.booking')
                ->with('success', 'Slot waitlist berhasil dikonfirmasi! Tiket check-in QR Anda: ' . $hasil->kode_qr);
        } catch (RuntimeException $e) {
            return redirect()->route('member.booking')->with('error', $e->getMessage());
        }
    }
}
