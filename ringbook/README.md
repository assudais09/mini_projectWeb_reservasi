# RingBook — Sistem Reservasi Kelas Boxing Gym Berbasis Kuota Langganan dan Waitlist Otomatis

Aplikasi web berbasis **Laravel 12** dan **MySQL (InnoDB)** untuk reservasi kelas boxing gym dengan pengendalian kuota langganan, waitlist otomatis, check-in QR code, pengingat email, dan laporan kehadiran admin.

> Dibangun sesuai `SPEC.md` (acuan makalah UTS) dengan seluruh teks antarmuka berbahasa Indonesia dan aturan bisnis terpusat di service layer (`BookingService`).

---

## Fitur Utama

- **FR-01 Autentikasi & Peran**: Registrasi member (selalu role `member`), login, logout, dan pembatasan akses per role (`member`, `pelatih`, `admin` → HTTP `403`).
- **FR-02 Kelola Paket (Admin)**: Tambah, ubah, dan aktif/nonaktifkan paket (`Basic 4x`, `Standard 8x`, `Unlimited`).
- **FR-03 Aktivasi Langganan (Admin)**: Aktivasi manual paket member, alokasi kuota & masa berlaku otomatis, indikator **Segera Berakhir** (≤ 7 hari), dan pencatatan `log_kuota`.
- **FR-04 Jadwal Kelas (Admin)**: CRUD sesi kelas (durasi tetap **60 menit** → `jam_selesai` otomatis) dan pembatalan sesi oleh gym (booking otomatis batal, kuota ditahan kembali tanpa penalti, email ke member).
- **FR-05 Reservasi dengan Kuota (Core)**: Cek langganan aktif & kuota tersedia (`sisa_kuota − ditahan`), transaksi + `lockForUpdate()` baris sesi & langganan (mencegah overbooking konkuren), serta tawaran waitlist saat penuh.
- **FR-06 Pembatalan**: Batal ≥ 3 jam sebelum sesi → kuota kembali; < 3 jam → kuota hangus; slot dibuka untuk waitlist.
- **FR-07 Reschedule**: Minimal 6 jam sebelum sesi asal, maksimal 1× per booking, tanpa tambahan kuota.
- **FR-08 Waitlist Otomatis (Core)**: Promosi member pertama yang kuotanya tersedia, tahan kuota sementara, batas konfirmasi **30 menit** (jika kedaluwarsa → `batal`, kuota lepas, lanjut ke antrean berikutnya), berhenti 1 jam sebelum sesi.
- **FR-09 Check-In Kehadiran (Core)**: QR code unik per booking (SVG sisi server tanpa dependensi eksternal) + pemindai kamera browser (`BarcodeDetector` / fallback `jsQR`) dan tombol **Hadir** manual oleh pelatih.
- **FR-10 No-Show Otomatis**: Setelah sesi berakhir (`tanggal` + `jam_selesai`), booking tanpa check-in ditandai `no_show` dan kuota hangus.
- **FR-11 Pengingat Email**: (a) 1 jam sebelum sesi, (b) saat `sisa_kuota` turun menjadi tepat 1 (bukan Unlimited, sekali saja), (c) saat naik dari waitlist.
- **FR-12 Riwayat Latihan (Member)**: Tanggal, jam, pelatih, waktu/metode check-in, sisa kuota, masa berlaku, dengan filter `Semua | Hadir | Bulan Ini`.
- **FR-13 Jadwal & Peserta (Pelatih)**: Daftar sesi yang diampu beserta peserta terdaftar dan antrean waitlist.
- **FR-14 Laporan Admin**: Laporan kehadiran dan keterisian kelas per periode, ringkasan per pelatih, daftar langganan berakhir ≤ 7 hari, dan cetak laporan.

---

## Arsitektur & Struktur File Utama

Alur arsitektur: `Browser → Routes / Middleware (CekRole) → Controller → Service Layer (BookingService, Notifikasi/EmailNotifikasi) → Model Eloquent → MySQL InnoDB`.

