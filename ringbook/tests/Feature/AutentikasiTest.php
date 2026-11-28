<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Pengujian Autentikasi dan Pembatasan Role (FR-01, NFR-02, Skenario #14 SPEC).
 */
class AutentikasiTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_login_dan_daftar_dapat_diakses_guest(): void
    {
        $this->get('/login')->assertOk()->assertSee('Selamat Datang Kembali');
        $this->get('/register')->assertOk()->assertSee('Buat Akun Baru');
    }

    public function test_pengguna_belum_login_diarahkan_ke_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/member/jadwal')->assertRedirect('/login');
        $this->get('/member/booking')->assertRedirect('/login');
        $this->get('/pelatih/sesi')->assertRedirect('/login');
        $this->get('/admin/langganan')->assertRedirect('/login');
        $this->get('/admin/paket')->assertRedirect('/login');
        $this->get('/admin/sesi')->assertRedirect('/login');
        $this->get('/admin/laporan')->assertRedirect('/login');
    }

    public function test_pendaftaran_member_baru_selalu_berperan_member(): void
    {
        $response = $this->post('/register', [
            'nama' => 'Member Baru',
            'email' => 'baru@ringbook.id',
            'password' => 'password123',
            'password_confirmation' => 'password123',
            'role' => 'admin', // upaya manipulasi role harus diabaikan
        ]);

        $response->assertRedirect(route('member.jadwal'));
        $this->assertAuthenticated();

        $user = User::where('email', 'baru@ringbook.id')->first();
        $this->assertNotNull($user);
        $this->assertSame('member', $user->role);
        $this->assertTrue(Hash::check('password123', $user->password));
    }

    public function test_login_mengarahkan_sesuai_role_dan_logout_berhasil(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $pelatih = User::factory()->create(['role' => 'pelatih', 'spesialisasi' => 'Boxing Dasar']);
        $admin = User::factory()->create(['role' => 'admin']);

        // Member
        $this->post('/login', ['email' => $member->email, 'password' => 'password'])
            ->assertRedirect(route('member.jadwal'));
        $this->post('/logout')->assertRedirect(route('login'));
        $this->assertGuest();

        // Pelatih
        $this->post('/login', ['email' => $pelatih->email, 'password' => 'password'])
            ->assertRedirect(route('pelatih.sesi'));
        $this->post('/logout')->assertRedirect(route('login'));

        // Admin
        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.langganan.index'));
        $this->post('/logout')->assertRedirect(route('login'));
    }

    public function test_login_gagal_jika_password_salah(): void
    {
        $member = User::factory()->create(['role' => 'member']);

        $this->from('/login')
            ->post('/login', ['email' => $member->email, 'password' => 'salah123'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_member_buka_halaman_admin_atau_pelatih_mendapat_403(): void
    {
        $member = User::factory()->create(['role' => 'member']);

        $this->actingAs($member)->get('/member/jadwal')->assertOk();
        $this->actingAs($member)->get('/member/booking')->assertOk();

        // Skenario #14 SPEC: member akses halaman aktivasi (admin) -> 403
        $this->actingAs($member)->get('/admin/langganan')->assertStatus(403);
        $this->actingAs($member)->get('/admin/paket')->assertStatus(403);
        $this->actingAs($member)->get('/admin/sesi')->assertStatus(403);
        $this->actingAs($member)->get('/admin/laporan')->assertStatus(403);
        $this->actingAs($member)->get('/pelatih/sesi')->assertStatus(403);
    }

    public function test_pelatih_hanya_bisa_akses_halaman_pelatih(): void
    {
        $pelatih = User::factory()->create(['role' => 'pelatih', 'spesialisasi' => 'Muay Thai']);

        $this->actingAs($pelatih)->get('/pelatih/sesi')->assertOk();
        $this->actingAs($pelatih)->get('/member/jadwal')->assertStatus(403);
        $this->actingAs($pelatih)->get('/admin/langganan')->assertStatus(403);
    }

    public function test_admin_hanya_bisa_akses_halaman_admin(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/langganan')->assertOk();
        $this->actingAs($admin)->get('/admin/paket')->assertOk();
        $this->actingAs($admin)->get('/admin/sesi')->assertOk();
        $this->actingAs($admin)->get('/admin/laporan')->assertOk();

        $this->actingAs($admin)->get('/member/jadwal')->assertStatus(403);
        $this->actingAs($admin)->get('/pelatih/sesi')->assertStatus(403);
    }
}
