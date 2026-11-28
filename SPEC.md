# SPEC: RingBok – Sistem Reservasi Kelas Boxing Gym Berbasis Kuota Langganan dan Waitlist Otomatis

Dokumen ini diturunkan dari makalah UTS (sudah diserahkan ke dosen). **Makalah adalah acuan utama.** Implementasi tidak boleh menyimpang dari isinya. Jika ada hal yang tidak diatur di sini, jangan memutuskan sendiri: catat di bagian "Pertanyaan Terbuka" dan tanyakan ke saya.

Konteks: tugas kuliah (UAS), dikerjakan sendiri, dijalankan lokal untuk demo. Kode harus mudah dibaca dan dijelaskan saat presentasi.

---

## 1. Aturan Kerja untuk Agent

1. Baca seluruh dokumen ini dulu. **Buat rencana implementasi bertahap dan tunggu persetujuan saya sebelum menulis kode.**
2. Kerjakan **satu tahap per permintaan**. Setelah tiap tahap, tampilkan cara menjalankan dan mengujinya.
3. **Jangan menambah fitur di luar cakupan** (lihat bagian 2). Jangan mengganti tech stack.
4. Aturan bisnis (kuota, kapasitas, waitlist, batas waktu) hanya boleh ada di **service layer** (`BookingService`), bukan di controller atau view.
5. Nama tabel, entitas, class, dan method memakai istilah Indonesia seperti di dokumen ini.
6. Semua teks antarmuka berbahasa Indonesia.
7. Jelaskan singkat setiap file yang dibuat, karena saya harus bisa menjelaskannya ke dosen.

## 2. Cakupan

**Termasuk:**
- Pengelolaan paket langganan beserta kuota dan masa berlaku
- Reservasi kelas dengan batas kapasitas; pembatalan dan perubahan jadwal berbatas waktu
- Waitlist otomatis
- Check-in kehadiran dengan QR code
- Riwayat latihan member (diambil dari data kehadiran)
- Pengingat melalui email
- Pengelolaan pengguna dengan peran member, pelatih, admin
- Laporan kehadiran untuk admin

**TIDAK termasuk (jangan dibuat):**
- Pembayaran online (langganan diaktifkan manual oleh admin)
- Notifikasi WhatsApp atau SMS (pengingat hanya email)
- Aplikasi mobile native (web ringan, bisa dibuka dari HP)
- Pencatatan progres latihan oleh pelatih (web hanya menyimpan riwayat kehadiran)

## 3. Tech Stack (sesuai ADR-001, ADR-002, ADR-003)

| Aspek | Keputusan |
|---|---|
| Bahasa / Framework | PHP, **Laravel** (MVC + service layer) |
| Database | **MySQL, engine InnoDB** (butuh transaksi dan row locking) |
| Antarmuka | **Blade** + CSS framework (Bootstrap atau Tailwind), responsive |
| QR code | Pustaka pembuat QR di sisi server + pemindai QR berbasis JavaScript di browser (kamera) |
| Email | Laravel Mail via SMTP, Mailtrap (atau SMTP Gmail) untuk demo |
| Penjadwal | Laravel Scheduler, berjalan **setiap menit** |
| Pengujian | PHPUnit bawaan Laravel |
| Version control | Git |
| Lingkungan | Lokal untuk demo |

Arsitektur: Klien (browser) → Presentation (route, middleware, controller, view Blade) → Service (`BookingService`, `Notifikasi`/`EmailNotifikasi`, scheduler) → Model (Eloquent) → Data (MySQL). Layanan luar: server SMTP.

## 4. Peran dan Asumsi

- Tiga peran: **member**, **pelatih**, **admin**. Satu user punya satu role (kolom `role` di tabel `users`).
- Akun **pelatih dan admin disiapkan sebagai data awal (seeder)**. Akun member dibuat lewat pendaftaran dan **selalu** berperan member.
- Member baru **belum bisa booking** sebelum langganannya diaktifkan admin.
- Proses otomatis (promosi waitlist, penandaan no-show) dijalankan oleh sistem sendiri, bukan sebagai actor.
- Seeder data awal: 1 admin, beberapa pelatih (kolom `spesialisasi` terisi), dan paket contoh **Basic 4x, Standard 8x, Unlimited** (masa aktif 30 hari).

