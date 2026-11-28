<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'RingBook') — RingBook</title>

    {{-- Tailwind CSS CDN (untuk demo lokal tanpa npm build) --}}
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    colors: {
                        ring: {
                            50: '#fef2f2',
                            100: '#fee2e2',
                            500: '#ef4444',
                            600: '#dc2626',
                            700: '#b91c1c',
                            800: '#1e293b',
                            900: '#0f172a',
                        }
                    }
                }
            }
        }
    </script>

    {{-- Font Inter dari Google Fonts --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">

    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>

    @stack('styles')
</head>
<body class="bg-gray-50 min-h-screen">

    {{-- Navigasi --}}
    @auth
    <nav class="bg-white border-b border-gray-200 sticky top-0 z-50">
        <div class="max-w-7xl mx-auto px-4 sm:px-6">
            <div class="flex justify-between items-center h-16">
                {{-- Logo --}}
                <div class="flex items-center space-x-6">
                    <a href="/" class="flex items-center space-x-2">
                        <span class="text-xl font-bold text-gray-900">🥊 Ring<span class="text-red-600">Book</span></span>
                    </a>

                    {{-- Menu navigasi sesuai role --}}
                    <div class="hidden sm:flex space-x-1">
                        @if(auth()->user()->isMember())
                            <a href="{{ route('member.jadwal') }}"
                               class="px-3 py-2 rounded-lg text-sm font-medium {{ request()->routeIs('member.jadwal*') ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-50' }}">
                                Jadwal Kelas
                            </a>
                            <a href="{{ route('member.booking') }}"
                               class="px-3 py-2 rounded-lg text-sm font-medium {{ request()->routeIs('member.booking*') ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-50' }}">
                                Booking Saya
                            </a>
                        @elseif(auth()->user()->isPelatih())
                            <a href="{{ route('pelatih.sesi') }}"
                               class="px-3 py-2 rounded-lg text-sm font-medium {{ request()->routeIs('pelatih.*') ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-50' }}">
                                Sesi Saya
                            </a>
                        @elseif(auth()->user()->isAdmin())
                            <a href="{{ route('admin.langganan.index') }}"
                               class="px-3 py-2 rounded-lg text-sm font-medium {{ request()->routeIs('admin.langganan*') ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-50' }}">
                                Aktivasi Langganan
                            </a>
                            <a href="{{ route('admin.paket.index') }}"
                               class="px-3 py-2 rounded-lg text-sm font-medium {{ request()->routeIs('admin.paket*') ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-50' }}">
                                Paket
                            </a>
                            <a href="{{ route('admin.sesi.index') }}"
                               class="px-3 py-2 rounded-lg text-sm font-medium {{ request()->routeIs('admin.sesi*') ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-50' }}">
                                Jadwal Kelas
                            </a>
                            <a href="{{ route('admin.laporan') }}"
                               class="px-3 py-2 rounded-lg text-sm font-medium {{ request()->routeIs('admin.laporan*') ? 'bg-gray-100 text-gray-900' : 'text-gray-600 hover:bg-gray-50' }}">
                                Laporan
                            </a>
                        @endif
                    </div>
                </div>

                {{-- Info user & logout --}}
                <div class="flex items-center space-x-4">
                    @if(auth()->user()->isMember())
                        @php $langgananAktif = auth()->user()->langgananAktif(); @endphp
                        @if($langgananAktif)
                            <span class="hidden md:inline-flex items-center px-3 py-1 rounded-full text-xs font-medium
                                {{ $langgananAktif->isUnlimited() ? 'bg-green-100 text-green-700' : ($langgananAktif->kuotaTersedia() > 0 ? 'bg-yellow-100 text-yellow-700' : 'bg-red-100 text-red-700') }}">
                                ●
                                @if($langgananAktif->isUnlimited())
                                    Kuota: Unlimited
                                @else
                                    Kuota tersedia: {{ $langgananAktif->kuotaTersedia() }} dari {{ $langgananAktif->paket->jumlah_kunjungan }}
                                @endif
                            </span>
                        @endif
                    @endif

                    <span class="hidden sm:inline px-2 py-1 rounded text-xs font-semibold uppercase
                        {{ auth()->user()->isAdmin() ? 'bg-red-100 text-red-700' : (auth()->user()->isPelatih() ? 'bg-blue-100 text-blue-700' : 'bg-gray-100 text-gray-700') }}">
                        {{ auth()->user()->role }}
                    </span>

                    <span class="text-sm font-medium text-gray-700">{{ auth()->user()->nama }}</span>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="text-sm text-gray-500 hover:text-red-600">Keluar</button>
                    </form>
                </div>
            </div>
        </div>

        {{-- Mobile menu --}}
        <div class="sm:hidden border-t border-gray-100 px-4 py-2 flex space-x-2 overflow-x-auto">
            @if(auth()->user()->isMember())
                <a href="{{ route('member.jadwal') }}" class="whitespace-nowrap px-3 py-1.5 rounded text-sm {{ request()->routeIs('member.jadwal*') ? 'bg-gray-900 text-white' : 'text-gray-600' }}">Jadwal</a>
                <a href="{{ route('member.booking') }}" class="whitespace-nowrap px-3 py-1.5 rounded text-sm {{ request()->routeIs('member.booking*') ? 'bg-gray-900 text-white' : 'text-gray-600' }}">Booking</a>
            @elseif(auth()->user()->isPelatih())
                <a href="{{ route('pelatih.sesi') }}" class="whitespace-nowrap px-3 py-1.5 rounded text-sm {{ request()->routeIs('pelatih.*') ? 'bg-gray-900 text-white' : 'text-gray-600' }}">Sesi</a>
            @elseif(auth()->user()->isAdmin())
                <a href="{{ route('admin.langganan.index') }}" class="whitespace-nowrap px-3 py-1.5 rounded text-sm {{ request()->routeIs('admin.langganan*') ? 'bg-gray-900 text-white' : 'text-gray-600' }}">Langganan</a>
                <a href="{{ route('admin.paket.index') }}" class="whitespace-nowrap px-3 py-1.5 rounded text-sm {{ request()->routeIs('admin.paket*') ? 'bg-gray-900 text-white' : 'text-gray-600' }}">Paket</a>
                <a href="{{ route('admin.sesi.index') }}" class="whitespace-nowrap px-3 py-1.5 rounded text-sm {{ request()->routeIs('admin.sesi*') ? 'bg-gray-900 text-white' : 'text-gray-600' }}">Sesi</a>
                <a href="{{ route('admin.laporan') }}" class="whitespace-nowrap px-3 py-1.5 rounded text-sm {{ request()->routeIs('admin.laporan*') ? 'bg-gray-900 text-white' : 'text-gray-600' }}">Laporan</a>
            @endif
        </div>
    </nav>
    @endauth

    {{-- Flash messages --}}
    @if(session('success'))
        <div class="max-w-7xl mx-auto px-4 sm:px-6 mt-4">
            <div class="bg-green-50 border border-green-200 rounded-lg p-4 text-sm text-green-700">
                ✅ {{ session('success') }}
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="max-w-7xl mx-auto px-4 sm:px-6 mt-4">
            <div class="bg-red-50 border border-red-200 rounded-lg p-4 text-sm text-red-700">
                ❌ {{ session('error') }}
            </div>
        </div>
    @endif

    {{-- Konten halaman --}}
    <main>
        @yield('content')
    </main>

    {{-- Footer --}}
    @auth
    <footer class="border-t border-gray-200 mt-12 py-6 text-center text-sm text-gray-500">
        <p><strong>RingBook</strong> · Sistem Reservasi & Manajemen Gym Tinju Modern</p>
        <p class="mt-1">© 2026 RingBook Indonesia. Hak cipta dilindungi undang-undang.</p>
    </footer>
    @endauth

    @stack('scripts')
</body>
</html>
