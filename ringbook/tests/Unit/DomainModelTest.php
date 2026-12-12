<?php

namespace Tests\Unit;

use App\Models\Booking;
use App\Models\Langganan;
use App\Models\Paket;
use App\Models\Sesi;
use App\Models\User;
use App\Services\QrCodeGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Unit Test model domain (§12 SPEC):
 * - Langganan (aktif, kuotaTersedia, pakaiKuota, hanguskanKuota)
 * - Sesi (slotTersisa, penuh)
 * - Booking (terbitkanQR, ubahStatus, bisaReschedule)
 * - QrCodeGenerator (SVG QR Code valid)
 */
class DomainModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_langganan_aktif_memeriksa_status_dan_tanggal_berakhir(): void
    {
        $aktif = new Langganan([
            'status' => 'aktif',
            'tanggal_berakhir' => now()->addDays(5),
        ]);
        $kedaluwarsa = new Langganan([
            'status' => 'aktif',
            'tanggal_berakhir' => now()->subDay(),
        ]);
        $nonaktif = new Langganan([
            'status' => 'nonaktif',
            'tanggal_berakhir' => now()->addDays(10),
        ]);

        $this->assertTrue($aktif->aktif());
        $this->assertFalse($kedaluwarsa->aktif());
        $this->assertFalse($nonaktif->aktif());
    }

    public function test_skenario_1_kuota_tersedia_dikurangi_booking_yang_menahan_kuota(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $pelatih = User::factory()->create(['role' => 'pelatih']);
        $paket = Paket::create([
            'nama' => 'Standard 8x',
            'jumlah_kunjungan' => 8,
            'masa_berlaku' => 30,
            'harga' => 750000,
            'status' => 'aktif',
        ]);

        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $paket->id,
            'sisa_kuota' => 5,
            'tanggal_berakhir' => now()->addDays(20),
            'status' => 'aktif',
        ]);

        $buatSesi = fn (int $jam) => Sesi::create([
            'pelatih_id' => $pelatih->id,
            'tanggal' => now()->addDays(2)->toDateString(),
            'jam_mulai' => sprintf('%02d:00:00', $jam),
            'jam_selesai' => sprintf('%02d:00:00', $jam + 1),
            'kapasitas' => 10,
            'status' => 'aktif',
        ]);

        // 2 booking menahan kuota (1 terdaftar, 1 menunggu_konfirmasi)
        Booking::create([
            'user_id' => $member->id,
            'sesi_id' => $buatSesi(8)->id,
            'langganan_id' => $langganan->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-AAA11-BBB',
        ]);
        Booking::create([
            'user_id' => $member->id,
            'sesi_id' => $buatSesi(10)->id,
            'langganan_id' => $langganan->id,
            'status' => 'menunggu_konfirmasi',
            'batas_konfirmasi' => now()->addMinutes(20),
        ]);

        // Waitlist & batal tidak menahan kuota
        Booking::create([
            'user_id' => $member->id,
            'sesi_id' => $buatSesi(14)->id,
            'langganan_id' => $langganan->id,
            'status' => 'waitlist',
            'nomor_antrean' => 1,
        ]);
        Booking::create([
            'user_id' => $member->id,
            'sesi_id' => $buatSesi(16)->id,
            'langganan_id' => $langganan->id,
            'status' => 'batal',
        ]);

        // Skenario #1 SPEC: sisa kuota 5, 2 booking menahan kuota -> kuotaTersedia() = 3
        $this->assertSame(3, $langganan->kuotaTersedia());
    }

    public function test_langganan_pakai_kuota_dan_hanguskan_kuota_untuk_reguler_dan_unlimited(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $paketReguler = Paket::create([
            'nama' => 'Basic 4x',
            'jumlah_kunjungan' => 4,
            'masa_berlaku' => 30,
            'harga' => 450000,
            'status' => 'aktif',
        ]);
        $paketUnlimited = Paket::create([
            'nama' => 'Unlimited',
            'jumlah_kunjungan' => null,
            'masa_berlaku' => 30,
            'harga' => 1200000,
            'status' => 'aktif',
        ]);

        $reguler = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $paketReguler->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => now()->addDays(20),
            'status' => 'aktif',
        ]);

        $reguler->pakaiKuota();
        $this->assertSame(3, $reguler->fresh()->sisa_kuota);

        $reguler->hanguskanKuota();
        $this->assertSame(2, $reguler->fresh()->sisa_kuota);

        $unlimited = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $paketUnlimited->id,
            'sisa_kuota' => null,
            'tanggal_berakhir' => now()->addDays(20),
            'status' => 'aktif',
        ]);

        $this->assertSame(PHP_INT_MAX, $unlimited->kuotaTersedia());
        $unlimited->pakaiKuota();
        $unlimited->hanguskanKuota();
        $this->assertNull($unlimited->fresh()->sisa_kuota);
    }

    public function test_sesi_slot_tersisa_dan_penuh(): void
    {
        $pelatih = User::factory()->create(['role' => 'pelatih']);
        $paket = Paket::create([
            'nama' => 'Basic 4x',
            'jumlah_kunjungan' => 4,
            'masa_berlaku' => 30,
            'harga' => 450000,
            'status' => 'aktif',
        ]);

        $sesi = Sesi::create([
            'pelatih_id' => $pelatih->id,
            'tanggal' => now()->addDays(2)->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 2,
            'status' => 'aktif',
        ]);

        $this->assertSame(2, $sesi->slotTersisa());
        $this->assertFalse($sesi->penuh());

        $buatBooking = function (string $status, ?string $qr = null) use ($sesi, $paket) {
            $m = User::factory()->create(['role' => 'member']);
            $l = Langganan::create([
                'user_id' => $m->id,
                'paket_id' => $paket->id,
                'sisa_kuota' => 4,
                'tanggal_berakhir' => now()->addDays(20),
                'status' => 'aktif',
            ]);

            return Booking::create([
                'user_id' => $m->id,
                'sesi_id' => $sesi->id,
                'langganan_id' => $l->id,
                'status' => $status,
                'kode_qr' => $qr,
            ]);
        };

        $buatBooking('terdaftar', 'RB-S01-AAA');
        $buatBooking('batal');      // tidak memakan slot
        $buatBooking('waitlist');   // tidak memakan slot

        $this->assertSame(1, $sesi->slotTersisa());
        $this->assertFalse($sesi->penuh());

        $buatBooking('menunggu_konfirmasi');
        $this->assertSame(0, $sesi->slotTersisa());
        $this->assertTrue($sesi->penuh());
    }

    public function test_booking_terbitkan_qr_ubah_status_dan_bisa_reschedule(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $pelatih = User::factory()->create(['role' => 'pelatih']);
        $paket = Paket::create([
            'nama' => 'Basic 4x',
            'jumlah_kunjungan' => 4,
            'masa_berlaku' => 30,
            'harga' => 450000,
            'status' => 'aktif',
        ]);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $paket->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => now()->addDays(20),
            'status' => 'aktif',
        ]);
        $sesi = Sesi::create([
            'pelatih_id' => $pelatih->id,
            'tanggal' => now()->addDays(2)->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 5,
            'status' => 'aktif',
        ]);

        $booking = new Booking([
            'user_id' => $member->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $langganan->id,
            'status' => 'terdaftar',
            'jumlah_reschedule' => 0,
        ]);
        $booking->terbitkanQR();
        $booking->save();

        $this->assertStringStartsWith('RB-', $booking->kode_qr);
        $this->assertTrue($booking->bisaReschedule());

        $booking->jumlah_reschedule = 1;
        $this->assertFalse($booking->bisaReschedule());

        $booking->ubahStatus('batal');
        $this->assertSame('batal', $booking->fresh()->status);

        // SVG QR terbentuk di sisi server
        $svg = $booking->svgQrCode(100);
        $this->assertStringContainsString('<svg', $svg);
        $this->assertStringContainsString($booking->kode_qr, $svg);
    }

    public function test_qr_code_generator_menghasilkan_matrix_iso_valid(): void
    {
        $generator = new QrCodeGenerator();
        $matrix = $generator->buatMatrix('RB-88492-JKT');

        // 12 karakter → Version 1 (21x21)
        $this->assertCount(21, $matrix);
        $this->assertCount(21, $matrix[0]);

        // Verifikasi 3 sudut finder pattern (7x7 dengan pusat 3x3 hitam)
        $this->assertSame(1, $matrix[0][0]);
        $this->assertSame(1, $matrix[3][3]);
        $this->assertSame(0, $matrix[1][1]);
        $this->assertSame(1, $matrix[0][20]);
        $this->assertSame(1, $matrix[20][0]);

        // Dark module di (4*1 + 9, 8) = (13, 8) selalu 1
        $this->assertSame(1, $matrix[13][8]);

        // Version 2 untuk teks > 14 byte (25x25 dengan alignment pattern di pusat 18,18)
        $matrixV2 = $generator->buatMatrix('RB-12345-ABCDEFGH');
        $this->assertCount(25, $matrixV2);
        $this->assertSame(1, $matrixV2[18][18]); // pusat alignment pattern

        // Verifikasi Reed-Solomon generator polynomial n=10 sesuai ISO/IEC 18004 Annex A
        $ref = new \ReflectionClass($generator);
        $method = $ref->getMethod('hitungReedSolomon');
        $method->setAccessible(true);

        // Polinomial data = x^10 (koefisien [1] + 10 nol) -> sisa pembagian = generator tanpa suku tertinggi (alpha exponents)
        $ecDariSatu = $method->invoke($generator, [1], 10);
        // Dalam GF(256), koefisien alpha^[251, 67, 46, 61, 118, 70, 64, 94, 32, 45]
        $exp = [];
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $exp[$i] = $x;
            $x = ($x << 1) ^ (($x & 0x80) ? 0x11D : 0);
        }
        $expected = array_map(fn ($p) => $exp[$p], [251, 67, 46, 61, 118, 70, 64, 94, 32, 45]);
        $this->assertSame($expected, $ecDariSatu);
    }
}
