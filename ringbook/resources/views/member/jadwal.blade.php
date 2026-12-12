{{-- Halaman Jadwal Kelas (member) — sesuai mockup jadwal kelas.png --}}
@extends('layouts.app')
@section('title', 'Jadwal Kelas')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-6">

    {{-- Header & Kartu Kuota Langganan --}}
    <div class="bg-white rounded-2xl border border-gray-200 p-6 sm:p-8 shadow-xs">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
            <div>
                <span class="text-xs font-bold text-red-600 uppercase tracking-wider">🥊 Pusat Sesi & Latihan</span>
                <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 mt-1">Jadwal Kelas</h1>
                <p class="text-gray-500 text-sm sm:text-base mt-1">
                    Pilih jadwal latihan tinju minggu ini dan amankan slotmu sebelum kuota habis.
                </p>
            </div>

            @if($langganan && $langganan->aktif())
                @php
                    $ditahan = $langganan->booking()->whereIn('status', ['terdaftar', 'menunggu_konfirmasi'])->count();
                @endphp
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 flex items-center space-x-4 shrink-0">
                    <div class="w-14 h-14 rounded-full border-4 border-red-600 bg-white flex flex-col items-center justify-center shrink-0">
                        @if($langganan->isUnlimited())
                            <span class="text-xl font-extrabold text-red-600 leading-none">∞</span>
                        @else
                            <span class="text-lg font-extrabold text-gray-900 leading-none">{{ $langganan->kuotaTersedia() }}</span>
                            <span class="text-[10px] text-gray-400 font-semibold">/ {{ $langganan->paket->jumlah_kunjungan }}</span>
                        @endif
                    </div>
                    <div>
                        <p class="font-bold text-gray-900 text-sm sm:text-base">
                            Paket Aktif: {{ $langganan->paket->nama }} <span class="text-red-600">✓</span>
                        </p>
                        <p class="text-xs text-gray-500 mt-0.5">
                            @if($langganan->isUnlimited())
                                Kuota Unlimited · berlaku hingga {{ $langganan->tanggal_berakhir->translatedFormat('j M Y') }}
                            @else
                                Sisa kuota {{ $langganan->sisa_kuota }} · {{ $ditahan }} ditahan · berlaku hingga {{ $langganan->tanggal_berakhir->translatedFormat('j M Y') }}
                            @endif
                        </p>
                    </div>
                </div>
            @else
                <div class="bg-amber-50 border border-amber-200 rounded-2xl p-4 text-sm text-amber-800 max-w-md">
                    <p class="font-semibold">⚠️ Belum ada langganan aktif</p>
                    <p class="text-xs mt-0.5">Hubungi admin gym untuk mengaktifkan paket langganan sebelum melakukan booking.</p>
                </div>
            @endif
        </div>
    </div>

    {{-- Banner Tawaran Waitlist saat kalah balapan slot terakhir --}}
    @if(session('tawarkan_waitlist'))
        @php $tawaran = session('tawarkan_waitlist'); @endphp
        <div class="bg-amber-50 border-2 border-amber-300 rounded-2xl p-5 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <p class="font-bold text-amber-900">Slot sesi {{ $tawaran['jam'] }} ({{ $tawaran['pelatih'] }}) baru saja penuh!</p>
                <p class="text-sm text-amber-800 mt-0.5">
                    Anda dapat masuk ke daftar tunggu pada <strong>posisi antrean #{{ $tawaran['nomor_antrean'] }}</strong>. Sistem akan mengirim email otomatis jika ada slot yang dibatalkan.
                </p>
            </div>
            <form method="POST" action="{{ route('member.sesi.waitlist', $tawaran['sesi_id']) }}" class="shrink-0">
                @csrf
                <button type="submit"
                    class="px-5 py-2.5 bg-amber-600 hover:bg-amber-700 text-white text-sm font-semibold rounded-xl transition-colors">
                    Masuk Waitlist (#{{ $tawaran['nomor_antrean'] }})
                </button>
            </form>
        </div>
    @endif

    {{-- Sesi Terdaftar Berikutnya (jika ada) --}}
    @if($sesiBerikutnya)
        <div class="space-y-3">
            <div class="flex items-center space-x-3">
                <h2 class="text-lg sm:text-xl font-bold text-gray-900">
                    Sesi Terdaftar Berikutnya ({{ $sesiBerikutnya->sesi->tanggal->translatedFormat('l, j M') }})
                </h2>
                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600">
                    1 Sesi Terkonfirmasi
                </span>
            </div>

            <div class="bg-white rounded-2xl border border-gray-200 p-5 flex flex-col md:flex-row md:items-center justify-between gap-4 shadow-xs">
                <div class="flex items-center space-x-6">
                    <div class="shrink-0">
                        <p class="text-xl font-extrabold text-gray-900 leading-tight">{{ substr($sesiBerikutnya->sesi->jam_mulai, 0, 5) }}</p>
                        <p class="text-xs text-gray-500">{{ substr($sesiBerikutnya->sesi->jam_selesai, 0, 5) }} WIB</p>
                        <p class="text-[10px] font-semibold text-gray-400 uppercase mt-1">60 Menit</p>
                    </div>
                    <div>
                        <p class="font-bold text-gray-900">{{ $sesiBerikutnya->sesi->labelSesi() }}</p>
                        <p class="text-sm text-gray-500">{{ $sesiBerikutnya->sesi->pelatih->nama }} · {{ $sesiBerikutnya->sesi->pelatih->spesialisasi }}</p>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center gap-4">
                    <div class="sm:text-right">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-700">
                            ✓ Terdaftar
                        </span>
                        <p class="text-xs text-gray-500 mt-1">Tiket <span class="font-mono font-semibold text-gray-700">{{ $sesiBerikutnya->kode_qr }}</span></p>
                    </div>
                    <a href="{{ route('member.booking') }}"
                        class="px-5 py-2.5 rounded-xl bg-slate-100 text-slate-500 text-sm font-semibold text-center hover:bg-slate-200 transition-colors">
                        Sudah dibooking
                    </a>
                </div>
            </div>
        </div>
    @endif

    {{-- Kalender Mingguan --}}
    <div class="bg-white rounded-2xl border border-gray-200 p-5 sm:p-6 shadow-xs space-y-4">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center space-x-2">
                <span class="text-red-600 text-lg">📅</span>
                <h2 class="text-lg font-bold text-gray-900">{{ $tanggalDipilih->translatedFormat('F Y') }}</h2>
            </div>
            <div class="flex items-center space-x-2 text-xs font-medium">
                <a href="{{ route('member.jadwal', ['tanggal' => $awalMinggu->copy()->subWeek()->toDateString()]) }}"
                   class="px-3 py-1.5 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50">
                    ← Pekan Sebelumnya
                </a>
                <a href="{{ route('member.jadwal', ['tanggal' => now()->toDateString()]) }}"
                   class="px-3 py-1.5 rounded-lg border border-gray-200 text-gray-700 hover:bg-gray-50 font-semibold">
                    Hari Ini
                </a>
                <a href="{{ route('member.jadwal', ['tanggal' => $awalMinggu->copy()->addWeek()->toDateString()]) }}"
                   class="px-3 py-1.5 rounded-lg border border-gray-200 text-gray-600 hover:bg-gray-50">
                    Pekan Berikutnya →
                </a>
            </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 md:grid-cols-7 gap-2.5">
            @foreach($hariMingguan as $hari)
                <a href="{{ route('member.jadwal', ['tanggal' => $hari['tanggal']]) }}"
                   class="relative rounded-xl border p-3 text-center transition-all {{ $hari['dipilih'] ? 'bg-slate-900 border-red-600 border-2 text-white shadow-sm' : 'bg-gray-50/70 border-gray-200 text-gray-800 hover:border-gray-300 hover:bg-white' }}">
                    @if($hari['hari_ini'])
                        <span class="absolute -top-2.5 left-1/2 -translate-x-1/2 px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-600 text-white uppercase tracking-wider whitespace-nowrap">
                            Hari Ini
                        </span>
                    @endif
                    <p class="text-[11px] font-bold uppercase {{ $hari['dipilih'] ? 'text-gray-300' : 'text-gray-400' }}">
                        {{ $hari['carbon']->translatedFormat('D') }}
                    </p>
                    <p class="text-xl font-extrabold mt-0.5">{{ $hari['carbon']->format('j') }}</p>
                    <p class="text-[11px] {{ $hari['dipilih'] ? 'text-gray-300' : 'text-gray-400' }}">
                        {{ $hari['carbon']->translatedFormat('M') }}
                    </p>
                    <div class="mt-2 flex items-center justify-center space-x-1 h-2">
                        @for($dot = 0; $dot < min(4, $hari['jumlah_sesi']); $dot++)
                            <span class="w-1.5 h-1.5 rounded-full {{ $dot === 0 && $hari['dipilih'] ? 'bg-red-500' : ($hari['dipilih'] ? 'bg-white' : 'bg-slate-400') }}"></span>
                        @endfor
                    </div>
                </a>
            @endforeach
        </div>
    </div>

    {{-- Daftar Sesi Harian --}}
    <div class="space-y-4">
        @php
            $masihAdaSlot = $daftarSesi->filter(fn ($s) => ($s->kapasitas - $s->terisi_count) > 0)->count();
        @endphp

        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div class="flex items-center space-x-3 flex-wrap gap-y-2">
                <h2 class="text-lg sm:text-xl font-bold text-gray-900">
                    Sesi {{ $tanggalDipilih->translatedFormat('l, j F') }}
                </h2>
                <span class="px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600">
                    {{ $daftarSesi->count() }} Sesi · {{ $masihAdaSlot }} Masih Ada Slot
                </span>
            </div>
            <p class="text-xs text-gray-500">
                ⓘ Batas pembatalan 3 jam sebelum kelas
            </p>
        </div>

        <div class="space-y-3">
            @forelse($daftarSesi as $sesi)
                @php
                    $slotTersisa = max(0, $sesi->kapasitas - $sesi->terisi_count);
                    $penuh = $slotTersisa <= 0;
                    $persenTerisi = $sesi->kapasitas > 0 ? min(100, round(($sesi->terisi_count / $sesi->kapasitas) * 100)) : 100;
                    $bookingSaya = $bookingUserDiTanggal->get($sesi->id);
                    $sudahLewat = $sesi->waktuMulai()->lte(now());
                @endphp

                <div class="bg-white rounded-2xl border border-gray-200 p-5 flex flex-col md:flex-row md:items-center justify-between gap-5 shadow-xs hover:border-gray-300 transition-colors">
                    {{-- Jam & Info Kelas --}}
                    <div class="flex items-center space-x-6 flex-1 min-w-0">
                        <div class="shrink-0 w-20">
                            <p class="text-xl font-extrabold text-gray-900 leading-tight">{{ substr($sesi->jam_mulai, 0, 5) }}</p>
                            <p class="text-xs text-gray-500">{{ substr($sesi->jam_selesai, 0, 5) }} WIB</p>
                            <p class="text-[10px] font-semibold text-gray-400 uppercase mt-1">60 Menit</p>
                        </div>

                        <div class="min-w-0">
                            <p class="font-bold text-gray-900 text-base truncate">{{ $sesi->labelSesi() }}</p>
                            <p class="text-sm text-gray-500 mt-0.5">{{ $sesi->pelatih->nama }} · {{ $sesi->pelatih->spesialisasi }}</p>
                        </div>
                    </div>

                    {{-- Indikator Kapasitas & Tombol Aksi --}}
                    <div class="flex flex-col sm:flex-row sm:items-center gap-4 sm:gap-6 shrink-0">
                        <div class="w-full sm:w-48">
                            @if($penuh)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-slate-100 text-slate-600">
                                    🔒 Penuh
                                </span>
                                <p class="text-xs text-gray-500 mt-1">
                                    Penuh ({{ $sesi->kapasitas }}/{{ $sesi->kapasitas }})
                                    @if($sesi->waitlist_count > 0)
                                        · {{ $sesi->waitlist_count }} orang menunggu
                                    @endif
                                </p>
                                <div class="w-full h-1.5 bg-slate-200 rounded-full mt-1.5 overflow-hidden">
                                    <div class="h-full bg-slate-400 rounded-full w-full"></div>
                                </div>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-xs font-semibold bg-emerald-50 text-emerald-700">
                                    ● Tersedia
                                </span>
                                <p class="text-xs text-gray-600 mt-1">Sisa {{ $slotTersisa }} dari {{ $sesi->kapasitas }} slot</p>
                                <div class="w-full h-1.5 bg-gray-100 rounded-full mt-1.5 overflow-hidden">
                                    <div class="h-full bg-emerald-500 rounded-full" style="width: {{ max(10, $persenTerisi) }}%"></div>
                                </div>
                            @endif
                        </div>

                        <div class="w-full sm:w-40">
                            @if($bookingSaya)
                                @if(in_array($bookingSaya->status, ['terdaftar', 'hadir']))
                                    <button type="button" disabled
                                        class="w-full py-2.5 px-4 rounded-xl bg-slate-100 text-slate-500 text-sm font-semibold cursor-not-allowed">
                                        Sudah dibooking
                                    </button>
                                @elseif($bookingSaya->status === 'waitlist')
                                    <button type="button" disabled
                                        class="w-full py-2.5 px-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-700 text-sm font-semibold cursor-not-allowed">
                                        Waitlist #{{ $bookingSaya->nomor_antrean }}
                                    </button>
                                @elseif($bookingSaya->status === 'menunggu_konfirmasi')
                                    <a href="{{ route('member.booking') }}"
                                       class="block w-full py-2.5 px-4 rounded-xl bg-amber-600 text-white text-sm font-semibold text-center hover:bg-amber-700">
                                        Konfirmasi Slot
                                    </a>
                                @endif
                            @elseif($sudahLewat)
                                <button type="button" disabled
                                    class="w-full py-2.5 px-4 rounded-xl bg-gray-100 text-gray-400 text-sm font-semibold cursor-not-allowed">
                                    Sudah Dimulai
                                </button>
                            @elseif(!$langganan || !$langganan->aktif())
                                <button type="button" disabled title="Langganan belum aktif"
                                    class="w-full py-2.5 px-4 rounded-xl bg-gray-100 text-gray-400 text-sm font-semibold cursor-not-allowed">
                                    Perlu Langganan
                                </button>
                            @elseif(!$langganan->isUnlimited() && $langganan->kuotaTersedia() <= 0)
                                <button type="button" disabled title="Kuota tersedia habis"
                                    class="w-full py-2.5 px-4 rounded-xl bg-gray-100 text-gray-400 text-sm font-semibold cursor-not-allowed">
                                    Kuota Habis
                                </button>
                            @elseif($penuh)
                                <form method="POST" action="{{ route('member.sesi.waitlist', $sesi) }}">
                                    @csrf
                                    <button type="submit"
                                        class="w-full py-2.5 px-4 rounded-xl border border-gray-300 bg-white text-gray-800 hover:bg-gray-50 text-sm font-semibold transition-colors">
                                        Masuk Waitlist
                                    </button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('member.sesi.reservasi', $sesi) }}">
                                    @csrf
                                    <button type="submit"
                                        class="w-full py-2.5 px-4 rounded-xl bg-red-600 hover:bg-red-700 text-white text-sm font-semibold transition-colors shadow-xs">
                                        Booking
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                </div>
            @empty
                <div class="bg-white rounded-2xl border border-gray-200 p-10 text-center text-gray-400">
                    <p class="text-base font-medium">Tidak ada jadwal kelas pada tanggal ini.</p>
                    <p class="text-xs mt-1">Pilih tanggal lain pada kalender mingguan di atas.</p>
                </div>
            @endforelse
        </div>
    </div>

    {{-- Catatan aturan gym --}}
    <div class="bg-white rounded-xl border border-gray-200 px-5 py-3.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs text-gray-500">
        <p>🥊 Harap hadir minimal 10 menit sebelum sesi dimulai dan gunakan handwrap.</p>
        <a href="{{ route('member.booking') }}" class="text-red-600 font-semibold hover:underline">Lihat Booking Saya →</a>
    </div>
</div>
@endsection
