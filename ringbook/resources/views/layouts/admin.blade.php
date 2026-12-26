<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Admin Panel') — RingBook</title>

    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        body { font-family: 'Inter', sans-serif; }
    </style>
    @stack('styles')
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen">
    <div class="min-h-screen flex">

        {{-- Overlay mobile sidebar --}}
        <div id="sidebarOverlay" onclick="toggleSidebar()" class="fixed inset-0 bg-slate-900/50 z-40 hidden lg:hidden"></div>

        {{-- Sidebar Gelap (sesuai mockup admin panel.png) --}}
        <aside id="adminSidebar"
            class="print:hidden fixed lg:static inset-y-0 left-0 z-50 w-64 bg-slate-900 text-white flex flex-col justify-between transform -translate-x-full lg:translate-x-0 transition-transform duration-200 shrink-0">
            <div>
                {{-- Logo Admin Suite --}}
                <div class="p-5 flex items-center space-x-3 border-b border-slate-800">
                    <div class="w-10 h-10 bg-white rounded-xl flex items-center justify-center text-xl shrink-0">
                        🥊
                    </div>
                    <div>
                        <p class="font-bold text-base leading-tight">Ring<span class="text-red-500">Book</span></p>
                        <p class="text-[11px] tracking-widest text-slate-400 uppercase font-semibold">Admin Suite</p>
                    </div>
                </div>

                {{-- Menu Navigasi --}}
                <nav class="p-4 space-y-1.5">
                    <a href="{{ route('admin.paket.index') }}"
                       class="flex items-center space-x-3 px-4 py-3 rounded-xl text-sm font-medium transition-colors {{ request()->routeIs('admin.paket*') ? 'bg-red-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <span>📦</span>
                        <span>Paket</span>
                    </a>

                    <a href="{{ route('admin.sesi.index') }}"
                       class="flex items-center space-x-3 px-4 py-3 rounded-xl text-sm font-medium transition-colors {{ request()->routeIs('admin.sesi*') ? 'bg-red-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <span>📅</span>
                        <span>Jadwal Kelas</span>
                    </a>

                    <a href="{{ route('admin.langganan.index') }}"
                       class="flex items-center space-x-3 px-4 py-3 rounded-xl text-sm font-medium transition-colors {{ request()->routeIs('admin.langganan*') ? 'bg-red-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <span>🪪</span>
                        <span>Aktivasi Langganan</span>
                    </a>

                    <a href="{{ route('admin.laporan') }}"
                       class="flex items-center space-x-3 px-4 py-3 rounded-xl text-sm font-medium transition-colors {{ request()->routeIs('admin.laporan*') ? 'bg-red-600 text-white shadow-sm' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}">
                        <span>📊</span>
                        <span>Laporan</span>
                    </a>
                </nav>
            </div>

            {{-- Info Lokasi Gym di bawah sidebar --}}
            <div class="p-4">
                <div class="bg-slate-800/80 border border-slate-700/60 rounded-xl p-3.5">
                    <div class="flex items-center space-x-2">
                        <span class="w-2 h-2 rounded-full bg-red-500"></span>
                        <p class="text-xs font-semibold text-white">RingBook HQ Arena</p>
                    </div>
                    <p class="text-[11px] text-slate-400 mt-0.5 pl-4">Jakarta Selatan</p>
                </div>
            </div>
        </aside>

        {{-- Area Konten Utama --}}
        <div class="flex-1 flex flex-col min-w-0">
            {{-- Header Atas --}}
            <header class="print:hidden bg-white border-b border-slate-200 sticky top-0 z-30">
                <div class="px-4 sm:px-8 h-16 flex items-center justify-between gap-3">
                    <div class="flex items-center space-x-3 min-w-0">
                        <button type="button" onclick="toggleSidebar()"
                            class="lg:hidden p-2 rounded-lg border border-slate-200 text-slate-600 hover:bg-slate-100"
                            aria-label="Buka menu">
                            ☰
                        </button>
                        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-red-600 text-white tracking-wide shrink-0">
                            ADMIN PANEL
                        </span>
                        <span class="hidden sm:inline text-sm text-slate-500 truncate">
                            Portal Manajemen Operasional Gym
                        </span>
                    </div>

                    <div class="flex items-center space-x-4 shrink-0">
                        <div class="text-right hidden sm:block">
                            <p class="text-sm font-semibold text-slate-800 leading-tight">{{ auth()->user()->nama }}</p>
                            <p class="text-xs text-slate-400">{{ auth()->user()->email }}</p>
                        </div>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit"
                                class="px-3 py-1.5 rounded-lg border border-slate-200 text-xs font-medium text-slate-600 hover:text-red-600 hover:border-red-200 transition-colors">
                                Keluar
                            </button>
                        </form>
                    </div>
                </div>
            </header>

            {{-- Flash Message & Error Validasi --}}
            <div class="px-4 sm:px-8 pt-4 space-y-3">
                @if(session('success'))
                    <div class="bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-xl px-4 py-3 text-sm">
                        ✅ {{ session('success') }}
                    </div>
                @endif

                @if(session('error'))
                    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm">
                        ❌ {{ session('error') }}
                    </div>
                @endif

                @if($errors->any())
                    <div class="bg-red-50 border border-red-200 text-red-700 rounded-xl px-4 py-3 text-sm">
                        <p class="font-semibold mb-1">Periksa kembali input Anda:</p>
                        <ul class="list-disc list-inside space-y-0.5">
                            @foreach($errors->all() as $err)
                                <li>{{ $err }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>

            {{-- Isi Halaman --}}
            <main class="flex-1 px-4 sm:px-8 py-6">
                @yield('content')
            </main>

            <footer class="print:hidden border-t border-slate-200 px-8 py-4 text-center text-xs text-slate-400">
                RingBook · Sistem Reservasi & Manajemen Gym Tinju Modern · © 2026 RingBook Indonesia
            </footer>
        </div>
    </div>

    <script>
        function toggleSidebar() {
            const sidebar = document.getElementById('adminSidebar');
            const overlay = document.getElementById('sidebarOverlay');
            sidebar.classList.toggle('-translate-x-full');
            overlay.classList.toggle('hidden');
        }
    </script>
    @stack('scripts')
</body>
</html>