## 5. Kebutuhan Fungsional

Tiga fitur inti (CORE): **FR-05, FR-08, FR-09**.

| Kode | Fitur | Aturan |
|---|---|---|
| FR-01 | Autentikasi dan peran | Daftar member, login, logout. Akses halaman dibatasi sesuai role. |
| FR-02 | Pengelolaan paket | Admin menambah, mengubah, menonaktifkan paket: nama, jumlah kunjungan, masa berlaku (hari), harga. |
| FR-03 | Aktivasi langganan | Admin memilih member dan paket. Sistem mengisi kuota sesuai jumlah kunjungan dan menghitung tanggal berakhir dari masa berlaku. |
| FR-04 | Pengelolaan jadwal kelas | Admin membuat, mengubah, membatalkan sesi. |
| **FR-05** | **Reservasi dengan kuota** | Member memesan sesi tersedia. **Tolak** jika: belum berlangganan/tidak aktif, kuota tidak tersedia, atau sudah punya booking di sesi yang sama. **Kuota tersedia = sisa kuota − jumlah booking yang menahan kuota.** Jika sesi penuh, tawarkan waitlist. |
| FR-06 | Pembatalan booking | Dibatalkan **≥ 3 jam** sebelum sesi → kuota yang ditahan **dikembalikan**. **< 3 jam** → kuota **hangus**. Slot dibuka untuk waitlist. |
| FR-07 | Reschedule | Minimal **6 jam** sebelum sesi asal, **maksimal 1 kali** per booking, **tanpa tambahan pemakaian kuota**, sesi tujuan harus punya slot kosong. |
| **FR-08** | **Waitlist otomatis** | Member masuk daftar tunggu saat sesi penuh. Saat ada pembatalan, sistem menaikkan **member pertama di antrean yang kuotanya tersedia**, menahan satu kuotanya, dan mengirim email. Member punya **30 menit** untuk konfirmasi; jika tidak, slot ditawarkan ke berikutnya. **Promosi waitlist dihentikan 1 jam sebelum sesi dimulai.** |
| **FR-09** | **Check-in kehadiran** | Tiap booking terdaftar punya **kode QR unik**. Pelatih memindai QR member → status hadir, kuota berubah dari **ditahan → terpakai**. Jika pemindaian gagal, pelatih konfirmasi **manual** lewat tombol Hadir. |
| FR-10 | No-show otomatis | Setelah sesi berakhir, booking tanpa check-in ditandai **no-show** dan kuota yang ditahan menjadi **hangus**. |
| FR-11 | Pengingat email | (a) 1 jam sebelum sesi, (b) saat sisa kuota tinggal satu kunjungan, (c) saat member naik dari waitlist. |
| FR-12 | Riwayat latihan | Member melihat sesi yang pernah dihadiri (tanggal, jam, pelatih), sisa kuota, dan masa berlaku langganan. |
| FR-13 | Jadwal dan peserta | Pelatih melihat jadwal sesi yang diampu dan daftar member yang terdaftar. |
| FR-14 | Laporan admin | Laporan kehadiran dan tingkat keterisian kelas per periode, serta daftar langganan yang **berakhir dalam 7 hari**. |

### Tiga status kuota
- **Ditahan**: saat booking dibuat atau waitlist dipromosikan.
- **Terpakai**: saat member check-in (hadir).
- **Hangus**: batal < 3 jam, atau no-show.
- (Dikembalikan: batal ≥ 3 jam, atau konfirmasi waitlist kedaluwarsa.)

## 6. Kebutuhan Non-Fungsional

