{{-- Halaman Check-In Kehadiran (pelatih) — sesuai mockup pelatih panel.png --}}
@extends('layouts.app')
@section('title', 'Check-In Kehadiran')

@section('content')
<div class="max-w-7xl mx-auto px-4 sm:px-6 py-8 space-y-6">

    @if($daftarSesi->isEmpty() || !$sesiTerpilih)
        <div class="bg-white rounded-2xl border border-gray-200 p-12 text-center shadow-xs">
            <p class="text-4xl mb-3">🥊</p>
            <h1 class="text-2xl font-bold text-gray-900">Belum Ada Sesi Kelas</h1>
            <p class="text-gray-500 mt-1 text-sm">Admin belum menjadwalkan sesi yang Anda ampu saat ini.</p>
        </div>
    @else
        {{-- Header Sesi & Ringkasan Tingkat Kehadiran --}}
        <div class="bg-white rounded-2xl border border-gray-200 p-6 shadow-xs">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-6">
                <div class="space-y-3 flex-1">
                    @php
                        $sedangBerlangsung = $sesiTerpilih->tanggal->isToday()
                            && now()->between($sesiTerpilih->waktuMulai()->subMinutes(30), $sesiTerpilih->waktuSelesai());
                    @endphp
                    <div class="flex items-center space-x-2">
                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold {{ $sedangBerlangsung ? 'bg-red-50 text-red-600' : 'bg-blue-50 text-blue-600' }}">
                            ● {{ $sedangBerlangsung ? 'SESI BERLANGSUNG' : ($sesiTerpilih->tanggal->isToday() ? 'SESI HARI INI' : 'JADWAL SESI') }}
                        </span>
                    </div>

                    <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">
                        {{ $sesiTerpilih->labelSesi() }}
                    </h1>

                    <div class="flex flex-col sm:flex-row sm:items-center gap-3">
                        <form method="GET" action="{{ route('pelatih.sesi') }}" class="shrink-0">
                            <select name="sesi_id" onchange="this.form.submit()"
                                class="px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-medium text-gray-800 focus:ring-2 focus:ring-red-500 outline-none">
                                @foreach($daftarSesi as $sesiOpt)
                                    <option value="{{ $sesiOpt->id }}" {{ $sesiOpt->id === $sesiTerpilih->id ? 'selected' : '' }}>
                                        {{ $sesiOpt->tanggal->translatedFormat('j M Y') }} ({{ substr($sesiOpt->jam_mulai, 0, 5) }} - {{ substr($sesiOpt->jam_selesai, 0, 5) }} WIB) · {{ $sesiOpt->peserta_count }} Member
                                    </option>
                                @endforeach
                            </select>
                        </form>

                        <p class="text-xs sm:text-sm text-gray-500">
                            {{ $sesiTerpilih->tanggal->translatedFormat('l, j M Y') }}
                            · {{ substr($sesiTerpilih->jam_mulai, 0, 5) }}-{{ substr($sesiTerpilih->jam_selesai, 0, 5) }} WIB
                            · {{ auth()->user()->nama }}
                            · <span id="headerTotalTerdaftar">{{ $statistik['total'] }}</span> terdaftar
                            · <strong class="text-gray-800" id="headerJumlahHadir">{{ $statistik['hadir'] }} hadir</strong>
                        </p>
                    </div>
                </div>

                {{-- Lingkaran Tingkat Kehadiran --}}
                <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 flex items-center space-x-4 shrink-0">
                    @php
                        $radius = 24;
                        $keliling = 2 * pi() * $radius;
                        $offset = $keliling * (1 - ($statistik['persen'] / 100));
                    @endphp
                    <div class="relative w-16 h-16 flex items-center justify-center shrink-0">
                        <svg class="w-16 h-16 -rotate-90" viewBox="0 0 60 60">
                            <circle cx="30" cy="30" r="{{ $radius }}" stroke="#e2e8f0" stroke-width="5" fill="none" />
                            <circle id="circlePersen" cx="30" cy="30" r="{{ $radius }}" stroke="#dc2626" stroke-width="5"
                                fill="none" stroke-linecap="round"
                                stroke-dasharray="{{ $keliling }}" stroke-dashoffset="{{ $offset }}" />
                        </svg>
                        <span id="teksPersen" class="absolute text-sm font-extrabold text-gray-900">{{ $statistik['persen'] }}%</span>
                    </div>
                    <div>
                        <p class="text-[11px] font-bold text-gray-400 uppercase tracking-wider">Tingkat Kehadiran</p>
                        <p class="text-lg font-extrabold text-gray-900" id="teksRasioHadir">
                            {{ $statistik['hadir'] }} / {{ $statistik['total'] }} Hadir
                        </p>
                        <p class="text-xs text-gray-500" id="teksSubPersen">
                            {{ $statistik['persen'] }}% dari {{ $statistik['total'] }} terdaftar
                        </p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Konten 2 Kolom: Scanner QR (Kiri) & Daftar Peserta (Kanan) --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

            {{-- Kolom Kiri: Pemindai QR Code --}}
            <div class="lg:col-span-5 space-y-4">
                <div class="bg-white rounded-2xl border border-gray-200 p-5 shadow-xs space-y-4">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center space-x-2">
                            <span class="text-red-600 text-lg">📷</span>
                            <h2 class="text-base font-bold text-gray-900">Pemindai QR Code</h2>
                        </div>
                        <span id="badgeKamera" class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-600">
                            ○ Kamera Siaga
                        </span>
                    </div>

                    {{-- Viewport Kamera Browser --}}
                    <div class="relative bg-slate-900 rounded-2xl overflow-hidden aspect-square flex items-center justify-center">
                        <video id="qrVideo" autoplay playsinline muted class="w-full h-full object-cover"></video>
                        <canvas id="qrCanvas" class="hidden"></canvas>

                        {{-- Reticle Overlay (seperti mockup) --}}
                        <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center p-8">
                            <div class="w-48 h-48 relative">
                                <span class="absolute top-0 left-0 w-7 h-7 border-t-4 border-l-4 border-emerald-400 rounded-tl-lg"></span>
                                <span class="absolute top-0 right-0 w-7 h-7 border-t-4 border-r-4 border-emerald-400 rounded-tr-lg"></span>
                                <span class="absolute bottom-0 left-0 w-7 h-7 border-b-4 border-l-4 border-emerald-400 rounded-bl-lg"></span>
                                <span class="absolute bottom-0 right-0 w-7 h-7 border-b-4 border-r-4 border-emerald-400 rounded-br-lg"></span>
                            </div>
                        </div>

                        <div id="kameraStatusOverlay" class="absolute inset-0 bg-slate-900/80 flex flex-col items-center justify-center p-6 text-center text-white">
                            <p class="text-sm font-medium text-slate-200 mb-3" id="kameraPesanOverlay">Klik tombol di bawah untuk mengaktifkan kamera pemindai QR</p>
                            <button type="button" onclick="mulaiKamera()"
                                class="px-4 py-2 bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold rounded-xl transition-colors">
                                📷 Aktifkan Kamera
                            </button>
                        </div>

                        <div class="pointer-events-none absolute bottom-3 left-1/2 -translate-x-1/2 px-3.5 py-1.5 rounded-full bg-slate-900/80 text-white text-xs whitespace-nowrap">
                            Arahkan kamera ke QR code member
                        </div>
                    </div>

                    {{-- Kontrol Kamera --}}
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="gantiKamera()"
                            class="flex-1 py-2.5 px-3 bg-slate-50 hover:bg-slate-100 border border-slate-200 rounded-xl text-xs font-semibold text-gray-700 transition-colors">
                            🔄 Ganti Kamera (Depan/Belakang)
                        </button>
                        <button type="button" id="btnToggleKamera" onclick="toggleKamera()"
                            class="py-2.5 px-3.5 bg-slate-900 hover:bg-slate-800 text-white rounded-xl text-xs font-semibold transition-colors">
                            Mulai
                        </button>
                    </div>

                    {{-- Input Kode QR Alternatif (untuk demo tanpa kamera / scanner USB) --}}
                    <form method="POST" action="{{ route('pelatih.checkin.qr') }}" class="pt-3 border-t border-gray-100">
                        @csrf
                        <input type="hidden" name="sesi_id" value="{{ $sesiTerpilih->id }}">
                        <label for="inputKodeQr" class="block text-xs font-semibold text-gray-600 mb-1.5">
                            Input / Tempel Kode QR Manual
                        </label>
                        <div class="flex gap-2">
                            <input type="text" id="inputKodeQr" name="kode_qr" placeholder="Contoh: RB-XXXXX-XXX" required
                                class="flex-1 px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm font-mono uppercase focus:ring-2 focus:ring-red-500 outline-none">
                            <button type="submit"
                                class="px-4 py-2 bg-red-600 hover:bg-red-700 text-white text-xs font-semibold rounded-xl transition-colors shrink-0">
                                Check-In
                            </button>
                        </div>
                    </form>
                </div>

                {{-- Kotak Hasil Scan Sukses --}}
                @php $scanSukses = session('scan_sukses'); @endphp
                <div id="boxScanSukses" class="bg-emerald-50 border border-emerald-200 rounded-2xl p-4 {{ $scanSukses ? '' : 'hidden' }}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-start space-x-3">
                            <span class="w-8 h-8 rounded-full bg-emerald-500 text-white flex items-center justify-center text-sm font-bold shrink-0">✓</span>
                            <div>
                                <p class="font-bold text-emerald-900 text-sm">Check-in Berhasil!</p>
                                <p class="font-semibold text-emerald-800 text-sm mt-0.5" id="suksesNama">
                                    {{ $scanSukses ? $scanSukses['nama'] . ' (' . $scanSukses['kode_qr'] . ')' : '' }}
                                </p>
                                <p class="text-xs text-emerald-700 mt-0.5" id="suksesDetail">
                                    {{ $scanSukses ? "Paket {$scanSukses['paket']} · Sisa Kuota: {$scanSukses['sisa_kuota']} · Waktu: {$scanSukses['waktu']}" : '' }}
                                </p>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-700 shrink-0">BARU SAJA</span>
                    </div>
                </div>

                {{-- Kotak Hasil Scan Gagal --}}
                @php $scanGagal = session('scan_gagal'); @endphp
                <div id="boxScanGagal" class="bg-red-50 border border-red-200 rounded-2xl p-4 {{ $scanGagal ? '' : 'hidden' }}">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-start space-x-3">
                            <span class="w-8 h-8 rounded-full bg-red-600 text-white flex items-center justify-center text-sm font-bold shrink-0">!</span>
                            <div>
                                <p class="font-bold text-red-900 text-sm">Pemindaian Gagal</p>
                                <p class="text-xs text-red-700 mt-0.5" id="gagalPesan">{{ $scanGagal ?? '' }}</p>
                            </div>
                        </div>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-700 shrink-0">PERINGATAN</span>
                    </div>
                </div>
            </div>

            {{-- Kolom Kanan: Daftar Peserta Sesi --}}
            <div class="lg:col-span-7 bg-white rounded-2xl border border-gray-200 shadow-xs overflow-hidden">
                <div class="p-5 sm:p-6 border-b border-gray-100 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <div class="flex items-center space-x-2">
                            <h2 class="text-base sm:text-lg font-bold text-gray-900">Daftar Peserta Sesi</h2>
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-slate-100 text-slate-600">
                                Total {{ $daftarPeserta->count() }} Member
                            </span>
                        </div>
                        <p class="text-xs text-gray-500 mt-0.5">Konfirmasi kehadiran manual jika pemindaian QR gagal</p>
                    </div>

                    <div class="relative w-full sm:w-56">
                        <span class="absolute inset-y-0 left-3 flex items-center text-gray-400 text-xs">🔍</span>
                        <input type="text" id="cariPeserta" oninput="filterPeserta()" placeholder="Cari nama member..."
                            class="w-full pl-8 pr-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-red-500 outline-none">
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="border-b border-gray-100 bg-slate-50/70 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                                <th class="px-5 py-3">Nama Member</th>
                                <th class="px-5 py-3">Status & Waktu</th>
                                <th class="px-5 py-3 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody id="tabelPesertaBody" class="divide-y divide-gray-100 text-sm">
                            @forelse($daftarPeserta as $peserta)
                                @php
                                    $inisial = collect(explode(' ', $peserta->user->nama))
                                        ->map(fn ($k) => strtoupper(substr($k, 0, 1)))
                                        ->take(2)->implode('');
                                    $isHariIni = $sesiTerpilih->tanggal->isToday();
                                @endphp
                                <tr class="peserta-row hover:bg-slate-50/70"
                                    data-booking-id="{{ $peserta->id }}"
                                    data-nama="{{ strtolower($peserta->user->nama) }}">
                                    <td class="px-5 py-4">
                                        <div class="flex items-center space-x-3">
                                            <div class="w-9 h-9 rounded-full bg-slate-100 text-slate-600 font-bold text-xs flex items-center justify-center shrink-0">
                                                {{ $inisial }}
                                            </div>
                                            <div>
                                                <p class="font-semibold text-gray-900">{{ $peserta->user->nama }}</p>
                                                <p class="text-xs text-gray-400">
                                                    {{ $peserta->langganan->paket->nama }} · {{ $peserta->kode_qr }}
                                                </p>
                                            </div>
                                        </div>
                                    </td>

                                    <td class="px-5 py-4 status-cell">
                                        @if($peserta->status === 'hadir')
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700">
                                                ✓ Hadir
                                            </span>
                                            @if($peserta->kehadiran)
                                                <p class="text-xs text-gray-400 mt-0.5">
                                                    {{ $peserta->kehadiran->waktu_checkin->format('H.i') }} WIB ({{ strtoupper($peserta->kehadiran->metode) }})
                                                </p>
                                            @endif
                                        @elseif($peserta->status === 'no_show')
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-red-50 text-red-600">
                                                ✕ No-show
                                            </span>
                                        @else
                                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-blue-50 text-blue-700">
                                                Terdaftar
                                            </span>
                                        @endif
                                    </td>

                                    <td class="px-5 py-4 text-right aksi-cell">
                                        @if($peserta->status === 'terdaftar')
                                            @if($isHariIni)
                                                <form method="POST" action="{{ route('pelatih.booking.hadir', $peserta) }}" class="inline">
                                                    @csrf
                                                    <button type="submit"
                                                        class="px-3.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-semibold transition-colors shadow-xs">
                                                        ✓ Hadir
                                                    </button>
                                                </form>
                                            @else
                                                <button type="button" disabled title="Check-in hanya dapat dilakukan pada hari sesi"
                                                    class="px-3.5 py-1.5 rounded-xl bg-gray-100 text-gray-400 text-xs font-semibold cursor-not-allowed">
                                                    ✓ Hadir
                                                </button>
                                            @endif
                                        @else
                                            <span class="text-gray-300">—</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="px-6 py-10 text-center text-gray-400">
                                        Belum ada peserta terdaftar pada sesi ini.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="px-6 py-3.5 bg-slate-50 border-t border-gray-100 text-xs text-gray-400">
                    🛡️ Data kehadiran otomatis sinkron dengan kuota membership
                </div>
            </div>
        </div>
    @endif
