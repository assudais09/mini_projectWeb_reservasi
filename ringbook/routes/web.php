<?php

/**
 * Routes web RingBook — semua route aplikasi (FR-01 s.d. FR-14).
 *
 * Struktur:
 * - Guest: login, register
 * - Auth: logout, redirect '/'
 * - Member: /member/* (cek.role:member)
 * - Pelatih: /pelatih/* (cek.role:pelatih)
 * - Admin: /admin/* (cek.role:admin)
 */

use App\Http\Controllers\Admin\LanggananController;
use App\Http\Controllers\Admin\LaporanController;
use App\Http\Controllers\Admin\PaketController;
use App\Http\Controllers\Admin\SesiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\Member\BookingController as MemberBookingController;
use App\Http\Controllers\Member\JadwalController as MemberJadwalController;
use App\Http\Controllers\Pelatih\CheckInController as PelatihCheckInController;
use Illuminate\Support\Facades\Route;

// ══════════════════════════════════════════
//  GUEST (belum login)
// ══════════════════════════════════════════
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login']);
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register']);
});

// ══════════════════════════════════════════
//  AUTH (sudah login, semua role)
// ══════════════════════════════════════════
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Redirect '/' ke dashboard sesuai role
    Route::get('/', function () {
        return match (auth()->user()->role) {
            'admin' => redirect()->route('admin.langganan.index'),
            'pelatih' => redirect()->route('pelatih.sesi'),
            'member' => redirect()->route('member.jadwal'),
        };
    })->name('home');
});

// ══════════════════════════════════════════
//  MEMBER
// ══════════════════════════════════════════
Route::middleware(['auth', 'cek.role:member'])->prefix('member')->group(function () {
    Route::get('/jadwal', [MemberJadwalController::class, 'index'])->name('member.jadwal');
    Route::get('/booking', [MemberBookingController::class, 'index'])->name('member.booking');
    Route::post('/sesi/{sesi}/reservasi', [MemberBookingController::class, 'reservasi'])->name('member.sesi.reservasi');
    Route::post('/sesi/{sesi}/waitlist', [MemberBookingController::class, 'masukWaitlist'])->name('member.sesi.waitlist');
    Route::post('/booking/{booking}/batalkan', [MemberBookingController::class, 'batalkan'])->name('member.booking.batalkan');
    Route::post('/booking/{booking}/reschedule', [MemberBookingController::class, 'reschedule'])->name('member.booking.reschedule');
    Route::post('/booking/{booking}/konfirmasi', [MemberBookingController::class, 'konfirmasiWaitlist'])->name('member.booking.konfirmasi');
});

// ══════════════════════════════════════════
//  PELATIH
// ══════════════════════════════════════════
Route::middleware(['auth', 'cek.role:pelatih'])->prefix('pelatih')->group(function () {
    Route::get('/sesi', [PelatihCheckInController::class, 'index'])->name('pelatih.sesi');
    Route::get('/jadwal', [PelatihCheckInController::class, 'jadwal'])->name('pelatih.jadwal');
    Route::post('/checkin/qr', [PelatihCheckInController::class, 'scanQr'])->name('pelatih.checkin.qr');
    Route::post('/booking/{booking}/hadir', [PelatihCheckInController::class, 'checkInManual'])->name('pelatih.booking.hadir');
});

// ══════════════════════════════════════════
//  ADMIN
// ══════════════════════════════════════════
Route::middleware(['auth', 'cek.role:admin'])->prefix('admin')->group(function () {
    // Aktivasi Langganan (FR-03)
    Route::get('/langganan', [LanggananController::class, 'index'])->name('admin.langganan.index');
    Route::post('/langganan', [LanggananController::class, 'store'])->name('admin.langganan.store');
    Route::patch('/langganan/{langganan}/nonaktifkan', [LanggananController::class, 'nonaktifkan'])->name('admin.langganan.nonaktifkan');

    // Kelola Paket (FR-02)
    Route::get('/paket', [PaketController::class, 'index'])->name('admin.paket.index');
    Route::post('/paket', [PaketController::class, 'store'])->name('admin.paket.store');
    Route::put('/paket/{paket}', [PaketController::class, 'update'])->name('admin.paket.update');
    Route::patch('/paket/{paket}/toggle-status', [PaketController::class, 'toggleStatus'])->name('admin.paket.toggle');

    // Kelola Jadwal Kelas / Sesi (FR-04)
    Route::get('/sesi', [SesiController::class, 'index'])->name('admin.sesi.index');
    Route::post('/sesi', [SesiController::class, 'store'])->name('admin.sesi.store');
    Route::put('/sesi/{sesi}', [SesiController::class, 'update'])->name('admin.sesi.update');
    Route::patch('/sesi/{sesi}/batalkan', [SesiController::class, 'batalkan'])->name('admin.sesi.batalkan');

    // Laporan kehadiran, keterisian, dan langganan segera berakhir (FR-14)
    Route::get('/laporan', [LaporanController::class, 'index'])->name('admin.laporan');
});
