@extends('layouts.admin')
@section('title', 'Kelola Jadwal Kelas')

@section('content')
<div class="max-w-6xl mx-auto space-y-6">
    <div>
        <p class="text-xs text-slate-400 mb-1">
            Admin <span class="mx-1">›</span> Operasional <span class="mx-1">›</span>
            <span class="text-red-600 font-medium">Jadwal Kelas</span>
        </p>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">Kelola Jadwal Kelas</h1>
        <p class="text-sm text-slate-500 mt-1">Buat, ubah, dan batalkan sesi kelas boxing (durasi otomatis 60 menit per sesi).</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        {{-- Form Buat Sesi Baru --}}
        <div class="bg-white border border-slate-200 rounded-2xl p-6 shadow-xs">
            <h2 class="text-base font-bold text-slate-900 mb-4">Buat Sesi Baru</h2>

            <form method="POST" action="{{ route('admin.sesi.store') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="pelatih_id" class="block text-xs font-semibold text-slate-700 mb-1">Pelatih *</label>
                    <select id="pelatih_id" name="pelatih_id" required
                        class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-red-500 outline-none">
                        @foreach($daftarPelatih as $pelatih)
                            <option value="{{ $pelatih->id }}" {{ old('pelatih_id') == $pelatih->id ? 'selected' : '' }}>
                                {{ $pelatih->nama }} ({{ $pelatih->spesialisasi }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="tanggal" class="block text-xs font-semibold text-slate-700 mb-1">Tanggal *</label>
                    <input type="date" id="tanggal" name="tanggal" value="{{ old('tanggal', now()->toDateString()) }}" required
                        class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-red-500 outline-none">
                </div>

                <div>
                    <label for="jam_mulai" class="block text-xs font-semibold text-slate-700 mb-1">Jam Mulai (WIB) *</label>
                    <input type="time" id="jam_mulai" name="jam_mulai" value="{{ old('jam_mulai', '08:00') }}" required
                        onchange="hitungJamSelesai('jam_mulai', 'preview_jam_selesai')"
                        class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-red-500 outline-none">
                    <p class="text-xs text-slate-400 mt-1" id="preview_jam_selesai">Selesai otomatis: 09:00 WIB (60 menit)</p>
                </div>

                <div>
                    <label for="kapasitas" class="block text-xs font-semibold text-slate-700 mb-1">Kapasitas Peserta *</label>
                    <input type="number" id="kapasitas" name="kapasitas" value="{{ old('kapasitas', 8) }}" min="1" max="200" required
                        class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-red-500 outline-none">
                </div>

                <button type="submit"
                    class="w-full py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-colors">
                    + Tambah Sesi
                </button>
            </form>
        </div>

        {{-- Daftar Jadwal Sesi --}}
        <div class="lg:col-span-2 bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
            <div class="p-5 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <h2 class="text-base font-bold text-slate-900">Daftar Sesi ({{ $daftarSesi->count() }})</h2>

                <form method="GET" action="{{ route('admin.sesi.index') }}" class="flex flex-wrap items-center gap-2">
                    <input type="date" name="tanggal" value="{{ request('tanggal') }}"
                        class="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm outline-none">
                    <select name="filter" onchange="this.form.submit()"
                        class="px-3 py-1.5 bg-slate-50 border border-slate-200 rounded-xl text-xs sm:text-sm outline-none">
                        <option value="aktif" {{ $filter === 'aktif' ? 'selected' : '' }}>Sesi Aktif</option>
                        <option value="dibatalkan" {{ $filter === 'dibatalkan' ? 'selected' : '' }}>Dibatalkan</option>
                        <option value="semua" {{ $filter === 'semua' ? 'selected' : '' }}>Semua</option>
                    </select>
                    <button type="submit" class="px-3 py-1.5 bg-slate-900 text-white text-xs sm:text-sm rounded-xl">Filter</button>
                    @if(request('tanggal'))
                        <a href="{{ route('admin.sesi.index', ['filter' => $filter]) }}" class="text-xs text-slate-500 hover:underline">Reset</a>
                    @endif
                </form>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                            <th class="px-5 py-3">Tanggal & Jam</th>
                            <th class="px-5 py-3">Pelatih</th>
                            <th class="px-5 py-3">Kapasitas</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        @forelse($daftarSesi as $sesi)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-5 py-4">
                                    <p class="font-bold text-slate-900">{{ $sesi->tanggal->translatedFormat('D, j M Y') }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ substr($sesi->jam_mulai, 0, 5) }} - {{ substr($sesi->jam_selesai, 0, 5) }} WIB
                                    </p>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-semibold text-slate-800">{{ $sesi->pelatih->nama }}</p>
                                    <p class="text-xs text-slate-400">{{ $sesi->pelatih->spesialisasi }}</p>
                                </td>
                                <td class="px-5 py-4">
                                    <p class="font-semibold text-slate-800">{{ $sesi->terisi_count }} / {{ $sesi->kapasitas }} slot</p>
                                    @if($sesi->waitlist_count > 0)
                                        <p class="text-xs text-amber-600">{{ $sesi->waitlist_count }} waitlist</p>
                                    @endif
                                </td>
                                <td class="px-5 py-4">
                                    @if($sesi->status === 'aktif')
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">● Aktif</span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-red-100 text-red-700">● Dibatalkan</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-right whitespace-nowrap space-x-2">
                                    @if($sesi->status === 'aktif')
                                        <button type="button"
                                            data-sesi="{{ json_encode([
                                                'id' => $sesi->id,
                                                'pelatih_id' => $sesi->pelatih_id,
                                                'tanggal' => $sesi->tanggal->format('Y-m-d'),
                                                'jam_mulai' => substr($sesi->jam_mulai, 0, 5),
                                                'kapasitas' => $sesi->kapasitas,
                                            ]) }}"
                                            onclick="bukaModalEditSesi(JSON.parse(this.dataset.sesi))"
                                            class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                            Ubah
                                        </button>
                                        <form method="POST" action="{{ route('admin.sesi.batalkan', $sesi) }}" class="inline"
                                            onsubmit="return confirm('Batalkan sesi ini? Semua booking member akan dibatalkan otomatis, kuota ditahan dikembalikan tanpa penalti, dan member menerima email pemberitahuan.')">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit"
                                                class="px-3 py-1.5 rounded-lg bg-red-50 text-red-600 hover:bg-red-100 text-xs font-medium">
                                                Batalkan
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-slate-300">—</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-6 py-10 text-center text-slate-400">
                                    Belum ada jadwal sesi. Buat sesi baru lewat formulir di sebelah kiri.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Modal Edit Sesi --}}
