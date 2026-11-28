@extends('layouts.admin')
@section('title', 'Aktivasi Langganan')

@section('content')
<div class="max-w-6xl mx-auto space-y-6">
    {{-- Breadcrumb & Header --}}
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <p class="text-xs text-slate-400 mb-1">
                Admin <span class="mx-1">›</span> Keanggotaan <span class="mx-1">›</span>
                <span class="text-red-600 font-medium">Aktivasi Langganan</span>
            </p>
            <div class="flex items-center space-x-3">
                <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">Aktivasi Langganan</h1>
                <span class="px-2.5 py-0.5 rounded-md text-[11px] font-bold bg-slate-200/70 text-slate-600 tracking-wide">
                    OPERASIONAL
                </span>
            </div>
            <p class="text-sm text-slate-500 mt-1">
                Kelola dan aktifkan paket keanggotaan tinju untuk member RingBook secara real-time.
            </p>
        </div>

        {{-- 2 Kartu Ringkas --}}
        <div class="flex items-center space-x-3">
            <div class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 flex items-center space-x-3 shadow-xs">
                <span class="text-red-600 text-lg">🪪</span>
                <div>
                    <p class="text-[11px] text-slate-400 font-medium">Langganan Aktif</p>
                    <p class="text-lg font-extrabold text-slate-900 leading-tight">{{ $jumlahLanggananAktif }}</p>
                </div>
            </div>
            <div class="bg-white border border-slate-200 rounded-xl px-4 py-2.5 flex items-center space-x-3 shadow-xs">
                <span class="text-amber-500 text-lg">⏳</span>
                <div>
                    <p class="text-[11px] text-slate-400 font-medium">Perlu Aktivasi</p>
                    <p class="text-lg font-extrabold text-slate-900 leading-tight">{{ $jumlahPerluAktivasi }}</p>
                </div>
            </div>
        </div>
    </div>

    {{-- Card Utama: Form Aktifkan Langganan Member --}}
    <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
        <div class="px-6 py-5 border-b border-slate-100 flex items-center space-x-3">
            <div class="w-10 h-10 bg-slate-900 text-white rounded-xl flex items-center justify-center text-base">
                👤
            </div>
            <div>
                <h2 class="text-base font-bold text-slate-900">Aktifkan Langganan Member</h2>
                <p class="text-xs text-slate-500">Formulir penerbitan hak akses ring & alokasi sesi latihan baru</p>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.langganan.store') }}" class="p-6 space-y-6">
            @csrf

            {{-- 1. Pilih Member --}}
            <div>
                <label for="user_id" class="block text-sm font-semibold text-slate-700 mb-2">
                    Pilih Member <span class="text-red-500">*</span>
                </label>

                <div class="grid grid-cols-1 lg:grid-cols-3 gap-3 items-center">
                    <div class="lg:col-span-2">
                        <select id="user_id" name="user_id" required
                            class="w-full px-4 py-3 bg-slate-50 border border-slate-200 rounded-xl text-sm text-slate-800 focus:ring-2 focus:ring-red-500 focus:border-red-500 outline-none">
                            @forelse($memberPerluAktivasi as $member)
                                <option value="{{ $member->id }}"
                                    data-nama="{{ $member->nama }}"
                                    data-email="{{ $member->email }}"
                                    {{ old('user_id') == $member->id ? 'selected' : '' }}>
                                    {{ $member->nama }} - {{ $member->email }}
                                </option>
                            @empty
                                <option value="" disabled selected>Semua member sudah memiliki langganan aktif</option>
                            @endforelse
                        </select>
                    </div>

                    {{-- Preview Member Terpilih --}}
                    <div class="bg-slate-50 border border-slate-200 rounded-xl px-4 py-2.5 flex items-center justify-between">
                        <div class="min-w-0">
                            <p class="text-[11px] text-slate-400 font-medium" id="previewMemberLabel">Member Terpilih</p>
                            <p class="text-sm font-bold text-slate-800 truncate" id="previewMemberNama">
                                {{ $memberPerluAktivasi->first()?->nama ?? '-' }}
                            </p>
                        </div>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-red-100 text-red-600 shrink-0">
                            Non-Aktif
                        </span>
                    </div>
                </div>
            </div>

            {{-- 2. Pilihan Paket Langganan --}}
            <div>
                <div class="flex items-center justify-between mb-2">
                    <label class="block text-sm font-semibold text-slate-700">
                        Pilihan Paket Langganan <span class="text-red-500">*</span>
                    </label>
                    <span class="text-xs text-slate-400">Pilih salah satu paket untuk dialokasikan</span>
                </div>

                @if($daftarPaket->isEmpty())
                    <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-sm text-amber-800">
                        Belum ada paket aktif. Silakan tambah paket di menu <a href="{{ route('admin.paket.index') }}" class="underline font-semibold">Paket</a>.
                    </div>
                @else
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                        @foreach($daftarPaket as $index => $paket)
                            @php
                                $checked = old('paket_id') ? old('paket_id') == $paket->id : $index === 0;
                            @endphp
                            <label class="paket-card relative cursor-pointer rounded-xl border-2 p-4 transition-all {{ $checked ? 'border-slate-900 bg-white shadow-xs' : 'border-slate-200 bg-slate-50/60 hover:border-slate-300' }}">
                                <input type="radio" name="paket_id" value="{{ $paket->id }}"
                                    class="sr-only paket-radio"
                                    data-nama="{{ $paket->nama }}"
                                    data-kunjungan="{{ $paket->isUnlimited() ? 'Unlimited' : $paket->jumlah_kunjungan . ' Sesi' }}"
                                    data-kunjungan-sub="{{ $paket->isUnlimited() ? 'tanpa batas kunjungan' : $paket->jumlah_kunjungan . ' kunjungan' }}"
                                    data-masa="{{ $paket->masa_berlaku }}"
                                    {{ $checked ? 'checked' : '' }} required>

                                <span class="paket-check absolute top-3 right-3 w-5 h-5 rounded-full bg-red-600 text-white text-xs flex items-center justify-center {{ $checked ? '' : 'hidden' }}">
                                    ✓
                                </span>

                                <p class="font-bold text-slate-900 text-base">{{ $paket->nama }}</p>
                                <p class="text-xs text-slate-500 mt-0.5">
                                    {{ $paket->isUnlimited() ? 'tanpa batas kunjungan' : $paket->jumlah_kunjungan . ' kunjungan' }}
                                    / {{ $paket->masa_berlaku }} hari
                                </p>
                                <p class="mt-4 text-xl font-extrabold {{ $checked ? 'text-red-600' : 'text-slate-900' }} paket-harga">
                                    Rp {{ number_format($paket->harga, 0, ',', '.') }}
                                    <span class="text-xs font-normal text-slate-400">/ siklus</span>
                                </p>
                            </label>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- 3. Tanggal Mulai Berlaku --}}
            <div class="max-w-sm">
                <label for="tanggal_mulai" class="block text-sm font-semibold text-slate-700 mb-2">
                    Tanggal Mulai Berlaku <span class="text-red-500">*</span>
                </label>
                <input type="date" id="tanggal_mulai" name="tanggal_mulai"
                    value="{{ old('tanggal_mulai', now()->toDateString()) }}" required
                    class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm text-slate-800 focus:ring-2 focus:ring-red-500 focus:border-red-500 outline-none">
                <p class="text-xs text-slate-400 mt-1.5">
                    Siklus berlaku selama <span id="teksMasaBerlaku">{{ $daftarPaket->first()?->masa_berlaku ?? 30 }}</span> hari kalender sejak tanggal aktivasi.
                </p>
            </div>

            {{-- 4. Ringkasan Aktivasi --}}
            <div class="bg-slate-50 border border-slate-200 rounded-xl p-5 space-y-4">
                <div class="flex items-center space-x-2 text-sm font-bold text-slate-800">
                    <span class="text-red-600">🧾</span>
                    <span>Ringkasan Aktivasi</span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 pb-4 border-b border-slate-200">
                    <div>
                        <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Nama Member</p>
                        <p class="text-sm font-bold text-slate-900 mt-1" id="ringkasanMemberNama">-</p>
                        <p class="text-xs text-slate-500 truncate" id="ringkasanMemberEmail">-</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Paket Dipilih</p>
                        <p class="text-sm font-bold text-red-600 mt-1" id="ringkasanPaketNama">-</p>
                        <p class="text-xs text-slate-500" id="ringkasanPaketDetail">-</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Alokasi Kuota</p>
                        <p class="text-sm font-bold text-slate-900 mt-1" id="ringkasanKuota">-</p>
                        <p class="text-xs text-slate-500">Langsung tersedia</p>
                    </div>
                    <div>
                        <p class="text-[11px] font-semibold text-slate-400 uppercase tracking-wider">Berlaku Sampai</p>
                        <p class="text-sm font-bold text-slate-900 mt-1" id="ringkasanBerakhir">-</p>
                        <p class="text-xs text-slate-500">Pukul 23:59 WIB</p>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <p class="text-xs text-slate-500">
                        ⓘ Pengingat aktivasi dikirim ke email member.
                    </p>
                    <button type="submit" {{ $memberPerluAktivasi->isEmpty() || $daftarPaket->isEmpty() ? 'disabled' : '' }}
                        class="px-5 py-2.5 bg-red-600 hover:bg-red-700 disabled:bg-slate-300 text-white text-sm font-semibold rounded-xl transition-colors">
                        🪪 Aktifkan Langganan
                    </button>
                </div>
            </div>
        </form>
    </div>

    {{-- Tabel Daftar Langganan Aktif Terkini --}}
    <div class="bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
        <div class="p-6 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h2 class="text-lg font-bold text-slate-900">Daftar Langganan Terkini</h2>
                <p class="text-xs text-slate-500">Pantau sisa kuota sesi latihan dan masa aktif member di arena</p>
            </div>

            <form method="GET" action="{{ route('admin.langganan.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="text" name="cari" value="{{ request('cari') }}"
                    placeholder="Cari data member atau paket..."
                    class="px-3.5 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-red-500 outline-none w-56">
                <select name="filter" onchange="this.form.submit()"
                    class="px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm focus:ring-2 focus:ring-red-500 outline-none">
                    <option value="semua" {{ $filter === 'semua' ? 'selected' : '' }}>Semua Status</option>
                    <option value="aktif" {{ $filter === 'aktif' ? 'selected' : '' }}>Aktif</option>
                    <option value="segera_berakhir" {{ $filter === 'segera_berakhir' ? 'selected' : '' }}>Segera Berakhir (≤ 7 hari)</option>
                    <option value="kedaluwarsa" {{ $filter === 'kedaluwarsa' ? 'selected' : '' }}>Habis / Kedaluwarsa</option>
                </select>
                <button type="submit" class="px-3.5 py-2 bg-slate-900 text-white text-xs sm:text-sm font-medium rounded-xl hover:bg-slate-800">
                    Cari
                </button>
            </form>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse">
                <thead>
                    <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                        <th class="px-6 py-3.5">Member</th>
                        <th class="px-6 py-3.5">Paket</th>
                        <th class="px-6 py-3.5">Sisa Kuota</th>
                        <th class="px-6 py-3.5">Berlaku Sampai</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 text-sm">
                    @forelse($daftarLangganan as $lang)
                        @php
                            $hariIni = now()->startOfDay();
                            $sisaHari = $hariIni->diffInDays($lang->tanggal_berakhir, false);
                            $kedaluwarsa = $sisaHari < 0;
                            $kuotaHabis = !$lang->isUnlimited() && $lang->sisa_kuota <= 0;
                            $segeraBerakhir = $lang->status === 'aktif' && !$kedaluwarsa && !$kuotaHabis && $sisaHari <= 7;

                            // Persentase bar kuota
                            if ($lang->isUnlimited()) {
                                $persen = 100;
                            } else {
                                $totalKuota = max(1, $lang->paket->jumlah_kunjungan ?? 1);
                                $persen = min(100, max(0, ($lang->sisa_kuota / $totalKuota) * 100));
                            }

                            $inisial = collect(explode(' ', $lang->user->nama))
                                ->map(fn ($k) => strtoupper(substr($k, 0, 1)))
                                ->take(2)->implode('');
                        @endphp
                        <tr class="hover:bg-slate-50/70">
                            <td class="px-6 py-4">
                                <div class="flex items-center space-x-3">
                                    <div class="w-9 h-9 rounded-full bg-slate-200 text-slate-700 font-bold text-xs flex items-center justify-center shrink-0">
                                        {{ $inisial }}
                                    </div>
                                    <div>
                                        <p class="font-semibold text-slate-900">{{ $lang->user->nama }}</p>
                                        <p class="text-xs text-slate-400">{{ $lang->user->email }}</p>
                                    </div>
                                </div>
                            </td>

                            <td class="px-6 py-4">
                                <span class="px-2.5 py-1 rounded-md text-xs font-semibold {{ $lang->isUnlimited() ? 'bg-slate-900 text-white' : 'bg-slate-100 text-slate-700' }}">
                                    {{ $lang->paket->nama }}
                                </span>
                            </td>

                            <td class="px-6 py-4">
                                <div class="flex items-center space-x-3">
                                    <div class="w-24 h-2 bg-slate-100 rounded-full overflow-hidden">
                                        <div class="h-full rounded-full {{ $kuotaHabis ? 'bg-slate-300' : ($segeraBerakhir ? 'bg-amber-500' : 'bg-red-600') }}"
                                             style="width: {{ $persen }}%"></div>
                                    </div>
                                    <span class="text-xs font-semibold text-slate-700 whitespace-nowrap">
                                        @if($lang->isUnlimited())
                                            Unlimited
                                        @else
                                            {{ $lang->sisa_kuota }}/{{ $lang->paket->jumlah_kunjungan }} Kunjungan
                                        @endif
                                    </span>
                                </div>
                                @if($lang->kuota_ditahan_count > 0 && !$lang->isUnlimited())
                                    <p class="text-[11px] text-slate-400 mt-0.5">{{ $lang->kuota_ditahan_count }} kuota ditahan</p>
                                @endif
                            </td>

                            <td class="px-6 py-4">
                                <p class="font-medium text-slate-800">{{ $lang->tanggal_berakhir->translatedFormat('j M Y') }}</p>
                                <p class="text-xs {{ $kedaluwarsa ? 'text-red-500' : ($segeraBerakhir ? 'text-amber-600 font-semibold' : 'text-slate-400') }}">
                                    @if($kedaluwarsa)
                                        Kedaluwarsa
                                    @elseif($sisaHari === 0)
                                        Berakhir hari ini
                                    @else
                                        {{ $sisaHari }} hari tersisa
                                    @endif
                                </p>
                            </td>

                            <td class="px-6 py-4">
                                @if($lang->status === 'nonaktif')
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-600">
                                        ● Nonaktif
                                    </span>
                                @elseif($kedaluwarsa)
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                                        ● Kedaluwarsa
                                    </span>
                                @elseif($kuotaHabis)
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700">
                                        ● Habis
                                    </span>
                                @elseif($segeraBerakhir)
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-amber-100 text-amber-800">
                                        ● Segera Berakhir
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">
                                        ● Aktif
                                    </span>
                                @endif
                            </td>

                            <td class="px-6 py-4 text-right">
                                @if($lang->status === 'aktif')
                                    <form method="POST" action="{{ route('admin.langganan.nonaktifkan', $lang) }}"
                                          onsubmit="return confirm('Nonaktifkan langganan milik {{ $lang->user->nama }}?')">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="text-xs font-medium text-slate-500 hover:text-red-600">
                                            Nonaktifkan
                                        </button>
                                    </form>
                                @else
                                    <span class="text-xs text-slate-300">—</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-6 py-10 text-center text-slate-400">
                                Belum ada data langganan. Aktifkan paket pertama member lewat formulir di atas.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    const namaBulan = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    function updateRingkasan() {
        // Member
        const selectMember = document.getElementById('user_id');
        const optMember = selectMember?.options[selectMember.selectedIndex];
        const memberNama = optMember?.dataset?.nama || '-';
        const memberEmail = optMember?.dataset?.email || '-';

        document.getElementById('previewMemberNama').textContent = memberNama;
        document.getElementById('ringkasanMemberNama').textContent = memberNama;
        document.getElementById('ringkasanMemberEmail').textContent = memberEmail;

        // Paket terpilih
        const radioAktif = document.querySelector('.paket-radio:checked');
        document.querySelectorAll('.paket-card').forEach(card => {
            const radio = card.querySelector('.paket-radio');
            const check = card.querySelector('.paket-check');
            const harga = card.querySelector('.paket-harga');
            if (radio.checked) {
                card.classList.add('border-slate-900', 'bg-white', 'shadow-xs');
                card.classList.remove('border-slate-200', 'bg-slate-50/60');
                check.classList.remove('hidden');
                harga.classList.add('text-red-600');
                harga.classList.remove('text-slate-900');
            } else {
                card.classList.remove('border-slate-900', 'bg-white', 'shadow-xs');
                card.classList.add('border-slate-200', 'bg-slate-50/60');
                check.classList.add('hidden');
                harga.classList.remove('text-red-600');
                harga.classList.add('text-slate-900');
            }
        });

        if (radioAktif) {
            const masaHari = parseInt(radioAktif.dataset.masa || '30', 10);
            document.getElementById('ringkasanPaketNama').textContent = radioAktif.dataset.nama;
            document.getElementById('ringkasanPaketDetail').textContent = `${radioAktif.dataset.kunjunganSub} / ${masaHari} hari`;
            document.getElementById('ringkasanKuota').textContent = radioAktif.dataset.kunjungan;
            document.getElementById('teksMasaBerlaku').textContent = masaHari;

            const tglMulai = document.getElementById('tanggal_mulai').value;
            if (tglMulai) {
                const date = new Date(tglMulai + 'T00:00:00');
                date.setDate(date.getDate() + masaHari);
                const formatted = `${date.getDate()} ${namaBulan[date.getMonth()]} ${date.getFullYear()}`;
                document.getElementById('ringkasanBerakhir').textContent = formatted;
            }
        }
    }

    document.getElementById('user_id')?.addEventListener('change', updateRingkasan);
    document.getElementById('tanggal_mulai')?.addEventListener('change', updateRingkasan);
    document.querySelectorAll('.paket-radio').forEach(el => el.addEventListener('change', updateRingkasan));

    updateRingkasan();
</script>
@endpush
