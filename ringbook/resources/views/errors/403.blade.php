{{-- Halaman 403 Forbidden: akses ditolak karena role tidak sesuai (NFR-02) --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>403 — Akses Ditolak</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>body { font-family: 'Inter', sans-serif; }</style>
</head>
<body class="min-h-screen bg-gray-50 flex items-center justify-center p-6">
    <div class="text-center max-w-md">
        <div class="text-6xl mb-4">🚫</div>
        <h1 class="text-4xl font-bold text-gray-900">403</h1>
        <h2 class="text-xl font-semibold text-gray-700 mt-2">Akses Ditolak</h2>
        <p class="text-gray-500 mt-3">{{ $exception->getMessage() ?: 'Anda tidak memiliki akses ke halaman ini.' }}</p>

        <div class="mt-6 flex justify-center space-x-3">
            <a href="javascript:history.back()"
                class="px-4 py-2 bg-gray-200 text-gray-700 rounded-lg text-sm font-medium hover:bg-gray-300 transition-colors">
                ← Kembali
            </a>
            @auth
                <a href="{{ url('/') }}"
                    class="px-4 py-2 bg-red-600 text-white rounded-lg text-sm font-medium hover:bg-red-700 transition-colors">
                    Ke Beranda
                </a>
            @else
                <a href="{{ route('login') }}"
                    class="px-4 py-2 bg-red-600 text-white rounded-lg text-sm font-medium hover:bg-red-700 transition-colors">
                    Masuk
                </a>
            @endauth
        </div>
    </div>
</body>
</html>
