<?php

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Sesi;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Controller Member untuk melihat jadwal kelas dan status kuota (UC-03, FR-05).
 */
class JadwalController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $langganan = $user->langgananAktif();
        if ($langganan) {
            $langganan->load('paket');
        }

        // Tanggal terpilih (default: hari ini)
        try {
            $tanggalDipilih = $request->query('tanggal')
                ? Carbon::parse($request->query('tanggal'))->startOfDay()
                : now()->startOfDay();
        } catch (\Exception) {
            $tanggalDipilih = now()->startOfDay();
        }

        // Kalender mingguan (Senin - Minggu yang memuat tanggal terpilih)
        $awalMinggu = $tanggalDipilih->copy()->startOfWeek(Carbon::MONDAY);
        $akhirMinggu = $awalMinggu->copy()->endOfWeek(Carbon::SUNDAY);

        // Hitung jumlah sesi aktif tiap hari di minggu ini untuk indikator kalender
        $jumlahSesiPerHari = Sesi::where('status', 'aktif')
            ->whereDate('tanggal', '>=', $awalMinggu->toDateString())
            ->whereDate('tanggal', '<=', $akhirMinggu->toDateString())
            ->selectRaw('DATE(tanggal) as tgl, COUNT(*) as total')
            ->groupBy('tgl')
            ->pluck('total', 'tgl');

        $hariMingguan = [];
        for ($i = 0; $i < 7; $i++) {
            $tgl = $awalMinggu->copy()->addDays($i);
            $key = $tgl->toDateString();
            $hariMingguan[] = [
                'carbon' => $tgl,
                'tanggal' => $key,
                'jumlah_sesi' => (int) ($jumlahSesiPerHari[$key] ?? 0),
                'hari_ini' => $tgl->isToday(),
                'dipilih' => $tgl->isSameDay($tanggalDipilih),
            ];
        }

        // Daftar sesi aktif pada tanggal terpilih
        $daftarSesi = Sesi::with('pelatih')
            ->withCount([
                'booking as terisi_count' => fn ($q) => $q->whereIn('status', ['terdaftar', 'hadir', 'menunggu_konfirmasi']),
                'booking as waitlist_count' => fn ($q) => $q->where('status', 'waitlist'),
            ])
            ->where('status', 'aktif')
            ->whereDate('tanggal', $tanggalDipilih->toDateString())
            ->orderBy('jam_mulai')
            ->get();

        // Status booking member ini pada sesi-sesi tersebut
        $bookingUserDiTanggal = Booking::where('user_id', $user->id)
            ->whereIn('sesi_id', $daftarSesi->pluck('id'))
            ->whereIn('status', ['terdaftar', 'menunggu_konfirmasi', 'waitlist', 'hadir'])
            ->get()
            ->keyBy('sesi_id');

        // Sesi terdaftar terdekat berikutnya untuk banner atas (sesuai mockup)
        $sesiBerikutnya = Booking::with(['sesi.pelatih'])
            ->where('user_id', $user->id)
            ->where('status', 'terdaftar')
            ->whereHas('sesi', function ($q) {
                $q->where('status', 'aktif')
                    ->whereDate('tanggal', '>=', now()->toDateString());
            })
            ->get()
            ->filter(fn ($b) => $b->sesi->waktuSelesai()->gt(now()))
            ->sortBy(fn ($b) => $b->sesi->tanggal->format('Y-m-d') . ' ' . $b->sesi->jam_mulai)
            ->first();

        return view('member.jadwal', compact(
            'langganan',
            'tanggalDipilih',
            'awalMinggu',
            'akhirMinggu',
            'hariMingguan',
            'daftarSesi',
            'bookingUserDiTanggal',
            'sesiBerikutnya',
        ));
    }
}
