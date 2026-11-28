<?php

namespace Database\Seeders;

use App\Models\Paket;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Seeder utama: membuat data awal sesuai §4 SPEC.
 * - 1 admin
 * - 3 pelatih (dengan spesialisasi)
 * - 3 paket (Basic 4x, Standard 8x, Unlimited)
 * - 5 member contoh (untuk demo)
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // ── Admin ──
        User::create([
            'nama' => 'Chief Manager',
            'email' => 'admin@ringbook.id',
            'password' => Hash::make('password'),
            'role' => 'admin',
        ]);

        // ── Pelatih ──
        User::create([
            'nama' => 'Coach Andi',
            'email' => 'andi@ringbook.id',
            'password' => Hash::make('password'),
            'role' => 'pelatih',
            'spesialisasi' => 'Boxing Dasar',
        ]);

        User::create([
            'nama' => 'Coach Rudi',
            'email' => 'rudi@ringbook.id',
            'password' => Hash::make('password'),
            'role' => 'pelatih',
            'spesialisasi' => 'Muay Thai',
        ]);

        User::create([
            'nama' => 'Coach Maya',
            'email' => 'maya@ringbook.id',
            'password' => Hash::make('password'),
            'role' => 'pelatih',
            'spesialisasi' => 'Cardio Boxing',
        ]);

        // ── Member contoh ──
        $members = [
            ['nama' => 'Andi Pratama',   'email' => 'andi.pratama@gmail.com'],
            ['nama' => 'Budi Santoso',   'email' => 'budi.santoso@gmail.com'],
            ['nama' => 'Rina Putri',     'email' => 'rina.putri@hotmail.com'],
            ['nama' => 'Dimas Pratama',  'email' => 'dimas.boxing@outlook.com'],
            ['nama' => 'Siti Nurhaliza', 'email' => 'siti.nur@gmail.com'],
        ];

        foreach ($members as $member) {
            User::create([
                'nama' => $member['nama'],
                'email' => $member['email'],
                'password' => Hash::make('password'),
                'role' => 'member',
            ]);
        }

        // ── Paket (§4: Basic 4x, Standard 8x, Unlimited, masa aktif 30 hari) ──
        Paket::create([
            'nama' => 'Basic 4x',
            'jumlah_kunjungan' => 4,
            'masa_berlaku' => 30,
            'harga' => 450000,
            'status' => 'aktif',
        ]);

        Paket::create([
            'nama' => 'Standard 8x',
            'jumlah_kunjungan' => 8,
            'masa_berlaku' => 30,
            'harga' => 750000,
            'status' => 'aktif',
        ]);

        Paket::create([
            'nama' => 'Unlimited',
            'jumlah_kunjungan' => null,  // NULL = tanpa batas kunjungan
            'masa_berlaku' => 30,
            'harga' => 1200000,
            'status' => 'aktif',
        ]);
    }
}