<div id="modalEditSesi" class="fixed inset-0 bg-slate-900/50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-bold text-slate-900">Ubah Jadwal Sesi</h3>
            <button type="button" onclick="tutupModalEditSesi()" class="text-slate-400 hover:text-slate-600 text-xl">&times;</button>
        </div>

        <form id="formEditSesi" method="POST" action="" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Pelatih *</label>
                <select id="edit_pelatih_id" name="pelatih_id" required
                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-red-500">
                    @foreach($daftarPelatih as $pelatih)
                        <option value="{{ $pelatih->id }}">{{ $pelatih->nama }} ({{ $pelatih->spesialisasi }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Tanggal *</label>
                <input type="date" id="edit_tanggal" name="tanggal" required
                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-red-500">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Jam Mulai (WIB) *</label>
                <input type="time" id="edit_jam_mulai" name="jam_mulai" required
                    onchange="hitungJamSelesai('edit_jam_mulai', 'edit_preview_selesai')"
                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-red-500">
                <p class="text-xs text-slate-400 mt-1" id="edit_preview_selesai"></p>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Kapasitas *</label>
                <input type="number" id="edit_kapasitas" name="kapasitas" min="1" max="200" required
                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-red-500">
            </div>

            <div class="flex justify-end space-x-2 pt-2">
                <button type="button" onclick="tutupModalEditSesi()" class="px-4 py-2 rounded-xl border border-slate-200 text-sm text-slate-600">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-red-600 text-white text-sm font-semibold hover:bg-red-700">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function hitungJamSelesai(inputId, targetId) {
        const val = document.getElementById(inputId).value;
        if (!val) return;
        const [jam, menit] = val.split(':').map(Number);
        const total = jam * 60 + menit + 60;
        const jamAkhir = String(Math.floor(total / 60) % 24).padStart(2, '0');
        const menitAkhir = String(total % 60).padStart(2, '0');
        document.getElementById(targetId).textContent = `Selesai otomatis: ${jamAkhir}:${menitAkhir} WIB (60 menit)`;
    }

    function bukaModalEditSesi(sesi) {
        document.getElementById('formEditSesi').action = `{{ url('/admin/sesi') }}/${sesi.id}`;
        document.getElementById('edit_pelatih_id').value = sesi.pelatih_id;
        document.getElementById('edit_tanggal').value = sesi.tanggal;
        document.getElementById('edit_jam_mulai').value = sesi.jam_mulai;
        document.getElementById('edit_kapasitas').value = sesi.kapasitas;
        hitungJamSelesai('edit_jam_mulai', 'edit_preview_selesai');

        const modal = document.getElementById('modalEditSesi');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function tutupModalEditSesi() {
        const modal = document.getElementById('modalEditSesi');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    hitungJamSelesai('jam_mulai', 'preview_jam_selesai');
</script>
@endpush
