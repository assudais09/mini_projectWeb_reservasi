{{-- Halaman Jadwal Kelas (member) — placeholder Tahap 2, diisi penuh di Tahap 4 --}}
@extends('layouts.app')
@section('title', 'Jadwal Kelas')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 py-8">
    <div class="bg-white rounded-2xl border border-gray-200 p-8">
        <div class="flex items-center space-x-3 mb-2">
            <span class="text-xs font-semibold text-red-600 uppercase tracking-wide">🥊 Pusat Sesi & Latihan</span>
        </div>
        <h1 class="text-3xl font-bold text-gray-900">Jadwal Kelas</h1>
        <p class="text-gray-500 mt-1">Pilih jadwal latihan tinju minggu ini dan amankan slotmu sebelum kuota habis.</p>

        @php $langganan = auth()->user()->langgananAktif(); @endphp
        @if($langganan)
            <div class="mt-6 bg-gray-50 rounded-xl p-4 flex items-center space-x-4">
                <div class="w-12 h-12 bg-red-100 text-red-600 rounded-full flex items-center justify-center font-bold text-lg">
                    {{ $langganan->isUnlimited() ? '∞' : $langganan->kuotaTersedia() }}
                </div>
                <div>
                    <p class="font-semibold text-gray-900">Paket Aktif: {{ $langganan->paket->nama }}</p>
                    <p class="text-sm text-gray-500">
                        @if($langganan->isUnlimited())
                            Unlimited · berlaku hingga {{ $langganan->tanggal_berakhir->format('d M Y') }}
                        @else
                            Sisa kuota {{ $langganan->sisa_kuota }} · {{ $langganan->kuotaTersedia() }} tersedia · berlaku hingga {{ $langganan->tanggal_berakhir->format('d M Y') }}
                        @endif
                    </p>
                </div>
            </div>
        @else
            <div class="mt-6 bg-yellow-50 border border-yellow-200 rounded-xl p-4 text-sm text-yellow-700">
                ⚠️ Kamu belum memiliki langganan aktif. Hubungi admin untuk mengaktifkan paket.
            </div>
        @endif

        <div class="mt-8 text-center text-gray-400 py-12">
            <p class="text-lg">📅 Daftar sesi akan ditampilkan di Tahap 4</p>
            <p class="text-sm mt-1">Setelah admin membuat jadwal sesi dan BookingService diimplementasikan</p>
        </div>
    </div>
</div>
@endsection
