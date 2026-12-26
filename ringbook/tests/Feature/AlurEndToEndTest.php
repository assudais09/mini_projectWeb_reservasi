<?php

namespace Tests\Feature;

use App\Mail\NotifikasiEmail;
use App\Models\Booking;
use App\Models\Langganan;
use App\Models\LogKuota;
use App\Models\Paket;
use App\Models\Sesi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Feature Test End-to-End & Kinerja (Tahap 9 — NFR-01, NFR-06, alur penuh §8 SPEC).
 */
class AlurEndToEndTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_alur_lengkap_daftar_aktivasi_booking_batal_waitlist_checkin_noshow_laporan(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-11-10 08:00:00');

        // 1. Seed akun admin, pelatih, dan paket
        $admin = User::factory()->create(['role' => 'admin', 'nama' => 'Chief Manager']);
        $pelatih = User::factory()->create([
            'role' => 'pelatih',
            'nama' => 'Coach Andi',
            'spesialisasi' => 'Boxing Dasar',
        ]);
        $paket = Paket::create([
            'nama' => 'Basic 4x',
            'jumlah_kunjungan' => 4,
            'masa_berlaku' => 30,
            'harga' => 450000,
            'status' => 'aktif',
        ]);

        // 2. Member A & Member B mendaftar mandiri (selalu role member)
        $this->post('/register', [
            'nama' => 'Member Alpha',
            'email' => 'alpha@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('member.jadwal'));
        $memberA = User::where('email', 'alpha@example.com')->firstOrFail();
        $this->assertSame('member', $memberA->role);
        $this->post('/logout');

        $this->post('/register', [
            'nama' => 'Member Beta',
            'email' => 'beta@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect(route('member.jadwal'));
        $memberB = User::where('email', 'beta@example.com')->firstOrFail();
        $this->post('/logout');

        // 3. Admin membuat 2 sesi: sesi 1 (kapasitas 1, jam 16:00) & sesi 2 (kapasitas 2, jam 18:00)
        $this->actingAs($admin)->post('/admin/sesi', [
            'pelatih_id' => $pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '16:00',
            'kapasitas' => 1,
        ])->assertRedirect(route('admin.sesi.index'));

        $this->actingAs($admin)->post('/admin/sesi', [
            'pelatih_id' => $pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '18:00',
            'kapasitas' => 2,
        ])->assertRedirect(route('admin.sesi.index'));

        $sesi1 = Sesi::where('jam_mulai', '16:00:00')->firstOrFail();
        $sesi2 = Sesi::where('jam_mulai', '18:00:00')->firstOrFail();

        // 4. Member A belum punya langganan aktif -> reservasi ditolak
        $this->actingAs($memberA)
            ->post('/member/sesi/' . $sesi1->id . '/reservasi')
            ->assertSessionHas('error');
        $this->assertSame(0, Booking::count());

        // 5. Admin mengaktifkan langganan untuk Member A & Member B
        $this->actingAs($admin)->post('/admin/langganan', [
            'user_id' => $memberA->id,
            'paket_id' => $paket->id,
            'tanggal_mulai' => '2026-11-10',
        ])->assertRedirect(route('admin.langganan.index'));

        $this->actingAs($admin)->post('/admin/langganan', [
            'user_id' => $memberB->id,
            'paket_id' => $paket->id,
            'tanggal_mulai' => '2026-11-10',
        ])->assertRedirect(route('admin.langganan.index'));

        $langA = Langganan::where('user_id', $memberA->id)->firstOrFail();
        $langB = Langganan::where('user_id', $memberB->id)->firstOrFail();

        // 6. Member A booking sesi 1 -> berhasil & QR terbit
        $this->actingAs($memberA)
            ->post('/member/sesi/' . $sesi1->id . '/reservasi')
            ->assertRedirect(route('member.booking'));
        $bookingA1 = Booking::where('user_id', $memberA->id)->where('sesi_id', $sesi1->id)->firstOrFail();
        $this->assertSame('terdaftar', $bookingA1->status);
        $this->assertNotNull($bookingA1->kode_qr);

        // Member B melihat sesi 1 penuh -> masuk waitlist #1
        $this->actingAs($memberB)
            ->post('/member/sesi/' . $sesi1->id . '/waitlist')
            ->assertRedirect(route('member.booking'));
        $bookingB1 = Booking::where('user_id', $memberB->id)->where('sesi_id', $sesi1->id)->firstOrFail();
        $this->assertSame('waitlist', $bookingB1->status);
        $this->assertSame(1, $bookingB1->nomor_antrean);

        // 7. Member A membatalkan sesi 1 pada 10:00 (6 jam sebelum sesi) -> kuota kembali, Member B naik
        Carbon::setTestNow('2026-11-10 10:00:00');
        $this->actingAs($memberA)
            ->post('/member/booking/' . $bookingA1->id . '/batalkan')
            ->assertRedirect(route('member.booking'));

        $this->assertSame('batal', $bookingA1->fresh()->status);
        $this->assertSame(4, $langA->fresh()->sisa_kuota);
        $this->assertSame('menunggu_konfirmasi', $bookingB1->fresh()->status);
        Mail::assertSent(NotifikasiEmail::class, fn ($m) => $m->hasTo($memberB->email));

        // 8. Member B mengonfirmasi slot pada 10:15 (dalam 30 menit) -> terdaftar + QR terbit
        Carbon::setTestNow('2026-11-10 10:15:00');
        $this->actingAs($memberB)
            ->post('/member/booking/' . $bookingB1->id . '/konfirmasi')
            ->assertRedirect(route('member.booking'));
        $bookingB1->refresh();
        $this->assertSame('terdaftar', $bookingB1->status);
        $this->assertNotNull($bookingB1->kode_qr);

        // Member A booking sesi 2 (tidak akan hadir -> akan jadi no-show)
        $this->actingAs($memberA)->post('/member/sesi/' . $sesi2->id . '/reservasi');
        $bookingA2 = Booking::where('user_id', $memberA->id)->where('sesi_id', $sesi2->id)->firstOrFail();

        // 9. Pukul 15:15 (45 menit sebelum sesi 1) -> scheduler kirim email pengingat 1 jam
        Carbon::setTestNow('2026-11-10 15:15:00');
        $this->artisan('ringbook:proses-otomatis')->assertExitCode(0);
        $this->assertTrue($bookingB1->fresh()->notif_pengingat_terkirim);
        $this->assertFalse($bookingA2->fresh()->notif_pengingat_terkirim);

        // 10. Pelatih check-in QR untuk Member B pada sesi 1 (15:55)
        Carbon::setTestNow('2026-11-10 15:55:00');
        $this->actingAs($pelatih)
            ->postJson('/pelatih/checkin/qr', [
                'kode_qr' => $bookingB1->kode_qr,
                'sesi_id' => $sesi1->id,
            ])
            ->assertOk()
            ->assertJson(['berhasil' => true]);

        $this->assertSame('hadir', $bookingB1->fresh()->status);
        $this->assertSame(3, $langB->fresh()->sisa_kuota);

        // 11. Pukul 19:05 (setelah sesi 2 selesai jam 19:00) -> scheduler tandai Member A no-show & hangus kuota
        Carbon::setTestNow('2026-11-10 19:05:00');
        $this->artisan('ringbook:proses-otomatis')->assertExitCode(0);

        $this->assertSame('no_show', $bookingA2->fresh()->status);
        $this->assertSame(3, $langA->fresh()->sisa_kuota);

        // 12. Verifikasi riwayat latihan Member B (FR-12)
        $this->actingAs($memberB)
            ->get('/member/booking?riwayat=hadir')
            ->assertOk()
            ->assertSee('Coach Andi')
            ->assertSee('15.55 WIB (QR)')
            ->assertSee('3 Sesi');

        // 13. Verifikasi laporan Admin (FR-14): 2 sesi, total kapasitas 3, terisi 2 (66,7%), 1 hadir & 1 no-show (50,0%)
        $this->actingAs($admin)
            ->get('/admin/laporan?tanggal_mulai=2026-11-01&tanggal_selesai=2026-11-30')
            ->assertOk()
            ->assertSee('66,7%')
            ->assertSee('50,0%')
            ->assertSee('1 QR · 0 manual');

        // 14. Verifikasi jejak audit log_kuota (NFR-06) untuk Member A & Member B
        $this->assertDatabaseHas('log_kuota', ['langganan_id' => $langA->id, 'jenis' => 'aktivasi', 'dicatat_oleh' => $admin->id]);
        $this->assertDatabaseHas('log_kuota', ['langganan_id' => $langA->id, 'booking_id' => $bookingA1->id, 'jenis' => 'dikembalikan']);
        $this->assertDatabaseHas('log_kuota', ['langganan_id' => $langA->id, 'booking_id' => $bookingA2->id, 'jenis' => 'hangus', 'dicatat_oleh' => null]);
        $this->assertDatabaseHas('log_kuota', ['langganan_id' => $langB->id, 'booking_id' => $bookingB1->id, 'jenis' => 'ditahan', 'dicatat_oleh' => null]);
        $this->assertDatabaseHas('log_kuota', ['langganan_id' => $langB->id, 'booking_id' => $bookingB1->id, 'jenis' => 'terpakai', 'dicatat_oleh' => $pelatih->id]);
        $this->assertGreaterThanOrEqual(7, LogKuota::count());
    }

    public function test_nfr01_kinerja_daftar_sesi_dan_booking_di_bawah_3_detik_pada_100_sesi_dan_50_pengguna(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');

        $admin = User::factory()->create(['role' => 'admin']);
        $pelatihList = User::factory()->count(4)->create([
            'role' => 'pelatih',
            'spesialisasi' => 'Boxing',
        ]);
        $members = User::factory()->count(45)->create(['role' => 'member']);

        $paket = Paket::create([
            'nama' => 'Standard 8x',
            'jumlah_kunjungan' => 8,
            'masa_berlaku' => 30,
            'harga' => 750000,
            'status' => 'aktif',
        ]);

        foreach ($members as $m) {
            Langganan::create([
                'user_id' => $m->id,
                'paket_id' => $paket->id,
                'sisa_kuota' => 8,
                'tanggal_berakhir' => '2026-12-10',
                'status' => 'aktif',
            ]);
        }

        // Buat 100 sesi tersebar selama 20 hari (5 sesi/hari)
        $jamList = ['08:00:00', '10:00:00', '14:00:00', '16:00:00', '18:00:00'];
        $sesiIds = [];
        for ($hari = 1; $hari <= 20; $hari++) {
            $tanggal = Carbon::parse('2026-11-10')->addDays($hari)->toDateString();
            foreach ($jamList as $idx => $jamMulai) {
                $sesi = Sesi::create([
                    'pelatih_id' => $pelatihList[$idx % $pelatihList->count()]->id,
                    'tanggal' => $tanggal,
                    'jam_mulai' => $jamMulai,
                    'jam_selesai' => Carbon::createFromFormat('H:i:s', $jamMulai)->addMinutes(60)->format('H:i:s'),
                    'kapasitas' => 10,
                    'status' => 'aktif',
                ]);
                $sesiIds[] = $sesi->id;
            }
        }

        $this->assertSame(50, User::count());
        $this->assertSame(100, Sesi::count());

        $memberUji = $members->first();
        $sesiUji = Sesi::findOrFail($sesiIds[0]);

        // Ukur waktu muat daftar sesi
        $t0 = microtime(true);
        $this->actingAs($memberUji)
            ->get('/member/jadwal?tanggal=' . $sesiUji->tanggal->format('Y-m-d'))
            ->assertOk();
        $durasiJadwal = microtime(true) - $t0;

        // Ukur waktu proses booking
        $t1 = microtime(true);
        $this->actingAs($memberUji)
            ->post('/member/sesi/' . $sesiUji->id . '/reservasi')
            ->assertRedirect(route('member.booking'));
        $durasiBooking = microtime(true) - $t1;

        // Ukur waktu laporan admin
        $t2 = microtime(true);
        $this->actingAs($admin)
            ->get('/admin/laporan?tanggal_mulai=2026-11-01&tanggal_selesai=2026-12-31')
            ->assertOk();
        $durasiLaporan = microtime(true) - $t2;

        $this->assertLessThan(3.0, $durasiJadwal, "Daftar sesi melebihi 3 detik: {$durasiJadwal}s");
        $this->assertLessThan(3.0, $durasiBooking, "Proses booking melebihi 3 detik: {$durasiBooking}s");
        $this->assertLessThan(3.0, $durasiLaporan, "Laporan admin melebihi 3 detik: {$durasiLaporan}s");
    }
}
