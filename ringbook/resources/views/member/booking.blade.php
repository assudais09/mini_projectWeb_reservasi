{{-- Halaman Booking Saya (member) — sesuai mockup member panel.png --}}
@extends('layouts.app')
@section('title', 'Booking Saya')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-6">

    {{-- Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <span class="text-xs font-bold text-red-600 uppercase tracking-wider">🥊 Member Area · RingBook</span>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 mt-1">Booking Saya</h1>
            <p class="text-gray-500 text-sm sm:text-base mt-0.5">
                Pantau reservasi aktif, tiket check-in QR, dan riwayat latihanmu secara presisi.
            </p>
        </div>

        <a href="{{ route('member.jadwal') }}"
           class="inline-flex items-center justify-center px-4 py-2.5 bg-white border border-gray-200 rounded-xl text-sm font-semibold text-gray-700 hover:bg-gray-50 shadow-xs shrink-0">
            📅 Lihat Jadwal Baru
        </a>
    </div>

    {{-- Panel Ringkasan Kuota & Profil Member --}}
    <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-xs">
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-center">
            {{-- Kiri: Ringkasan Paket & Kuota --}}
            <div class="lg:col-span-2 space-y-4">
                @if($langganan && $ringkasan)
                    <div class="flex items-center justify-between flex-wrap gap-2">
                        <div class="flex items-center space-x-3">
                            <div class="w-10 h-10 bg-slate-900 text-white rounded-xl flex items-center justify-center text-base">
                                🥊
                            </div>
                            <div>
                                <div class="flex items-center space-x-2">
                                    <h2 class="font-bold text-gray-900 text-base">Paket {{ $langganan->paket->nama }}</h2>
                                    @if($langganan->aktif())
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-700">Aktif</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-red-100 text-red-700">Nonaktif / Berakhir</span>
                                    @endif
                                </div>
                                <p class="text-xs text-gray-500">
                                    📅 Berlaku sampai {{ $langganan->tanggal_berakhir->translatedFormat('j M Y') }}
                                </p>
                            </div>
                        </div>
                    </div>

                    <div>
                        <div class="flex items-center justify-between text-sm mb-1.5">
                            <p class="text-gray-600">
                                @if($langganan->isUnlimited())
                                    Sisa kuota: <strong class="text-gray-900">Unlimited</strong>
                                @else
                                    Sisa kuota: <strong class="text-red-600">{{ $langganan->sisa_kuota }}</strong> dari {{ $langganan->paket->jumlah_kunjungan }} sesi
                                @endif
                            </p>
                            <span class="text-xs text-gray-400 font-medium">
                                {{ $langganan->isUnlimited() ? 'Tanpa Batas' : $ringkasan['persen_sisa'] . '% Sisa Kuota' }}
                            </span>
                        </div>
                        <div class="w-full h-2.5 bg-gray-100 rounded-full overflow-hidden">
                            <div class="h-full bg-red-600 rounded-full" style="width: {{ $ringkasan['persen_sisa'] }}%"></div>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-1">
                        <div class="bg-slate-50 border border-slate-100 rounded-xl p-3">
                            <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Digunakan</p>
                            <p class="text-base font-extrabold text-gray-900 mt-0.5">{{ $ringkasan['digunakan'] }} Sesi</p>
                        </div>
                        <div class="bg-slate-50 border border-slate-100 rounded-xl p-3">
                            <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Ditahan</p>
                            <p class="text-base font-extrabold text-gray-900 mt-0.5">{{ $ringkasan['ditahan'] }} Sesi</p>
                        </div>
                        <div class="bg-slate-50 border border-slate-100 rounded-xl p-3">
                            <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Tersedia</p>
                            <p class="text-base font-extrabold text-red-600 mt-0.5">
                                {{ is_int($ringkasan['tersedia']) ? $ringkasan['tersedia'] . ' Sesi' : $ringkasan['tersedia'] }}
                            </p>
                        </div>
                        <div class="bg-slate-50 border border-slate-100 rounded-xl p-3">
                            <p class="text-[10px] font-bold text-gray-400 uppercase tracking-wider">Masa Aktif</p>
                            <p class="text-base font-extrabold text-gray-900 mt-0.5">{{ $ringkasan['masa_aktif'] }}</p>
                        </div>
                    </div>
                @else
                    <div class="bg-amber-50 border border-amber-200 rounded-xl p-5 text-sm text-amber-800">
                        <p class="font-bold">Belum ada langganan aktif</p>
                        <p class="mt-1 text-xs">Silakan hubungi admin gym untuk aktivasi paket langganan Anda.</p>
                    </div>
                @endif
            </div>

            {{-- Kanan: Profil Singkat Member --}}
            <div class="bg-slate-50 border border-slate-200/80 rounded-2xl p-5 space-y-4">
                <div class="flex items-center space-x-3">
                    <div class="w-12 h-12 rounded-xl bg-slate-900 text-white font-bold text-base flex items-center justify-center shrink-0">
                        {{ strtoupper(substr(auth()->user()->nama, 0, 2)) }}
                    </div>
                    <div class="min-w-0">
                        <p class="font-bold text-gray-900 truncate">{{ auth()->user()->nama }}</p>
                        <p class="text-xs text-gray-500">Member Sejak {{ auth()->user()->created_at->translatedFormat('M Y') }}</p>
                    </div>
                </div>

                <div class="bg-white border border-slate-200 rounded-xl px-4 py-3 flex items-center justify-between text-sm">
                    <span class="text-gray-500">📈 Kehadiran Total</span>
                    <span class="font-bold text-gray-900">{{ $kehadiranTotal }} Sesi</span>
                </div>
            </div>
        </div>
    </div>

    {{-- Konten 2 Kolom: Sesi Mendatang (Kiri) & Riwayat Latihan (Kanan) --}}
    <div class="grid grid-cols-1 lg:grid-cols-5 gap-6 items-start">

        {{-- Sesi Mendatang --}}
        <div class="lg:col-span-3 space-y-4">
            <div class="flex items-center justify-between">
                <div class="flex items-center space-x-2">
                    <h2 class="text-lg font-bold text-gray-900">Sesi Mendatang</h2>
                    <span class="px-2 py-0.5 rounded-full text-xs font-semibold bg-slate-200/80 text-slate-700">
                        {{ $bookingMendatang->count() }}
                    </span>
                </div>
                <span class="text-xs text-gray-400">Waktu Indonesia Barat (WIB)</span>
            </div>

            @forelse($bookingMendatang as $booking)
                @if($booking->status === 'terdaftar')
                    <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs space-y-4">
                        <div class="flex items-start justify-between gap-3">
                            <div>
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700">
                                    ● Terdaftar
                                </span>
                                <h3 class="font-bold text-gray-900 text-base sm:text-lg mt-2">
                                    {{ $booking->sesi->labelSesi() }} · {{ $booking->sesi->tanggal->translatedFormat('l, j M Y') }} · {{ substr($booking->sesi->jam_mulai, 0, 5) }} - {{ substr($booking->sesi->jam_selesai, 0, 5) }} WIB
                                </h3>
                                <span class="inline-flex items-center mt-1.5 px-2.5 py-0.5 rounded-lg text-xs font-medium bg-slate-100 text-slate-700">
                                    👤 {{ $booking->sesi->pelatih->nama }}
                                </span>
                            </div>
                        </div>

                        {{-- Tiket Check-In QR Digital --}}
                        <div class="bg-slate-50 border border-slate-200 rounded-xl p-4 flex flex-col sm:flex-row items-center gap-4">
                            <div class="bg-white p-2 rounded-xl border border-slate-200 shrink-0">
                                {!! $booking->svgQrCode(96) !!}
                            </div>
                            <div class="text-center sm:text-left">
                                <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Tiket Check-In Digital</p>
                                <p class="text-lg font-extrabold font-mono text-gray-900 mt-0.5">{{ $booking->kode_qr }}</p>
                                <p class="text-xs text-gray-500 mt-1">Tunjukkan QR code ini ke pelatih saat tiba.</p>
                            </div>
                        </div>

                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1 border-t border-gray-100">
                            <p class="text-xs text-gray-400">ⓘ Batal minimal 3 jam sebelum sesi agar kuota kembali</p>
                            <div class="flex items-center space-x-2">
                                <button type="button" disabled title="Fitur Reschedule diaktifkan di Tahap 5"
                                    class="px-3.5 py-1.5 rounded-xl border border-gray-200 text-xs font-semibold text-gray-400 cursor-not-allowed">
                                    Reschedule
                                </button>
                                <button type="button" disabled title="Fitur Batalkan diaktifkan di Tahap 5"
                                    class="px-3.5 py-1.5 rounded-xl bg-red-50 text-red-300 text-xs font-semibold cursor-not-allowed">
                                    Batalkan
                                </button>
                            </div>
                        </div>
                    </div>
                @elseif($booking->status === 'menunggu_konfirmasi')
                    <div class="bg-white rounded-2xl border border-amber-200 p-5 shadow-xs space-y-4">
                        <div class="flex items-center justify-between gap-2">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700">
                                ● Menunggu konfirmasi
                            </span>
                            <span class="px-2.5 py-0.5 rounded-lg text-xs font-medium bg-slate-100 text-slate-700">
                                👤 {{ $booking->sesi->pelatih->nama }}
                            </span>
                        </div>

                        <h3 class="font-bold text-gray-900 text-base">
                            {{ $booking->sesi->labelSesi() }} · {{ $booking->sesi->tanggal->translatedFormat('l, j M Y') }} · {{ substr($booking->sesi->jam_mulai, 0, 5) }} - {{ substr($booking->sesi->jam_selesai, 0, 5) }} WIB
                        </h3>

                        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                            <div>
                                <p class="text-xs text-amber-700 font-semibold">⏱️ Batas Waktu Reservasi</p>
                                <p class="text-sm font-bold text-amber-900">
                                    Konfirmasi sebelum {{ $booking->batas_konfirmasi?->format('H:i') }} WIB
                                </p>
                            </div>
                            <button type="button" disabled title="Konfirmasi Waitlist diaktifkan di Tahap 6"
                                class="px-4 py-2 rounded-xl bg-red-600/50 text-white text-xs font-semibold cursor-not-allowed">
                                Konfirmasi Slot
                            </button>
                        </div>
                    </div>
                @elseif($booking->status === 'waitlist')
                    <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs space-y-3">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-amber-50 text-amber-700">
                            Waitlist #{{ $booking->nomor_antrean }}
                        </span>
                        <h3 class="font-bold text-gray-900 text-base">
                            {{ $booking->sesi->labelSesi() }} · {{ $booking->sesi->tanggal->translatedFormat('l, j M Y') }} · {{ substr($booking->sesi->jam_mulai, 0, 5) }} - {{ substr($booking->sesi->jam_selesai, 0, 5) }} WIB
                        </h3>
                        <p class="text-xs text-gray-600">
                            👤 {{ $booking->sesi->pelatih->nama }} · Posisi antrean #{{ $booking->nomor_antrean }}
                        </p>
                        <div class="bg-slate-50 border border-slate-100 rounded-xl px-4 py-3 text-xs text-gray-500">
                            🔔 Kamu akan menerima email jika ada slot yang dibatalkan.
                        </div>
                    </div>
                @endif
            @empty
                <div class="bg-white rounded-2xl border border-gray-200 p-10 text-center text-gray-400">
                    <p class="text-base font-medium">Belum ada booking mendatang.</p>
                    <a href="{{ route('member.jadwal') }}" class="inline-block mt-3 px-4 py-2 bg-red-600 text-white text-xs font-semibold rounded-xl hover:bg-red-700">
                        Cari Kelas Boxing →
                    </a>
                </div>
            @endforelse
        </div>

        {{-- Riwayat Latihan --}}
        <div class="lg:col-span-2 space-y-4">
            <div class="flex items-center justify-between">
                <h2 class="text-lg font-bold text-gray-900">Riwayat Latihan</h2>
                <div class="bg-slate-100 rounded-xl p-1 flex text-xs font-semibold">
                    <a href="{{ route('member.booking', ['riwayat' => 'semua']) }}"
                       class="px-3 py-1 rounded-lg {{ $filterRiwayat === 'semua' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-500' }}">
                        Semua
                    </a>
                    <a href="{{ route('member.booking', ['riwayat' => 'bulan_ini']) }}"
                       class="px-3 py-1 rounded-lg {{ $filterRiwayat === 'bulan_ini' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-500' }}">
                        Bulan Ini
                    </a>
                </div>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 divide-y divide-gray-100 shadow-xs overflow-hidden">
                @forelse($riwayatLatihan as $riwayat)
                    @php $jenisLog = $logPerBooking->get($riwayat->id); @endphp
                    <div class="p-4 flex items-center justify-between gap-3">
                        <div class="flex items-center space-x-3 min-w-0">
                            @if($riwayat->status === 'hadir')
                                <span class="w-9 h-9 rounded-full bg-emerald-50 text-emerald-600 flex items-center justify-center text-sm shrink-0">✓</span>
                            @elseif($riwayat->status === 'no_show')
                                <span class="w-9 h-9 rounded-full bg-red-50 text-red-500 flex items-center justify-center text-sm shrink-0">✕</span>
                            @else
                                <span class="w-9 h-9 rounded-full bg-slate-100 text-slate-500 flex items-center justify-center text-sm shrink-0">📅</span>
                            @endif

                            <div class="min-w-0">
                                <p class="font-bold text-gray-900 text-sm truncate">{{ $riwayat->sesi->labelSesi() }}</p>
                                <p class="text-xs text-gray-500 truncate">
                                    {{ $riwayat->sesi->tanggal->translatedFormat('j M Y') }} · {{ $riwayat->sesi->pelatih->nama }}
                                </p>
                            </div>
                        </div>

                        <div class="text-right shrink-0">
                            @if($riwayat->status === 'hadir')
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-700">Hadir</span>
                                <p class="text-[11px] text-gray-500 mt-0.5">1 Kuota Terpakai</p>
                            @elseif($riwayat->status === 'no_show')
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-red-50 text-red-600">No-show</span>
                                <p class="text-[11px] text-red-500 mt-0.5">(kuota hangus)</p>
                            @else
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-600">Batal</span>
                                @if($jenisLog === 'hangus')
                                    <p class="text-[11px] text-red-500 mt-0.5">(kuota hangus)</p>
                                @elseif($jenisLog === 'dikembalikan')
                                    <p class="text-[11px] text-emerald-600 mt-0.5">(kuota dikembalikan)</p>
                                @else
                                    <p class="text-[11px] text-gray-400 mt-0.5">(dibatalkan)</p>
                                @endif
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="p-8 text-center text-sm text-gray-400">
                        Belum ada riwayat latihan.
                    </div>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
