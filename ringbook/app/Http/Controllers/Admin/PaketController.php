<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Paket;
use Illuminate\Http\Request;

/**
 * Controller Admin untuk mengelola paket langganan (FR-02).
 * Mendukung tambah, ubah, dan aktif/nonaktifkan paket (termasuk paket Unlimited).
 */
class PaketController extends Controller
{
    public function index()
    {
        $daftarPaket = Paket::withCount('langganan')
            ->orderByRaw("CASE WHEN status = 'aktif' THEN 0 ELSE 1 END")
            ->orderBy('harga')
            ->get();

        return view('admin.paket.index', compact('daftarPaket'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'unlimited' => ['nullable', 'boolean'],
            'jumlah_kunjungan' => ['nullable', 'required_unless:unlimited,1', 'integer', 'min:1'],
            'masa_berlaku' => ['required', 'integer', 'min:1'],
            'harga' => ['required', 'integer', 'min:0'],
        ], [
            'nama.required' => 'Nama paket wajib diisi.',
            'jumlah_kunjungan.required_unless' => 'Jumlah kunjungan wajib diisi jika bukan paket Unlimited.',
            'jumlah_kunjungan.integer' => 'Jumlah kunjungan harus berupa angka bulat.',
            'jumlah_kunjungan.min' => 'Jumlah kunjungan minimal 1.',
            'masa_berlaku.required' => 'Masa berlaku wajib diisi.',
            'masa_berlaku.min' => 'Masa berlaku minimal 1 hari.',
            'harga.required' => 'Harga wajib diisi.',
            'harga.min' => 'Harga tidak boleh negatif.',
        ]);

        $isUnlimited = $request->boolean('unlimited');

        Paket::create([
            'nama' => $validated['nama'],
            'jumlah_kunjungan' => $isUnlimited ? null : (int) $validated['jumlah_kunjungan'],
            'masa_berlaku' => (int) $validated['masa_berlaku'],
            'harga' => (int) $validated['harga'],
            'status' => 'aktif',
        ]);

        return redirect()->route('admin.paket.index')
            ->with('success', 'Paket "' . $validated['nama'] . '" berhasil ditambahkan.');
    }

    public function update(Request $request, Paket $paket)
    {
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:100'],
            'unlimited' => ['nullable', 'boolean'],
            'jumlah_kunjungan' => ['nullable', 'required_unless:unlimited,1', 'integer', 'min:1'],
            'masa_berlaku' => ['required', 'integer', 'min:1'],
            'harga' => ['required', 'integer', 'min:0'],
        ], [
            'nama.required' => 'Nama paket wajib diisi.',
            'jumlah_kunjungan.required_unless' => 'Jumlah kunjungan wajib diisi jika bukan paket Unlimited.',
            'jumlah_kunjungan.min' => 'Jumlah kunjungan minimal 1.',
            'masa_berlaku.required' => 'Masa berlaku wajib diisi.',
            'masa_berlaku.min' => 'Masa berlaku minimal 1 hari.',
            'harga.required' => 'Harga wajib diisi.',
            'harga.min' => 'Harga tidak boleh negatif.',
        ]);

        $isUnlimited = $request->boolean('unlimited');

        $paket->update([
            'nama' => $validated['nama'],
            'jumlah_kunjungan' => $isUnlimited ? null : (int) $validated['jumlah_kunjungan'],
            'masa_berlaku' => (int) $validated['masa_berlaku'],
            'harga' => (int) $validated['harga'],
        ]);

        return redirect()->route('admin.paket.index')
            ->with('success', 'Paket "' . $paket->nama . '" berhasil diperbarui.');
    }

    public function toggleStatus(Paket $paket)
    {
        $statusBaru = $paket->status === 'aktif' ? 'nonaktif' : 'aktif';
        $paket->update(['status' => $statusBaru]);

        $label = $statusBaru === 'aktif' ? 'diaktifkan kembali' : 'dinonaktifkan';

        return redirect()->route('admin.paket.index')
            ->with('success', 'Paket "' . $paket->nama . '" berhasil ' . $label . '.');
    }
}
