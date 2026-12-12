<?php

namespace Tests\Unit;

use App\Models\Booking;
use App\Models\Langganan;
use App\Models\LogKuota;
use App\Models\Paket;
use App\Models\Sesi;
use App\Models\User;
use App\Services\BookingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Support\FakeNotifikasi;
use Tests\TestCase;

/**
 * Unit Test BookingService::reservasi() dan masukWaitlist() (§12 SPEC Skenario #2-#5).
 * Menggunakan FakeNotifikasi agar tidak memicu pengiriman email asli.
 */
class BookingServiceReservasiTest extends TestCase
{
    use RefreshDatabase;

    private BookingService $service;
    private FakeNotifikasi $fakeNotif;
    private User $pelatih;
    private Paket $paketReguler;
    private Paket $paketUnlimited;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeNotif = new FakeNotifikasi();
        $this->service = new BookingService($this->fakeNotif);

        $this->pelatih = User::factory()->create(['role' => 'pelatih', 'spesialisasi' => 'Boxing Dasar']);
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

    public function test_skenario_2_reservasi_berhasil_menahan_kuota_dan_terbitkan_qr(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 8,
            'tanggal_berakhir' => now()->addDays(20),
            'status' => 'aktif',
        ]);
        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => now()->addDay()->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        $hasil = $this->service->reservasi($member, $sesi);

        $this->assertSame('berhasil', $hasil['status']);
        $this->assertFalse($hasil['tawarkan_waitlist']);
        $this->assertNotNull($hasil['booking']);
        $this->assertSame('terdaftar', $hasil['booking']->status);
        $this->assertStringStartsWith('RB-', $hasil['booking']->kode_qr);

        // Kuota ditahan = 1, sisa_kuota tetap 8, kuotaTersedia = 7
        $this->assertSame(8, $langganan->fresh()->sisa_kuota);
        $this->assertSame(7, $langganan->fresh()->kuotaTersedia());

        // log_kuota mencatat 'ditahan'
        $this->assertDatabaseHas('log_kuota', [
            'langganan_id' => $langganan->id,
            'booking_id' => $hasil['booking']->id,
            'dicatat_oleh' => $member->id,
            'jenis' => 'ditahan',
        ]);
    }

    public function test_skenario_3_reservasi_ditolak_jika_langganan_tidak_aktif_atau_berakhir(): void
    {
        $memberTanpaLangganan = User::factory()->create(['role' => 'member']);
        $memberExpired = User::factory()->create(['role' => 'member']);
        Langganan::create([
            'user_id' => $memberExpired->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 5,
            'tanggal_berakhir' => now()->subDay(),
            'status' => 'aktif',
        ]);

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => now()->addDay()->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        try {
            $this->service->reservasi($memberTanpaLangganan, $sesi);
            $this->fail('Seharusnya melempar RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Langganan tidak aktif', $e->getMessage());
        }

        try {
            $this->service->reservasi($memberExpired, $sesi);
            $this->fail('Seharusnya melempar RuntimeException');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('Langganan tidak aktif', $e->getMessage());
        }

        $this->assertSame(0, Booking::count());
    }

    public function test_skenario_4_reservasi_ditolak_jika_kuota_tersedia_nol(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 1,
            'tanggal_berakhir' => now()->addDays(20),
            'status' => 'aktif',
        ]);

        $sesi1 = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => now()->addDay()->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);
        $sesi2 = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => now()->addDay()->toDateString(),
            'jam_mulai' => '10:00:00',
            'jam_selesai' => '11:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        // Booking pertama menghabiskan kuota tersedia (sisa_kuota 1 - 1 ditahan = 0)
        $this->service->reservasi($member, $sesi1);
        $this->assertSame(0, $langganan->fresh()->kuotaTersedia());

        $this->expectException(RuntimeException::class);
        $this->service->reservasi($member, $sesi2);
    }

    public function test_skenario_5_sesi_penuh_menawarkan_waitlist_dengan_nomor_antrean(): void
    {
        $m1 = User::factory()->create(['role' => 'member']);
        $m2 = User::factory()->create(['role' => 'member']);

        $l1 = Langganan::create([
            'user_id' => $m1->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => now()->addDays(20),
            'status' => 'aktif',
        ]);
        $l2 = Langganan::create([
            'user_id' => $m2->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => now()->addDays(20),
            'status' => 'aktif',
        ]);

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => now()->addDay()->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 1,
            'status' => 'aktif',
        ]);

        // m1 mengambil satu-satunya slot
        $this->service->reservasi($m1, $sesi);

        // m2 mencoba reservasi -> booking tidak dibuat, ditawari waitlist #1
        $hasil = $this->service->reservasi($m2, $sesi);

        $this->assertSame('sesi_penuh', $hasil['status']);
        $this->assertTrue($hasil['tawarkan_waitlist']);
        $this->assertSame(1, $hasil['nomor_antrean']);
        $this->assertNull($hasil['booking']);
        $this->assertSame(1, Booking::count());

        // m2 setuju masuk waitlist -> tercatat status waitlist dengan nomor antrean #1, kuota tidak ditahan
        $waitlistBooking = $this->service->masukWaitlist($m2, $sesi);
        $this->assertSame('waitlist', $waitlistBooking->status);
        $this->assertSame(1, $waitlistBooking->nomor_antrean);
        $this->assertNull($waitlistBooking->kode_qr);
        $this->assertSame(4, $l2->fresh()->kuotaTersedia());
    }

    public function test_reservasi_ditolak_jika_sudah_punya_booking_di_sesi_yang_sama(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 8,
            'tanggal_berakhir' => now()->addDays(20),
            'status' => 'aktif',
        ]);
        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => now()->addDay()->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        $this->service->reservasi($member, $sesi);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('sudah memiliki booking');
        $this->service->reservasi($member, $sesi);
    }

    public function test_paket_unlimited_lewati_cek_kuota_dan_tidak_catat_log_ditahan(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paketUnlimited->id,
            'sisa_kuota' => null,
            'tanggal_berakhir' => now()->addDays(20),
            'status' => 'aktif',
        ]);
        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => now()->addDay()->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        $hasil = $this->service->reservasi($member, $sesi);

        $this->assertSame('berhasil', $hasil['status']);
        $this->assertDatabaseMissing('log_kuota', [
            'langganan_id' => $langganan->id,
            'jenis' => 'ditahan',
        ]);
    }
}
