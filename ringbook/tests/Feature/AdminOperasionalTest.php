<?php

namespace Tests\Feature;

use App\Mail\NotifikasiEmail;
use App\Models\Booking;
use App\Models\Langganan;
use App\Models\LogKuota;
use App\Models\Paket;
use App\Models\Sesi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Pengujian fitur Admin Tahap 3:
 * - FR-02: Kelola Paket
 * - FR-03: Aktivasi Langganan + log_kuota (termasuk Skenario #15 SPEC)
 * - FR-04: Kelola Jadwal Sesi + pembatalan sesi oleh admin (Keputusan Terbuka #1 & #2)
 */
class AdminOperasionalTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $pelatih;
    private User $member;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'admin']);
        $this->pelatih = User::factory()->create([
            'role' => 'pelatih',
            'nama' => 'Coach Andi',
            'spesialisasi' => 'Boxing Dasar',
        ]);
        $this->member = User::factory()->create([
            'role' => 'member',
            'nama' => 'Andi Pratama',
        ]);
    }

    public function test_admin_dapat_menambah_mengubah_dan_menonaktifkan_paket(): void
    {
        // Tambah paket reguler
        $this->actingAs($this->admin)->post('/admin/paket', [
            'nama' => 'Standard 8x',
            'jumlah_kunjungan' => 8,
            'masa_berlaku' => 30,
            'harga' => 750000,
        ])->assertRedirect(route('admin.paket.index'));

        // Tambah paket Unlimited
        $this->actingAs($this->admin)->post('/admin/paket', [
            'nama' => 'Unlimited',
            'unlimited' => 1,
            'masa_berlaku' => 30,
            'harga' => 1200000,
        ])->assertRedirect(route('admin.paket.index'));

        $paketReguler = Paket::where('nama', 'Standard 8x')->firstOrFail();
        $paketUnlimited = Paket::where('nama', 'Unlimited')->firstOrFail();

        $this->assertSame(8, $paketReguler->jumlah_kunjungan);
        $this->assertNull($paketUnlimited->jumlah_kunjungan);
        $this->assertTrue($paketUnlimited->isUnlimited());

        // Ubah paket
        $this->actingAs($this->admin)->put('/admin/paket/' . $paketReguler->id, [
            'nama' => 'Standard 10x',
            'jumlah_kunjungan' => 10,
            'masa_berlaku' => 30,
            'harga' => 850000,
        ])->assertRedirect(route('admin.paket.index'));

        $this->assertSame('Standard 10x', $paketReguler->fresh()->nama);
        $this->assertSame(10, $paketReguler->fresh()->jumlah_kunjungan);

        // Nonaktifkan & aktifkan kembali
        $this->actingAs($this->admin)->patch('/admin/paket/' . $paketReguler->id . '/toggle-status')
            ->assertRedirect(route('admin.paket.index'));
        $this->assertSame('nonaktif', $paketReguler->fresh()->status);

        $this->actingAs($this->admin)->patch('/admin/paket/' . $paketReguler->id . '/toggle-status')
            ->assertRedirect(route('admin.paket.index'));
        $this->assertSame('aktif', $paketReguler->fresh()->status);
    }

    public function test_aktivasi_langganan_standard_8x_sesuai_skenario_15_spec(): void
    {
        Mail::fake();

        $paket = Paket::create([
            'nama' => 'Standard 8x',
            'jumlah_kunjungan' => 8,
            'masa_berlaku' => 30,
            'harga' => 750000,
            'status' => 'aktif',
        ]);

        // Skenario #15 SPEC: Admin aktifkan Standard 8x pada 5 Nov 2026 → sisa kuota 8, berlaku sampai 5 Des 2026
        $this->actingAs($this->admin)->post('/admin/langganan', [
            'user_id' => $this->member->id,
            'paket_id' => $paket->id,
            'tanggal_mulai' => '2026-11-05',
        ])->assertRedirect(route('admin.langganan.index'));

        $langganan = Langganan::where('user_id', $this->member->id)->firstOrFail();
        $this->assertSame(8, $langganan->sisa_kuota);
        $this->assertSame('2026-12-05', $langganan->tanggal_berakhir->format('Y-m-d'));
        $this->assertSame('aktif', $langganan->status);

        // Tercatat di log_kuota jenis 'aktivasi' oleh admin
        $log = LogKuota::where('langganan_id', $langganan->id)->firstOrFail();
        $this->assertSame('aktivasi', $log->jenis);
        $this->assertSame($this->admin->id, $log->dicatat_oleh);
        $this->assertNull($log->booking_id);

        Mail::assertSent(NotifikasiEmail::class, fn ($mail) => $mail->hasTo($this->member->email));
    }

    public function test_aktivasi_paket_unlimited_menyimpan_sisa_kuota_null(): void
    {
        Mail::fake();

        $paketUnlimited = Paket::create([
            'nama' => 'Unlimited',
            'jumlah_kunjungan' => null,
            'masa_berlaku' => 30,
            'harga' => 1200000,
            'status' => 'aktif',
        ]);

        $this->actingAs($this->admin)->post('/admin/langganan', [
            'user_id' => $this->member->id,
            'paket_id' => $paketUnlimited->id,
            'tanggal_mulai' => now()->toDateString(),
        ])->assertRedirect(route('admin.langganan.index'));

        $langganan = Langganan::where('user_id', $this->member->id)->firstOrFail();
        $this->assertNull($langganan->sisa_kuota);
        $this->assertTrue($langganan->isUnlimited());
        $this->assertSame(PHP_INT_MAX, $langganan->kuotaTersedia());
    }

    public function test_admin_tidak_bisa_aktivasi_ganda_jika_langganan_masih_aktif(): void
    {
        Mail::fake();

        $paket = Paket::create([
            'nama' => 'Basic 4x',
            'jumlah_kunjungan' => 4,
            'masa_berlaku' => 30,
            'harga' => 450000,
            'status' => 'aktif',
        ]);

        Langganan::create([
            'user_id' => $this->member->id,
            'paket_id' => $paket->id,
            'sisa_kuota' => 3,
            'tanggal_berakhir' => now()->addDays(15)->toDateString(),
            'status' => 'aktif',
        ]);

        $this->actingAs($this->admin)->post('/admin/langganan', [
            'user_id' => $this->member->id,
            'paket_id' => $paket->id,
            'tanggal_mulai' => now()->toDateString(),
        ])->assertSessionHas('error');

        $this->assertSame(1, Langganan::where('user_id', $this->member->id)->count());
    }

    public function test_halaman_admin_langganan_menampilkan_indikator_segera_berakhir(): void
    {
        $paket = Paket::create([
            'nama' => 'Basic 4x',
            'jumlah_kunjungan' => 4,
            'masa_berlaku' => 30,
            'harga' => 450000,
            'status' => 'aktif',
        ]);

        Langganan::create([
            'user_id' => $this->member->id,
            'paket_id' => $paket->id,
            'sisa_kuota' => 2,
            'tanggal_berakhir' => now()->addDays(5)->toDateString(),
            'status' => 'aktif',
        ]);

        $this->actingAs($this->admin)
            ->get('/admin/langganan')
            ->assertOk()
            ->assertSee('Segera Berakhir');
    }

    public function test_admin_buat_dan_ubah_sesi_dengan_jam_selesai_otomatis_60_menit(): void
    {
        $tanggal = now()->addDays(2)->toDateString();

        $this->actingAs($this->admin)->post('/admin/sesi', [
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => $tanggal,
            'jam_mulai' => '08:00',
            'kapasitas' => 8,
        ])->assertRedirect(route('admin.sesi.index'));

        $sesi = Sesi::firstOrFail();
        $this->assertSame('08:00:00', $sesi->jam_mulai);
        $this->assertSame('09:00:00', $sesi->jam_selesai);
        $this->assertSame(8, $sesi->kapasitas);
        $this->assertSame('aktif', $sesi->status);

        // Ubah jam mulai & kapasitas
        $this->actingAs($this->admin)->put('/admin/sesi/' . $sesi->id, [
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => $tanggal,
            'jam_mulai' => '10:30',
            'kapasitas' => 12,
        ])->assertRedirect(route('admin.sesi.index'));

        $sesi->refresh();
        $this->assertSame('10:30:00', $sesi->jam_mulai);
        $this->assertSame('11:30:00', $sesi->jam_selesai);
        $this->assertSame(12, $sesi->kapasitas);

        // Pastikan halaman daftar paket & sesi dapat dirender dengan data
        $this->actingAs($this->admin)->get('/admin/paket')->assertOk();
        $this->actingAs($this->admin)->get('/admin/sesi')->assertOk()->assertSee('Coach Andi');
    }

    public function test_admin_tidak_bisa_kurangi_kapasitas_sesi_di_bawah_peserta_terdaftar(): void
    {
        $paket = Paket::create([
            'nama' => 'Basic 4x',
            'jumlah_kunjungan' => 4,
            'masa_berlaku' => 30,
            'harga' => 450000,
            'status' => 'aktif',
        ]);
        $member2 = User::factory()->create(['role' => 'member']);

        $lang1 = Langganan::create([
            'user_id' => $this->member->id,
            'paket_id' => $paket->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => now()->addDays(20)->toDateString(),
            'status' => 'aktif',
        ]);
        $lang2 = Langganan::create([
            'user_id' => $member2->id,
            'paket_id' => $paket->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => now()->addDays(20)->toDateString(),
            'status' => 'aktif',
        ]);

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => now()->addDays(2)->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 5,
            'status' => 'aktif',
        ]);

        Booking::create([
            'user_id' => $this->member->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $lang1->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-CAP0001',
        ]);
        Booking::create([
            'user_id' => $member2->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $lang2->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-CAP0002',
        ]);

        $this->actingAs($this->admin)->put('/admin/sesi/' . $sesi->id, [
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => $sesi->tanggal->format('Y-m-d'),
            'jam_mulai' => '08:00',
            'kapasitas' => 1, // < 2 peserta terdaftar
        ])->assertSessionHas('error');

        $this->assertSame(5, $sesi->fresh()->kapasitas);
    }

    public function test_admin_batalkan_sesi_membatalkan_semua_booking_mengembalikan_kuota_dan_kirim_email(): void
    {
        Mail::fake();

        $paketReguler = Paket::create([
            'nama' => 'Standard 8x',
            'jumlah_kunjungan' => 8,
            'masa_berlaku' => 30,
            'harga' => 750000,
            'status' => 'aktif',
        ]);
        $paketUnlimited = Paket::create([
            'nama' => 'Unlimited',
            'jumlah_kunjungan' => null,
            'masa_berlaku' => 30,
            'harga' => 1200000,
            'status' => 'aktif',
        ]);

        $member2 = User::factory()->create(['role' => 'member']);
        $member3 = User::factory()->create(['role' => 'member']);
        $member4 = User::factory()->create(['role' => 'member']);

        $lang1 = Langganan::create([
            'user_id' => $this->member->id,
            'paket_id' => $paketReguler->id,
            'sisa_kuota' => 8,
            'tanggal_berakhir' => now()->addDays(20)->toDateString(),
            'status' => 'aktif',
        ]);
        $lang2 = Langganan::create([
            'user_id' => $member2->id,
            'paket_id' => $paketReguler->id,
            'sisa_kuota' => 5,
            'tanggal_berakhir' => now()->addDays(20)->toDateString(),
            'status' => 'aktif',
        ]);
        $lang3 = Langganan::create([
            'user_id' => $member3->id,
            'paket_id' => $paketReguler->id,
            'sisa_kuota' => 4,
            'tanggal_berakhir' => now()->addDays(20)->toDateString(),
            'status' => 'aktif',
        ]);
        $lang4 = Langganan::create([
            'user_id' => $member4->id,
            'paket_id' => $paketUnlimited->id,
            'sisa_kuota' => null,
            'tanggal_berakhir' => now()->addDays(20)->toDateString(),
            'status' => 'aktif',
        ]);

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => now()->addDay()->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 3,
            'status' => 'aktif',
        ]);

        // Booking terdaftar (menahan kuota)
        $b1 = Booking::create([
            'user_id' => $this->member->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $lang1->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-TEST0001',
        ]);
        // Booking menunggu konfirmasi (menahan kuota)
        $b2 = Booking::create([
            'user_id' => $member2->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $lang2->id,
            'status' => 'menunggu_konfirmasi',
            'batas_konfirmasi' => now()->addMinutes(20),
        ]);
        // Booking waitlist (tidak menahan kuota)
        $b3 = Booking::create([
            'user_id' => $member3->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $lang3->id,
            'status' => 'waitlist',
            'nomor_antrean' => 1,
        ]);
        // Booking Unlimited (terdaftar)
        $b4 = Booking::create([
            'user_id' => $member4->id,
            'sesi_id' => $sesi->id,
            'langganan_id' => $lang4->id,
            'status' => 'terdaftar',
            'kode_qr' => 'RB-TEST0004',
        ]);

        // Sebelum dibatalkan: kuota tersedia lang1 adalah 7 (8 - 1 ditahan)
        $this->assertSame(7, $lang1->kuotaTersedia());

        $this->actingAs($this->admin)->patch('/admin/sesi/' . $sesi->id . '/batalkan')
            ->assertRedirect(route('admin.sesi.index'));

        $this->assertSame('dibatalkan', $sesi->fresh()->status);

        // Semua booking jadi batal
        $this->assertSame('batal', $b1->fresh()->status);
        $this->assertSame('batal', $b2->fresh()->status);
        $this->assertSame('batal', $b3->fresh()->status);
        $this->assertSame('batal', $b4->fresh()->status);

        // Kuota tersedia kembali tanpa penalti
        $this->assertSame(8, $lang1->fresh()->kuotaTersedia());
        $this->assertSame(5, $lang2->fresh()->kuotaTersedia());

        // log_kuota hanya mencatat pengembalian untuk b1 & b2 (yang menahan kuota & bukan Unlimited)
        $this->assertDatabaseHas('log_kuota', [
            'langganan_id' => $lang1->id,
            'booking_id' => $b1->id,
            'dicatat_oleh' => $this->admin->id,
            'jenis' => 'dikembalikan',
        ]);
        $this->assertDatabaseHas('log_kuota', [
            'langganan_id' => $lang2->id,
            'booking_id' => $b2->id,
            'dicatat_oleh' => $this->admin->id,
            'jenis' => 'dikembalikan',
        ]);
        $this->assertDatabaseMissing('log_kuota', ['booking_id' => $b3->id]);
        $this->assertDatabaseMissing('log_kuota', ['booking_id' => $b4->id]);

        // Email pemberitahuan terkirim ke seluruh 4 member terdampak
        Mail::assertSent(NotifikasiEmail::class, 4);
    }

    public function test_member_tidak_dapat_melakukan_aksi_admin(): void
    {
        $this->actingAs($this->member)->post('/admin/paket', [])->assertStatus(403);
        $this->actingAs($this->member)->post('/admin/langganan', [])->assertStatus(403);
        $this->actingAs($this->member)->post('/admin/sesi', [])->assertStatus(403);
    }
}
