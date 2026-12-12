<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Langganan;
use App\Models\Paket;
use App\Models\Sesi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Feature Test alur reservasi member (FR-05, NFR-03, Skenario #16 Concurrency).
 */
class ReservasiMemberTest extends TestCase
{
    use RefreshDatabase;

    private User $pelatih;
    private Paket $paket;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pelatih = User::factory()->create([
            'role' => 'pelatih',
            'nama' => 'Coach Andi',
            'spesialisasi' => 'Boxing Dasar',
        ]);
        $this->paket = Paket::create([
            'nama' => 'Standard 8x',
            'jumlah_kunjungan' => 8,
            'masa_berlaku' => 30,
            'harga' => 750000,
            'status' => 'aktif',
        ]);
    }

    public function test_member_dapat_melihat_jadwal_lalu_booking_dan_melihat_qr(): void
    {
        $member = User::factory()->create(['role' => 'member', 'nama' => 'Andi Pratama']);
        $langganan = Langganan::create([
            'user_id' => $member->id,
            'paket_id' => $this->paket->id,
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

        // Buka jadwal tanggal sesi tersebut
        $this->actingAs($member)
            ->get('/member/jadwal?tanggal=' . $sesi->tanggal->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Coach Andi')
            ->assertSee('Sisa 8 dari 8 slot')
            ->assertSee('Booking');

        // Klik tombol Booking (1 klik POST)
        $this->actingAs($member)
            ->post('/member/sesi/' . $sesi->id . '/reservasi')
            ->assertRedirect(route('member.booking'));

        $booking = Booking::where('user_id', $member->id)->firstOrFail();
        $this->assertSame('terdaftar', $booking->status);

        // Halaman Booking Saya menampilkan QR SVG, kode QR, dan ringkasan kuota
        $this->actingAs($member)
            ->get('/member/booking')
            ->assertOk()
            ->assertSee($booking->kode_qr)
            ->assertSee('<svg', false)
            ->assertSee('7 Sesi'); // Tersedia: 8 - 1 ditahan = 7 Sesi

        // Halaman Jadwal sekarang menandai sesi sebagai "Sudah dibooking"
        $this->actingAs($member)
            ->get('/member/jadwal?tanggal=' . $sesi->tanggal->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Sudah dibooking')
            ->assertSee('Sisa 7 dari 8 slot');
    }

    public function test_member_dapat_masuk_waitlist_lewat_http_ketika_sesi_penuh(): void
    {
        $m1 = User::factory()->create(['role' => 'member']);
        $m2 = User::factory()->create(['role' => 'member']);
        foreach ([$m1, $m2] as $m) {
            Langganan::create([
                'user_id' => $m->id,
                'paket_id' => $this->paket->id,
                'sisa_kuota' => 4,
                'tanggal_berakhir' => now()->addDays(20),
                'status' => 'aktif',
            ]);
        }

        $sesi = Sesi::create([
            'pelatih_id' => $this->pelatih->id,
            'tanggal' => now()->addDay()->toDateString(),
            'jam_mulai' => '10:00:00',
            'jam_selesai' => '11:00:00',
            'kapasitas' => 1,
            'status' => 'aktif',
        ]);

        // m1 ambil slot terakhir
        $this->actingAs($m1)->post('/member/sesi/' . $sesi->id . '/reservasi')->assertRedirect();

        // m2 lihat jadwal -> muncul tombol Masuk Waitlist
        $this->actingAs($m2)
            ->get('/member/jadwal?tanggal=' . $sesi->tanggal->format('Y-m-d'))
            ->assertOk()
            ->assertSee('Penuh')
            ->assertSee('Masuk Waitlist');

        // m2 mencoba reservasi langsung -> ditawari waitlist lewat flash session
        $this->actingAs($m2)
            ->post('/member/sesi/' . $sesi->id . '/reservasi')
            ->assertRedirect()
            ->assertSessionHas('tawarkan_waitlist');

        // m2 klik Masuk Waitlist
        $this->actingAs($m2)
            ->post('/member/sesi/' . $sesi->id . '/waitlist')
            ->assertRedirect(route('member.booking'));

        $this->actingAs($m2)
            ->get('/member/booking')
            ->assertOk()
            ->assertSee('Waitlist #1');
    }

    /**
     * Skenario #16 SPEC (NFR-03):
     * Dua permintaan bersamaan (dua proses PHP paralel nyata) memperebutkan 1 slot terakhir
     * pada MySQL InnoDB menggunakan transaksi + row locking (lockForUpdate).
     * Hanya satu yang boleh berhasil, yang kalah ditawari waitlist.
     */
    public function test_skenario_16_dua_booking_bersamaan_untuk_satu_slot_terakhir_di_mysql_innodb(): void
    {
        // Siapkan database uji terpisah 'ringbook_test' di MySQL InnoDB lokal
        $pdo = new \PDO('mysql:host=127.0.0.1;port=3306', 'root', '');
        $pdo->exec('CREATE DATABASE IF NOT EXISTS ringbook_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');

        config([
            'database.connections.mysql_test' => array_merge(config('database.connections.mysql'), [
                'database' => 'ringbook_test',
            ]),
        ]);
        DB::purge('mysql_test');

        // Jalankan migrasi bersih di database uji MySQL terpisah
        \Illuminate\Support\Facades\Artisan::call('migrate:fresh', [
            '--database' => 'mysql_test',
            '--force' => true,
        ]);

        // Seed data minimal di ringbook_test
        $conn = DB::connection('mysql_test');
        $now = now()->format('Y-m-d H:i:s');

        $pelatihId = $conn->table('users')->insertGetId([
            'nama' => 'Coach Lock',
            'email' => 'coach.lock@ringbook.id',
            'password' => bcrypt('password'),
            'role' => 'pelatih',
            'spesialisasi' => 'Boxing',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $m1Id = $conn->table('users')->insertGetId([
            'nama' => 'Member Satu',
            'email' => 'm1@ringbook.id',
            'password' => bcrypt('password'),
            'role' => 'member',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $m2Id = $conn->table('users')->insertGetId([
            'nama' => 'Member Dua',
            'email' => 'm2@ringbook.id',
            'password' => bcrypt('password'),
            'role' => 'member',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $paketId = $conn->table('paket')->insertGetId([
            'nama' => 'Basic 4x',
            'jumlah_kunjungan' => 4,
            'masa_berlaku' => 30,
            'harga' => 450000,
            'status' => 'aktif',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        foreach ([$m1Id, $m2Id] as $uid) {
            $conn->table('langganan')->insert([
                'user_id' => $uid,
                'paket_id' => $paketId,
                'sisa_kuota' => 4,
                'tanggal_berakhir' => now()->addDays(20)->toDateString(),
                'status' => 'aktif',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        $sesiId = $conn->table('sesi')->insertGetId([
            'pelatih_id' => $pelatihId,
            'tanggal' => now()->addDays(2)->toDateString(),
            'jam_mulai' => '08:00:00',
            'jam_selesai' => '09:00:00',
            'kapasitas' => 1, // HANYA 1 SLOT TERAKHIR
            'status' => 'aktif',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Buat skrip worker PHP sementara yang menembak reservasi tepat pada detik sinkron yang sama
        $workerScript = base_path('storage/app/test_concurrency_worker.php');
        $targetTime = microtime(true) + 1.2;
        file_put_contents($workerScript, <<<'PHP'
<?php
require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'ringbook_test']);
Illuminate\Support\Facades\DB::purge('mysql');

$userId = (int) $argv[1];
$sesiId = (int) $argv[2];
$targetTime = (float) $argv[3];

$user = App\Models\User::findOrFail($userId);
$sesi = App\Models\Sesi::findOrFail($sesiId);
$service = app(App\Services\BookingService::class);

// Tunggu hingga waktu sinkron agar kedua proses memasuki transaksi bersamaan
while (microtime(true) < $targetTime) {
    usleep(5000);
}

$hasil = $service->reservasi($user, $sesi);
echo 'RESULT:' . json_encode([
    'status' => $hasil['status'],
    'tawarkan_waitlist' => $hasil['tawarkan_waitlist'],
]) . PHP_EOL;
PHP
        );

        try {
            $descriptors = [1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $p1 = proc_open("php \"{$workerScript}\" {$m1Id} {$sesiId} {$targetTime}", $descriptors, $pipes1, base_path());
            $p2 = proc_open("php \"{$workerScript}\" {$m2Id} {$sesiId} {$targetTime}", $descriptors, $pipes2, base_path());

            $out1 = stream_get_contents($pipes1[1]);
            $out2 = stream_get_contents($pipes2[1]);
            fclose($pipes1[1]);
            fclose($pipes1[2]);
            fclose($pipes2[1]);
            fclose($pipes2[2]);
            proc_close($p1);
            proc_close($p2);

            $extractResult = function (string $output): ?array {
                foreach (explode("\n", $output) as $line) {
                    $line = trim($line);
                    if (str_starts_with($line, 'RESULT:')) {
                        return json_decode(substr($line, 7), true);
                    }
                }
                return null;
            };

            $res1 = $extractResult($out1);
            $res2 = $extractResult($out2);

            $this->assertIsArray($res1, "Output proses 1 tidak valid: {$out1}");
            $this->assertIsArray($res2, "Output proses 2 tidak valid: {$out2}");

            $statuses = [$res1['status'], $res2['status']];
            sort($statuses);

            // Tepat satu berhasil dan satu mendapat tawaran waitlist!
            $this->assertSame(['berhasil', 'sesi_penuh'], $statuses);
            $this->assertSame(1, $conn->table('booking')->where('sesi_id', $sesiId)->where('status', 'terdaftar')->count());
        } finally {
            @unlink($workerScript);
            // Reset database uji setelah test
            $pdo->exec('DROP DATABASE IF EXISTS ringbook_test');
        }
    }
}
