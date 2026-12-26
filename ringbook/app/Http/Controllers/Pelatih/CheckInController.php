<?php

namespace App\Http\Controllers\Pelatih;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\Sesi;
use App\Services\BookingService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Controller Pelatih untuk melihat jadwal sesi yang diampu serta melakukan
 * check-in kehadiran peserta lewat pemindai QR atau tombol Hadir manual (FR-09, FR-13).
 */
class CheckInController extends Controller
{
    public function index(Request $request)
    {
        $pelatih = $request->user();

        // Daftar sesi aktif yang diampu oleh pelatih ini
        $daftarSesi = Sesi::withCount([
            'booking as peserta_count' => fn ($q) => $q->whereIn('status', ['terdaftar', 'hadir', 'no_show']),
            'booking as hadir_count' => fn ($q) => $q->where('status', 'hadir'),
        ])
            ->where('pelatih_id', $pelatih->id)
            ->where('status', 'aktif')
            ->orderByDesc('tanggal')
            ->orderBy('jam_mulai')
            ->get();

        // Pilih sesi dari query parameter atau utamakan sesi hari ini
        $sesiTerpilih = null;
        if ($request->filled('sesi_id')) {
            $sesiTerpilih = $daftarSesi->firstWhere('id', (int) $request->query('sesi_id'));
        }

        if (!$sesiTerpilih && $daftarSesi->isNotEmpty()) {
            $sesiHariIni = $daftarSesi->filter(fn (Sesi $s) => $s->tanggal->isToday())
                ->sortBy('jam_mulai')
                ->first();
            $sesiTerpilih = $sesiHariIni
                ?? $daftarSesi->filter(fn (Sesi $s) => $s->tanggal->gte(now()->startOfDay()))->sortBy('tanggal')->first()
                ?? $daftarSesi->first();
        }

        $daftarPeserta = collect();
        $statistik = [
            'hadir' => 0,
            'total' => 0,
            'persen' => 0,
        ];

        if ($sesiTerpilih) {
            $daftarPeserta = Booking::with(['user', 'langganan.paket', 'kehadiran'])
                ->where('sesi_id', $sesiTerpilih->id)
                ->whereIn('status', ['terdaftar', 'hadir', 'no_show'])
                ->orderByRaw("CASE WHEN status = 'terdaftar' THEN 0 WHEN status = 'hadir' THEN 1 ELSE 2 END")
                ->orderBy('id')
                ->get();

            $total = $daftarPeserta->count();
            $hadir = $daftarPeserta->where('status', 'hadir')->count();
            $statistik = [
                'hadir' => $hadir,
                'total' => $total,
                'persen' => $total > 0 ? (int) round(($hadir / $total) * 100) : 0,
            ];
        }

        return view('pelatih.sesi', compact(
            'daftarSesi',
            'sesiTerpilih',
            'daftarPeserta',
            'statistik',
        ));
    }

    /**
     * Halaman jadwal sesi yang diampu beserta daftar member terdaftar (FR-13).
     */
    public function jadwal(Request $request)
    {
        $pelatih = $request->user();
        $filter = $request->query('filter', 'mendatang');
        if (!in_array($filter, ['mendatang', 'selesai', 'dibatalkan', 'semua'])) {
            $filter = 'mendatang';
        }

        $semuaSesi = Sesi::with(['booking.user', 'booking.langganan.paket', 'booking.kehadiran'])
            ->where('pelatih_id', $pelatih->id)
            ->orderBy('tanggal')
            ->orderBy('jam_mulai')
            ->get();

        $sekarang = now();

        $hitung = [
            'mendatang' => $semuaSesi->filter(fn (Sesi $s) => $s->status === 'aktif' && $s->waktuSelesai()->gt($sekarang))->count(),
            'selesai' => $semuaSesi->filter(fn (Sesi $s) => $s->status === 'aktif' && $s->waktuSelesai()->lte($sekarang))->count(),
            'dibatalkan' => $semuaSesi->where('status', 'dibatalkan')->count(),
            'semua' => $semuaSesi->count(),
        ];

        $daftarSesi = match ($filter) {
            'mendatang' => $semuaSesi->filter(fn (Sesi $s) => $s->status === 'aktif' && $s->waktuSelesai()->gt($sekarang))->values(),
            'selesai' => $semuaSesi->filter(fn (Sesi $s) => $s->status === 'aktif' && $s->waktuSelesai()->lte($sekarang))
                ->sortByDesc(fn (Sesi $s) => $s->tanggal->format('Y-m-d') . ' ' . $s->jam_mulai)
                ->values(),
            'dibatalkan' => $semuaSesi->where('status', 'dibatalkan')
                ->sortByDesc(fn (Sesi $s) => $s->tanggal->format('Y-m-d') . ' ' . $s->jam_mulai)
                ->values(),
            default => $semuaSesi
                ->sortByDesc(fn (Sesi $s) => $s->tanggal->format('Y-m-d') . ' ' . $s->jam_mulai)
                ->values(),
        };

        return view('pelatih.jadwal', compact('daftarSesi', 'filter', 'hitung'));
    }

