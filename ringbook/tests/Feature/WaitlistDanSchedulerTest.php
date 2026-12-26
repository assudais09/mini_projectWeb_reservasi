<?php

namespace Tests\Feature;

use App\Mail\NotifikasiEmail;
use App\Models\Booking;
use App\Models\Langganan;
use App\Models\Paket;
use App\Models\Sesi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Feature Test alur lengkap Waitlist Otomatis, Konfirmasi Slot HTTP, dan Laravel Scheduler (FR-08, FR-11, NFR-05).
 */
class WaitlistDanSchedulerTest extends TestCase
{
    use RefreshDatabase;

    private User $pelatih;
    private Paket $paket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pelatih = User::factory()->create([
            'role' => 'pelatih',
            'nama' => 'Coach Maya',
            'spesialisasi' => 'Cardio Boxing',
        ]);
        $this->paket = Paket::create([
            'nama' => 'Standard 8x',
            'jumlah_kunjungan' => 8,
            'masa_berlaku' => 30,
            'harga' => 750000,
            'status' => 'aktif',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_alur_http_waitlist_promosi_email_dan_konfirmasi_slot(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-11-10 08:00:00');

        $m1 = User::factory()->create(['role' => 'member']);
        $m2 = User::factory()->create(['role' => 'member']);
        $m3 = User::factory()->create(['role' => 'member']);

        foreach ([$m1, $m2, $m3] as $m) {
            Langganan::create([
                'user_id' => $m->id,
                'paket_id' => $this->paket->id,
                'sisa_kuota' => 8,
                'tanggal_berakhir' => '2026-12-10',
                'status' => 'aktif',
            ]);
        }

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 1,
            'status' => 'aktif',
        ]);

        // m1 booking slot tunggal, m2 & m3 masuk waitlist
        $this->actingAs($m1)->post('/member/sesi/' . $sesi->id . '/reservasi');
        $this->actingAs($m2)->post('/member/sesi/' . $sesi->id . '/waitlist');
        $this->actingAs($m3)->post('/member/sesi/' . $sesi->id . '/waitlist');

        $b1 = Booking::where('user_id', $m1->id)->firstOrFail();
        $b2 = Booking::where('user_id', $m2->id)->firstOrFail();
        $b3 = Booking::where('user_id', $m3->id)->firstOrFail();

        // m1 membatalkan pada 09:00 -> m2 otomatis naik ke menunggu_konfirmasi & menerima email
        Carbon::setTestNow('2026-11-10 09:00:00');
        $this->actingAs($m1)->post('/member/booking/' . $b1->id . '/batalkan');

        $this->assertSame('menunggu_konfirmasi', $b2->fresh()->status);
        Mail::assertSent(NotifikasiEmail::class, fn ($mail) => $mail->hasTo($m2->email));

        // m2 buka Booking Saya -> melihat tombol Konfirmasi Slot
        $this->actingAs($m2)
            ->get('/member/booking')
            ->assertOk()
            ->assertSee('Menunggu konfirmasi')
            ->assertSee('Konfirmasi Slot');

        // Member lain (m3) tidak boleh mengonfirmasi booking m2
        $this->actingAs($m3)
            ->post('/member/booking/' . $b2->id . '/konfirmasi')
            ->assertRedirect(route('member.booking'))
            ->assertSessionHas('error');

        // m2 klik Konfirmasi Slot pada 09:15 -> status menjadi terdaftar dengan QR
        Carbon::setTestNow('2026-11-10 09:15:00');
        $this->actingAs($m2)
            ->post('/member/booking/' . $b2->id . '/konfirmasi')
            ->assertRedirect(route('member.booking'))
            ->assertSessionHas('success');

        $b2->refresh();
        $this->assertSame('terdaftar', $b2->status);
        $this->assertStringStartsWith('RB-', $b2->kode_qr);
        $this->assertSame('waitlist', $b3->fresh()->status);
    }

    public function test_artisan_command_dan_scheduler_memproses_waitlist_kedaluwarsa_dan_pengingat(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-11-10 08:00:00');

        $m1 = User::factory()->create(['role' => 'member']);
        $m2 = User::factory()->create(['role' => 'member']);
        $m3 = User::factory()->create(['role' => 'member']);

        foreach ([$m1, $m2, $m3] as $m) {
            Langganan::create([
                'user_id' => $m->id,
                'paket_id' => $this->paket->id,
                'sisa_kuota' => 4,
                'tanggal_berakhir' => '2026-12-10',
                'status' => 'aktif',
            ]);
        }

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 1,
            'status' => 'aktif',
        ]);

        // m1 menunggu konfirmasi yang sudah kedaluwarsa (batas 07:55), m2 masih di waitlist
        $l1 = $m1->langganan()->first();
        $b1 = Booking::create([
            'user_id' => $m1->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $l1->id,
            'status' => 'menunggu_konfirmasi',
            'batas_konfirmasi' => Carbon::parse('2026-11-10 07:55:00'),
        ]);
        $b2 = Booking::create([
            'user_id' => $m2->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $m2->langganan()->first()->id,
            'status' => 'waitlist',
            'nomor_antrean' => 1,
        ]);

        // Sesi lain jam 08:45 yang sudah terdaftar m3 (kurang dari 1 jam dari 08:00)
        $sesiSegera = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '08:45:00',
            'jam_selesai' => '09:45:00',
            'kapasitas' => 5,
            'status' => 'aktif',
        ]);
        $b3 = Booking::create([
            'user_id' => $m3->id,
            'sesi_id' => $sesiSegera->id,
            'langganan_id' => $m3->langganan()->first()->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-REM01-XYZ',
        ]);

        // Jalankan command scheduler ringbook:proses-otomatis
        $this->artisan('ringbook:proses-otomatis')->assertExitCode(0);

        $this->assertSame('batal', $b1->fresh()->status);
        $this->assertSame('menunggu_konfirmasi', $b2->fresh()->status);
        $this->assertTrue($b3->fresh()->notif_pengingat_terkirim);

        // Email terkirim ke m2 (promosi waitlist) & m3 (pengingat 1 jam sebelum sesi)
        Mail::assertSent(NotifikasiEmail::class, fn ($mail) => $mail->hasTo($m2->email));
        Mail::assertSent(NotifikasiEmail::class, fn ($mail) => $mail->hasTo($m3->email));

        // Pastikan command terdaftar di Laravel Scheduler setiap menit
        $this->artisan('schedule:list')
            ->expectsOutputToContain('ringbook:proses-otomatis')
            ->assertExitCode(0);
    }
}
