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

                        @php
                            $waktuMulai = $booking->sesi->waktuMulai();
                            $bisaBatalKembali = now()->lte($waktuMulai->copy()->subHours(3));
                            $bisaRescheduleWaktu = now()->lte($waktuMulai->copy()->subHours(6));
                            $belumMulai = now()->lt($waktuMulai);
                        @endphp

                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-2 border-t border-gray-100">
                            <div>
                                @if(!$belumMulai)
                                    <p class="text-xs text-gray-400">ⓘ Sesi sudah dimulai atau selesai</p>
                                @elseif($bisaBatalKembali)
                                    <p class="text-xs text-gray-500">ⓘ Batal minimal 3 jam sebelum sesi agar kuota kembali</p>
                                @else
                                    <p class="text-xs text-red-600 font-medium">⚠️ Kurang dari 3 jam sebelum sesi: membatalkan sekarang akan menghanguskan kuota</p>
                                @endif
                                @if($booking->jumlah_reschedule >= 1)
                                    <p class="text-[11px] text-slate-400 mt-0.5">Batas reschedule (1x) sudah digunakan</p>
                                @elseif($belumMulai && !$bisaRescheduleWaktu)
                                    <p class="text-[11px] text-slate-400 mt-0.5">Reschedule ditutup (&lt; 6 jam sebelum sesi)</p>
                                @endif
                            </div>

                            <div class="flex items-center space-x-2 shrink-0">
                                @if($belumMulai && $booking->bisaReschedule() && $bisaRescheduleWaktu)
                                    <button type="button"
                                        data-booking-id="{{ $booking->id }}"
                                        data-sesi-asal-label="{{ $booking->sesi->labelSesi() }} ({{ $booking->sesi->tanggal->translatedFormat('j M Y') }}, {{ substr($booking->sesi->jam_mulai, 0, 5) }} WIB)"
                                        onclick="bukaModalReschedule(this.dataset.bookingId, this.dataset.sesiAsalLabel)"
                                        class="px-3.5 py-1.5 rounded-xl border border-gray-300 bg-white hover:bg-gray-50 text-xs font-semibold text-gray-700 transition-colors">
                                        Reschedule
                                    </button>
                                @else
                                    <button type="button" disabled
                                        title="{{ !$booking->bisaReschedule() ? 'Maksimal 1x reschedule per booking' : 'Reschedule minimal 6 jam sebelum sesi' }}"
                                        class="px-3.5 py-1.5 rounded-xl border border-gray-200 text-xs font-semibold text-gray-400 cursor-not-allowed">
                                        {{ !$booking->bisaReschedule() ? 'Sudah Reschedule' : 'Reschedule' }}
                                    </button>
                                @endif

                                @if($belumMulai)
                                    <form method="POST" action="{{ route('member.booking.batalkan', $booking) }}"
                                          onsubmit="return confirm('{{ $bisaBatalKembali
                                              ? 'Batalkan booking ini? Kuota Anda akan dikembalikan karena pembatalan dilakukan minimal 3 jam sebelum sesi.'
                                              : 'PERINGATAN: Sisa waktu kurang dari 3 jam sebelum sesi! Jika dibatalkan sekarang, kuota Anda akan HANGUS. Tetap batalkan?' }}')">
                                        @csrf
                                        <button type="submit"
                                            class="px-3.5 py-1.5 rounded-xl bg-red-50 hover:bg-red-100 text-red-600 text-xs font-semibold transition-colors">
                                            Batalkan
                                        </button>
                                    </form>
                                @endif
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
                                @if($booking->batas_konfirmasi && now()->lte($booking->batas_konfirmasi))
                                    <p class="text-sm font-bold text-amber-900 countdown-konfirmasi"
                                       data-deadline="{{ $booking->batas_konfirmasi->toIso8601String() }}">
                                        Konfirmasi sebelum {{ $booking->batas_konfirmasi->format('H:i') }} WIB
                                    </p>
                                @else
                                    <p class="text-sm font-bold text-red-700">
                                        Batas konfirmasi 30 menit telah berakhir
                                    </p>
                                @endif
                            </div>

                            @if($booking->batas_konfirmasi && now()->lte($booking->batas_konfirmasi))
                                <form method="POST" action="{{ route('member.booking.konfirmasi', $booking) }}" class="shrink-0">
                                    @csrf
                                    <button type="submit"
                                        class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-xs font-semibold transition-colors shadow-xs">
                                        Konfirmasi Slot
                                    </button>
                                </form>
                            @endif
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
                        @if(now()->lt($booking->sesi->waktuMulai()))
                            <div class="flex justify-end pt-1">
                                <form method="POST" action="{{ route('member.booking.batalkan', $booking) }}"
                                      onsubmit="return confirm('Keluar dari daftar tunggu sesi ini?')">
                                    @csrf
                                    <button type="submit" class="text-xs font-semibold text-gray-500 hover:text-red-600 transition-colors">
                                        ↪ Tinggalkan Antrean
                                    </button>
                                </form>
                            </div>
                        @endif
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
            <div class="flex items-center justify-between gap-2 flex-wrap">
                <h2 class="text-lg font-bold text-gray-900">Riwayat Latihan</h2>
                <div class="bg-slate-100 rounded-xl p-1 flex text-xs font-semibold">
                    <a href="{{ route('member.booking', ['riwayat' => 'semua']) }}"
                       class="px-2.5 py-1 rounded-lg {{ $filterRiwayat === 'semua' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-500' }}">
                        Semua
                    </a>
                    <a href="{{ route('member.booking', ['riwayat' => 'hadir']) }}"
                       class="px-2.5 py-1 rounded-lg {{ $filterRiwayat === 'hadir' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-500' }}">
                        Hadir
                    </a>
                    <a href="{{ route('member.booking', ['riwayat' => 'bulan_ini']) }}"
                       class="px-2.5 py-1 rounded-lg {{ $filterRiwayat === 'bulan_ini' ? 'bg-white text-gray-900 shadow-xs' : 'text-gray-500' }}">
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
                                <p class="text-xs text-gray-500">
                                    {{ $riwayat->sesi->tanggal->translatedFormat('j M Y') }}
                                    · {{ substr($riwayat->sesi->jam_mulai, 0, 5) }}-{{ substr($riwayat->sesi->jam_selesai, 0, 5) }} WIB
                                </p>
                                <p class="text-xs text-gray-400 truncate">
                                    👤 {{ $riwayat->sesi->pelatih->nama }}
                                    @if($riwayat->status === 'hadir' && $riwayat->kehadiran)
                                        · Check-in {{ $riwayat->kehadiran->waktu_checkin->format('H.i') }} WIB ({{ strtoupper($riwayat->kehadiran->metode) }})
                                    @endif
                                </p>
                            </div>
                        </div>

                        <div class="text-right shrink-0">
                            @if($riwayat->status === 'hadir')
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-700">Hadir</span>
                                <p class="text-[11px] text-gray-500 mt-0.5">
                                    {{ $riwayat->langganan?->isUnlimited() ? 'Paket Unlimited' : '1 Kuota Terpakai' }}
                                </p>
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

