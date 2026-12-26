<?php

namespace Tests\Unit;

use App\Models\Booking;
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
 * Unit Test Pembatalan & Reschedule pada BookingService (§12 SPEC).
 * Menguji Skenario #6, #7, #8, #8b, #8c, Edge Case #2 & #5, serta pengingat sisa kuota 1.
 * Waktu disimulasikan menggunakan Carbon::setTestNow().
 */
class BookingServiceBatalRescheduleTest extends TestCase
{
    use RefreshDatabase;

    private BookingService $service;
    private FakeNotifikasi $fakeNotif;
    private User $pelatih;
    private Paket $paket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fakeNotif = new FakeNotifikasi();
        $this->service = new BookingService($this->fakeNotif);
        $this->pelatih = User::factory()->create(['role' => 'pelatih', 'spesialisasi' => 'Boxing']);
        $this->paket = Paket::create([
            'nama' => 'Basic 4x',
            'jumlah_kunjungan' => 4,
            'masa_berlaku' => 30,
            'harga' => 450000,
            'status' => 'aktif',
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(); // reset waktu setelah tiap test
        parent::tearDown();
    }

    private function buatMemberDenganBooking(string $tanggalSesi, string $jamMulai, int $sisaKuota = 4): array
    {
        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paket->id,
            'sisa_kuota' => $sisaKuota,
            'tanggal_berakhir' => Carbon::parse($tanggalSesi)->addDays(15)->toDateString(),
            'status' => 'aktif',
        ]);
        $jamSelesai = Carbon::createFromFormat('H:i:s', $jamMulai)->addMinutes(60)->format('H:i:s');
        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => $tanggalSesi,
            'jam_mulai' => $jamMulai,
            'jam_selesai' => $jamSelesai,
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);
        $hasil = $this->service->reservasi($member, $sesi);

        return [$member, $langganan, $sesi, $hasil['booking']];
    }

    public function test_skenario_6_batal_4_jam_sebelum_sesi_mengembalikan_kuota(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');
        [$member, $langganan, $sesi, $booking] = $this->buatMemberDenganBooking('2026-11-10', '15:00:00', 4);
        $this->assertSame(3, $langganan->fresh()->kuotaTersedia());

        // Simulasikan waktu = 4 jam sebelum sesi (11:00)
        Carbon::setTestNow('2026-11-10 11:00:00');
        $hasil = $this->service->batalkan($member, $booking);

        $this->assertTrue($hasil['kuota_dikembalikan']);
        $this->assertSame('batal', $booking->fresh()->status);
        $this->assertSame(4, $langganan->fresh()->sisa_kuota);
        $this->assertSame(4, $langganan->fresh()->kuotaTersedia());
        $this->assertDatabaseHas('log_kuota', [
            'langganan_id' => $langganan->id,
            'booking_id' => $booking->id,
            'dicatat_oleh' => $member->id,
            'jenis' => 'dikembalikan',
        ]);
    }

    public function test_edge_case_2_batal_tepat_3_jam_kembali_tetapi_telat_1_menit_hangus(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');
        [$m1, $l1, $s1, $b1] = $this->buatMemberDenganBooking('2026-11-10', '15:00:00', 4);
        [$m2, $l2, $s2, $b2] = $this->buatMemberDenganBooking('2026-11-10', '15:00:00', 4);

        // Tepat 3 jam sebelum 15:00 = 12:00:00 → memenuhi syarat, kuota kembali
        Carbon::setTestNow('2026-11-10 12:00:00');
        $res1 = $this->service->batalkan($m1, $b1);
        $this->assertTrue($res1['kuota_dikembalikan']);
        $this->assertSame(4, $l1->fresh()->sisa_kuota);
        $this->assertSame(4, $l1->fresh()->kuotaTersedia());

        // Lebih lambat 1 menit = 12:01:00 (2 jam 59 menit sebelum sesi) → kuota hangus
        Carbon::setTestNow('2026-11-10 12:01:00');
        $res2 = $this->service->batalkan($m2, $b2);
        $this->assertFalse($res2['kuota_dikembalikan']);
        $this->assertSame(3, $l2->fresh()->sisa_kuota);
        $this->assertSame(3, $l2->fresh()->kuotaTersedia());
    }

    public function test_skenario_7_batal_2_jam_sebelum_sesi_kuota_hangus_dan_kirim_notif_jika_sisa_satu(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');
        // Sisa kuota awal 2 -> batal telat menyebabkan sisa_kuota turun menjadi 1
        [$member, $langganan, $sesi, $booking] = $this->buatMemberDenganBooking('2026-11-10', '15:00:00', 2);

        // 2 jam sebelum sesi (13:00)
        Carbon::setTestNow('2026-11-10 13:00:00');
        $hasil = $this->service->batalkan($member, $booking);

        $this->assertFalse($hasil['kuota_dikembalikan']);
        $this->assertSame('batal', $booking->fresh()->status);
        $this->assertSame(1, $langganan->fresh()->sisa_kuota);
        $this->assertTrue($langganan->fresh()->notif_kuota_satu_terkirim);

        $this->assertDatabaseHas('log_kuota', [
            'langganan_id' => $langganan->id,
            'booking_id' => $booking->id,
            'jenis' => 'hangus',
        ]);

        // Pengingat sisa kuota 1 terkirim sekali (Keputusan #5)
        $this->assertCount(1, $this->fakeNotif->terkirim);
        $this->assertStringContainsString('Tinggal 1 Kunjungan', $this->fakeNotif->terkirim[0]['subjek']);
    }

    public function test_edge_case_5_booking_sudah_batal_dibatalkan_lagi_ditolak(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');
        [$member, $langganan, $sesi, $booking] = $this->buatMemberDenganBooking('2026-11-10', '15:00:00', 4);

        Carbon::setTestNow('2026-11-10 10:00:00');
        $this->service->batalkan($member, $booking);
        $jumlahLogSebelum = LogKuota::where('booking_id', $booking->id)->count();

        $this->expectException(RuntimeException::class);
        try {
            $this->service->batalkan($member, $booking->fresh());
        } finally {
            $this->assertSame($jumlahLogSebelum, LogKuota::where('booking_id', $booking->id)->count());
        }
    }

    public function test_skenario_8_reschedule_6_jam_sebelum_sesi_berhasil_tanpa_tambah_kuota(): void
    {
        Carbon::setTestNow('2026-11-10 07:00:00');
        [$member, $langganan, $sesiAsal, $booking] = $this->buatMemberDenganBooking('2026-11-10', '15:00:00', 4);

        $sesiTujuan = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-11',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        // Tepat 6 jam sebelum 15:00 = 09:00:00
        Carbon::setTestNow('2026-11-10 09:00:00');
        $kodeQrAsal = $booking->kode_qr;
        $bookingIdAsal = $booking->id;

        $hasil = $this->service->reschedule($member, $booking, $sesiTujuan);

        // Booking tetap satu, pindah ke sesi tujuan, jumlah_reschedule = 1, kuota tidak berkurang lagi
        $this->assertSame($bookingIdAsal, $hasil->id);
        $this->assertSame($kodeQrAsal, $hasil->kode_qr);
        $this->assertSame($sesiTujuan->id, $hasil->sesi_id);
        $this->assertSame(1, $hasil->jumlah_reschedule);
        $this->assertSame(1, Booking::where('user_id', $member->id)->count());
        $this->assertSame(3, $langganan->fresh()->kuotaTersedia());
        $this->assertSame(4, $langganan->fresh()->sisa_kuota);
    }

    public function test_skenario_8b_reschedule_kedua_kali_ditolak(): void
    {
        Carbon::setTestNow('2026-11-10 07:00:00');
        [$member, $langganan, $sesiAsal, $booking] = $this->buatMemberDenganBooking('2026-11-10', '15:00:00', 4);

        $sesiTujuan1 = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-11',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);
        $sesiTujuan2 = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-12',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        // Reschedule pertama berhasil
        $this->service->reschedule($member, $booking, $sesiTujuan1);

        // Reschedule kedua kali ditolak
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('maksimal 1 kali');
        $this->service->reschedule($member, $booking->fresh(), $sesiTujuan2);
    }

    public function test_skenario_8c_reschedule_5_jam_sebelum_sesi_ditolak(): void
    {
        Carbon::setTestNow('2026-11-10 07:00:00');
        [$member, $langganan, $sesiAsal, $booking] = $this->buatMemberDenganBooking('2026-11-10', '15:00:00', 4);

        $sesiTujuan = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-11',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 8,
            'status' => 'aktif',
        ]);

        // 5 jam sebelum 15:00 = 10:00:00 (< 6 jam)
        Carbon::setTestNow('2026-11-10 10:00:00');
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('6 jam');
        $this->service->reschedule($member, $booking, $sesiTujuan);
    }
}