    public function scanQr(Request $request, BookingService $bookingService)
    {
        $validated = $request->validate([
            'kode_qr' => ['required', 'string', 'max:50'],
            'sesi_id' => ['nullable', 'exists:sesi,id'],
        ], [
            'kode_qr.required' => 'Kode QR wajib diisi atau dipindai.',
        ]);

        $sesiKonteks = null;
        if (!empty($validated['sesi_id'])) {
            $sesiKonteks = Sesi::find($validated['sesi_id']);
        }

        try {
            $kehadiran = $bookingService->checkIn(
                $request->user(),
                $validated['kode_qr'],
                'qr',
                $sesiKonteks
            );

            $kehadiran->load(['booking.user', 'booking.langganan.paket']);
            $booking = $kehadiran->booking;
            $langganan = $booking->langganan;

            $infoKuota = $langganan->isUnlimited()
                ? 'Unlimited'
                : $langganan->sisa_kuota . ' Sesi';

            $dataSukses = [
                'nama' => $booking->user->nama,
                'kode_qr' => $booking->kode_qr,
                'paket' => $langganan->paket->nama,
                'sisa_kuota' => $infoKuota,
                'waktu' => $kehadiran->waktu_checkin->format('H.i') . ' WIB',
            ];

            if ($request->expectsJson()) {
                $total = Booking::where('sesi_id', $booking->sesi_id)
                    ->whereIn('status', ['terdaftar', 'hadir', 'no_show'])
                    ->count();
                $hadir = Booking::where('sesi_id', $booking->sesi_id)
                    ->where('status', 'hadir')
                    ->count();

                return response()->json([
                    'berhasil' => true,
                    'booking_id' => $booking->id,
                    'member' => $dataSukses,
                    'statistik' => [
                        'hadir' => $hadir,
                        'total' => $total,
                        'persen' => $total > 0 ? (int) round(($hadir / $total) * 100) : 0,
                    ],
                ]);
            }

            return redirect()->route('pelatih.sesi', ['sesi_id' => $booking->sesi_id])
                ->with('scan_sukses', $dataSukses);
        } catch (RuntimeException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'berhasil' => false,
                    'pesan' => $e->getMessage(),
                ], 422);
            }

            return redirect()->route('pelatih.sesi', array_filter(['sesi_id' => $validated['sesi_id'] ?? null]))
                ->with('scan_gagal', $e->getMessage());
        }
    }

    public function checkInManual(Request $request, Booking $booking, BookingService $bookingService)
    {
        try {
            $kehadiran = $bookingService->checkIn($request->user(), $booking, 'manual', $booking->sesi);
            $booking->load(['user', 'langganan.paket']);

            $infoKuota = $booking->langganan->isUnlimited()
                ? 'Unlimited'
                : $booking->langganan->sisa_kuota . ' Sesi';

            return redirect()->route('pelatih.sesi', ['sesi_id' => $booking->sesi_id])
                ->with('scan_sukses', [
                    'nama' => $booking->user->nama,
                    'kode_qr' => $booking->kode_qr,
                    'paket' => $booking->langganan->paket->nama,
                    'sisa_kuota' => $infoKuota,
                    'waktu' => $kehadiran->waktu_checkin->format('H.i') . ' WIB',
                ]);
        } catch (RuntimeException $e) {
            return redirect()->route('pelatih.sesi', ['sesi_id' => $booking->sesi_id])
                ->with('scan_gagal', $e->getMessage());
        }
    }
}
