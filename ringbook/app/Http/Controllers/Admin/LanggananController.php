<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Langganan;
use App\Models\Paket;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Controller Admin untuk aktivasi & pemantauan langganan member (FR-03).
 * Logika bisnis aktivasi, penghitungan masa berlaku, dan pencatatan log_kuota
 * didelegasikan ke BookingService.
 */
class LanggananController extends Controller
{
    public function index(Request $request)
    {
        $hariIni = now()->startOfDay();

        // Daftar paket aktif untuk form aktivasi
        $daftarPaket = Paket::where('status', 'aktif')->orderBy('harga')->get();

        // Semua member beserta langganan aktifnya saat ini
        $semuaMember = User::where('role', 'member')
            ->with(['langganan' => fn ($q) => $q->where('status', 'aktif')->with('paket')])
            ->orderBy('nama')
            ->get();

        // Tandai member mana yang punya langganan aktif yang masih berlaku & punya kuota
        $memberPerluAktivasi = $semuaMember->filter(function (User $member) use ($hariIni) {
            foreach ($member->langganan as $lang) {
                $belumExpired = $lang->tanggal_berakhir->gte($hariIni);
                $punyaKuota = $lang->isUnlimited() || $lang->sisa_kuota > 0;
                if ($belumExpired && $punyaKuota) {
                    return false;
                }
            }
            return true;
        })->values();

        // Hitung statistik header sesuai mockup admin
        $jumlahLanggananAktif = Langganan::where('status', 'aktif')
            ->whereDate('tanggal_berakhir', '>=', $hariIni->toDateString())
            ->where(function ($q) {
                $q->whereNull('sisa_kuota')->orWhere('sisa_kuota', '>', 0);
            })
            ->count();

        $jumlahPerluAktivasi = $memberPerluAktivasi->count();

        // Query daftar langganan untuk tabel di bawah
        $query = Langganan::with(['user', 'paket'])
            ->withCount(['booking as kuota_ditahan_count' => function ($q) {
                $q->whereIn('status', ['terdaftar', 'menunggu_konfirmasi']);
            }]);

        if ($cari = trim((string) $request->query('cari'))) {
            $query->where(function ($q) use ($cari) {
                $q->whereHas('user', fn ($u) => $u->where('nama', 'like', "%{$cari}%")->orWhere('email', 'like', "%{$cari}%"))
                  ->orWhereHas('paket', fn ($p) => $p->where('nama', 'like', "%{$cari}%"));
            });
        }

        $filter = $request->query('filter', 'semua');
        if ($filter === 'aktif') {
            $query->where('status', 'aktif')
                ->whereDate('tanggal_berakhir', '>=', $hariIni->toDateString());
        } elseif ($filter === 'segera_berakhir') {
            $query->where('status', 'aktif')
                ->whereDate('tanggal_berakhir', '>=', $hariIni->toDateString())
                ->whereDate('tanggal_berakhir', '<=', $hariIni->copy()->addDays(7)->toDateString());
        } elseif ($filter === 'kedaluwarsa') {
            $query->where(function ($q) use ($hariIni) {
                $q->whereDate('tanggal_berakhir', '<', $hariIni->toDateString())
                  ->orWhere(function ($sub) {
                      $sub->whereNotNull('sisa_kuota')->where('sisa_kuota', '<=', 0);
                  });
            });
        }

        $daftarLangganan = $query->orderByDesc('id')->get();

        return view('admin.langganan.index', compact(
            'daftarPaket',
            'memberPerluAktivasi',
            'jumlahLanggananAktif',
            'jumlahPerluAktivasi',
            'daftarLangganan',
            'filter',
        ));
    }

    public function store(Request $request, BookingService $bookingService)
    {
        $validated = $request->validate([
            'user_id' => ['required', 'exists:users,id'],
            'paket_id' => ['required', 'exists:paket,id'],
            'tanggal_mulai' => ['required', 'date'],
        ], [
            'user_id.required' => 'Pilih member yang akan diaktifkan.',
            'user_id.exists' => 'Data member tidak ditemukan.',
            'paket_id.required' => 'Pilih salah satu paket langganan.',
            'paket_id.exists' => 'Data paket tidak ditemukan.',
            'tanggal_mulai.required' => 'Tanggal mulai berlaku wajib diisi.',
            'tanggal_mulai.date' => 'Format tanggal mulai tidak valid.',
        ]);

        $member = User::findOrFail($validated['user_id']);
        $paket = Paket::findOrFail($validated['paket_id']);

        try {
            $langganan = $bookingService->aktifkanLangganan(
                $member,
                $paket,
                $validated['tanggal_mulai'],
                $request->user()
            );

            return redirect()->route('admin.langganan.index')->with(
                'success',
                'Langganan ' . $paket->nama . ' untuk ' . $member->nama
                . ' aktif hingga ' . $langganan->tanggal_berakhir->translatedFormat('j M Y') . '.'
            );
        } catch (RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function nonaktifkan(Langganan $langganan)
    {
        $langganan->update(['status' => 'nonaktif']);

        return redirect()->route('admin.langganan.index')
            ->with('success', 'Langganan milik ' . $langganan->user->nama . ' telah dinonaktifkan.');
    }
}