- **NFR-01 Kinerja**: daftar sesi dan proses booking ≤ 3 detik pada data uji ± 100 sesi dan 50 pengguna.
- **NFR-02 Keamanan**: password di-hash; semua halaman selain login/daftar wajib login; akses di luar role → **403**.
- **NFR-03 Konsistensi data**: booking tidak boleh melebihi kapasitas maupun kuota, termasuk saat dua pengguna memesan bersamaan (dua permintaan untuk satu slot terakhir → hanya satu berhasil). Gunakan **transaksi + penguncian baris sesi**.
- **NFR-04 Kegunaan**: responsive (HP lebar min 360 px dan desktop), jalan di Chrome, Edge, Firefox terbaru; booking selesai **maksimal 3 klik** dari halaman daftar sesi.
- **NFR-05 Keandalan proses otomatis**: scheduler tiap menit; no-show, kedaluwarsa konfirmasi waitlist, dan pengingat tertunda paling lama 1 menit.
- **NFR-06 Keterlacakan**: setiap perubahan kuota (aktivasi, ditahan, dikembalikan, terpakai, hangus) dicatat beserta waktu dan pelakunya di `log_kuota`.

## 7. Use Case

| Kode | Use Case | Aktor |
|---|---|---|
| UC-01 | Daftar akun | Member |
| UC-02 | Login (prasyarat semua UC lain) | Member, Pelatih, Admin |
| UC-03 | Lihat jadwal kelas | Member |
| UC-04 | Reservasi kelas | Member |
| UC-05 | Waitlist dan konfirmasi | Member |
| UC-06 | Batal atau reschedule booking | Member |
| UC-07 | Lihat QR booking | Member |
| UC-08 | Lihat riwayat latihan dan kuota | Member |
| UC-09 | Terima pengingat email | Member |
| UC-10 | Lihat jadwal dan peserta sesi | Pelatih |
| UC-11 | Check-in kehadiran (QR) | Pelatih |
| UC-12 | Konfirmasi hadir manual | Pelatih |
| UC-13 | Kelola paket | Admin |
| UC-14 | Aktivasi langganan | Admin |
| UC-15 | Kelola jadwal kelas | Admin |
| UC-16 | Lihat laporan kehadiran | Admin |

## 8. Alur Utama

1. Member daftar dan login, membayar paket **di luar web**. Admin mengaktifkan langganan (kuota dan masa berlaku terisi otomatis).
2. Member memilih sesi dan menekan Booking. Sistem cek langganan aktif dan kuota cukup; jika tidak, **tolak**.
3. Jika sesi **penuh** → member masuk waitlist (nomor antrean); naik otomatis saat ada slot, konfirmasi maksimal 30 menit, lalu booking dibuat.
4. Jika slot tersedia → booking dibuat, **satu kuota ditahan**, **QR code terbit**.
5. Tiga kemungkinan akhir booking:
   - **Hadir**: pelatih scan QR atau tekan Hadir → status hadir, kuota terpakai, waktu dan pelaku tercatat.
   - **Batal**: ≥ 3 jam kuota kembali; < 3 jam kuota hangus; slot dibuka untuk waitlist.
   - **Tidak hadir**: otomatis **no-show** setelah sesi berakhir, kuota hangus.

## 9. Desain Data (7 tabel, notasi crow's foot)

Tidak ada tabel `pelatih` terpisah (pelatih = `users` dengan role pelatih). **Waitlist tidak punya tabel sendiri**: waitlist = `booking` berstatus `waitlist` dengan nomor antrean dan batas konfirmasi.

| Tabel | Kolom (PK, FK) | Catatan |
|---|---|---|
| `users` | id, nama, email, password, role, spesialisasi | `spesialisasi` hanya untuk pelatih |
| `paket` | id, nama, jumlah_kunjungan, masa_berlaku, harga, status | jumlah kunjungan kosong untuk paket tanpa batas (Unlimited) |
| `langganan` | id, **user_id**, **paket_id**, sisa_kuota, tanggal_berakhir, status | paket yang diaktifkan untuk satu member |
| `sesi` | id, **pelatih_id**, tanggal, jam_mulai, kapasitas | |
| `booking` | id, **user_id**, **sesi_id**, **langganan_id**, status, nomor_antrean, batas_konfirmasi, kode_qr, jumlah_reschedule | status: `terdaftar`, `waitlist`, `menunggu konfirmasi`, `batal`, `hadir`, `no-show` |
| `kehadiran` | id, **booking_id**, **dicatat_oleh**, waktu_checkin, metode | metode: `QR` atau `manual` |
| `log_kuota` | id, **langganan_id**, **booking_id** (nullable), **dicatat_oleh** (nullable), jenis, waktu | jenis: aktivasi, ditahan, dikembalikan, terpakai, hangus. `dicatat_oleh` kosong jika dilakukan otomatis oleh sistem |