{{-- Modal Pilih Sesi Tujuan Reschedule (FR-07) --}}
<div id="modalReschedule" class="fixed inset-0 bg-slate-900/50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-xl space-y-4">
        <div class="flex items-start justify-between gap-3">
            <div>
                <h3 class="text-lg font-bold text-gray-900">Pindah Jadwal (Reschedule)</h3>
                <p class="text-xs text-gray-500 mt-0.5">
                    Jadwal asal: <span id="rescheduleSesiAsal" class="font-semibold text-gray-700">-</span>
                </p>
            </div>
            <button type="button" onclick="tutupModalReschedule()" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>

        <div class="bg-blue-50 border border-blue-100 rounded-xl px-4 py-2.5 text-xs text-blue-700">
            ⓘ Reschedule maksimal <strong>1 kali</strong> per booking tanpa tambahan pemakaian kuota.
        </div>

        <form id="formReschedule" method="POST" action="" class="space-y-4">
            @csrf

            @if($sesiTujuanReschedule->isEmpty())
                <div class="bg-slate-50 border border-slate-200 rounded-xl p-6 text-center text-sm text-gray-500">
                    Belum ada jadwal sesi lain dengan slot kosong yang tersedia saat ini.
                </div>
            @else
                <div class="max-h-72 overflow-y-auto space-y-2 pr-1">
                    @foreach($sesiTujuanReschedule as $tujuan)
                        @php $slotKosong = max(0, $tujuan->kapasitas - $tujuan->terisi_count); @endphp
                        <label class="flex items-center justify-between gap-3 p-3.5 rounded-xl border border-gray-200 hover:border-red-300 cursor-pointer transition-colors">
                            <div class="flex items-center space-x-3 min-w-0">
                                <input type="radio" name="sesi_tujuan_id" value="{{ $tujuan->id }}" required
                                    class="text-red-600 focus:ring-red-500">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-gray-900 truncate">
                                        {{ $tujuan->tanggal->translatedFormat('D, j M Y') }} · {{ substr($tujuan->jam_mulai, 0, 5) }} - {{ substr($tujuan->jam_selesai, 0, 5) }} WIB
                                    </p>
                                    <p class="text-xs text-gray-500 truncate">
                                        {{ $tujuan->labelSesi() }} · {{ $tujuan->pelatih->nama }}
                                    </p>
                                </div>
                            </div>
                            <span class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-emerald-50 text-emerald-700 shrink-0">
                                Sisa {{ $slotKosong }} slot
                            </span>
                        </label>
                    @endforeach
                </div>
            @endif

            <div class="flex justify-end space-x-2 pt-2 border-t border-gray-100">
                <button type="button" onclick="tutupModalReschedule()"
                    class="px-4 py-2 rounded-xl border border-gray-200 text-sm font-medium text-gray-600 hover:bg-gray-50">
                    Tutup
                </button>
                @if($sesiTujuanReschedule->isNotEmpty())
                    <button type="submit"
                        class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white text-sm font-semibold transition-colors">
                        Konfirmasi Reschedule
                    </button>
                @endif
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function bukaModalReschedule(bookingId, labelAsal) {
        document.getElementById('formReschedule').action = `{{ url('/member/booking') }}/${bookingId}/reschedule`;
        document.getElementById('rescheduleSesiAsal').textContent = labelAsal;
        const modal = document.getElementById('modalReschedule');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function tutupModalReschedule() {
        const modal = document.getElementById('modalReschedule');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    // Countdown konfirmasi waitlist 30 menit
    function perbaruiCountdown() {
        document.querySelectorAll('.countdown-konfirmasi').forEach(el => {
            const deadline = new Date(el.dataset.deadline).getTime();
            const sisaDetik = Math.floor((deadline - Date.now()) / 1000);
            if (sisaDetik <= 0) {
                el.textContent = 'Waktu konfirmasi berakhir';
                el.classList.remove('text-amber-900');
                el.classList.add('text-red-700');
                return;
            }
            const menit = String(Math.floor(sisaDetik / 60)).padStart(2, '0');
            const detik = String(sisaDetik % 60).padStart(2, '0');
            el.textContent = `Konfirmasi dalam ${menit}:${detik}`;
        });
    }
    if (document.querySelectorAll('.countdown-konfirmasi').length > 0) {
        perbaruiCountdown();
        setInterval(perbaruiCountdown, 1000);
    }
</script>
@endpush
