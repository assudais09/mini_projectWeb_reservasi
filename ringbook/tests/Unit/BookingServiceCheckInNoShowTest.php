<?php

namespace Tests\Unit;

use App\Models\Booking;
use App\Models\Kehadiran;
use App\Models\Langganan;
use App\Models\LogKuota;
use App\Models\Paket;
use App\Models\Sesi;
use App\Models\User;
use App\Services\BookingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\Support\FakeNotifikasi;
use Tests\TestCase;

/**
 * Unit Test Check-In QR/Manual & No-Show Otomatis (§12 SPEC).
 * Menguji Skenario #11, #12, #13, Edge Case #4 (QR scan 2x),
 * paket Unlimited saat check-in, dan pengingat sisa kuota tinggal 1.
 */
class BookingServiceCheckInNoShowTest extends TestCase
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
        $this->pelatih = User::factory()->create([
            'role' => 'pelatih',
            'nama' => 'Coach Andi',
            'spesialisasi' => 'Boxing Dasar',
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

    public function test_skenario_11_check_in_qr_valid_catat_kehadiran_dan_pakai_kuota(): void
    {
        Carbon::setTestNow('2026-11-10 07:00:00');

        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 8,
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

        $booking = $this->service->reservasi($member, $sesi)['booking'];
        $this->assertSame(7, $langganan->fresh()->kuotaTersedia());

        // Check-in QR pada hari sesi (07:54 WIB)
        Carbon::setTestNow('2026-11-10 07:54:00');
        $kehadiran = $this->service->checkIn($this->pelatih, $booking->kode_qr, 'qr');

        $this->assertSame('hadir', $booking->fresh()->status);
        $this->assertSame($this->pelatih->id, $kehadiran->dicatat_oleh);
        $this->assertSame('qr', $kehadiran->metode);
        $this->assertSame('2026-11-10 07:54:00', $kehadiran->waktu_checkin->format('Y-m-d H:i:s'));

        // Kuota berubah dari ditahan -> terpakai (sisa_kuota 8 -> 7, kuotaTersedia tetap 7)
        $this->assertSame(7, $langganan->fresh()->sisa_kuota);
        $this->assertSame(7, $langganan->fresh()->kuotaTersedia());

        $this->assertDatabaseHas('log_kuota', [
            'langganan_id' => $langganan->id,
            'booking_id' => $booking->id,
            'dicatat_oleh' => $this->pelatih->id,
            'jenis' => 'terpakai',
        ]);
    }

    public function test_skenario_12_qr_batal_bukan_hari_sesi_atau_tidak_dikenal_ditolak(): void
    {
        Carbon::setTestNow('2026-11-10 07:00:00');

        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 8,
            'tanggal_berakhir' => '2026-12-10',
            'status' => 'aktif',
        ]);
        $sesiHariIni = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '15:00:00',
            'jam_selesai' => '16:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);
        $sesiBesok = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-11',
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        $bBatal = $this->service->reservasi($member, $sesiHariIni)['booking'];
        $this->service->batalkan($member, $bBatal);

        $bBesok = $this->service->reservasi($member, $sesiBesok)['booking'];

        // 1. QR tidak dikenal
        try {
            $this->service->checkIn($this->pelatih, 'RB-TIDAK-ADA', 'qr');
            $this->fail('QR tidak dikenal harus ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('tidak ditemukan', $e->getMessage());
        }

        // 2. QR milik booking yang sudah batal
        try {
            $this->service->checkIn($this->pelatih, $bBatal->kode_qr, 'qr');
            $this->fail('QR booking batal harus ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('batal', $e->getMessage());
        }

        // 3. QR bukan hari sesi (sesi besok dipindai hari ini)
        try {
            $this->service->checkIn($this->pelatih, $bBesok->kode_qr, 'qr');
            $this->fail('QR bukan hari sesi harus ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('bukan sesi hari ini', $e->getMessage());
        }

        // Kuota & tabel kehadiran tidak berubah
        $this->assertSame(8, $langganan->fresh()->sisa_kuota);
        $this->assertSame(0, Kehadiran::count());
    }

    public function test_edge_case_4_qr_dipindai_dua_kali_ditolak_kuota_tidak_terpakai_ganda(): void
    {
        Carbon::setTestNow('2026-11-10 07:00:00');

        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paketReguler->id,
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

        $booking = $this->service->reservasi($member, $sesi)['booking'];

        // Scan pertama berhasil
        Carbon::setTestNow('2026-11-10 07:55:00');
        $this->service->checkIn($this->pelatih, $booking->kode_qr, 'qr');
        $this->assertSame(3, $langganan->fresh()->sisa_kuota);

        // Scan kedua ditolak, sisa_kuota tetap 3, kehadiran tetap 1
        try {
            $this->service->checkIn($this->pelatih, $booking->kode_qr, 'qr');
            $this->fail('Check-in kedua seharusnya ditolak');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sudah melakukan check-in', $e->getMessage());
        }

        $this->assertSame(3, $langganan->fresh()->sisa_kuota);
        $this->assertSame(1, Kehadiran::where('booking_id', $booking->id)->count());
        $this->assertSame(1, LogKuota::where('booking_id', $booking->id)->where('jenis', 'terpakai')->count());
    }

    public function test_check_in_menurunkan_sisa_kuota_menjadi_satu_mengirim_pengingat(): void
    {
        Carbon::setTestNow('2026-11-10 07:00:00');

        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 2, // check-in akan turunkan ke 1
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

        $booking = $this->service->reservasi($member, $sesi)['booking'];
        Carbon::setTestNow('2026-11-10 07:55:00');
        $this->service->checkIn($this->pelatih, $booking->kode_qr, 'qr');

        $this->assertSame(1, $langganan->fresh()->sisa_kuota);
        $this->assertTrue($langganan->fresh()->notif_kuota_satu_terkirim);
        $this->assertCount(1, $this->fakeNotif->terkirim);
        $this->assertStringContainsString('Tinggal 1 Kunjungan', $this->fakeNotif->terkirim[0]['subjek']);
    }

    public function test_check_in_paket_unlimited_catat_kehadiran_tanpa_ubah_kuota_atau_log(): void
    {
        Carbon::setTestNow('2026-11-10 07:00:00');

        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paketUnlimited->id,
            'sisa_kuota' => null,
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

        $booking = $this->service->reservasi($member, $sesi)['booking'];
        Carbon::setTestNow('2026-11-10 07:50:00');
        $kehadiran = $this->service->checkIn($this->pelatih, $booking, 'manual');

        $this->assertSame('hadir', $booking->fresh()->status);
        $this->assertSame('manual', $kehadiran->metode);
        $this->assertNull($langganan->fresh()->sisa_kuota);
        $this->assertDatabaseMissing('log_kuota', ['booking_id' => $booking->id]);
        $this->assertCount(0, $this->fakeNotif->terkirim);
    }

    public function test_skenario_13_tandai_no_show_otomatis_setelah_sesi_berakhir_dan_hanguskan_kuota(): void
    {
        Carbon::setTestNow('2026-11-10 07:00:00');

        $mHadir = User::factory()->create(['role' => 'member']);
        $mAbsen = User::factory()->create(['role' => 'member']);

        $lHadir = Langganan::create([
            'user_id' => $mHadir->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => '2026-12-10',
            'status' => 'aktif',
        ]);
        $lAbsen = Langganan::create([
            'user_id' => $mAbsen->id,
            'paket_id' => $this->paketReguler->id,
            'sisa_kuota' => 2, // hangus akan turunkan ke 1 -> kirim pengingat kuota 1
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

        $bHadir = $this->service->reservasi($mHadir, $sesi)['booking'];
        $bAbsen = $this->service->reservasi($mAbsen, $sesi)['booking'];

        // mHadir check-in sebelum sesi selesai
        Carbon::setTestNow('2026-11-10 07:58:00');
        $this->service->checkIn($this->pelatih, $bHadir->kode_qr, 'qr');

        // Pukul 08:59 (belum berakhir) -> tidak ada no-show
        Carbon::setTestNow('2026-11-10 08:59:00');
        $this->assertSame(0, $this->service->tandaiNoShow());

        // Pukul 09:01 (sesi berakhir pada 09:00:00) -> bAbsen menjadi no_show & kuota hangus
        Carbon::setTestNow('2026-11-10 09:01:00');
        $jumlahNoShow = $this->service->tandaiNoShow();

        $this->assertSame(1, $jumlahNoShow);
        $this->assertSame('hadir', $bHadir->fresh()->status);
        $this->assertSame('no_show', $bAbsen->fresh()->status);

        $this->assertSame(1, $lAbsen->fresh()->sisa_kuota);
        $this->assertSame(1, $lAbsen->fresh()->kuotaTersedia());
        $this->assertDatabaseHas('log_kuota', [
            'langganan_id' => $lAbsen->id,
            'booking_id' => $bAbsen->id,
            'dicatat_oleh' => null,
            'jenis' => 'hangus',
        ]);

        // Notifikasi kuota tinggal 1 terkirim ke mAbsen
        $this->assertCount(1, $this->fakeNotif->terkirim);
        $this->assertSame($mAbsen->id, $this->fakeNotif->terkirim[0]['penerima']->id);
    }
}