Relasi:
- users 1—N langganan (`langganan.user_id`); paket 1—N langganan (`langganan.paket_id`)
- users (pelatih) 1—N sesi (`sesi.pelatih_id`)
- users 1—N booking (`booking.user_id`); sesi 1—N booking (`booking.sesi_id`); langganan 1—N booking (`booking.langganan_id`)
- booking 1—0..1 kehadiran (`kehadiran.booking_id`); users (pelatih) 1—N kehadiran (`kehadiran.dicatat_oleh`)
- langganan 1—N log_kuota; booking 0..1—N log_kuota; users 0..1—N log_kuota

## 10. Model Kelas dan Design Pattern

8 class: 5 domain (**User, Langganan, Sesi, Booking, Kehadiran**) + 3 pendukung (**BookingService, Notifikasi (abstract), EmailNotifikasi**).

| Class | Atribut | Method |
|---|---|---|
| User | nama, email | login(), logout() |
| Langganan | tanggalBerakhir, sisaKuota, status | aktif(), kuotaTersedia(), pakaiKuota(), hanguskanKuota() |
| Sesi | tanggal, jamMulai, kapasitas | slotTersisa(), penuh() |
| Booking | status, noAntrean, kodeQR | terbitkanQR(), ubahStatus(), bisaReschedule() |
| Kehadiran | waktuCheckIn, metode | catat() |
| BookingService | notifikasi | reservasi(), batalkan(), reschedule(), naikkanWaitlist(), checkIn(), tandaiNoShow() |
| Notifikasi (abstract) | | kirim() |
| EmailNotifikasi | | kirim() |

- **Strategy**: `Notifikasi` sebagai strategy, `EmailNotifikasi` sebagai konkretnya, `BookingService` memakainya lewat atribut `notifikasi` (**disuntikkan lewat constructor**).
- **Facade**: `BookingService` menjadi satu pintu ke subsistem; controller cukup memanggil `reservasi()`, `batalkan()`, `checkIn()`, dll.
- Prinsip SOLID: SRP (tiap class satu tugas), OCP (saluran baru = class turunan baru), LSP, ISP (Notifikasi hanya `kirim()`), DIP (service bergantung pada abstraksi).

Pseudocode acuan `reservasi()`:

```
mulai transaksi
    kunci baris sesi                      // mencegah booking berlebih (NFR-03)
    langganan = langganan aktif milik user
    jika langganan tidak aktif atau langganan.kuotaTersedia() <= 0:
        tolak("Langganan tidak aktif atau kuota habis")
    jika sesi.penuh():
        tawarkan waitlist; return
    booking = Booking baru(user, sesi, langganan)
    booking.terbitkanQr()
    simpan booking
selesai transaksi
```

## 11. Halaman UI (5 halaman utama, gaya visual seragam)

Mockup dibuat di Google Stitch lalu diedit di Figma. **Ikuti isi tiap halaman berikut** (jika ada file/gambar mockup di folder project, jadikan acuan tata letak).

