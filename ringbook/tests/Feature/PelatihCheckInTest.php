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
 * Feature Test halaman dan endpoint Check-In Pelatih (FR-09, FR-10, FR-13).
 */
class PelatihCheckInTest extends TestCase
{
    use RefreshDatabase;

    private User $pelatih;
    private User $pelatihLain;
    private Paket $paket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pelatih = User::factory()->create([
            'role' => 'pelatih',
            'nama' => 'Coach Andi',
            'spesialisasi' => 'Boxing Dasar',
        ]);
        $this->pelatihLain = User::factory()->create([
            'role' => 'pelatih',
            'nama' => 'Coach Rudi',
            'spesialisasi' => 'Muay Thai',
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

    public function test_pelatih_dapat_melihat_sesi_dan_melakukan_checkin_qr_serta_manual(): void
    {
        Carbon::setTestNow('2026-11-10 07:50:00');

        $m1 = User::factory()->create(['role' => 'member', 'nama' => 'Rina Putri']);
        $m2 = User::factory()->create(['role' => 'member', 'nama' => 'Siti Nurhaliza']);
        $l1 = Langganan::create([
            'user_id' => $m1->id,
            'paket_id' => $this->paket->id,
            'sisa_kuota' => 8,
            'tanggal_berakhir' => '2026-12-10',
            'status' => 'aktif',
        ]);
        $l2 = Langganan::create([
            'user_id' => $m2->id,
            'paket_id' => $this->paket->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => '2026-12-10',
            'status' => 'aktif',
        ]);

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        $b1 = Booking::create([
            'user_id' => $m1->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $l1->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-SCAN1-AAA',
        ]);
        $b2 = Booking::create([
            'user_id' => $m2->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $l2->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-MAN02-BBB',
        ]);

        // Pelatih membuka halaman sesi -> tampil peserta & tombol Hadir
        $this->actingAs($this->pelatih)
            ->get('/pelatih/sesi')
            ->assertOk()
            ->assertSee('Rina Putri')
            ->assertSee('Siti Nurhaliza')
            ->assertSee('0 / 2 Hadir');

        // 1. Check-in via JSON AJAX QR scanner (m1)
        $this->actingAs($this->pelatih)
            ->postJson('/pelatih/checkin/qr', [
                'kode_qr' => 'RB-SCAN1-AAA',
                'sesi_id' => $sesi->id,
            ])
            ->assertOk()
            ->assertJson([
                'berhasil' => true,
                'booking_id' => $b1->id,
                'member' => [
                    'nama' => 'Rina Putri',
                    'sisa_kuota' => '7 Sesi',
                ],
                'statistik' => [
                    'hadir' => 1,
                    'total' => 2,
                    'persen' => 50,
                ],
            ]);

        // 2. Scan ulang QR yang sama -> ditolak 422
        $this->actingAs($this->pelatih)
            ->postJson('/pelatih/checkin/qr', [
                'kode_qr' => 'RB-SCAN1-AAA',
                'sesi_id' => $sesi->id,
            ])
            ->assertStatus(422)
            ->assertJson(['berhasil' => false]);

        // 3. Konfirmasi manual tombol Hadir (m2)
        $this->actingAs($this->pelatih)
            ->post('/pelatih/booking/' . $b2->id . '/hadir')
            ->assertRedirect(route('pelatih.sesi', ['sesi_id' => $sesi->id]))
            ->assertSessionHas('scan_sukses');

        $this->assertSame('hadir', $b2->fresh()->status);
        $this->assertSame(3, $l2->fresh()->sisa_kuota);
        $this->assertDatabaseHas('kehadiran', [
            'booking_id' => $b2->id,
            'dicatat_oleh' => $this->pelatih->id,
            'metode' => 'manual',
        ]);

        // Tingkat kehadiran sekarang 100% (2 / 2 Hadir)
        $this->actingAs($this->pelatih)
            ->get('/pelatih/sesi')
            ->assertOk()
            ->assertSee('2 / 2 Hadir')
            ->assertSee('100%');
    }

    public function test_pelatih_tidak_bisa_check_in_sesi_pelatih_lain_dan_member_ditolak_403(): void
    {
        Carbon::setTestNow('2026-11-10 07:50:00');

        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paket->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => '2026-12-10',
            'status' => 'aktif',
        ]);
        $sesiPelatihA = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);
        $booking = Booking::create([
            'user_id' => $member->id,
            'sesi_id' => $sesiPelatihA->id,
            'langganan_id' => $langganan->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-LOCK1-ZZZ',
        ]);

        // Pelatih lain gagal check-in manual maupun QR
        $this->actingAs($this->pelatihLain)
            ->post('/pelatih/booking/' . $booking->id . '/hadir')
            ->assertSessionHas('scan_gagal');

        $this->actingAs($this->pelatihLain)
            ->postJson('/pelatih/checkin/qr', ['kode_qr' => 'RB-LOCK1-ZZZ'])
            ->assertStatus(422)
            ->assertJson(['berhasil' => false]);

        $this->assertSame('terdaftar', $booking->fresh()->status);

        // Member dilarang akses endpoint check-in pelatih (403)
        $this->actingAs($member)->post('/pelatih/checkin/qr', ['kode_qr' => 'RB-LOCK1-ZZZ'])->assertStatus(403);
        $this->actingAs($member)->post('/pelatih/booking/' . $booking->id . '/hadir')->assertStatus(403);
    }

    public function test_artisan_command_menandai_no_show_otomatis_setelah_sesi_selesai(): void
    {
        Carbon::setTestNow('2026-11-10 09:05:00');

        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paket->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => '2026-12-10',
            'status' => 'aktif',
        ]);
        $sesiSelesai = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);
        $booking = Booking::create([
            'user_id' => $member->id,
            'sesi_id' => $sesiSelesai->id,
            'langganan_id' => $langganan->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-NOSHW-001',
        ]);

        $this->artisan('ringbook:proses-otomatis')->assertExitCode(0);

        $this->assertSame('no_show', $booking->fresh()->status);
        $this->assertSame(3, $langganan->fresh()->sisa_kuota);
        $this->assertSame(0, Kehadiran::count());
    }
}
