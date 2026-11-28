@extends('layouts.admin')
@section('title', 'Kelola Paket')

@section('content')
<div class="max-w-6xl mx-auto space-y-6">
    <div>
        <p class="text-xs text-slate-400 mb-1">
            Admin <span class="mx-1">›</span> Manajemen <span class="mx-1">›</span>
            <span class="text-red-600 font-medium">Kelola Paket</span>
        </p>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-slate-900">Kelola Paket Langganan</h1>
        <p class="text-sm text-slate-500 mt-1">Tambah, ubah, dan nonaktifkan paket kuota kunjungan member.</p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">
        {{-- Form Tambah Paket --}}
        <div class="bg-white border border-slate-200 rounded-2xl p-6 shadow-xs">
            <h2 class="text-base font-bold text-slate-900 mb-4">Tambah Paket Baru</h2>

            <form method="POST" action="{{ route('admin.paket.store') }}" class="space-y-4">
                @csrf

                <div>
                    <label for="nama" class="block text-xs font-semibold text-slate-700 mb-1">Nama Paket *</label>
                    <input type="text" id="nama" name="nama" value="{{ old('nama') }}" required
                        placeholder="Contoh: Pro 12x"
                        class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-red-500 outline-none">
                </div>

                <div class="flex items-center space-x-2">
                    <input type="checkbox" id="unlimited_create" name="unlimited" value="1"
                        {{ old('unlimited') ? 'checked' : '' }}
                        onchange="toggleKuotaInput('unlimited_create', 'jumlah_kunjungan_create')"
                        class="rounded border-slate-300 text-red-600 focus:ring-red-500">
                    <label for="unlimited_create" class="text-sm font-medium text-slate-700">
                        Paket Unlimited (tanpa batas kunjungan)
                    </label>
                </div>

                <div id="wrap_jumlah_kunjungan_create">
                    <label for="jumlah_kunjungan_create" class="block text-xs font-semibold text-slate-700 mb-1">Jumlah Kunjungan</label>
                    <input type="number" id="jumlah_kunjungan_create" name="jumlah_kunjungan"
                        value="{{ old('jumlah_kunjungan', 4) }}" min="1"
                        class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-red-500 outline-none">
                </div>

                <div>
                    <label for="masa_berlaku" class="block text-xs font-semibold text-slate-700 mb-1">Masa Berlaku (Hari) *</label>
                    <input type="number" id="masa_berlaku" name="masa_berlaku"
                        value="{{ old('masa_berlaku', 30) }}" min="1" required
                        class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-red-500 outline-none">
                </div>

                <div>
                    <label for="harga" class="block text-xs font-semibold text-slate-700 mb-1">Harga (Rp) *</label>
                    <input type="number" id="harga" name="harga"
                        value="{{ old('harga', 450000) }}" min="0" step="1000" required
                        class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm focus:ring-2 focus:ring-red-500 outline-none">
                </div>

                <button type="submit"
                    class="w-full py-2.5 bg-red-600 hover:bg-red-700 text-white text-sm font-semibold rounded-xl transition-colors">
                    + Simpan Paket
                </button>
            </form>
        </div>

        {{-- Daftar Paket --}}
        <div class="lg:col-span-2 bg-white border border-slate-200 rounded-2xl shadow-xs overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100">
                <h2 class="text-base font-bold text-slate-900">Daftar Paket ({{ $daftarPaket->count() }})</h2>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="border-b border-slate-100 bg-slate-50/70 text-[11px] font-bold text-slate-400 uppercase tracking-wider">
                            <th class="px-5 py-3">Nama Paket</th>
                            <th class="px-5 py-3">Kuota</th>
                            <th class="px-5 py-3">Masa Berlaku</th>
                            <th class="px-5 py-3">Harga</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-sm">
                        @forelse($daftarPaket as $paket)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-5 py-4">
                                    <p class="font-bold text-slate-900">{{ $paket->nama }}</p>
                                    <p class="text-xs text-slate-400">{{ $paket->langganan_count }} langganan tercatat</p>
                                </td>
                                <td class="px-5 py-4">
                                    @if($paket->isUnlimited())
                                        <span class="px-2.5 py-1 rounded-md text-xs font-semibold bg-slate-900 text-white">Unlimited</span>
                                    @else
                                        <span class="font-medium text-slate-700">{{ $paket->jumlah_kunjungan }} Kunjungan</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-slate-600">{{ $paket->masa_berlaku }} hari</td>
                                <td class="px-5 py-4 font-bold text-slate-900">Rp {{ number_format($paket->harga, 0, ',', '.') }}</td>
                                <td class="px-5 py-4">
                                    @if($paket->status === 'aktif')
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-100 text-emerald-700">● Aktif</span>
                                    @else
                                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-semibold bg-slate-100 text-slate-500">● Nonaktif</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-right whitespace-nowrap space-x-2">
                                    <button type="button"
                                        data-paket="{{ json_encode($paket) }}"
                                        onclick="bukaModalEdit(JSON.parse(this.dataset.paket))"
                                        class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-medium text-slate-700 hover:bg-slate-100">
                                        Ubah
                                    </button>
                                    <form method="POST" action="{{ route('admin.paket.toggle', $paket) }}" class="inline">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit"
                                            class="px-3 py-1.5 rounded-lg text-xs font-medium {{ $paket->status === 'aktif' ? 'bg-red-50 text-red-600 hover:bg-red-100' : 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100' }}">
                                            {{ $paket->status === 'aktif' ? 'Nonaktifkan' : 'Aktifkan' }}
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-slate-400">Belum ada paket.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Modal Edit Paket --}}
<div id="modalEditPaket" class="fixed inset-0 bg-slate-900/50 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl">
        <div class="flex items-center justify-between mb-4">
            <h3 class="text-lg font-bold text-slate-900">Ubah Paket</h3>
            <button type="button" onclick="tutupModalEdit()" class="text-slate-400 hover:text-slate-600 text-xl">&times;</button>
        </div>

        <form id="formEditPaket" method="POST" action="" class="space-y-4">
            @csrf
            @method('PUT')

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Nama Paket *</label>
                <input type="text" id="edit_nama" name="nama" required
                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-red-500">
            </div>

            <div class="flex items-center space-x-2">
                <input type="checkbox" id="edit_unlimited" name="unlimited" value="1"
                    onchange="toggleKuotaInput('edit_unlimited', 'edit_jumlah_kunjungan')"
                    class="rounded border-slate-300 text-red-600">
                <label for="edit_unlimited" class="text-sm font-medium text-slate-700">Paket Unlimited</label>
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Jumlah Kunjungan</label>
                <input type="number" id="edit_jumlah_kunjungan" name="jumlah_kunjungan" min="1"
                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-red-500">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Masa Berlaku (Hari) *</label>
                <input type="number" id="edit_masa_berlaku" name="masa_berlaku" min="1" required
                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-red-500">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-1">Harga (Rp) *</label>
                <input type="number" id="edit_harga" name="harga" min="0" required
                    class="w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-sm outline-none focus:ring-2 focus:ring-red-500">
            </div>

            <div class="flex justify-end space-x-2 pt-2">
                <button type="button" onclick="tutupModalEdit()" class="px-4 py-2 rounded-xl border border-slate-200 text-sm text-slate-600">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-xl bg-red-600 text-white text-sm font-semibold hover:bg-red-700">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
    function toggleKuotaInput(checkboxId, inputId) {
        const cb = document.getElementById(checkboxId);
        const input = document.getElementById(inputId);
        input.disabled = cb.checked;
        if (cb.checked) {
            input.value = '';
            input.classList.add('opacity-50');
        } else {
            input.classList.remove('opacity-50');
            if (!input.value) input.value = 4;
        }
    }

    function bukaModalEdit(paket) {
        document.getElementById('formEditPaket').action = `{{ url('/admin/paket') }}/${paket.id}`;
        document.getElementById('edit_nama').value = paket.nama;
        document.getElementById('edit_masa_berlaku').value = paket.masa_berlaku;
        document.getElementById('edit_harga').value = paket.harga;

        const isUnlimited = paket.jumlah_kunjungan === null;
        document.getElementById('edit_unlimited').checked = isUnlimited;
        document.getElementById('edit_jumlah_kunjungan').value = isUnlimited ? '' : paket.jumlah_kunjungan;
        toggleKuotaInput('edit_unlimited', 'edit_jumlah_kunjungan');

        const modal = document.getElementById('modalEditPaket');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function tutupModalEdit() {
        const modal = document.getElementById('modalEditPaket');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    toggleKuotaInput('unlimited_create', 'jumlah_kunjungan_create');
</script>
@endpush
