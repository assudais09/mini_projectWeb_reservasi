<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Langganan;
use App\Models\Paket;
use App\Models\Sesi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature Test alur HTTP Pembatalan & Reschedule oleh member (FR-06, FR-07).
 */
class BatalRescheduleMemberTest extends TestCase
{
    use RefreshDatabase;

    private User $pelatih;
    private Paket $paket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pelatih = User::factory()->create([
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

    public function test_member_dapat_batalkan_booking_dan_tinggalkan_waitlist_lewat_http(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');

        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paket->id,
            'sisa_kuota' => 8,
            'tanggal_berakhir' => '2026-12-10',
            'status' => 'aktif',
        ]);
        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '16:00:00',
            'jam_selesai' => '17:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        // Booking dulu
        $this->actingAs($member)->post('/member/sesi/' . $sesi->id . '/reservasi');
        $booking = Booking::where('user_id', $member->id)->firstOrFail();

        // Batalkan pada 10:00 (6 jam sebelum 16:00 → kuota kembali)
        Carbon::setTestNow('2026-11-10 10:00:00');
        $this->actingAs($member)
            ->post('/member/booking/' . $booking->id . '/batalkan')
            ->assertRedirect(route('member.booking'))
            ->assertSessionHas('success');

        $this->assertSame('batal', $booking->fresh()->status);
        $this->assertSame(8, $langganan->fresh()->kuotaTersedia());

        // Cek tampilan riwayat latihan di halaman Booking Saya
        $this->actingAs($member)
            ->get('/member/booking')
            ->assertOk()
            ->assertSee('(kuota dikembalikan)');

        // Test Tinggalkan Antrean waitlist
        $sesiPenuh = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-11',
            'jam_mulai' => '16:00:00',
            'jam_selesai' => '17:00:00',
            'kapasitas' => 1,
            'status' => 'aktif',
        ]);
        $memberLain = User::factory()->create(['role' => 'member']);
        $langLain = Langganan::create([
            'user_id' => $memberLain->id,
            'paket_id' => $this->paket->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => '2026-12-10',
            'status' => 'aktif',
        ]);
        Booking::create([
            'user_id' => $memberLain->id,
            'sesi_id' => $sesiPenuh->id,
            'langganan_id' => $langLain->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-OTHER-001',
        ]);

        $this->actingAs($member)->post('/member/sesi/' . $sesiPenuh->id . '/waitlist');
        $waitlist = Booking::where('user_id', $member->id)->where('sesi_id', $sesiPenuh->id)->firstOrFail();

        $this->actingAs($member)
            ->post('/member/booking/' . $waitlist->id . '/batalkan')
            ->assertRedirect(route('member.booking'))
            ->assertSessionHas('success');

        $this->assertSame('batal', $waitlist->fresh()->status);
        $this->assertSame(8, $langganan->fresh()->sisa_kuota);
    }

    public function test_member_dapat_reschedule_booking_lewat_http(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');

        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paket->id,
            'sisa_kuota' => 8,
            'tanggal_berakhir' => '2026-12-10',
            'status' => 'aktif',
        ]);
        $sesiAsal = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);
        $sesiTujuan = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-12',
            'jam_mulai' => '09:00:00',
            'jam_selesai' => '10:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        $this->actingAs($member)->post('/member/sesi/' . $sesiAsal->id . '/reservasi');
        $booking = Booking::where('user_id', $member->id)->firstOrFail();

        // Reschedule pada 09:00 (9 jam sebelum 18:00)
        Carbon::setTestNow('2026-11-10 09:00:00');
        $this->actingAs($member)
            ->post('/member/booking/' . $booking->id . '/reschedule', [
                'sesi_tujuan_id' => $sesiTujuan->id,
            ])
            ->assertRedirect(route('member.booking'))
            ->assertSessionHas('success');

        $booking->refresh();
        $this->assertSame($sesiTujuan->id, $booking->sesi_id);
        $this->assertSame(1, $booking->jumlah_reschedule);
        $this->assertSame(7, $langganan->fresh()->kuotaTersedia());

        // Tampilan Booking Saya menandai tombol reschedule sudah terpakai
        $this->actingAs($member)
            ->get('/member/booking')
            ->assertOk()
            ->assertSee('Sudah Reschedule');
    }

    public function test_member_tidak_bisa_batalkan_atau_reschedule_booking_milik_orang_lain(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');

        $pemilik = User::factory()->create(['role' => 'member']);
        $penyerang = User::factory()->create(['role' => 'member']);
        $lang = Langganan::create([
            'user_id' => $pemilik->id,
            'paket_id' => $this->paket->id,
            'sisa_kuota' => 8,
            'tanggal_berakhir' => '2026-12-10',
            'status' => 'aktif',
        ]);
        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);
        $sesiTujuan = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-12',
            'jam_mulai' => '09:00:00',
            'jam_selesai' => '10:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        $booking = Booking::create([
            'user_id' => $pemilik->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $lang->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-OWN01-ABC',
        ]);

        $this->actingAs($penyerang)
            ->post('/member/booking/' . $booking->id . '/batalkan')
            ->assertRedirect(route('member.booking'))
            ->assertSessionHas('error');

        $this->actingAs($penyerang)
            ->post('/member/booking/' . $booking->id . '/reschedule', ['sesi_tujuan_id' => $sesiTujuan->id])
            ->assertRedirect(route('member.booking'))
            ->assertSessionHas('error');

        $this->assertSame('terdaftar', $booking->fresh()->status);
        $this->assertSame($sesi->id, $booking->fresh()->sesi_id);
    }
}
