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
 * Unit Test Waitlist Otomatis & Pengingat Email 1 Jam Sebelum Sesi (§12 SPEC).
 * Menguji Skenario #9, #10, Edge Case #3, batas 30 menit konfirmasi,
 * penghentian promosi 1 jam sebelum sesi (FR-08), dan pengingat 1 jam (FR-11a).
 */
class BookingServiceWaitlistEmailTest extends TestCase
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
        $this->pelatih = User::factory()->create(['role' => 'pelatih', 'nama' => 'Coach Maya', 'spesialisasi' => 'Cardio Boxing']);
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
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function buatMemberDenganKuota(int $sisaKuota, string $tanggalBerakhir = '2026-12-10'): array
    {
        $member = User::factory()->create(['role' => 'member']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paket->id,
            'sisa_kuota' => $sisaKuota,
            'tanggal_berakhir' => $tanggalBerakhir,
            'status' => 'aktif',
        ]);

        return [$member, $langganan];
    }

    public function test_skenario_9_waitlist_lewati_member_kuota_nol_dan_naikkan_berikutnya(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');

        [$mPemesan, $lPemesan] = $this->buatMemberDenganKuota(4);
        [$mWait1, $lWait1] = $this->buatMemberDenganKuota(1);
        [$mWait2, $lWait2] = $this->buatMemberDenganKuota(4);

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 1,
            'status' => 'aktif',
        ]);
        $sesiLain = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-11',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 5,
            'status' => 'aktif',
        ]);

        // mPemesan ambil slot terakhir
        $bookingAwal = $this->service->reservasi($mPemesan, $sesi)['booking'];

        // mWait1 dan mWait2 masuk waitlist berurutan
        $w1 = $this->service->masukWaitlist($mWait1, $sesi);
        $w2 = $this->service->masukWaitlist($mWait2, $sesi);

        // mWait1 kemudian memesan sesiLain sehingga kuota tersedianya menjadi 0
        $this->service->reservasi($mWait1, $sesiLain);
        $this->assertSame(0, $lWait1->fresh()->kuotaTersedia());

        // mPemesan membatalkan booking pada 10:00 (>= 3 jam sebelum sesi)
        Carbon::setTestNow('2026-11-10 10:00:00');
        $this->service->batalkan($mPemesan, $bookingAwal);

        // w1 dilewati karena kuota 0; w2 naik menjadi 'menunggu_konfirmasi' dengan kuota ditahan
        $this->assertSame('waitlist', $w1->fresh()->status);
        $w2->refresh();
        $this->assertSame('menunggu_konfirmasi', $w2->status);
        $this->assertNull($w2->nomor_antrean);
        $this->assertSame('2026-11-10 10:30:00', $w2->batas_konfirmasi->format('Y-m-d H:i:s'));

        // Kuota mWait2 ditahan (4 -> 3 tersedia) & tercatat di log_kuota (dicatat_oleh = null / sistem)
        $this->assertSame(3, $lWait2->fresh()->kuotaTersedia());
        $this->assertDatabaseHas('log_kuota', [
            'langganan_id' => $lWait2->id,
            'booking_id' => $w2->id,
            'dicatat_oleh' => null,
            'jenis' => 'ditahan',
        ]);

        // Email promosi terkirim ke mWait2
        $this->assertCount(1, $this->fakeNotif->terkirim);
        $this->assertSame($mWait2->id, $this->fakeNotif->terkirim[0]['penerima']->id);
        $this->assertStringContainsString('30 Menit', $this->fakeNotif->terkirim[0]['subjek']);
    }

    public function test_skenario_10_waitlist_kedaluwarsa_30_menit_lepas_kuota_dan_tawarkan_berikutnya(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');

        [$mPemesan, $lPemesan] = $this->buatMemberDenganKuota(4);
        [$mWait1, $lWait1] = $this->buatMemberDenganKuota(4);
        [$mWait2, $lWait2] = $this->buatMemberDenganKuota(4);

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 1,
            'status' => 'aktif',
        ]);

        $bookingAwal = $this->service->reservasi($mPemesan, $sesi)['booking'];
        $w1 = $this->service->masukWaitlist($mWait1, $sesi);
        $w2 = $this->service->masukWaitlist($mWait2, $sesi);

        // mPemesan batal pada 10:00 -> w1 naik (batas 10:30:00)
        Carbon::setTestNow('2026-11-10 10:00:00');
        $this->service->batalkan($mPemesan, $bookingAwal);
        $this->assertSame('menunggu_konfirmasi', $w1->fresh()->status);
        $this->assertSame(3, $lWait1->fresh()->kuotaTersedia());

        // Simulasikan waktu lewat 30 menit (10:31:00) tanpa konfirmasi dari mWait1
        Carbon::setTestNow('2026-11-10 10:31:00');
        $jumlahExpired = $this->service->prosesWaitlistKedaluwarsa();

        $this->assertSame(1, $jumlahExpired);

        // Keputusan #3: w1 jadi 'batal', kuotanya dilepas tanpa penalti (kembali 4)
        $this->assertSame('batal', $w1->fresh()->status);
        $this->assertSame(4, $lWait1->fresh()->sisa_kuota);
        $this->assertSame(4, $lWait1->fresh()->kuotaTersedia());
        $this->assertDatabaseHas('log_kuota', [
            'langganan_id' => $lWait1->id,
            'booking_id' => $w1->id,
            'dicatat_oleh' => null,
            'jenis' => 'dikembalikan',
        ]);

        // Slot otomatis ditawarkan ke w2 (batas 11:01:00) + email terkirim ke mWait2
        $w2->refresh();
        $this->assertSame('menunggu_konfirmasi', $w2->status);
        $this->assertSame(3, $lWait2->fresh()->kuotaTersedia());
        $this->assertCount(2, $this->fakeNotif->terkirim);
        $this->assertSame($mWait2->id, $this->fakeNotif->terkirim[1]['penerima']->id);

        // mWait1 mencoba konfirmasi setelah kedaluwarsa -> ditolak
        $this->expectException(RuntimeException::class);
        $this->service->konfirmasiWaitlist($mWait1, $w1->fresh());
    }

    public function test_konfirmasi_waitlist_dalam_30_menit_ubah_ke_terdaftar_dan_terbitkan_qr(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');

        [$mPemesan, $lPemesan] = $this->buatMemberDenganKuota(4);
        [$mWait1, $lWait1] = $this->buatMemberDenganKuota(4);

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '18:00:00',
            'jam_selesai' => '19:00:00',
            'kapasitas' => 1,
            'status' => 'aktif',
        ]);

        $bookingAwal = $this->service->reservasi($mPemesan, $sesi)['booking'];
        $w1 = $this->service->masukWaitlist($mWait1, $sesi);

        Carbon::setTestNow('2026-11-10 10:00:00');
        $this->service->batalkan($mPemesan, $bookingAwal);

        // Konfirmasi tepat di menit ke-29 (10:29:00)
        Carbon::setTestNow('2026-11-10 10:29:00');
        $dikonfirmasi = $this->service->konfirmasiWaitlist($mWait1, $w1->fresh());

        $this->assertSame('terdaftar', $dikonfirmasi->status);
        $this->assertNull($dikonfirmasi->batas_konfirmasi);
        $this->assertStringStartsWith('RB-', $dikonfirmasi->kode_qr);
        // Kuota tetap hanya tertahan 1 (tidak double-deduct)
        $this->assertSame(3, $lWait1->fresh()->kuotaTersedia());
        $this->assertSame(1, LogKuota::where('booking_id', $w1->id)->where('jenis', 'ditahan')->count());
    }

    public function test_promosi_waitlist_dihentikan_satu_jam_sebelum_sesi_dimulai(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');

        [$mPemesan, $lPemesan] = $this->buatMemberDenganKuota(4);
        [$mWait1, $lWait1] = $this->buatMemberDenganKuota(4);

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '15:00:00',
            'jam_selesai' => '16:00:00',
            'kapasitas' => 1,
            'status' => 'aktif',
        ]);

        $bookingAwal = $this->service->reservasi($mPemesan, $sesi)['booking'];
        $w1 = $this->service->masukWaitlist($mWait1, $sesi);

        // Tepat 1 jam sebelum sesi (14:00:00): promosi dihentikan
        Carbon::setTestNow('2026-11-10 14:00:00');
        $this->service->batalkan($mPemesan, $bookingAwal);

        // w1 tidak dipromosikan, tidak ada email promosi terkirim
        $this->assertSame('waitlist', $w1->fresh()->status);
        $this->assertSame(4, $lWait1->fresh()->kuotaTersedia());
        $this->assertCount(0, $this->fakeNotif->terkirim);
    }

    public function test_pengingat_email_satu_jam_sebelum_sesi_dikirim_sekali_saja(): void
    {
        Carbon::setTestNow('2026-11-10 08:00:00');

        [$m1, $l1] = $this->buatMemberDenganKuota(4);
        [$m2, $l2] = $this->buatMemberDenganKuota(4);

        $sesiDekat = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '15:00:00',
            'jam_selesai' => '16:00:00',
            'kapasitas' => 5,
            'status' => 'aktif',
        ]);
        $sesiJauh = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => '2026-11-10',
            'jam_mulai' => '19:00:00',
            'jam_selesai' => '20:00:00',
            'kapasitas' => 5,
            'status' => 'aktif',
        ]);

        $bDekat = $this->service->reservasi($m1, $sesiDekat)['booking'];
        $bJauh = $this->service->reservasi($m2, $sesiJauh)['booking'];

        // Pukul 13:50 (1 jam 10 menit sebelum 15:00) -> belum dikirim
        Carbon::setTestNow('2026-11-10 13:50:00');
        $this->assertSame(0, $this->service->kirimPengingatSesiSatuJam());

        // Pukul 14:00 (tepat 1 jam sebelum 15:00) -> terkirim hanya untuk bDekat
        Carbon::setTestNow('2026-11-10 14:00:00');
        $this->assertSame(1, $this->service->kirimPengingatSesiSatuJam());
        $this->assertTrue($bDekat->fresh()->notif_pengingat_terkirim);
        $this->assertFalse($bJauh->fresh()->notif_pengingat_terkirim);
        $this->assertCount(1, $this->fakeNotif->terkirim);
        $this->assertSame($m1->id, $this->fakeNotif->terkirim[0]['penerima']->id);

        // Scheduler jalan lagi pada 14:01 -> tidak mengirim ulang untuk bDekat
        Carbon::setTestNow('2026-11-10 14:01:00');
        $this->assertSame(0, $this->service->kirimPengingatSesiSatuJam());
        $this->assertCount(1, $this->fakeNotif->terkirim);
    }
}
