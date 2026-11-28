{{-- Halaman Login: sesuai mockup login.png --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Masuk — RingBook</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="min-h-screen bg-gray-50">
    <div class="min-h-screen flex flex-col lg:flex-row">

        {{-- Sisi kiri: hero section (tersembunyi di mobile) --}}
        <div class="hidden lg:flex lg:w-3/5 bg-slate-900 text-white relative overflow-hidden">
            {{-- Overlay gelap --}}
            <div class="absolute inset-0 bg-gradient-to-br from-slate-900/95 to-slate-800/90"></div>

            <div class="relative z-10 flex flex-col justify-between p-12 w-full">
                {{-- Logo --}}
                <div class="flex items-center justify-between">
                    <div class="flex items-center space-x-2">
                        <span class="text-2xl">🥊</span>
                        <div>
                            <span class="text-xl font-bold">Ring <span class="text-red-500">Book</span></span>
                            <p class="text-xs text-gray-400 tracking-widest uppercase">Athletic Boxing Gym</p>
                        </div>
                    </div>
                    <span class="inline-flex items-center px-3 py-1 rounded-full text-xs font-medium bg-slate-800 text-green-400 border border-slate-700">
                        ● SISTEM RESERVASI AKTIF
                    </span>
                </div>

                {{-- Headline --}}
                <div class="mt-16">
                    <span class="inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium bg-slate-800/80 text-gray-300 mb-6">
                        🥊 High Performance Boxing Management
                    </span>
                    <h1 class="text-5xl font-extrabold leading-tight">
                        Booking kelas boxing, <span class="text-red-500">tanpa ribet</span>
                    </h1>
                    <p class="text-gray-400 mt-4 text-lg max-w-lg">
                        Kelola kuota latihan, pesan sesi dengan coach favoritmu, dan raih performa terbaikmu di ring.
                        Pengalaman atletik presisi dalam satu sentuhan.
                    </p>
                </div>

                {{-- Feature cards --}}
                <div class="grid grid-cols-3 gap-4 mt-12">
                    <div class="bg-slate-800/60 backdrop-blur rounded-xl p-5 border border-slate-700/50">
                        <div class="w-10 h-10 bg-slate-700 rounded-lg flex items-center justify-center mb-3 text-lg">📊</div>
                        <h3 class="font-semibold text-sm">Kuota Jelas</h3>
                        <p class="text-xs text-gray-400 mt-1">Pantau sisa kuota latihanmu</p>
                    </div>
                    <div class="bg-slate-800/60 backdrop-blur rounded-xl p-5 border border-slate-700/50">
                        <div class="w-10 h-10 bg-slate-700 rounded-lg flex items-center justify-center mb-3 text-lg">📱</div>
                        <h3 class="font-semibold text-sm">Check-in QR</h3>
                        <p class="text-xs text-gray-400 mt-1">Tunjukkan QR code ke pelatih saat tiba</p>
                    </div>
                    <div class="bg-slate-800/60 backdrop-blur rounded-xl p-5 border border-slate-700/50">
                        <div class="w-10 h-10 bg-slate-700 rounded-lg flex items-center justify-center mb-3 text-lg">⏱️</div>
                        <h3 class="font-semibold text-sm">Jadwal Real-time</h3>
                        <p class="text-xs text-gray-400 mt-1">Lihat slot sesi yang tersedia</p>
                    </div>
                </div>
            </div>
        </div>

        {{-- Sisi kanan: form login --}}
        <div class="flex-1 flex items-center justify-center p-6 lg:p-12">
            <div class="w-full max-w-md">
                {{-- Logo mobile --}}
                <div class="lg:hidden text-center mb-8">
                    <span class="text-2xl font-bold text-gray-900">🥊 Ring<span class="text-red-600">Book</span></span>
                </div>

                <div class="bg-white rounded-2xl shadow-sm border border-gray-200 p-8">
                    <h2 class="text-2xl font-bold text-gray-900">Selamat Datang Kembali</h2>
                    <p class="text-gray-500 mt-1">Masuk untuk mengakses jadwal dan kuota kelasmu</p>

                    <form method="POST" action="{{ route('login') }}" class="mt-6 space-y-5">
                        @csrf

                        {{-- Email --}}
                        <div>
                            <label for="email" class="block text-sm font-semibold text-gray-700 mb-1">Email</label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-3 flex items-center text-gray-400">✉</span>
                                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                                    class="w-full pl-10 pr-4 py-3 border border-gray-300 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-red-500 outline-none @error('email') border-red-500 @enderror"
                                    placeholder="nama@email.com">
                            </div>
                            @error('email')
                                <p class="mt-1 text-xs text-red-600">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Kata sandi --}}
                        <div>
                            <label for="password" class="block text-sm font-semibold text-gray-700 mb-1">Kata Sandi</label>
                            <div class="relative">
                                <span class="absolute inset-y-0 left-3 flex items-center text-gray-400">🔒</span>
                                <input id="password" name="password" type="password" required
                                    class="w-full pl-10 pr-12 py-3 border border-gray-300 rounded-xl text-sm focus:ring-2 focus:ring-red-500 focus:border-red-500 outline-none"
                                    placeholder="••••••••">
                                <button type="button" onclick="togglePassword()" class="absolute inset-y-0 right-3 flex items-center text-gray-400 hover:text-gray-600">
                                    👁
                                </button>
                            </div>
                        </div>

                        {{-- Ingat saya --}}
                        <div class="flex items-center">
                            <input id="ingat" name="ingat" type="checkbox" class="rounded border-gray-300 text-red-600 focus:ring-red-500">
                            <label for="ingat" class="ml-2 text-sm text-gray-600">Ingat saya</label>
                        </div>

                        {{-- Tombol masuk --}}
                        <button type="submit"
                            class="w-full bg-red-600 hover:bg-red-700 text-white font-semibold py-3 px-4 rounded-xl transition-colors text-sm uppercase tracking-wide">
                            Masuk →
                        </button>
                    </form>

                    {{-- Link daftar --}}
                    <div class="mt-6 pt-6 border-t border-gray-100 text-center">
                        <p class="text-sm text-gray-500">
                            Belum punya akun?
                            <a href="{{ route('register') }}" class="text-red-600 font-semibold hover:underline">Daftar</a>
                        </p>
                    </div>
                </div>

                {{-- Akun demo (untuk presentasi) --}}
                <div class="mt-6 bg-blue-50 border border-blue-200 rounded-xl p-4">
                    <p class="text-xs font-semibold text-blue-700 mb-2">🎓 Akun Demo (untuk presentasi)</p>
                    <div class="grid grid-cols-3 gap-2 text-xs text-blue-600">
                        <div>
                            <p class="font-medium">Admin</p>
                            <p>admin@ringbook.id</p>
                        </div>
                        <div>
                            <p class="font-medium">Pelatih</p>
                            <p>andi@ringbook.id</p>
                        </div>
                        <div>
                            <p class="font-medium">Member</p>
                            <p>andi.pratama@gmail.com</p>
                        </div>
                    </div>
                    <p class="text-xs text-blue-500 mt-2">Password semua: <strong>password</strong></p>
                </div>
            </div>
        </div>
    </div>

    <script>
        function togglePassword() {
            const input = document.getElementById('password');
            input.type = input.type === 'password' ? 'text' : 'password';
        }
    </script>
</body>
</html>