| File / Folder | Peran |
|---|---|
| `app/Services/BookingService.php` | Facade service layer yang memuat **seluruh** aturan bisnis (aktivasi, reservasi, batal, reschedule, waitlist, check-in, no-show, pengingat) dengan transaksi & row locking. |
| `app/Services/Notifikasi.php` & `EmailNotifikasi.php` | Strategy pattern untuk pengiriman notifikasi email (diinjeksi melalui constructor `BookingService`). |
| `app/Services/QrCodeGenerator.php` | Generator QR code SVG standar ISO/IEC 18004 (Version 1–4, ECC Level M) berjalan lokal di PHP. |
| `app/Console/Commands/ProsesOtomatisRingbook.php` | Command `ringbook:proses-otomatis` yang dijalankan Laravel Scheduler setiap menit (`routes/console.php`). |
| `app/Http/Middleware/CekRole.php` | Pembatas akses route berdasarkan role (`403` jika tidak sesuai). |
| `app/Http/Controllers/AuthController.php` | Login, daftar member, logout. |
| `app/Http/Controllers/Admin/` | `PaketController`, `LanggananController`, `SesiController`, `LaporanController`. |
| `app/Http/Controllers/Member/` | `JadwalController`, `BookingController`. |
| `app/Http/Controllers/Pelatih/CheckInController.php` | Halaman check-in QR/manual dan jadwal peserta pelatih. |
| `app/Models/` | `User`, `Paket`, `Langganan`, `Sesi`, `Booking`, `Kehadiran`, `LogKuota`. |
| `database/migrations/` | 7 tabel domain utama sesuai ERD + tabel bawaan Laravel (`cache`, `jobs`, `sessions`). |
| `database/seeders/DatabaseSeeder.php` | Data awal: 1 admin, 3 pelatih, 5 member contoh, 3 paket (`Basic 4x`, `Standard 8x`, `Unlimited`). |

---

## Prasyarat & Instalasi Lokal (Windows / XAMPP)

- PHP >= 8.2
- Composer
- MySQL / MariaDB (XAMPP)

1. Masuk ke folder aplikasi Laravel:
   ```powershell
   cd "d:\semester 3\project_Web_Ringbook\ringbook"
   ```
2. Jika melakukan instalasi baru (salinan belum punya `vendor/` atau `.env`):
   ```powershell
   composer install
   copy .env.example .env
   php artisan key:generate
   ```
3. Pastikan MySQL di XAMPP Control Panel sudah **Start**, lalu buat database `ringbook`:
   ```sql
   CREATE DATABASE ringbook CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```
4. Jalankan migrasi dan seeder data awal:
   ```powershell
   php artisan migrate:fresh --seed
   ```

---

## Konfigurasi Email (Mailtrap SMTP)

Secara default `.env` menggunakan `MAIL_MAILER=log`, sehingga semua email notifikasi dapat dilihat langsung di `storage/logs/laravel.log`.

