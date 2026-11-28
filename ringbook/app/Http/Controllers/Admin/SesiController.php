<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Sesi;
use App\Models\User;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use RuntimeException;

/**
 * Controller Admin untuk mengelola jadwal kelas / sesi (FR-04).
 * Setiap sesi berdurasi tetap 60 menit (jam_selesai = jam_mulai + 60 menit).
 * Pembatalan sesi didelegasikan ke BookingService agar booking & kuota member diproses sesuai aturan.
 */
class SesiController extends Controller
{
    public function index(Request $request)
    {
        $daftarPelatih = User::where('role', 'pelatih')->orderBy('nama')->get();

        $query = Sesi::with('pelatih')
            ->withCount([
                'booking as terisi_count' => fn ($q) => $q->whereIn('status', ['terdaftar', 'hadir', 'menunggu_konfirmasi']),
                'booking as waitlist_count' => fn ($q) => $q->where('status', 'waitlist'),
            ]);

        $filter = $request->query('filter', 'aktif');
        if ($filter === 'aktif') {
            $query->where('status', 'aktif');
        } elseif ($filter === 'dibatalkan') {
            $query->where('status', 'dibatalkan');
        }

        if ($tanggal = $request->query('tanggal')) {
            $query->whereDate('tanggal', $tanggal);
        }

        $daftarSesi = $query->orderByDesc('tanggal')->orderBy('jam_mulai')->get();

        return view('admin.sesi.index', compact('daftarPelatih', 'daftarSesi', 'filter'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'pelatih_id' => [
                'required',
                Rule::exists('users', 'id')->where('role', 'pelatih'),
            ],
            'tanggal' => ['required', 'date'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'kapasitas' => ['required', 'integer', 'min:1', 'max:200'],
        ], [
            'pelatih_id.required' => 'Pilih pelatih pengampu sesi.',
            'pelatih_id.exists' => 'Pelatih yang dipilih tidak valid.',
            'tanggal.required' => 'Tanggal sesi wajib diisi.',
            'tanggal.date' => 'Format tanggal tidak valid.',
            'jam_mulai.required' => 'Jam mulai wajib diisi.',
            'jam_mulai.date_format' => 'Format jam mulai harus JJ:MM (contoh: 08:00).',
            'kapasitas.required' => 'Kapasitas peserta wajib diisi.',
            'kapasitas.min' => 'Kapasitas minimal 1 peserta.',
        ]);

        // Durasi semua sesi 60 menit — harus selesai pada hari yang sama
        $mulai = Carbon::createFromFormat('H:i', $validated['jam_mulai']);
        if ($mulai->hour >= 23) {
            return redirect()->back()->withInput()
                ->with('error', 'Jam mulai maksimal 22:59 agar sesi berdurasi 60 menit selesai di hari yang sama.');
        }

        $jamSelesai = $mulai->copy()->addMinutes(60)->format('H:i:s');

        Sesi::create([
            'pelatih_id' => $validated['pelatih_id'],
            'tanggal' => $validated['tanggal'],
            'jam_mulai' => $mulai->format('H:i:s'),
            'jam_selesai' => $jamSelesai,
            'kapasitas' => (int) $validated['kapasitas'],
            'status' => 'aktif',
        ]);

        return redirect()->route('admin.sesi.index')
            ->with('success', 'Jadwal sesi berhasil ditambahkan (' . $mulai->format('H:i') . ' - ' . substr($jamSelesai, 0, 5) . ' WIB).');
    }

    public function update(Request $request, Sesi $sesi)
    {
        if ($sesi->status === 'dibatalkan') {
            return redirect()->route('admin.sesi.index')
                ->with('error', 'Sesi yang sudah dibatalkan tidak dapat diubah.');
        }

        $validated = $request->validate([
            'pelatih_id' => [
                'required',
                Rule::exists('users', 'id')->where('role', 'pelatih'),
            ],
            'tanggal' => ['required', 'date'],
            'jam_mulai' => ['required', 'date_format:H:i'],
            'kapasitas' => ['required', 'integer', 'min:1', 'max:200'],
        ], [
            'pelatih_id.required' => 'Pilih pelatih pengampu sesi.',
            'pelatih_id.exists' => 'Pelatih yang dipilih tidak valid.',
            'tanggal.required' => 'Tanggal sesi wajib diisi.',
            'jam_mulai.required' => 'Jam mulai wajib diisi.',
            'jam_mulai.date_format' => 'Format jam mulai harus JJ:MM.',
            'kapasitas.required' => 'Kapasitas wajib diisi.',
            'kapasitas.min' => 'Kapasitas minimal 1 peserta.',
        ]);

        // Pastikan kapasitas baru tidak lebih kecil dari peserta yang sudah terdaftar
        $jumlahTerisi = $sesi->booking()
            ->whereIn('status', ['terdaftar', 'hadir', 'menunggu_konfirmasi'])
            ->count();

        if ((int) $validated['kapasitas'] < $jumlahTerisi) {
            return redirect()->back()->withInput()->with(
                'error',
                "Kapasitas tidak boleh kurang dari jumlah peserta saat ini ({$jumlahTerisi} orang)."
            );
        }

        $mulai = Carbon::createFromFormat('H:i', $validated['jam_mulai']);
        if ($mulai->hour >= 23) {
            return redirect()->back()->withInput()
                ->with('error', 'Jam mulai maksimal 22:59 agar sesi selesai di hari yang sama.');
        }

        $jamSelesai = $mulai->copy()->addMinutes(60)->format('H:i:s');

        $sesi->update([
            'pelatih_id' => $validated['pelatih_id'],
            'tanggal' => $validated['tanggal'],
            'jam_mulai' => $mulai->format('H:i:s'),
            'jam_selesai' => $jamSelesai,
            'kapasitas' => (int) $validated['kapasitas'],
        ]);

        return redirect()->route('admin.sesi.index')
            ->with('success', 'Jadwal sesi berhasil diperbarui.');
    }

    public function batalkan(Request $request, Sesi $sesi, BookingService $bookingService)
    {
        try {
            $bookingService->batalkanSesiOlehAdmin($sesi, $request->user());

            return redirect()->route('admin.sesi.index')
                ->with('success', 'Sesi dibatalkan. Semua booking member dibatalkan dan kuota ditahan telah dikembalikan.');
        } catch (RuntimeException $e) {
            return redirect()->route('admin.sesi.index')->with('error', $e->getMessage());
        }
    }
}
