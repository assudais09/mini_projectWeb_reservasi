{{-- Halaman Jadwal & Peserta Pelatih (FR-13) --}}
@extends('layouts.app')
@section('title', 'Jadwal & Peserta')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div>
            <span class="text-xs font-bold text-blue-600 uppercase tracking-wider">🥊 Area Pelatih · {{ auth()->user()->spesialisasi ?: 'Instruktur' }}</span>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 mt-1">Jadwal & Peserta Sesi</h1>
            <p class="text-gray-500 text-sm mt-0.5">
                Daftar seluruh sesi yang Anda ampu beserta member yang terdaftar dan antrean waitlist.
            </p>
        </div>

        <a href="{{ route('pelatih.sesi') }}"
           class="inline-flex items-center justify-center px-4 py-2.5 bg-red-600 hover:bg-red-700 text-white rounded-xl text-sm font-semibold shadow-xs transition-colors shrink-0">
            📷 Buka Pemindai Check-In
        </a>
    </div>

    {{-- Tab Filter Status Sesi --}}
    <div class="flex flex-wrap gap-2">
        @php
            $tabs = [
                'mendatang' => 'Aktif & Mendatang',
                'selesai' => 'Selesai',
                'dibatalkan' => 'Dibatalkan',
                'semua' => 'Semua Sesi',
            ];
        @endphp
        @foreach($tabs as $key => $label)
            <a href="{{ route('pelatih.jadwal', ['filter' => $key]) }}"
               class="px-4 py-2 rounded-xl text-xs sm:text-sm font-semibold transition-colors {{ $filter === $key ? 'bg-slate-900 text-white' : 'bg-white border border-gray-200 text-gray-600 hover:bg-gray-50' }}">
                {{ $label }}
                <span class="ml-1.5 px-1.5 py-0.5 rounded-full text-[11px] {{ $filter === $key ? 'bg-white/20 text-white' : 'bg-gray-100 text-gray-500' }}">
                    {{ $hitung[$key] }}
                </span>
            </a>
        @endforeach
    </div>

    {{-- Daftar Sesi beserta Peserta --}}
    <div class="space-y-4">
        @forelse($daftarSesi as $sesi)
            @php
                $pesertaList = $sesi->booking->whereIn('status', ['terdaftar', 'hadir', 'no_show'])->values();
                $waitlistList = $sesi->booking->whereIn('status', ['menunggu_konfirmasi', 'waitlist'])->sortBy('nomor_antrean')->values();
                $jumlahHadir = $pesertaList->where('status', 'hadir')->count();
                $jumlahNoShow = $pesertaList->where('status', 'no_show')->count();
                $jumlahTerdaftar = $pesertaList->where('status', 'terdaftar')->count();
                $terisi = $pesertaList->count() + $waitlistList->where('status', 'menunggu_konfirmasi')->count();
                $selesai = $sesi->status === 'aktif' && $sesi->waktuSelesai()->lte(now());
            @endphp

            <div class="bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                <div class="p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center justify-between gap-4 border-b border-gray-100">
                    <div class="flex items-start sm:items-center gap-4 min-w-0">
                        <div class="w-16 sm:w-20 shrink-0 text-center bg-slate-50 border border-slate-200 rounded-xl py-2.5 px-2">
                            <p class="text-[10px] font-bold text-gray-400 uppercase">{{ $sesi->tanggal->translatedFormat('D') }}</p>
                            <p class="text-xl font-extrabold text-gray-900 leading-tight">{{ $sesi->tanggal->format('j') }}</p>
                            <p class="text-[11px] text-gray-500">{{ $sesi->tanggal->translatedFormat('M Y') }}</p>
                        </div>

                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-bold text-gray-900 text-base sm:text-lg">{{ $sesi->labelSesi() }}</h2>
                                @if($sesi->status === 'dibatalkan')
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-100 text-red-700">● Dibatalkan</span>
                                @elseif($sesi->tanggal->isToday() && !$selesai)
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-100 text-emerald-700">● Hari Ini</span>
                                @elseif($selesai)
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-600">Selesai</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-blue-50 text-blue-700">Mendatang</span>
                                @endif
                            </div>

                            <p class="text-sm text-gray-600 mt-0.5">
                                🕐 {{ substr($sesi->jam_mulai, 0, 5) }} - {{ substr($sesi->jam_selesai, 0, 5) }} WIB (60 menit)
                            </p>

                            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-gray-500 mt-2">
                                <span><strong class="text-gray-800">{{ $terisi }} / {{ $sesi->kapasitas }}</strong> slot terisi</span>
                                <span class="text-emerald-700 font-medium">{{ $jumlahHadir }} hadir</span>
                                <span class="text-blue-700 font-medium">{{ $jumlahTerdaftar }} terdaftar</span>
                                @if($jumlahNoShow > 0)
                                    <span class="text-red-600 font-medium">{{ $jumlahNoShow }} no-show</span>
                                @endif
                                @if($waitlistList->isNotEmpty())
                                    <span class="text-amber-700 font-medium">{{ $waitlistList->count() }} menunggu/waitlist</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    @if($sesi->status === 'aktif')
                        <div class="flex items-center gap-2 shrink-0">
                            <a href="{{ route('pelatih.sesi', ['sesi_id' => $sesi->id]) }}"
                               class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold transition-colors">
                                Check-In Sesi →
                            </a>
                        </div>
                    @endif
                </div>

                {{-- Daftar Member Terdaftar (Accordion Ringkas / Terbuka untuk sesi hari ini) --}}
                <details {{ $sesi->tanggal->isToday() && $sesi->status === 'aktif' ? 'open' : '' }} class="group">
                    <summary class="px-5 sm:px-6 py-3 bg-slate-50/70 text-xs font-semibold text-slate-600 cursor-pointer hover:bg-slate-100/70 flex items-center justify-between select-none">
                        <span>👥 Lihat Daftar Peserta ({{ $pesertaList->count() }} peserta{{ $waitlistList->isNotEmpty() ? ' · ' . $waitlistList->count() . ' waitlist' : '' }})</span>
                        <span class="text-slate-400 group-open:rotate-180 transition-transform">▾</span>
                    </summary>

                    <div class="divide-y divide-gray-100">
                        @forelse($pesertaList as $peserta)
                            <div class="px-5 sm:px-6 py-3 flex items-center justify-between gap-3 text-sm">
                                <div class="min-w-0">
                                    <p class="font-semibold text-gray-900 truncate">{{ $peserta->user->nama }}</p>
                                    <p class="text-xs text-gray-400 truncate">{{ $peserta->langganan->paket->nama }} · {{ $peserta->kode_qr }}</p>
                                </div>
                                <div class="text-right shrink-0">
                                    @if($peserta->status === 'hadir')
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700">✓ Hadir</span>
                                        @if($peserta->kehadiran)
                                            <p class="text-[11px] text-gray-400 mt-0.5">{{ $peserta->kehadiran->waktu_checkin->format('H.i') }} WIB ({{ strtoupper($peserta->kehadiran->metode) }})</p>
                                        @endif
                                    @elseif($peserta->status === 'no_show')
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-50 text-red-600">✕ No-show</span>
                                    @else
                                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700">Terdaftar</span>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <div class="px-6 py-5 text-sm text-gray-400 text-center">
                                Belum ada member terdaftar pada sesi ini.
                            </div>
                        @endforelse

                        @if($waitlistList->isNotEmpty())
                            <div class="px-5 sm:px-6 py-3 bg-amber-50/40">
                                <p class="text-[11px] font-bold text-amber-700 uppercase tracking-wider mb-2">Daftar Tunggu / Waitlist</p>
                                <div class="space-y-1.5">
                                    @foreach($waitlistList as $w)
                                        <div class="flex items-center justify-between text-xs">
                                            <span class="font-medium text-gray-700">{{ $w->user->nama }}</span>
                                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-semibold">
                                                {{ $w->status === 'menunggu_konfirmasi' ? 'Menunggu Konfirmasi' : 'Waitlist #' . $w->nomor_antrean }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </details>
            </div>
        @empty
            <div class="bg-white rounded-2xl border border-gray-200 p-12 text-center text-gray-400 shadow-xs">
                <p class="text-3xl mb-2">📅</p>
                <p class="font-medium text-gray-600">Tidak ada jadwal sesi pada kategori ini.</p>
            </div>
        @endforelse
    </div>
</div>
@endsection
