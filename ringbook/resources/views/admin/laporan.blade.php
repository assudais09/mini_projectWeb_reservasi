{{-- Halaman Laporan Admin (FR-14): kehadiran, keterisian per periode, dan langganan berakhir ≤ 7 hari --}}
@extends('layouts.admin')
@section('title', 'Laporan')

@section('content')
<div class="max-w-6xl mx-auto space-y-6">
    {{-- Header & Tombol Cetak --}}
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <p class="text-xs text-slate-400 mb-1">
                Admin <span class="mx-1">›</span> Analitik <span class="mx-1">›</span>
                <span class="text-red-600 font-medium">Laporan</span>
            </p>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">Laporan Kehadiran & Keterisian</h1>
            <p class="text-sm text-slate-500 mt-1">
                Periode: <strong class="text-slate-700">{{ $tanggalMulai->translatedFormat('j M Y') }}</strong>
                – <strong class="text-slate-700">{{ $tanggalSelesai->translatedFormat('j M Y') }}</strong>
            </p>
        </div>

        <button type="button" onclick="window.print()"
            class="print:hidden inline-flex items-center justify-center px-4 py-2.5 bg-white border border-slate-200 rounded-xl text-sm font-semibold text-slate-700 hover:bg-slate-50 shadow-xs shrink-0">
            🖨️ Cetak Laporan
        </button>
    </div>

    {{-- Filter Periode --}}
    <div class="print:hidden bg-white border border-slate-200 rounded-2xl p-5 shadow-xs space-y-4">
        <form method="GET" action="{{ route('admin.laporan') }}" class="flex flex-col md:flex-row md:items-end gap-3">
            <div class="flex-1 min-w-0">
                <label for="tanggal_mulai" class="block text-xs font-semibold text-slate-600 mb-1">Dari Tanggal</label>
                <input type="date" id="tanggal_mulai" name="tanggal_mulai"
                    value="{{ $tanggalMulai->toDateString() }}"
                    class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-red-500 outline-none">
            </div>

            <div class="flex-1 min-w-0">
                <label for="tanggal_selesai" class="block text-xs font-semibold text-slate-600 mb-1">Sampai Tanggal</label>
                <input type="date" id="tanggal_selesai" name="tanggal_selesai"
                    value="{{ $tanggalSelesai->toDateString() }}"
                    class="w-full px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-red-500 outline-none">
            </div>

            <button type="submit"
                class="px-5 py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-colors shrink-0">
                Tampilkan
            </button>
        </form>

        <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="text-slate-400 font-medium">Preset cepat:</span>
            <a href="{{ route('admin.laporan', ['tanggal_mulai' => now()->toDateString(), 'tanggal_selesai' => now()->toDateString()]) }}"
               class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium">Hari Ini</a>
            <a href="{{ route('admin.laporan', ['tanggal_mulai' => now()->subDays(6)->toDateString(), 'tanggal_selesai' => now()->toDateString()]) }}"
               class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium">7 Hari Terakhir</a>
            <a href="{{ route('admin.laporan', ['tanggal_mulai' => now()->startOfMonth()->toDateString(), 'tanggal_selesai' => now()->endOfMonth()->toDateString()]) }}"
               class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium">Bulan Ini</a>
            <a href="{{ route('admin.laporan', ['tanggal_mulai' => now()->subMonth()->startOfMonth()->toDateString(), 'tanggal_selesai' => now()->subMonth()->endOfMonth()->toDateString()]) }}"
               class="px-3 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 font-medium">Bulan Lalu</a>
        </div>
    </div>

    {{-- 4 Kartu Ringkasan KPI --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Total Sesi Aktif</p>
            <p class="text-3xl font-extrabold text-slate-900 mt-1">{{ $ringkasan['total_sesi'] }}</p>
            <p class="text-xs text-slate-500 mt-1">
                @if($ringkasan['sesi_dibatalkan'] > 0)
                    {{ $ringkasan['sesi_dibatalkan'] }} sesi dibatalkan
                @else
                    Tidak ada sesi dibatalkan
                @endif
            </p>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Tingkat Keterisian</p>
            <p class="text-3xl font-extrabold text-slate-900 mt-1">{{ number_format($ringkasan['persen_keterisian'], 1, ',', '.') }}%</p>
            <div class="w-full h-1.5 bg-slate-100 rounded-full mt-2 overflow-hidden">
                <div class="h-full bg-red-600 rounded-full" style="width: {{ min(100, $ringkasan['persen_keterisian']) }}%"></div>
            </div>
            <p class="text-xs text-slate-500 mt-1.5">{{ $ringkasan['total_terisi'] }} dari {{ $ringkasan['total_kapasitas'] }} kapasitas</p>
        </div>

        <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs">
            <p class="text-[11px] font-bold text-slate-400 uppercase tracking-wider">Tingkat Kehadiran</p>
            <p class="text-3xl font-extrabold text-emerald-600 mt-1">{{ number_format($ringkasan['persen_kehadiran'], 1, ',', '.') }}%</p>
            <p class="text-xs text-slate-500 mt-1">
                {{ $ringkasan['total_hadir'] }} hadir ({{ $ringkasan['total_hadir_qr'] }} QR · {{ $ringkasan['total_hadir_manual'] }} manual)
            </p>
            <p class="text-[11px] text-slate-400 mt-0.5">
                {{ $ringkasan['total_no_show'] }} no-show · {{ $ringkasan['total_terdaftar'] }} terdaftar · {{ $ringkasan['total_batal'] }} batal
            </p>
        </div>

        <div class="bg-white border border-amber-200 rounded-2xl p-5 shadow-xs">
            <p class="text-[11px] font-bold text-amber-600 uppercase tracking-wider">Berakhir ≤ 7 Hari</p>
            <p class="text-3xl font-extrabold text-amber-600 mt-1">{{ $langgananSegeraBerakhir->count() }}</p>
            <p class="text-xs text-slate-500 mt-1">Langganan aktif segera berakhir</p>
            <a href="#segera-berakhir" class="print:hidden inline-block text-xs font-semibold text-amber-700 hover:underline mt-1">
                Lihat daftar ↓
            </a>
        </div>
    </div>

    {{-- Tabel Detail Laporan per Sesi --}}
    <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">Rincian Kehadiran & Keterisian per Sesi</h2>
                <p class="text-xs text-slate-500">Hanya mencakup sesi berstatus aktif pada rentang tanggal terpilih</p>
            </div>
            <span class="text-xs font-semibold text-slate-500 bg-slate-100 px-2.5 py-1 rounded-full self-start sm:self-auto">
                {{ $laporanSesi->count() }} Sesi
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                        <th class="px-5 py-3">Tanggal & Jam</th>
                        <th class="px-5 py-3">Pelatih</th>
                        <th class="px-5 py-3">Keterisian</th>
                        <th class="px-5 py-3 text-center">Hadir</th>
                        <th class="px-5 py-3 text-center">No-show</th>
                        <th class="px-5 py-3 text-center">Terdaftar</th>
                        <th class="px-5 py-3 text-center">Batal</th>
                        <th class="px-5 py-3 text-right">Kehadiran</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-sm">
                    @forelse($laporanSesi as $row)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <p class="font-semibold text-slate-900">{{ $row['sesi']->tanggal->translatedFormat('D, j M Y') }}</p>
                                <p class="text-xs text-slate-500">
                                    {{ substr($row['sesi']->jam_mulai, 0, 5) }} - {{ substr($row['sesi']->jam_selesai, 0, 5) }} WIB
                                </p>
                            </td>
                            <td class="px-5 py-3.5">
                                <p class="font-medium text-slate-800">{{ $row['sesi']->pelatih->nama }}</p>
                                <p class="text-xs text-slate-400">{{ $row['sesi']->pelatih->spesialisasi }}</p>
                            </td>
                            <td class="px-5 py-3.5 min-w-[140px]">
                                <div class="flex items-center justify-between text-xs mb-1">
                                    <span class="font-semibold text-slate-800">{{ $row['terisi'] }} / {{ $row['kapasitas'] }}</span>
                                    <span class="text-slate-500">{{ number_format($row['persen_keterisian'], 0) }}%</span>
                                </div>
                                <div class="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                                    <div class="h-full bg-red-600 rounded-full" style="width: {{ min(100, $row['persen_keterisian']) }}%"></div>
                                </div>
                                @if($row['waitlist'] > 0)
                                    <p class="text-[11px] text-amber-600 mt-0.5">{{ $row['waitlist'] }} waitlist</p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-center">
                                <span class="font-bold text-emerald-700">{{ $row['hadir'] }}</span>
                                @if($row['hadir'] > 0)
                                    <p class="text-[10px] text-slate-400">{{ $row['hadir_qr'] }} QR · {{ $row['hadir_manual'] }} M</p>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-center font-semibold {{ $row['no_show'] > 0 ? 'text-red-600' : 'text-slate-400' }}">
                                {{ $row['no_show'] }}
                            </td>
                            <td class="px-5 py-3.5 text-center font-medium text-slate-700">
                                {{ $row['terdaftar'] }}
                            </td>
                            <td class="px-5 py-3.5 text-center text-slate-500">
                                {{ $row['batal'] }}
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <span class="px-2.5 py-1 rounded-full text-xs font-semibold {{ $row['total_peserta'] === 0 ? 'bg-slate-100 text-slate-500' : ($row['persen_kehadiran'] >= 75 ? 'bg-emerald-100 text-emerald-700' : ($row['persen_kehadiran'] >= 40 ? 'bg-amber-100 text-amber-800' : 'bg-red-100 text-red-700')) }}">
                                    {{ $row['total_peserta'] === 0 ? '—' : number_format($row['persen_kehadiran'], 0) . '%' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-6 py-10 text-center text-slate-400">
                                Tidak ada sesi aktif pada periode tanggal yang dipilih.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Ringkasan per Pelatih --}}
    <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100">
            <h2 class="text-base font-bold text-slate-900">Ringkasan per Pelatih</h2>
            <p class="text-xs text-slate-500">Rekap performa kelas yang diampu tiap pelatih selama periode terpilih</p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                        <th class="px-5 py-3">Pelatih</th>
                        <th class="px-5 py-3 text-center">Jumlah Sesi</th>
                        <th class="px-5 py-3 text-center">Terisi / Kapasitas</th>
                        <th class="px-5 py-3 text-center">Keterisian</th>
                        <th class="px-5 py-3 text-center">Hadir / No-show</th>
                        <th class="px-5 py-3 text-right">Kehadiran</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-sm">
                    @forelse($laporanPelatih as $item)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-slate-900">{{ $item['pelatih']->nama }}</p>
                                <p class="text-xs text-slate-400">{{ $item['pelatih']->spesialisasi }}</p>
                            </td>
                            <td class="px-5 py-3.5 text-center font-semibold text-slate-800">{{ $item['jumlah_sesi'] }}</td>
                            <td class="px-5 py-3.5 text-center text-slate-600">{{ $item['terisi'] }} / {{ $item['kapasitas'] }}</td>
                            <td class="px-5 py-3.5 text-center font-semibold text-slate-800">{{ number_format($item['persen_keterisian'], 1, ',', '.') }}%</td>
                            <td class="px-5 py-3.5 text-center text-slate-600">
                                <span class="text-emerald-700 font-semibold">{{ $item['hadir'] }}</span> /
                                <span class="text-red-600 font-semibold">{{ $item['no_show'] }}</span>
                            </td>
                            <td class="px-5 py-3.5 text-right font-bold text-slate-900">
                                {{ number_format($item['persen_kehadiran'], 1, ',', '.') }}%
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-8 text-center text-slate-400">
                                Belum ada data sesi pelatih pada periode ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Daftar Langganan Berakhir dalam 7 Hari (FR-14) --}}
    <div id="segera-berakhir" class="bg-white border border-amber-200 rounded-2xl shadow-xs overflow-hidden">
        <div class="px-6 py-4 border-b border-amber-100 bg-amber-50/60 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div>
                <h2 class="text-base font-bold text-slate-900">⚠️ Langganan Berakhir dalam 7 Hari</h2>
                <p class="text-xs text-slate-600">Daftar member dengan paket aktif yang akan berakhir antara hari ini hingga {{ $hariIni->copy()->addDays(7)->translatedFormat('j M Y') }}</p>
            </div>
            <a href="{{ route('admin.langganan.index', ['filter' => 'segera_berakhir']) }}"
               class="print:hidden text-xs font-semibold text-amber-800 hover:underline self-start sm:self-auto">
                Kelola Aktivasi →
            </a>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                        <th class="px-5 py-3">Member</th>
                        <th class="px-5 py-3">Paket</th>
                        <th class="px-5 py-3">Sisa Kuota</th>
                        <th class="px-5 py-3">Berlaku Sampai</th>
                        <th class="px-5 py-3 text-right">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-sm">
                    @forelse($langgananSegeraBerakhir as $lang)
                        @php $sisaHari = $hariIni->diffInDays($lang->tanggal_berakhir, false); @endphp
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3.5">
                                <p class="font-semibold text-slate-900">{{ $lang->user->nama }}</p>
                                <p class="text-xs text-slate-400">{{ $lang->user->email }}</p>
                            </td>
                            <td class="px-5 py-3.5">
                                <span class="px-2.5 py-1 rounded-md text-xs font-semibold {{ $lang->isUnlimited() ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700' }}">
                                    {{ $lang->paket->nama }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5">
                                @if($lang->isUnlimited())
                                    <span class="font-semibold text-slate-800">Unlimited</span>
                                @else
                                    <span class="font-semibold text-slate-800">{{ $lang->sisa_kuota }} / {{ $lang->paket->jumlah_kunjungan }}</span>
                                    @if($lang->ditahan_count > 0)
                                        <span class="text-xs text-slate-400">({{ $lang->ditahan_count }} ditahan)</span>
                                    @endif
                                @endif
                            </td>
                            <td class="px-5 py-3.5 whitespace-nowrap">
                                <p class="font-semibold text-slate-800">{{ $lang->tanggal_berakhir->translatedFormat('j M Y') }}</p>
                                <p class="text-xs font-semibold text-amber-700">
                                    {{ $sisaHari === 0 ? 'Berakhir hari ini' : $sisaHari . ' hari tersisa' }}
                                </p>
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap">
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                    ● Segera Berakhir
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="px-6 py-8 text-center text-slate-400">
                                Tidak ada langganan aktif yang berakhir dalam 7 hari ke depan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