Untuk demo pengiriman email nyata dengan **Mailtrap**:
1. Buat akun gratis di [Mailtrap](https://mailtrap.io) dan buka **Email Testing → Inboxes → My Inbox → SMTP Settings (Laravel)**.
2. Ubah bagian email pada file `.env`:
   ```env
   MAIL_MAILER=smtp
   MAIL_HOST=sandbox.smtp.mailtrap.io
   MAIL_PORT=2525
   MAIL_USERNAME=USERNAME_MAILTRAP_ANDA
   MAIL_PASSWORD=PASSWORD_MAILTRAP_ANDA
   MAIL_ENCRYPTION=tls
   MAIL_FROM_ADDRESS="noreply@ringbook.id"
   MAIL_FROM_NAME="RingBook"
   ```
3. Bersihkan cache config jika perlu:
   ```powershell
   php artisan config:clear
   ```

---

## Akun Demo (Hasil Seeder)

Semua akun demo memakai password: **`password`**

| Role | Nama | Email | Spesialisasi |
|---|---|---|---|
| **Admin** | Chief Manager | `admin@ringbook.id` | — |
| **Pelatih** | Coach Andi | `andi@ringbook.id` | Boxing Dasar |
| **Pelatih** | Coach Rudi | `rudi@ringbook.id` | Muay Thai |
| **Pelatih** | Coach Maya | `maya@ringbook.id` | Cardio Boxing |
| **Member** | Andi Pratama | `andi.pratama@gmail.com` | — |
| **Member** | Budi Santoso | `budi.santoso@gmail.com` | — |
| **Member** | Rina Putri | `rina.putri@hotmail.com` | — |
| **Member** | Dimas Pratama | `dimas.boxing@outlook.com` | — |
| **Member** | Siti Nurhaliza | `siti.nur@gmail.com` | — |

---

## Menjalankan Aplikasi & Scheduler

1. **Terminal 1 — Server web lokal**:
   ```powershell
   cd "d:\semester 3\project_Web_Ringbook\ringbook"
   php artisan serve
   ```
   Akses di browser: `http://127.0.0.1:8000`

2. **Terminal 2 — Laravel Scheduler (otomatis setiap menit)**:
   ```powershell
   cd "d:\semester 3\project_Web_Ringbook\ringbook"
   php artisan schedule:work
   ```
   Untuk eksekusi satu kali manual saat demo:
   ```powershell
   php artisan ringbook:proses-otomatis
   ```

---

## Menjalankan Pengujian Otomatis (PHPUnit)

Pastikan MySQL aktif agar pengujian konkurensi Skenario #16 (dua proses paralel berebut 1 slot terakhir pada MySQL InnoDB menggunakan database uji terpisah `ringbook_test`) dapat ikut berjalan.

```powershell
cd "d:\semester 3\project_Web_Ringbook\ringbook"
php artisan test
```

Ringkasan suite pengujian:
- **Unit Test (`tests/Unit/`)**:
  - `DomainModelTest`: `Langganan`, `Sesi`, `Booking`, `QrCodeGenerator` (Skenario #1).
  - `BookingServiceReservasiTest`: reservasi, langganan tidak aktif, kuota 0, sesi penuh/waitlist, double booking, Unlimited (Skenario #2–#5).
  - `BookingServiceBatalRescheduleTest`: batal 4 jam, tepat 3 jam vs telat 1 menit, batal 2 jam + notif kuota 1, batal ganda, reschedule 6 jam / kedua / 5 jam (Skenario #6–#8c, Edge Case #2 & #5).
  - `BookingServiceWaitlistEmailTest`: lewati kuota 0, kedaluwarsa 30 menit, konfirmasi tepat waktu, stop promosi H-1 jam, pengingat 1 jam sekali kirim (Skenario #9–#10, Edge Case #3).
  - `BookingServiceCheckInNoShowTest`: check-in QR valid, QR invalid/batal/bukan hari sesi, scan ganda, notif kuota 1, Unlimited, no-show otomatis (Skenario #11–#13, Edge Case #4).
  - `EmailNotifikasiTest`: `Mail::fake()` verifikasi subjek, penerima, dan konten email.
- **Feature Test (`tests/Feature/`)**:
  - `AutentikasiTest`: daftar selalu `member`, login sesuai role, logout, blokir `403` lintas role (Skenario #14).
  - `AdminOperasionalTest`: CRUD paket, aktivasi `Standard 8x` (`5 Nov 2026 → 5 Des 2026`, Skenario #15), aktivasi Unlimited, CRUD & pembatalan sesi oleh admin.
  - `ReservasiMemberTest`: booking 1 klik, waitlist HTTP, **konkurensi paralel MySQL InnoDB** (Skenario #16).
  - `BatalRescheduleMemberTest`: batal, tinggalkan antrean, reschedule, otorisasi kepemilikan booking.
  - `WaitlistDanSchedulerTest`: promosi → email → Konfirmasi Slot HTTP, command scheduler.
  - `PelatihCheckInTest`: scanner QR JSON, scan ganda ditolak, tombol Hadir manual, otorisasi pelatih lain, no-show command.
  - `HalamanPelengkapTest`: FR-12 riwayat latihan, FR-13 jadwal & peserta pelatih, FR-14 laporan admin & batas 7 hari.
  - `AlurEndToEndTest`: skenario penuh dari daftar hingga laporan + audit `log_kuota` serta uji kinerja **NFR-01** (100 sesi & 50 pengguna, < 3 detik).

---

## Panduan Alur Demo Presentasi

1. **Login sebagai Admin** (`admin@ringbook.id` / `password`):
   - Tunjukkan **Paket** (`Basic 4x`, `Standard 8x`, `Unlimited`).
   - Buka **Aktivasi Langganan**, aktifkan `Basic 4x` untuk `Andi Pratama` dan `Budi Santoso` → tunjukkan ringkasan otomatis & email aktivasi.
   - Buka **Jadwal Kelas**, buat:
     - Sesi **hari ini** (jam mulai terdekat) untuk demo Check-In QR & manual.
     - Sesi **besok** berkapasitas `1` untuk demo **Reservasi → Penuh → Waitlist → Batal → Promosi Email → Konfirmasi Slot**.
2. **Login sebagai Member 1** (`andi.pratama@gmail.com` / `password`):
   - Buka **Jadwal Kelas**, booking sesi hari ini & sesi besok (kapasitas 1).
   - Buka **Booking Saya**, tunjukkan ringkasan kuota (**Digunakan, Ditahan, Tersedia**) dan **QR Code unik**.
3. **Login sebagai Member 2** (`budi.santoso@gmail.com` / `password`):
   - Buka **Jadwal Kelas** → sesi besok berstatus **Penuh** → klik **Masuk Waitlist** (posisi `#1`).
4. **Kembali ke Member 1**:
   - Batalkan sesi besok (≥ 3 jam) → kuota kembali, Member 2 otomatis menerima email promosi waitlist.
5. **Kembali ke Member 2**:
   - Buka **Booking Saya** → terlihat countdown 30 menit dan tombol **Konfirmasi Slot** → klik untuk mendapatkan QR Code.
6. **Login sebagai Pelatih** (`andi@ringbook.id` / `password`):
   - Buka **Jadwal & Peserta** untuk melihat daftar peserta sesi.
   - Buka **Check-In** (`/pelatih/sesi`): scan QR Member 1 (atau masukkan kode QR manual / tekan tombol **Hadir**) → persentase kehadiran naik & kuota member berpindah `ditahan → terpakai`.
   - Coba scan QR yang sama kedua kalinya → sistem menolak.
7. **Kembali ke Admin**:
   - Buka **Laporan** (`/admin/laporan`) → tunjukkan tingkat keterisian, kehadiran (QR vs manual), ringkasan per pelatih, serta daftar langganan **Berakhir ≤ 7 Hari** dan tombol **Cetak Laporan**.
8. **Tutup demo dengan verifikasi pengujian**:
   - Jalankan `php artisan test` untuk memperlihatkan seluruh skenario bisnis, edge case, dan uji konkurensi lulus.

---

## Catatan & Troubleshooting

- **MySQL tidak terhubung (`SQLSTATE[HY000] [2002]`)**: pastikan service MySQL di XAMPP Control Panel berstatus **Running** pada port `3306`.
- **Kamera scanner tidak muncul**: izin kamera browser hanya berjalan di `http://localhost` / `http://127.0.0.1` atau HTTPS. Jika perangkat demo tidak memiliki kamera, gunakan kolom **Input / Tempel Kode QR Manual** atau tombol **Hadir**.
- **Email tidak masuk ke Mailtrap**: pastikan `MAIL_MAILER=smtp` di `.env` dan jalankan `php artisan config:clear`.