1. **Login** (dan pendaftaran member).
2. **Jadwal Kelas (member)**: info sisa kuota (contoh 3/8), sesi terkonfirmasi terdekat, kalender mingguan, daftar sesi harian. Kartu sesi: sisa kapasitas real-time, tombol **Booking** (maks 3 klik), tombol **Masuk Waitlist** jika penuh, tombol nonaktif **Sudah dibooking** jika sudah dipesan, keterangan batas pembatalan 3 jam.
3. **Booking Saya (member)**: panel ringkasan kuota (**digunakan, ditahan, tersedia**); daftar sesi mendatang di kiri, riwayat latihan di kanan. Sesi terdaftar: **QR unik**, tombol **Reschedule** dan **Batalkan**. Hasil promosi waitlist: **batas konfirmasi 30 menit** dan tombol **Konfirmasi Slot**. Riwayat: **Hadir** (kuota terpakai), **No-show** (kuota hangus), **Batal** (kuota dikembalikan).
4. **Check-In Kehadiran (pelatih)**: dropdown pilih sesi, persentase kehadiran; kiri pemindai QR kamera browser (otomatis ubah kuota ditahan → terpakai); kanan daftar peserta dengan tombol **Hadir** (manual).
5. **Aktivasi Langganan (admin)**: form pilih member non-aktif, paket (**Basic 4x, Standard 8x, Unlimited**), tanggal mulai, ringkasan alokasi kuota dan masa aktif 30 hari (dihitung otomatis) serta info notifikasi email; tabel langganan aktif dengan indikator **Segera Berakhir** (≤ 7 hari).

Halaman pendukung minimal (dibutuhkan FR tetapi tidak ada mockup-nya): kelola paket (FR-02), kelola jadwal sesi (FR-04), jadwal dan peserta pelatih (FR-13), laporan admin (FR-14). Buat sederhana dan konsisten dengan gaya 5 halaman di atas.

## 12. Rencana Pengujian

Tiga tingkat: **unit test** (PHPUnit; notifikasi diganti fake, waktu disimulasikan agar batas 3 jam dan 30 menit teruji tanpa menunggu), **feature test** (alur HTTP, pembatasan role, permintaan bersamaan; database uji terpisah dan direset tiap test), dan **manual saat demo** (scan QR dengan kamera, email via Mailtrap). Semua test otomatis harus lulus sebelum demo.

Modul unit test: Langganan (`aktif`, `kuotaTersedia`, `pakaiKuota`, `hanguskanKuota`), Sesi (`slotTersisa`, `penuh`), Booking (`ubahStatus`, `bisaReschedule`, `terbitkanQR`), BookingService (semua method), EmailNotifikasi (mail fake).

| No | Modul | Ref | Skenario | Hasil yang diharapkan |
|---|---|---|---|---|
| 1 | Langganan | FR-05 | Sisa kuota 5, 2 booking menahan kuota | `kuotaTersedia()` = 3 |
| 2 | BookingService | FR-05 | Langganan aktif, kuota > 0, sesi punya slot | Booking terdaftar, 1 kuota ditahan, QR terbit |
| 3 | BookingService | FR-05 | Langganan berakhir/tidak aktif | Ditolak, tidak ada booking tersimpan |
| 4 | BookingService | FR-05 | Kuota tersedia 0 | Ditolak |
| 5 | BookingService | FR-05, FR-08 | Sesi penuh | Booking tidak dibuat; member ditawari waitlist dengan nomor antrean |
| 6 | BookingService | FR-06 | Batal 4 jam sebelum sesi | Status batal, kuota dikembalikan, tercatat di `log_kuota` |
| 7 | BookingService | FR-06 | Batal 2 jam sebelum sesi | Status batal, kuota hangus |
| 8 | BookingService | FR-07 | Reschedule 6 jam sebelum sesi | Berhasil, booking tetap satu, `jumlah_reschedule` = 1 |
| 8b | BookingService | FR-07 | Reschedule kedua kali | Ditolak (sudah pernah pindah) |
| 8c | BookingService | FR-07 | Reschedule 5 jam sebelum sesi (booking lain) | Ditolak (< 6 jam) |
| 9 | BookingService | FR-08 | Slot kosong, 2 member waitlist, kuota member pertama 0 | Pertama dilewati, kedua naik, kuotanya ditahan, email terkirim |
| 10 | BookingService | FR-08 | Member naik tidak konfirmasi dalam 30 menit | Kuota dilepas, slot ditawarkan ke berikutnya |
| 11 | BookingService | FR-09 | Check-in QR valid | Status hadir, kuota ditahan → terpakai, waktu dan pelaku tercatat |
| 12 | BookingService | FR-09 | QR milik booking batal / bukan hari sesi / tidak dikenal | Check-in ditolak, kuota tidak berubah |
| 13 | BookingService | FR-10 | Sesi berakhir, ada booking tanpa check-in | No-show, kuota hangus |
| 14 | Middleware | NFR-02 | Member buka halaman aktivasi (milik admin) | 403; yang belum login diarahkan ke login |
| 15 | Aktivasi | FR-03 | Admin aktifkan Standard 8x pada 5 Nov 2026 | Sisa kuota 8, berlaku sampai 5 Des 2026 |
| 16 | Reservasi | NFR-03 | Dua booking bersamaan untuk satu slot terakhir | Hanya satu berhasil |