</div>
@endsection

@push('scripts')
{{-- Fallback jsQR CDN untuk browser tanpa native BarcodeDetector (misal Firefox) --}}
<script src="https://cdn.jsdelivr.net/npm/jsqr@1.4.0/dist/jsQR.min.js"></script>
<script>
    const sesiIdAktif = @json($sesiTerpilih?->id);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const kelilingLingkaran = {{ 2 * pi() * 24 }};

    let mediaStream = null;
    let kameraBerjalan = false;
    let facingMode = 'environment';
    let timerScan = null;
    let kodeTerakhir = '';
    let waktuScanTerakhir = 0;
    let sedangMemproses = false;

    function filterPeserta() {
        const keyword = (document.getElementById('cariPeserta')?.value || '').trim().toLowerCase();
        document.querySelectorAll('.peserta-row').forEach(row => {
            const nama = row.dataset.nama || '';
            row.classList.toggle('hidden', keyword !== '' && !nama.includes(keyword));
        });
    }

    async function mulaiKamera() {
        const video = document.getElementById('qrVideo');
        const overlay = document.getElementById('kameraStatusOverlay');
        const badge = document.getElementById('badgeKamera');
        const btnToggle = document.getElementById('btnToggleKamera');

        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            document.getElementById('kameraPesanOverlay').textContent =
                'Browser tidak mendukung akses kamera. Gunakan input kode QR manual atau tombol Hadir.';
            return;
        }

        hentikanKamera();

        try {
            mediaStream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: facingMode }
            });
            video.srcObject = mediaStream;
            await video.play();

            kameraBerjalan = true;
            overlay.classList.add('hidden');
            badge.textContent = '● Kamera Aktif';
            badge.className = 'px-2.5 py-1 rounded-full text-[11px] font-semibold bg-red-50 text-red-600';
            btnToggle.textContent = 'Jeda';

            mulaiLoopDeteksi();
        } catch (err) {
            document.getElementById('kameraPesanOverlay').textContent =
                'Izin kamera ditolak atau kamera tidak tersedia. Gunakan input QR manual atau tombol Hadir.';
            overlay.classList.remove('hidden');
        }
    }

    function hentikanKamera() {
        kameraBerjalan = false;
        if (timerScan) {
            clearInterval(timerScan);
            timerScan = null;
        }
        if (mediaStream) {
            mediaStream.getTracks().forEach(t => t.stop());
            mediaStream = null;
        }
        const badge = document.getElementById('badgeKamera');
        const btnToggle = document.getElementById('btnToggleKamera');
        const overlay = document.getElementById('kameraStatusOverlay');
        if (badge) {
            badge.textContent = '○ Kamera Siaga';
            badge.className = 'px-2.5 py-1 rounded-full text-[11px] font-semibold bg-slate-100 text-slate-600';
        }
        if (btnToggle) btnToggle.textContent = 'Mulai';
        if (overlay) overlay.classList.remove('hidden');
    }

    function toggleKamera() {
        if (kameraBerjalan) {
            hentikanKamera();
        } else {
            mulaiKamera();
        }
    }

    function gantiKamera() {
        facingMode = facingMode === 'environment' ? 'user' : 'environment';
        if (kameraBerjalan) {
            mulaiKamera();
        }
    }

    function mulaiLoopDeteksi() {
        const video = document.getElementById('qrVideo');
        const canvas = document.getElementById('qrCanvas');
        const ctx = canvas.getContext('2d', { willReadFrequently: true });
        const detector = ('BarcodeDetector' in window)
            ? new BarcodeDetector({ formats: ['qr_code'] })
            : null;

        timerScan = setInterval(async () => {
            if (!kameraBerjalan || sedangMemproses || video.readyState < 2) return;

            let hasilKode = null;

            if (detector) {
                try {
                    const barcodes = await detector.detect(video);
                    if (barcodes.length > 0) {
                        hasilKode = barcodes[0].rawValue;
                    }
                } catch (_) {}
            } else if (typeof window.jsQR === 'function') {
                canvas.width = video.videoWidth;
                canvas.height = video.videoHeight;
                ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
                const imgData = ctx.getImageData(0, 0, canvas.width, canvas.height);
                const code = window.jsQR(imgData.data, imgData.width, imgData.height);
                if (code && code.data) {
                    hasilKode = code.data;
                }
            }

            if (hasilKode) {
                const sekarang = Date.now();
                if (hasilKode === kodeTerakhir && (sekarang - waktuScanTerakhir) < 2500) {
                    return;
                }
                kodeTerakhir = hasilKode;
                waktuScanTerakhir = sekarang;
                kirimScanQr(hasilKode);
            }
        }, 350);
    }

    async function kirimScanQr(kodeQr) {
        sedangMemproses = true;
        try {
            const res = await fetch(@json(route('pelatih.checkin.qr')), {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify({
                    kode_qr: kodeQr,
                    sesi_id: sesiIdAktif,
                }),
            });

            const data = await res.json();
            if (res.ok && data.berhasil) {
                tampilkanSukses(data.member);
                perbaruiBarisPeserta(data.booking_id, data.member.waktu);
                perbaruiStatistik(data.statistik);
            } else {
                tampilkanGagal(data.pesan || 'QR tidak valid.');
            }
        } catch (err) {
            tampilkanGagal('Gagal menghubungi server untuk verifikasi QR.');
        } finally {
            sedangMemproses = false;
        }
    }

    function tampilkanSukses(member) {
        document.getElementById('boxScanGagal').classList.add('hidden');
        document.getElementById('suksesNama').textContent = `${member.nama} (${member.kode_qr})`;
        document.getElementById('suksesDetail').textContent =
            `Paket ${member.paket} · Sisa Kuota: ${member.sisa_kuota} · Waktu: ${member.waktu}`;
        document.getElementById('boxScanSukses').classList.remove('hidden');
    }

    function tampilkanGagal(pesan) {
        document.getElementById('boxScanSukses').classList.add('hidden');
        document.getElementById('gagalPesan').textContent = pesan;
        document.getElementById('boxScanGagal').classList.remove('hidden');
    }

    function perbaruiBarisPeserta(bookingId, waktu) {
        const row = document.querySelector(`.peserta-row[data-booking-id="${bookingId}"]`);
        if (!row) return;
        row.querySelector('.status-cell').innerHTML = `
            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-50 text-emerald-700">✓ Hadir</span>
            <p class="text-xs text-gray-400 mt-0.5">${waktu} (QR)</p>
        `;
        row.querySelector('.aksi-cell').innerHTML = `<span class="text-gray-300">—</span>`;
    }

    function perbaruiStatistik(stat) {
        if (!stat) return;
        document.getElementById('teksPersen').textContent = `${stat.persen}%`;
        document.getElementById('teksRasioHadir').textContent = `${stat.hadir} / ${stat.total} Hadir`;
        document.getElementById('teksSubPersen').textContent = `${stat.persen}% dari ${stat.total} terdaftar`;
        document.getElementById('headerJumlahHadir').textContent = `${stat.hadir} hadir`;
        const circle = document.getElementById('circlePersen');
        if (circle) {
            circle.setAttribute('stroke-dashoffset', kelilingLingkaran * (1 - (stat.persen / 100)));
        }
    }
</script>
@endpush
