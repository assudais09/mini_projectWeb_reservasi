<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Langganan;
use App\Models\Sesi;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Controller Admin untuk menampilkan laporan kehadiran, tingkat keterisian kelas
 * per periode, ringkasan per pelatih, dan daftar langganan yang berakhir dalam 7 hari (FR-14).
 */
class LaporanController extends Controller
{
    public function index(Request $request)
    {
        $defaultMulai = now()->startOfMonth()->toDateString();
        $defaultSelesai = now()->endOfMonth()->toDateString();

        $validated = $request->validate([
            'tanggal_mulai' => ['nullable', 'date'],
            'tanggal_selesai' => ['nullable', 'date', 'after_or_equal:tanggal_mulai'],
        ], [
            'tanggal_mulai.date' => 'Format tanggal mulai tidak valid.',
            'tanggal_selesai.date' => 'Format tanggal selesai tidak valid.',
            'tanggal_selesai.after_or_equal' => 'Tanggal selesai tidak boleh lebih awal dari tanggal mulai.',
        ]);

        $tanggalMulai = Carbon::parse($validated['tanggal_mulai'] ?? $defaultMulai)->startOfDay();
        $tanggalSelesai = Carbon::parse($validated['tanggal_selesai'] ?? $defaultSelesai)->startOfDay();

        // Ambil seluruh sesi pada periode terpilih (eager load agar cepat — NFR-01)
        $semuaSesi = Sesi::with(['pelatih', 'booking.kehadiran'])
            ->whereDate('tanggal', '>=', $tanggalMulai->toDateString())
            ->whereDate('tanggal', '<=', $tanggalSelesai->toDateString())
            ->orderBy('tanggal')
            ->orderBy('jam_mulai')
            ->get();

        $sesiAktif = $semuaSesi->where('status', 'aktif');
        $jumlahSesiDibatalkan = $semuaSesi->where('status', 'dibatalkan')->count();

        // Olah metrik per sesi aktif
        $laporanSesi = $sesiAktif->map(function (Sesi $sesi) {
            $bookings = $sesi->booking;
            $terdaftar = $bookings->where('status', 'terdaftar')->count();
            $hadir = $bookings->where('status', 'hadir')->count();
            $noShow = $bookings->where('status', 'no_show')->count();
            $menunggu = $bookings->where('status', 'menunggu_konfirmasi')->count();
            $batal = $bookings->where('status', 'batal')->count();
            $waitlist = $bookings->where('status', 'waitlist')->count();

            $hadirQr = $bookings->where('status', 'hadir')
                ->filter(fn ($b) => $b->kehadiran?->metode === 'qr')
                ->count();
            $hadirManual = $bookings->where('status', 'hadir')
                ->filter(fn ($b) => $b->kehadiran?->metode === 'manual')
                ->count();

            // Slot yang terpakai / dipesan pada sesi ini
            $terisi = $terdaftar + $hadir + $noShow + $menunggu;
            $totalPeserta = $terdaftar + $hadir + $noShow;

            $persenKeterisian = $sesi->kapasitas > 0
                ? round(($terisi / $sesi->kapasitas) * 100, 1)
                : 0.0;
            $persenKehadiran = $totalPeserta > 0
                ? round(($hadir / $totalPeserta) * 100, 1)
                : 0.0;

            return [
                'sesi' => $sesi,
                'kapasitas' => $sesi->kapasitas,
                'terisi' => $terisi,
                'total_peserta' => $totalPeserta,
                'terdaftar' => $terdaftar,
                'hadir' => $hadir,
                'hadir_qr' => $hadirQr,
                'hadir_manual' => $hadirManual,
                'no_show' => $noShow,
                'batal' => $batal,
                'waitlist' => $waitlist,
                'menunggu' => $menunggu,
                'persen_keterisian' => $persenKeterisian,
                'persen_kehadiran' => $persenKehadiran,
            ];
        })->values();

        // Hitung ringkasan KPI periode
        $totalKapasitas = $laporanSesi->sum('kapasitas');
        $totalTerisi = $laporanSesi->sum('terisi');
        $totalPeserta = $laporanSesi->sum('total_peserta');
        $totalHadir = $laporanSesi->sum('hadir');
        $totalHadirQr = $laporanSesi->sum('hadir_qr');
        $totalHadirManual = $laporanSesi->sum('hadir_manual');
        $totalNoShow = $laporanSesi->sum('no_show');
        $totalTerdaftar = $laporanSesi->sum('terdaftar');
        $totalBatal = $laporanSesi->sum('batal');
        $totalWaitlist = $laporanSesi->sum('waitlist');

        $ringkasan = [
            'total_sesi' => $laporanSesi->count(),
            'sesi_dibatalkan' => $jumlahSesiDibatalkan,
            'total_kapasitas' => $totalKapasitas,
            'total_terisi' => $totalTerisi,
            'total_peserta' => $totalPeserta,
            'total_hadir' => $totalHadir,
            'total_hadir_qr' => $totalHadirQr,
            'total_hadir_manual' => $totalHadirManual,
            'total_no_show' => $totalNoShow,
            'total_terdaftar' => $totalTerdaftar,
            'total_batal' => $totalBatal,
            'total_waitlist' => $totalWaitlist,
            'persen_keterisian' => $totalKapasitas > 0 ? round(($totalTerisi / $totalKapasitas) * 100, 1) : 0.0,
            'persen_kehadiran' => $totalPeserta > 0 ? round(($totalHadir / $totalPeserta) * 100, 1) : 0.0,
        ];

        // Ringkasan per pelatih dalam periode
        $laporanPelatih = $laporanSesi
            ->groupBy(fn ($item) => $item['sesi']->pelatih_id)
            ->map(function ($items) {
                $pelatih = $items->first()['sesi']->pelatih;
                $kapasitas = $items->sum('kapasitas');
                $terisi = $items->sum('terisi');
                $peserta = $items->sum('total_peserta');
                $hadir = $items->sum('hadir');
                $noShow = $items->sum('no_show');

                return [
                    'pelatih' => $pelatih,
                    'jumlah_sesi' => $items->count(),
                    'kapasitas' => $kapasitas,
                    'terisi' => $terisi,
                    'hadir' => $hadir,
                    'no_show' => $noShow,
                    'persen_keterisian' => $kapasitas > 0 ? round(($terisi / $kapasitas) * 100, 1) : 0.0,
                    'persen_kehadiran' => $peserta > 0 ? round(($hadir / $peserta) * 100, 1) : 0.0,
                ];
            })
            ->sortByDesc('jumlah_sesi')
            ->values();

        // Daftar langganan aktif yang berakhir dalam 7 hari ke depan (FR-14)
        $hariIni = now()->startOfDay();
        $batasTujuhHari = $hariIni->copy()->addDays(7);

        $langgananSegeraBerakhir = Langganan::with(['user', 'paket'])
            ->withCount(['booking as ditahan_count' => fn ($q) => $q->whereIn('status', ['terdaftar', 'menunggu_konfirmasi'])])
            ->where('status', 'aktif')
            ->whereDate('tanggal_berakhir', '>=', $hariIni->toDateString())
            ->whereDate('tanggal_berakhir', '<=', $batasTujuhHari->toDateString())
            ->orderBy('tanggal_berakhir')
            ->get();

        return view('admin.laporan', compact(
            'tanggalMulai',
            'tanggalSelesai',
            'ringkasan',
            'laporanSesi',
            'laporanPelatih',
            'langgananSegeraBerakhir',
            'hariIni',
        ));
    }
}