### Edge case kritis (wajib teruji)
1. **Slot terakhir diperebutkan dua member**: transaksi + kunci baris sesi; yang kalah ditawari waitlist.
2. **Batal tepat 3 jam sebelum sesi** = memenuhi "minimal 3 jam" (kuota kembali); lebih lambat 1 menit = kuota hangus.
3. **Kuota member waitlist sudah habis saat dinaikkan**: dilewati, slot ditawarkan ke berikutnya.
4. **QR dipindai dua kali**: check-in kedua ditolak, kuota tidak terpakai dua kali.
5. **Booking yang sudah batal dibatalkan lagi**: ditolak, kuota tidak dikembalikan dua kali.

## 13. Urutan Pengerjaan yang Disarankan (bukan dari makalah, boleh diubah)

1. Setup Laravel, koneksi MySQL, migration 7 tabel, model + relasi, seeder (admin, pelatih, paket).
2. Autentikasi (FR-01) + middleware role (403).
3. Admin: kelola paket, aktivasi langganan, kelola sesi (FR-02/03/04) + `log_kuota`.
4. Inti: `Langganan`, `Sesi`, `Booking`, `BookingService::reservasi()` (FR-05) + unit test.
5. Pembatalan dan reschedule (FR-06/07).
6. Waitlist otomatis + `Notifikasi`/`EmailNotifikasi` + scheduler (FR-08, FR-11).
7. QR dan check-in manual/QR, no-show otomatis (FR-09/10).
8. Halaman member/pelatih/admin yang tersisa (FR-12/13/14), rapikan UI responsive.
9. Feature test (termasuk request bersamaan) dan pengujian manual demo.

## 14. Pertanyaan Terbuka (makalah belum menentukan, tanyakan ke saya)

1. **Durasi/jam selesai sesi**: FR-10 butuh "sesi berakhir", tapi `sesi` hanya punya `jam_mulai`. Perlu kolom `jam_selesai` atau durasi tetap?
2. **Status sesi dibatalkan** (FR-04): bagaimana nasib booking dan kuota member saat admin membatalkan sesi?
3. **Status booking saat konfirmasi waitlist kedaluwarsa**: kuota dilepas, tapi apakah booking jadi `batal` atau kembali `waitlist`?
4. **Paket Unlimited**: `jumlah_kunjungan` kosong; bagaimana `kuotaTersedia()` dan tampilan kuota untuk paket ini?
5. **Pengingat "sisa kuota tinggal satu"**: dikirim saat pemakaian kuota (check-in) yang membuat sisa menjadi 1?
6. **Ketidaksesuaian kecil di makalah**: QR disebut "unik per sesi" di kesimpulan, tetapi FR-09 menyebut unik **per booking** (spec ini mengikuti FR-09). Deskripsi UC-03 dan UC-05 pada tabel makalah tampak tertukar/duplikat dengan UC-04 dan UC-06 (spec ini memakai nama use case-nya). Nama kolom paket di makalah tertulis `kolom_kunjungan` (spec ini memakai `jumlah_kunjungan`). Teks FK pada beberapa relasi di makalah salah ketik (spec ini memakai FK yang benar sesuai ERD).
