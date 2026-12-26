<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Kehadiran;
use App\Models\Langganan;
use App\Models\Paket;
use App\Models\Sesi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature Test Tahap 8 — Halaman Pelengkap:
 * - FR-12: Riwayat latihan member (tanggal, jam, pelatih, sisa kuota, masa berlaku, filter hadir/bulan ini)
 * - FR-13: Jadwal dan peserta pelatih (/pelatih/jadwal)
 * - FR-14: Laporan admin (/admin/laporan — kehadiran, keterisian per periode, langganan berakhir ≤ 7 hari)
 */
class HalamanPelengkapTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $pelatih1;
    private User $pelatih2;
    private Paket $paketReguler;
    private Paket $paketUnlimited;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin', 'nama' => 'Chief Manager']);
        $this->pelatih1 = User::factory()->create([
            'role' => 'pelatih',
            'nama' => 'Coach Andi',
            'spesialisasi' => 'Boxing Dasar',
        ]);
        $this->pelatih2 = User::factory()->create([
            'role' => 'pelatih',
            'nama' => 'Coach Maya',
            'spesialisasi' => 'Cardio Boxing',
        ]);
        $this->paketReguler = Paket::create([
            'nama' => 'Standard 8x',
            'jumlah_kunjungan' => 8,
            'masa_berlaku' => 30,
            'harga' => 750000,
            'status' => 'aktif',
        ]);
        $this->paketUnlimited = Paket::create([
            'nama' => 'Unlimited',
            'jumlah_kunjungan' => null,
            'masa_berlaku' => 30,
            'harga' => 1200000,
            'status' => 'aktif',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_fr12_member_melihat_riwayat_latihan_lengkap_dengan_jam_pelatih_dan_filter(): void
    {
        Carbon::setTestNow('2026-11-15 10:00:00');

        $member = User::factory()->create(['role' => 'member', 'nama' => 'Andi Pratama']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 6,
            'tanggal_berakhir' => '2026-12-05',
            'status' => 'aktif',
        ]);

        // Sesi hadir bulan ini
        $sesiHadir = Sesi::create([
            'pelatih_id' => $this->pelatih1->id,
            'tanggal' => '2026-11-12',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);
        $bHadir = Booking::create([
            'user_id' => $member->id,
            'sesi_id' => $sesiHadir->id,
            'langganan_id' => $langganan->id,
            'status' => 'hadir',
            'kode_qr' => 'RB-RIW01-AAA',
        ]);
        Kehadiran::create([
            'booking_id' => $bHadir->id,
            'dicatat_oleh' => $this->pelatih1->id,
            'waktu_checkin' => '2026-11-12 07:54:00',
            'metode' => 'qr',
        ]);

        // Sesi no-show bulan lalu
        $sesiLalu = Sesi::create([
            'pelatih_id' => $this->pelatih2->id,
            'tanggal' => '2026-10-20',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);
        Booking::create([
            'user_id' => $member->id,
            'sesi_id' => $sesiLalu->id,
            'langganan_id' => $langganan->id,
            'status' => 'no_show',
            'kode_qr' => 'RB-RIW02-BBB',
        ]);

        // Semua riwayat: tanggal, jam, pelatih, sisa kuota, dan masa berlaku tampil
        $this->actingAs($member)
            ->get('/member/booking')
            ->assertOk()
            ->assertSee('12 Nov 2026')
            ->assertSee('08:00-09:00 WIB')
            ->assertSee('Coach Andi')
            ->assertSee('07.54 WIB (QR)')
            ->assertSee('20 Okt 2026')
            ->assertSee('Coach Maya')
            ->assertSee('5 Des 2026')
            ->assertSee('6 Sesi');

        // Filter Hadir: hanya sesi hadir yang tampil
        $this->actingAs($member)
            ->get('/member/booking?riwayat=hadir')
            ->assertOk()
            ->assertSee('12 Nov 2026')
            ->assertDontSee('20 Okt 2026');

        // Filter Bulan Ini: sesi Oktober tidak tampil
        $this->actingAs($member)
            ->get('/member/booking?riwayat=bulan_ini')
            ->assertOk()
            ->assertSee('12 Nov 2026')
            ->assertDontSee('20 Okt 2026');
    }

    public function test_fr13_pelatih_melihat_jadwal_dan_peserta_miliknya_saja(): void
    {
        Carbon::setTestNow('2026-11-15 08:00:00');

        $m1 = User::factory()->create(['role' => 'member', 'nama' => 'Budi Santoso']);
        $m2 = User::factory()->create(['role' => 'member', 'nama' => 'Rina Putri']);
        $mWait = User::factory()->create(['role' => 'member', 'nama' => 'Siti Waitlist']);

        foreach ([$m1, $m2, $mWait] as $m) {
            Langganan::create([
                'user_id' => $m->id,
                'paket_id' => $this->paketReguler->id,
                'sisa_kuota' => 4,
                'tanggal_berakhir' => '2026-12-15',
                'status' => 'aktif',
            ]);
        }

        // Sesi mendatang milik pelatih1
        $sesiAktif = Sesi::create([
            'pelatih_id' => $this->pelatih1->id,
            'tanggal' => '2026-11-15',
            'jam_mulai' => '10:00:00',
            'jam_selesai' => '11:00:00',
            'kapasitas' => 1,
            'status' => 'aktif',
        ]);
        Booking::create([
            'user_id' => $m1->id,
            'sesi_id' => $sesiAktif->id,
            'langganan_id' => $m1->langganan()->first()->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-JAD01-AAA',
        ]);
        Booking::create([
            'user_id' => $mWait->id,
            'sesi_id' => $sesiAktif->id,
            'langganan_id' => $mWait->langganan()->first()->id,
            'status' => 'waitlist',
            'nomor_antrean' => 1,
        ]);

        // Sesi selesai milik pelatih1
        $sesiSelesai = Sesi::create([
            'pelatih_id' => $this->pelatih1->id,
            'tanggal' => '2026-11-14',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 5,
            'status' => 'aktif',
        ]);
        $bHadir = Booking::create([
            'user_id' => $m2->id,
            'sesi_id' => $sesiSelesai->id,
            'langganan_id' => $m2->langganan()->first()->id,
            'status' => 'hadir',
            'kode_qr' => 'RB-JAD02-BBB',
        ]);
        Kehadiran::create([
            'booking_id' => $bHadir->id,
            'dicatat_oleh' => $this->pelatih1->id,
            'waktu_checkin' => '2026-11-14 07:55:00',
            'metode' => 'manual',
        ]);

        // Sesi milik pelatih2 (tidak boleh muncul di jadwal pelatih1)
        $sesiLain = Sesi::create([
            'pelatih_id' => $this->pelatih2->id,
            'tanggal' => '2026-11-15',
            'jam_mulai' => '16:00:00',
            'jam_selesai' => '17:00:00',
            'kapasitas' => 5,
            'status' => 'aktif',
        ]);

        $this->actingAs($this->pelatih1)
            ->get('/pelatih/jadwal')
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertSee('Siti Waitlist')
            ->assertSee('Waitlist #1')
            ->assertSee('10:00 - 11:00 WIB')
            ->assertDontSee('16:00 - 17:00 WIB');

        $this->actingAs($this->pelatih1)
            ->get('/pelatih/jadwal?filter=selesai')
            ->assertOk()
            ->assertSee('Rina Putri')
            ->assertSee('07.55 WIB (MANUAL)')
            ->assertDontSee('Budi Santoso');

        // Role lain ditolak 403
        $this->actingAs($m1)->get('/pelatih/jadwal')->assertStatus(403);
        $this->actingAs($this->admin)->get('/pelatih/jadwal')->assertStatus(403);
    }

    public function test_fr14_admin_melihat_laporan_periode_performa_pelatih_dan_langganan_7_hari(): void
    {
        Carbon::setTestNow('2026-11-15 12:00:00');

        $m1 = User::factory()->create(['role' => 'member', 'nama' => 'Member Hampir Habis']);
        $m2 = User::factory()->create(['role' => 'member', 'nama' => 'Member Batas 7 Hari']);
        $m3 = User::factory()->create(['role' => 'member', 'nama' => 'Member Masih Lama']);
        $m4 = User::factory()->create(['role' => 'member', 'nama' => 'Member Sudah Lewat']);

        // Berakhir 3 hari lagi (masuk laporan)
        $l1 = Langganan::create([
            'user_id' => $m1->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 2,
            'tanggal_berakhir' => '2026-11-18',
            'status' => 'aktif',
        ]);
        // Berakhir tepat 7 hari lagi (masuk laporan, paket Unlimited)
        $l2 = Langganan::create([
            'user_id' => $m2->id,
            'paket_id' => $this->paketUnlimited->id,
            'sisa_kuota' => null,
            'tanggal_berakhir' => '2026-11-22',
            'status' => 'aktif',
        ]);
        // Berakhir 8 hari lagi (TIDAK masuk)
        $l3 = Langganan::create([
            'user_id' => $m3->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 5,
            'tanggal_berakhir' => '2026-11-23',
            'status' => 'aktif',
        ]);
        // Sudah berakhir kemarin (TIDAK masuk)
        Langganan::create([
            'user_id' => $m4->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 1,
            'tanggal_berakhir' => '2026-11-14',
            'status' => 'aktif',
        ]);

        // Sesi 1 dalam periode (10 Nov): kapasitas 4, 1 hadir QR, 1 hadir Manual, 1 no-show, 1 batal
        $sesiDalam = Sesi::create([
            'pelatih_id' => $this->pelatih1->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 4,
            'status' => 'aktif',
        ]);
        $bQr = Booking::create([
            'user_id' => $m1->id,
            'sesi_id' => $sesiDalam->id,
            'langganan_id' => $l1->id,
            'status' => 'hadir',
            'kode_qr' => 'RB-LAP01-QR',
        ]);
        Kehadiran::create([
            'booking_id' => $bQr->id,
            'dicatat_oleh' => $this->pelatih1->id,
            'waktu_checkin' => '2026-11-10 07:55:00',
            'metode' => 'qr',
        ]);
        $bMan = Booking::create([
            'user_id' => $m2->id,
            'sesi_id' => $sesiDalam->id,
            'langganan_id' => $l2->id,
            'status' => 'hadir',
            'kode_qr' => 'RB-LAP02-MN',
        ]);
        Kehadiran::create([
            'booking_id' => $bMan->id,
            'dicatat_oleh' => $this->pelatih1->id,
            'waktu_checkin' => '2026-11-10 07:58:00',
            'metode' => 'manual',
        ]);
        Booking::create([
            'user_id' => $m3->id,
            'sesi_id' => $sesiDalam->id,
            'langganan_id' => $l3->id,
            'status' => 'no_show',
            'kode_qr' => 'RB-LAP03-NS',
        ]);
        Booking::create([
            'user_id' => $m4->id,
            'sesi_id' => $sesiDalam->id,
            'langganan_id' => $l3->id,
            'status' => 'batal',
        ]);

        // Sesi 2 di luar periode (Oktober) — tidak boleh ikut terhitung
        Sesi::create([
            'pelatih_id' => $this->pelatih2->id,
            'tanggal' => '2026-10-10',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 10,
            'status' => 'aktif',
        ]);

        // Sesi 3 dibatalkan dalam periode
        Sesi::create([
            'pelatih_id' => $this->pelatih1->id,
            'tanggal' => '2026-11-12',
            'jam_mulai' => '10:00:00',
            'jam_selesai' => '11:00:00',
            'kapasitas' => 6,
            'status' => 'dibatalkan',
        ]);

        // Keterisian = 3 / 4 = 75,0% | Kehadiran = 2 / 3 = 66,7%
        $this->actingAs($this->admin)
            ->get('/admin/laporan?tanggal_mulai=2026-11-01&tanggal_selesai=2026-11-30')
            ->assertOk()
            ->assertSee('75,0%')
            ->assertSee('66,7%')
            ->assertSee('1 QR · 1 manual')
            ->assertSee('1 sesi dibatalkan')
            ->assertSee('Coach Andi')
            ->assertDontSee('Coach Maya') // sesi Oktober di luar periode
            ->assertSee('Member Hampir Habis')
            ->assertSee('3 hari tersisa')
            ->assertSee('Member Batas 7 Hari')
            ->assertSee('7 hari tersisa')
            ->assertDontSee('Member Masih Lama')
            ->assertDontSee('Member Sudah Lewat');

        // Role lain ditolak 403
        $this->actingAs($m1)->get('/admin/laporan')->assertStatus(403);
        $this->actingAs($this->pelatih1)->get('/admin/laporan')->assertStatus(403);
    }

    public function test_fr14_laporan_menolak_rentang_tanggal_tidak_valid(): void
    {
        $this->actingAs($this->admin)
            ->from('/admin/laporan')
            ->get('/admin/laporan?tanggal_mulai=2026-11-20&tanggal_selesai=2026-11-10')
            ->assertRedirect('/admin/laporan')
            ->assertSessionHasErrors('tanggal_selesai');
    }
}
