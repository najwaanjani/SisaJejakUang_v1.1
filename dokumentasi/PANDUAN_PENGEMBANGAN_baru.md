# PANDUAN PENGEMBANGAN SisaJejakUang (untuk Agent Coding), versi 2

> Dokumen ini menggantikan versi sebelumnya. Baca seluruhnya di awal setiap sesi, lalu kerjakan **per fase** (Bagian 14).
> Jika ada konflik antara dokumen ini dan kode yang sudah ada, **berhenti dan tanyakan**, jangan menebak.

---

## 0. Cara Memakai

1. Simpan file ini di root repositori dan minta agent membacanya pada awal tiap sesi.
2. Sebelum menulis kode, agent **wajib membaca** `app.php`, semua `api/*.php`, dan skema SQL yang ada, lalu merangkum: nama tabel, nama kolom, primary key, engine tabel, dan cara koneksi PDO. **Nama tabel dan kolom di dokumen ini adalah asumsi yang harus diverifikasi terhadap skema asli.**
3. Setelah tiap fase: jalankan tes, perbarui dokumentasi, lalu beri ringkasan perubahan.

---

## 1. Konteks Proyek

Aplikasi web manajemen keuangan pribadi **SisaJejakUang**.

| Aspek | Keterangan |
|---|---|
| Backend | PHP native + PDO, MySQL/MariaDB (InnoDB wajib, karena memakai transaksi database) |
| Frontend | Satu halaman `app.php` (SPA sederhana), JavaScript Fetch API, Tailwind CSS (CDN), Lucide icons, html2pdf.js |
| Peran | `user` dan `admin` (session PHP: `user_id`, `name`, `email`, `role`). Ditambah penanda super admin (Bagian 5) |
| Bahasa UI | Indonesia |
| Hosting | Hosting biasa, tanpa jaminan cron |

Petunjuk bentuk data dari kode frontend yang ada (verifikasi di API):

- Kategori: `id, user_id, nama_kategori, jenis_kategori (master|kustom), created_at, updated_at`
- Buku tabungan: `id, user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at, updated_at`, plus `budgets[]`
- Anggaran: `id, buku_tabungan_id, nama_anggaran, batas_limit, created_at, updated_at`
- Transaksi: `id, buku_tabungan_id, anggaran_id (nullable), kategori_id, tanggal_transaksi, keterangan, nominal, prioritas (Kebutuhan|Keinginan), bukti_pengeluaran (base64)`
- Log: `tb_system_logs` (`created_at, actor, action, status`)
- Endpoint yang dipanggil frontend: `auth.php`, `admin.php`, `dashboard.php`, `kategori.php`, `anggaran.php`, `buku_tabungan.php`, `transaksi.php`

### Struktur folder target

```
sisajejakuang_v2/
├─ app.php
├─ api/
│  ├─ auth.php  admin.php  dashboard.php  kategori.php
│  ├─ anggaran.php  buku_tabungan.php  transaksi.php          (sudah ada, dimodifikasi)
│  ├─ tingkat_anggaran.php  notifikasi.php  kesehatan_finansial.php   (BARU)
├─ lib/
│  ├─ autoload.php  config.php
│  ├─ ScoringConfig.php            (parameter terpusat)
│  ├─ FinancialHealth.php          (murni, tanpa DB)
│  ├─ BudgetPeriod.php             (murni)
│  ├─ Recommendations.php          (murni)
│  ├─ KalenderFormat.php           (murni: format k dan level warna)
│  ├─ FinancialHealthService.php   (baca DB, bangun input skor)
│  ├─ SkorBulananService.php       (snapshot skor bulanan)
│  ├─ BudgetPeriodService.php      (ensureForUser, rollover)
│  ├─ NotificationService.php
│  ├─ TransaksiService.php
│  ├─ DailyExpenseService.php      (data kalender dan pencarian)
│  ├─ BukuTabunganService.php
│  ├─ AnggaranService.php
│  ├─ TingkatService.php
│  └─ AdminRoleService.php
├─ database/
│  ├─ schema.sql
│  ├─ migrations/002_pengembangan_v2.sql
│  └─ seed_test.sql
├─ tests/
│  ├─ bootstrap.php
│  ├─ Unit/
│  └─ Integration/
├─ docs/
│  ├─ CRUD.md  SOURCE_CODE.md  hasil-pengujian.md  TUTORIAL.md
├─ composer.json   (dev only)
└─ phpunit.xml
```

`lib/autoload.php` memakai `spl_autoload_register` biasa agar produksi tidak butuh Composer. Composer hanya untuk PHPUnit (dev).

---

## 2. Aturan Kerja (WAJIB)

1. **Prepared statement PDO untuk semua query.** Tidak ada interpolasi variabel ke SQL.
2. **Semua data dibatasi pemiliknya.** Akses ke transaksi/anggaran selalu lewat join ke `buku_tabungan.user_id = :uid`. Jangan percaya `id` dari klien.
3. **Logika bisnis di `lib/`, endpoint tipis.** Endpoint hanya: auth, validasi input, panggil service, kembalikan JSON. Ini syarat agar bisa diuji unit.
4. **Format respons JSON konsisten dengan yang ada:** `{status:'success'|'error', message, data}`.
5. **Operasi yang mengubah saldo harus dalam transaksi database** (`beginTransaction`, `commit`, `rollBack` di `catch`).
6. **Zona waktu:** `date_default_timezone_set('Asia/Jakarta')` di bootstrap PHP, dan `SET time_zone = '+07:00'` pada koneksi PDO. Batas bulan bergantung pada ini.
7. **Filter bulan memakai rentang:** `tanggal_transaksi >= :awal AND tanggal_transaksi < :awal_bulan_depan`. Jangan `MONTH()` atau `LIKE`.
8. **Tanggal di frontend selalu string `YYYY-MM-DD`.** Jangan memakai `toISOString()` (konversi UTC membuat tanggal mundur sehari di WIB). Pakai `toLocalDateStr()` yang sudah ada.
9. **Jangan menambah dependensi frontend baru.** Tetap Tailwind CDN, Lucide, html2pdf.
10. **Jangan ubah nama field respons API yang dipakai frontend** kecuali frontend ikut diubah pada fase yang sama.
11. **Catat aksi baru ke `tb_system_logs`** dengan pola log yang sudah ada.
12. **Setiap fungsi publik di `lib/` punya docblock** (deskripsi, `@param`, `@return`).
13. **Semua parameter rumus ada di `ScoringConfig`**, bukan angka tersebar di kode.
14. **Di luar cakupan, jangan dikerjakan:** cron/penjadwalan, push notification atau Web Push, email/WhatsApp, ekspor Excel, aplikasi native, template anggaran otomatis, migrasi framework, multi mata uang, utang, PIN/biometrik, transfer antar buku, transaksi berulang, simulasi "bagaimana jika", grafik pengeluaran 7 hari untuk user, hapus buku tabungan, menurunkan admin menjadi user.

---

## 3. Daftar Fitur yang Dikembangkan

### A. Skor kesehatan finansial (diperdalam)
- A1. Skor 0 sampai 100 dari tiga indikator berbobot: ketahanan dan kecukupan saldo (35%), kepatuhan anggaran berbobot tingkat (40%), komposisi pengeluaran 30 hari (25%)
- A2. Status Sehat / Waspada / Kritis; reset tiap bulan kalender; satu modul perhitungan terpusat untuk semua halaman
- A3. Kecukupan dana: saldo dibandingkan sisa limit anggaran bulan ini (per buku)
- A4. Kepatuhan berbasis laju: pemakaian anggaran digabung proyeksi akhir bulan
- A5. Pelicinan awal bulan: awal bulan dicampur dengan skor akhir bulan lalu
- A6. Batas pengaman: saldo nol atau negatif membatasi skor (tidak bisa Sehat)
- A7. Tingkat keyakinan data (Rendah/Sedang/Tinggi), hanya label
- A8. Skor dapat dijelaskan: kontribusi poin tiap indikator, skor per anggaran dan per tingkat, penyebab penurunan terbesar, rekomendasi maksimal 3
- A9. Parameter terpusat dengan uji sensitivitas
- A10. **Skor bulanan beku (snapshot):** skor tiap bulan yang sudah lewat disimpan sekali dan tidak berubah meski datanya direvisi

### B. Tingkat anggaran
- B1. Tingkat bawaan per user: Primer, Sekunder, Tersier
- B2. CRUD tingkat kustom (nama unik, bawaan tidak bisa dihapus, tingkat yang dipakai tidak bisa dihapus)
- B3. **Tingkat dipilih sendiri oleh user pada tiap anggaran.** Tidak ada klasifikasi otomatis dari nama atau kategori
- B4. **Anggaran tanpa tingkat otomatis dihitung sebagai Tersier (sementara)**, termasuk anggaran lama
- B5. Batas porsi per tingkat untuk menilai komposisi

### C. Periode bulanan dan rollover
- C1. Limit anggaran per bulan kalender
- C2. Sisa limit bulan lalu dibawa ke bulan baru (maksimal 50% limit dasar); kelebihan pakai tidak dibawa
- C3. Periode dibentuk otomatis saat login dan saat transaksi (tanpa cron), termasuk bulan yang terlewat
- C4. Limit dan sisa bulan yang sudah lewat bersifat beku
- C5. Pemakaian anggaran dihitung per bulan, bukan sepanjang waktu

### D. Notifikasi dalam aplikasi
- D1. Empat jenis: anggaran 80%, 100%, Waspada, Kritis (berbasis laju)
- D2. Tepat satu notifikasi per kejadian; reset otomatis tiap bulan
- D3. Hanya untuk bulan berjalan; transaksi bertanggal lampau tidak memicu notifikasi
- D4. Halaman Notifikasi: daftar, tandai dibaca, tandai semua dibaca, hapus, lencana belum dibaca
- D5. Menggantikan banner dan `alert()` peringatan lama

### E. Buku tabungan
- E1. **Buku tabungan bisa diedit** (nama dan saldo awal); saldo saat ini disesuaikan dengan selisihnya, atomik, tercatat di log

### F. Transaksi
- F1. Ubah transaksi atomik (ID tetap, saldo disesuaikan, rollback bila gagal)
- F2. **Tambah dan ubah transaksi di bulan mana pun**, dengan tiga validasi tanggal (Bagian 6.5)
- F3. Form catat pengeluaran lebih cepat untuk layar sentuh

### G. Kalender pengeluaran (menggantikan tabel pengeluaran)
- G1. Menggantikan tabel "Pengeluaran Tercatat" di halaman Transaksi & Kategori
- G2. Navigasi bulan (panah dan pemilih bulan-tahun), tidak melewati bulan berjalan
- G3. Isi sel berformat k (`Rp. 32k`, `Rp. 1.200k`), warna bertingkat
- G4. Klik hari membuka popup: total harian, daftar transaksi, Edit, Hapus, lihat struk, Tambah pengeluaran
- G5. Bulan yang sudah lewat menampilkan skor bulan itu (snapshot) di pojok kanan atas
- G6. Ringkasan bulan dan pencarian transaksi lintas bulan

### H. Dashboard dan laporan
- H1. Kartu skor baru di dashboard user (kontribusi, penyebab penurunan, keyakinan, skor bulan lalu, rekomendasi)
- H2. Komposisi pengeluaran 30 hari per tingkat
- H3. Dashboard admin dan audit pengguna memakai skor baru
- H4. Laporan PDF buku besar tetap berjalan

### I. Manajemen peran admin
- I1. Super admin default dibuat lewat seed/SQL, bukan registrasi
- I2. Super admin mengangkat user menjadi admin dari Audit Pengguna (cek hak di server, konfirmasi di UI, tercatat di log)
- I3. Lencana peran (Super Admin / Admin / User) di Audit Pengguna
- I4. Hak super admin dan admin biasa sama, kecuali hak mengangkat user

### J. Tampilan responsif (360 sampai 1280 px)
- J1. Menu bawah, tombol catat pengeluaran mengambang, tabel menggulir di kontainernya
- J2. Target sentuh minimal 44 x 44 px
- J3. Grafik, kalender, dan modal adaptif (popup kalender menjadi panel dari bawah di ponsel)

### K. Keamanan dan perbaikan teknis
- K1. Registrasi publik hanya menghasilkan user
- K2. Escape semua data pengguna di tampilan
- K3. Perbaikan bug kecil (ID ganda, URL hardcode, font, kelas Tailwind tidak valid, kode mati)
- K4. Ekspor SQL admin dan hapus akun mencakup tabel baru

### L. Pengujian dan dokumentasi
- L1. PHPUnit dengan basis data uji terpisah (minimal 40 skenario; daftar acuan di Bagian 12)
- L2. Coverage minimal 80% line pada `lib/`
- L3. Dokumentasi CRUD, source code, hasil uji, tutorial

### M. Opsional (hanya jika semua di atas selesai)
- M1. Ekspor data milik user (PDF/JSON, bukan Excel)
- M2. Pengingat tagihan sebagai jenis notifikasi kelima
- M3. Pencatatan pemasukan

### N. Possibility (ide pengembangan lanjutan, **TIDAK dikerjakan** kecuali diminta pemilik proyek)

**Possibility 1: Tantangan Hemat (Budget Challenges), versi ringan**

- Satu jenis tantangan awal: **"Minggu Tanpa Pengeluaran Tersier"**. Berhasil bila selama 7 hari berurutan tidak ada transaksi pada anggaran bertingkat Tersier. Sesuai Bagian 4.13, anggaran tanpa tingkat dan transaksi "Bebas" dihitung Tersier.
- Seluruhnya dihitung dari data yang sudah ada (tingkat anggaran dan transaksi). Tidak ada deteksi berbasis kata kunci pada keterangan transaksi (mis. "boba"), karena tidak andal.
- Data: satu tabel kecil `tb_tantangan` (`user_id`, `jenis`, `tanggal_mulai`, `tanggal_selesai`, `status` aktif/berhasil/gagal/dibatalkan, `dibuat_pada`). Status akhir dibekukan saat tantangan selesai.
- Evaluasi dilakukan saat pengguna membuka aplikasi (tanpa cron).
- Progres harian ditampilkan sebagai penanda pada sel kalender pengeluaran (hari lulus atau gagal) dan satu kartu ringkas di Dashboard.
- Batasan yang harus dijelaskan di UI: yang dihitung hanya transaksi yang dicatat; hari lupa mencatat tidak dapat dibedakan dari hari tanpa pengeluaran.
- Lencana turunan yang aman (opsional): "3 bulan berturut-turut Sehat", dihitung dari snapshot skor bulanan yang sudah beku. Streak harian sengaja tidak dimasukkan.
- Skenario uji yang akan dibutuhkan: tantangan berhasil, gagal oleh transaksi Tersier, gagal oleh transaksi tanpa anggaran/tingkat, hari belum selesai, revisi transaksi setelah tantangan selesai tidak mengubah status, isolasi antar user.

---

## 4. SPESIFIKASI RUMUS SKOR (final)

Semua angka di bawah adalah nilai awal di `ScoringConfig::defaults()` (Bagian 4.14).

### 4.1 Konvensi

- Periode = bulan kalender. `d` = hari berjalan (1..D), `D` = jumlah hari dalam bulan, `f = d / D`.
- Untuk bulan yang sudah lewat (snapshot), acuan `asOf` = hari terakhir bulan itu, sehingga `d = D`.
- `clamp(x, a, b)` membatasi x pada rentang a..b.
- Indikator yang tidak punya data bernilai `null` ("tidak tersedia") dan dikeluarkan dari penggabungan.

### 4.2 Bahan data (per user, per `asOf`)

| Data | Sumber |
|---|---|
| `books[]` | per buku: `saldo` (saldo saat itu), `sisa_limit` = Σ `max(0, limit_efektif - terpakai)` dari anggaran buku itu pada periode berjalan |
| `saldo_awal_bulan` | buku dibuat sebelum tanggal 1: `saldo + pengeluaran buku itu di bulan ini`. Buku dibuat bulan ini: `saldo_awal` |
| `pengeluaran_30h` | total transaksi 30 hari terakhir (termasuk hari acuan) |
| `budgets[]` | per anggaran: `limit_efektif`, `terpakai` (bulan berjalan), `bobot` tingkat |
| `komposisi[]` | per tingkat: `spent` 30 hari, `batas_porsi` |
| `hari_tercatat_30h`, `jumlah_trx_30h` | untuk tingkat keyakinan |
| `skor_bulan_lalu` | dari snapshot bulan sebelumnya (boleh null) |

Saldo saat `asOf` di masa lalu = `saldo_saat_ini + Σ transaksi yang tanggalnya setelah asOf` (untuk buku yang sudah ada pada asOf).

### 4.3 Indikator 1: Ketahanan dan Kecukupan Saldo (bobot 0,35)

```
saldo   = Σ saldo semua buku
R = clamp(saldo / saldo_awal_bulan, 0, 1)                   ; jika saldo_awal_bulan <= 0 maka R = 0
harian = pengeluaran_30h / 30
Q = harian > 0 ? clamp((saldo / harian) / 60, 0, 1)          ; 60 hari = aman penuh
              : (saldo > 0 ? 1 : 0)
K = Σ_buku min(max(0, saldo_buku), sisa_limit_buku) / Σ_buku sisa_limit_buku
    ; jika Σ sisa_limit = 0 maka K = null (tidak tersedia)

S1 = 100 * (0,35*R + 0,35*Q + 0,30*K)
     ; jika K = null: bobot R dan Q dinormalkan (masing-masing 0,5)
```
- `R` dan `Q` mengukur sisa dan daya tahan saldo; `K` mengukur apakah saldo masih cukup menutup **sisa rencana anggaran** bulan ini.
- Tanpa buku tabungan: `S1 = null`.

### 4.4 Indikator 2: Kepatuhan Anggaran berbasis laju dan bobot tingkat (bobot 0,40)

Fungsi nilai pemakaian, dengan `u = pemakaian / limit`:

| `u` | nilai |
|---|---|
| <= 0,8 | 1 |
| 0,8 sampai 1,0 | turun linear 1 menjadi 0,7 |
| 1,0 sampai 1,5 | turun linear 0,7 menjadi 0 |
| > 1,5 | 0 |

Nilai per anggaran (`c`) menggabungkan pemakaian aktual dan proyeksi akhir bulan:

```
c_pakai   = nilai(terpakai / limit_efektif)
proyeksi  = terpakai / d * D
c_proy    = nilai(proyeksi / limit_efektif)
w_laju    = (d >= 5) ? 0,5 * f : 0                      ; makin dekat akhir bulan makin besar, lalu proyeksi menyatu dengan aktual
c         = (1 - w_laju) * c_pakai + w_laju * c_proy
```

Bobot tingkat: urutkan tingkat milik user menurut `(urutan, id)`; dengan `n` tingkat, tingkat ke-`i` (mulai 0) berbobot `n - i`. Tiga tingkat bawaan: Primer 3, Sekunder 2, Tersier 1. Tingkat kustom otomatis ikut.

```
S2 = 100 * Σ(bobot * c) / Σ(bobot)
```
- Anggaran tanpa tingkat memakai tingkat Tersier (Bagian 4.13).
- Anggaran dengan `limit_efektif <= 0` diabaikan. Tanpa anggaran: `S2 = null`.

### 4.5 Indikator 3: Komposisi Pengeluaran 30 hari (bobot 0,25)

```
p_t        = spent_t / total_spent
kelebihan  = Σ max(0, p_t - batas_porsi_t/100)          ; tingkat dengan batas NULL dilewati
S3         = 100 * (1 - min(1, kelebihan / 0,5))
```
- Pengeluaran 30 hari dikelompokkan menurut tingkat anggaran transaksinya.
- Transaksi tanpa anggaran ("Bebas") dan transaksi pada anggaran tanpa tingkat dihitung sebagai tingkat fallback (Tersier).
- Tanpa pengeluaran 30 hari: `S3 = null`.

### 4.6 Penggabungan, pelicinan, batas pengaman, status

```
Σw       = jumlah bobot indikator yang tersedia
bobot_n  = bobot / Σw                                   ; dinormalkan
skor_dasar = Σ(bobot_n * S_i)

Pelicinan awal bulan:
  jika skor_bulan_lalu != null dan d < 10:
     a = d / 10
     skor = a * skor_dasar + (1 - a) * skor_bulan_lalu
  selain itu skor = skor_dasar

Batas pengaman:
  jika punya buku dan saldo <= 0: skor = min(skor, 39)

Skor akhir = round(skor), dibatasi 0..100
```
Semua indikator `null`: skor `null`, status "Belum ada data".

| Skor | Status |
|---|---|
| >= 70 | Sehat |
| 40 sampai 69 | Waspada |
| < 40 | Kritis |

Respons harus memuat `skor_dasar`, penanda `dihaluskan` (true bila pelicinan aktif), dan penanda `guardrail` (true bila batas pengaman aktif).

### 4.7 Tingkat keyakinan data (hanya label, tidak mengubah angka)

| Tingkat | Syarat (30 hari terakhir) |
|---|---|
| Rendah | `hari_tercatat < 3` atau `jumlah_trx < 5` |
| Tinggi | `hari_tercatat >= 10` dan `jumlah_trx >= 20` |
| Sedang | selain keduanya |

### 4.8 Skor yang dapat dijelaskan

1. **Kontribusi poin** tiap indikator = `bobot_n * S_i` (jumlah semua kontribusi = `skor_dasar`).
2. **Skor per anggaran** = `c * 100`, beserta `u`, `proyeksi`, tingkat, dan bobot.
3. **Skor per tingkat** (komposisi): porsi, batas, kelebihan.
4. **Poin hilang** (penyebab penurunan):
   - Saldo: `bobot_n_saldo * (100 - S1)`; petunjuk penyebab = komponen terendah di antara `K`, `Q`, `R` (jika sama, urutan prioritas K, Q, R)
   - Per anggaran: `bobot_n_anggaran * (bobot_b / Σbobot) * (1 - c_b) * 100`
   - Per tingkat (komposisi): `bobot_n_komposisi * 100 * (kelebihan_t / Σkelebihan) * min(1, Σkelebihan / 0,5)`
5. **Rekomendasi:** ambil maksimal 3 sumber dengan poin hilang >= 1 (terbesar dahulu), lalu isi templat:
   - Anggaran, `u >= 1`: "Anggaran {nama} sudah melewati limit bulan ini."
   - Anggaran, lainnya: "Anggaran {nama} ({tingkat}) terpakai {u}%, perkiraan akhir bulan {proyeksi}% dari limit."
   - Komposisi: "Pengeluaran {tingkat} sudah {p}% dari total 30 hari, melebihi batas {b}%."
   - Saldo (petunjuk Q): "Saldo diperkirakan bertahan sekitar {n} hari dengan laju pengeluaran saat ini."
   - Saldo (petunjuk K): "Saldo baru menutup {k}% dari sisa anggaran bulan ini."
   - Saldo (petunjuk R): "Saldo tinggal {r}% dari saldo awal bulan."
   - Tidak ada sumber >= 1 poin: "Kondisi keuangan Anda terkendali. Pertahankan kebiasaan ini."
   - Jika `guardrail` aktif: tambahkan di awal "Saldo Anda sudah habis."

### 4.9 Contoh baku (WAJIB jadi test)

Tanggal acuan 15 September 2026 (`D = 30`, `d = 15`, `f = 0,5`). Satu buku tabungan, saldo sekarang Rp3.200.000. Pengeluaran bulan ini Rp1.600.000 (Rp1.480.000 di anggaran, Rp120.000 "Bebas"), sehingga `saldo_awal_bulan` = Rp4.800.000. Pengeluaran 30 hari Rp2.400.000. Tidak ada pelicinan (d >= 10) dan tidak ada batas pengaman.

Tingkat: Primer (urutan 1, tanpa batas), Sekunder (urutan 2, batas 30%), Tersier (urutan 3, batas 20%).

| Anggaran | Tingkat | Bobot | Limit | Terpakai | u | Proyeksi/limit | c_pakai | c_proy | c |
|---|---|---|---|---|---|---|---|---|---|
| Makan | Primer | 3 | 1.000.000 | 600.000 | 0,60 | 1,20 | 1 | 0,42 | 0,855 |
| Transport | Primer | 3 | 500.000 | 250.000 | 0,50 | 1,00 | 1 | 0,70 | 0,925 |
| Jajan | Sekunder | 2 | 400.000 | 300.000 | 0,75 | 1,50 | 1 | 0 | 0,750 |
| Hiburan | Tersier | 1 | 300.000 | 330.000 | 1,10 | 2,20 | 0,56 | 0 | 0,420 |

(`w_laju = 0,5 * 0,5 = 0,25`.)

Pengeluaran 30 hari per tingkat: Primer 1.200.000 (50%), Sekunder 600.000 (25%), Tersier 600.000 (25%).

| Langkah | Hasil |
|---|---|
| R = 3,2 jt / 4,8 jt | 0,6667 |
| Runway = 3,2 jt / 80.000 per hari = 40 hari; Q | 0,6667 |
| Sisa limit: 400.000 + 250.000 + 100.000 + 0 = 750.000; K | 1 |
| **S1** = 100 * (0,35*0,6667 + 0,35*0,6667 + 0,30*1) | **76,7** |
| Σ(bobot*c) = 2,565 + 2,775 + 1,5 + 0,42 = 7,26; **S2** = 100 * 7,26 / 9 | **80,7** |
| Kelebihan Tersier = 0,25 - 0,20 = 0,05; **S3** = 100 * (1 - 0,05/0,5) | **90,0** |
| skor_dasar = 0,35*76,7 + 0,40*80,7 + 0,25*90 | 81,6 |
| **Skor akhir** | **82 (Sehat)** |

Kontribusi poin: saldo 26,8; anggaran 32,3; komposisi 22,5.

Poin hilang (total 18,4): Ketahanan saldo 8,2 (petunjuk: Q, runway 40 hari); anggaran Hiburan 2,6; komposisi Tersier 2,5; anggaran Jajan 2,2; anggaran Makan 1,9; anggaran Transport 1,0.
Tiga penyebab teratas: **Saldo 8,2, Hiburan 2,6, Komposisi Tersier 2,5**.

Keyakinan data contoh (18 hari tercatat, 40 transaksi): Tinggi.

Contoh pelicinan: `d = 5`, `skor_dasar = 60`, `skor_bulan_lalu = 80` menghasilkan `a = 0,5` dan skor 70.

### 4.10 Skor bulanan beku (snapshot)

- Tabel `tb_skor_bulanan` (Bagian 5): satu baris per (user, periode), **tidak pernah di-UPDATE**; hanya `INSERT IGNORE`.
- Dibuat saat bulan berakhir oleh `SkorBulananService::ensureSnapshots($uid, $today)`, yang dipanggil dari `BudgetPeriodService::ensureForUser` (login dan transaksi). Bulan yang terlewat dibuat berurutan sekaligus.
- Dihitung dengan `FinancialHealthService::forUser($uid, asOf = hari terakhir bulan itu)`, memakai baris periode bulan itu. Menyimpan: skor, status, keyakinan, dan rincian (indikator, kontribusi, penyebab penurunan) sebagai teks JSON.
- Mulai dari `max(FITUR_SKOR_BULANAN_MULAI, bulan buku tabungan tertua user)`. Bulan sebelum fitur berjalan tidak punya snapshot dan ditampilkan "Skor tidak tersedia".
- Bulan tanpa data menyimpan `skor = NULL`, status "Belum ada data".
- Revisi transaksi pada bulan yang sudah lewat **tidak mengubah** snapshot.

### 4.11 Rollover (reset bulanan)

```
sisa(m-1)        = max(0, limit_efektif(m-1) - terpakai(m-1))
bawa(m)          = min(sisa(m-1), 0,5 * limit_dasar)
limit_efektif(m) = limit_dasar + bawa(m)
```
- Bulan pertama anggaran dibuat: `bawa = 0`, limit penuh tanpa prorata.
- Pemakaian berlebih tidak dibawa.
- Limit dasar untuk bulan yang di-backfill memakai `tb_anggaran.batas_limit` saat ini.
- Edit limit di tengah bulan hanya mengubah baris bulan berjalan: `limit_dasar` baru, `limit_efektif = limit_dasar + bawa_sisa`.
- Validasi "limit tidak boleh melebihi saldo buku" berlaku pada **limit dasar**.
- **Baris periode bulan yang sudah lewat beku.** Merevisi transaksi bulan lalu tidak menghitung ulang limit atau sisa bulan berjalan (saldo buku tetap dikoreksi langsung).

### 4.12 Status laju dan aturan notifikasi

```
proyeksi   = terpakai / d * D
Normal     : d < 5, atau proyeksi < limit
Waspada    : proyeksi >= limit
Kritis     : proyeksi >= 1,2 * limit
Terlampaui : terpakai >= limit        (ditangani notifikasi 100%)
```

| Jenis | Kondisi | Catatan |
|---|---|---|
| `BUDGET_80` | `u >= 0,8` dan `u < 1` | satu kali per (anggaran, periode) |
| `BUDGET_100` | `u >= 1` | satu kali per (anggaran, periode) |
| `BUDGET_WASPADA` | `u < 0,8` dan laju Waspada | satu kali per (anggaran, periode) |
| `BUDGET_KRITIS` | `u < 0,8` dan laju Kritis | satu kali per (anggaran, periode) |

- Lompat dari <80% langsung >=100% hanya membuat `BUDGET_100`.
- Anti-duplikat dijamin `UNIQUE (anggaran_id, jenis, periode)` dengan `INSERT IGNORE`; notifikasi dianggap "dibuat" hanya bila `rowCount() == 1`.
- Mengubah atau menghapus transaksi **tidak** menghapus notifikasi yang sudah ada.
- **Hanya periode = bulan berjalan yang dievaluasi.** Transaksi bertanggal bulan lampau tidak memicu notifikasi.
- Evaluasi dipanggil: setelah transaksi dibuat/diubah (setelah commit), dan saat login.

### 4.13 Tingkat fallback (sementara)

- `tb_anggaran.tingkat_id` boleh `NULL`. Anggaran yang `tingkat_id`-nya `NULL`, dan transaksi tanpa anggaran, **dihitung sebagai tingkat Tersier milik user** (tingkat bawaan bernama `ScoringConfig['tingkat_fallback']`).
- Penentuan dilakukan saat dibaca (`COALESCE`), bukan dengan mengisi data, sehingga fallback bisa diganti nanti tanpa migrasi data dan pilihan eksplisit user tetap terbedakan.
- User dapat memilih atau mengganti tingkat anggaran kapan saja. Perubahan mempengaruhi skor bulan berjalan dan komposisi 30 hari, tidak mempengaruhi snapshot.
- UI menandai anggaran tanpa tingkat sebagai "Tersier (otomatis)".

### 4.14 Parameter (`ScoringConfig::defaults()`)

| Kunci | Nilai awal |
|---|---|
| `w_saldo / w_anggaran / w_komposisi` | 0,35 / 0,40 / 0,25 |
| `s1_w_r / s1_w_q / s1_w_k` | 0,35 / 0,35 / 0,30 |
| `runway_penuh_hari` | 60 |
| `aman_hingga / nilai_di_limit / nol_di` | 0,8 / 0,7 / 1,5 |
| `laju_bobot_maks / hari_min_proyeksi` | 0,5 / 5 |
| `toleransi_komposisi` | 0,5 |
| `batas_sehat / batas_waspada` | 70 / 40 |
| `hari_pelicinan` | 10 (0 = nonaktif) |
| `skor_maks_saldo_habis` | 39 |
| `yakin_rendah_hari / yakin_rendah_trx` | 3 / 5 |
| `yakin_tinggi_hari / yakin_tinggi_trx` | 10 / 20 |
| `cap_rollover` | 0,5 |
| `batas_kritis_laju` | 1,2 |
| `tingkat_fallback` | `Tersier` |
| Batas porsi bawaan | Primer: tanpa batas, Sekunder: 30%, Tersier: 20% |

Konfigurasi yang bobotnya tidak berjumlah 1 tetap valid karena bobot dinormalkan.

---

## 5. DATABASE

### 5.1 Migrasi `database/migrations/002_pengembangan_v2.sql`

> **VERIFIKASI dulu:** nama tabel (`tb_user`, `tb_buku_tabungan`, `tb_anggaran`, `tb_transaksi`), nama primary key (`id`), dan engine (harus InnoDB). Sesuaikan jika berbeda.

```sql
-- 1) Tingkat anggaran (per user; baris bawaan ditandai is_default)
CREATE TABLE IF NOT EXISTS tb_tingkat_anggaran (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  user_id      INT NOT NULL,
  nama_tingkat VARCHAR(50) NOT NULL,
  urutan       TINYINT UNSIGNED NOT NULL,
  batas_porsi  DECIMAL(5,2) NULL,              -- persen maks. dari pengeluaran 30 hari; NULL = tanpa batas
  is_default   TINYINT(1) NOT NULL DEFAULT 0,
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_nama (user_id, nama_tingkat),
  CONSTRAINT fk_tingkat_user FOREIGN KEY (user_id) REFERENCES tb_user(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 2) Seed tingkat bawaan untuk semua user yang sudah ada
INSERT IGNORE INTO tb_tingkat_anggaran (user_id, nama_tingkat, urutan, batas_porsi, is_default)
SELECT u.id, d.nama, d.urutan, d.batas, 1
FROM tb_user u
CROSS JOIN (
  SELECT 'Primer' AS nama, 1 AS urutan, NULL AS batas
  UNION ALL SELECT 'Sekunder', 2, 30.00
  UNION ALL SELECT 'Tersier', 3, 20.00
) d;

-- 3) Kolom tingkat di anggaran. SENGAJA NULL dan TANPA pengisian otomatis:
--    NULL dibaca sebagai tingkat fallback (Tersier) saat perhitungan.
ALTER TABLE tb_anggaran
  ADD COLUMN tingkat_id INT NULL AFTER batas_limit,
  ADD CONSTRAINT fk_anggaran_tingkat FOREIGN KEY (tingkat_id) REFERENCES tb_tingkat_anggaran(id) ON DELETE RESTRICT;

-- 4) Periode anggaran (limit per bulan, rollover)
CREATE TABLE IF NOT EXISTS tb_periode_anggaran (
  id            INT AUTO_INCREMENT PRIMARY KEY,
  anggaran_id   INT NOT NULL,
  periode       CHAR(7) NOT NULL,               -- 'YYYY-MM'
  limit_dasar   DECIMAL(15,2) NOT NULL,
  bawa_sisa     DECIMAL(15,2) NOT NULL DEFAULT 0,
  limit_efektif DECIMAL(15,2) NOT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_anggaran_periode (anggaran_id, periode),
  CONSTRAINT fk_periode_anggaran FOREIGN KEY (anggaran_id) REFERENCES tb_anggaran(id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO tb_periode_anggaran (anggaran_id, periode, limit_dasar, bawa_sisa, limit_efektif)
SELECT id, DATE_FORMAT(CURDATE(), '%Y-%m'), batas_limit, 0, batas_limit FROM tb_anggaran;

-- 5) Notifikasi
CREATE TABLE IF NOT EXISTS tb_notifikasi (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  anggaran_id INT NOT NULL,
  jenis       ENUM('BUDGET_80','BUDGET_100','BUDGET_WASPADA','BUDGET_KRITIS') NOT NULL,
  periode     CHAR(7) NOT NULL,
  judul       VARCHAR(120) NOT NULL,
  pesan       VARCHAR(500) NOT NULL,
  is_read     TINYINT(1) NOT NULL DEFAULT 0,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_notif (anggaran_id, jenis, periode),
  KEY idx_user_read (user_id, is_read, created_at),
  CONSTRAINT fk_notif_user     FOREIGN KEY (user_id)     REFERENCES tb_user(id)     ON DELETE CASCADE,
  CONSTRAINT fk_notif_anggaran FOREIGN KEY (anggaran_id) REFERENCES tb_anggaran(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 6) Snapshot skor bulanan (beku: hanya INSERT, tidak pernah UPDATE)
CREATE TABLE IF NOT EXISTS tb_skor_bulanan (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  user_id     INT NOT NULL,
  periode     CHAR(7) NOT NULL,                 -- 'YYYY-MM'
  skor        TINYINT UNSIGNED NULL,            -- NULL = tidak ada data
  status      VARCHAR(20) NOT NULL,
  keyakinan   VARCHAR(10) NULL,
  rincian     TEXT NULL,                        -- JSON: indikator, kontribusi, penyebab penurunan
  dibuat_pada TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_user_periode (user_id, periode),
  CONSTRAINT fk_skor_user FOREIGN KEY (user_id) REFERENCES tb_user(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- 7) Super admin
ALTER TABLE tb_user ADD COLUMN is_super_admin TINYINT(1) NOT NULL DEFAULT 0;
-- Tetapkan super admin default (ganti email, jalankan manual, JANGAN lewat registrasi):
-- UPDATE tb_user SET role = 'admin', is_super_admin = 1 WHERE email = 'ISI_EMAIL_SUPER_ADMIN';
```

### 5.2 Catatan penting database

- **Konfigurasi `FITUR_SKOR_BULANAN_MULAI`** di `lib/config.php`: isi dengan bulan migrasi dijalankan (`'YYYY-MM'`). Bulan sebelumnya tidak punya snapshot.
- **Hapus akun:** `ON DELETE RESTRICT` pada `tb_anggaran.tingkat_id` bisa bentrok dengan urutan cascade saat user dihapus. Setelah migrasi, **uji `delete_account`**. Jika error, hapus eksplisit di `auth.php` dalam satu transaksi dengan urutan: notifikasi, skor bulanan, periode, transaksi, anggaran, buku tabungan, kategori, tingkat, log, user.
- **Super admin terakhir:** hapus akun ditolak bila akun itu adalah satu-satunya super admin.
- Kolom `prioritas` (Kebutuhan/Keinginan) di `tb_transaksi` **dipertahankan hanya sebagai label tampilan**; tidak dipakai dalam skor.
- Tingkat bawaan per user dibuat juga saat registrasi (`TingkatService::seedDefaults($userId)`) dan secara lazy (`ensureDefaults`) saat endpoint terkait dibaca.
- Perbarui `database/schema.sql` agar sama dengan hasil migrasi.

---

## 6. BACKEND (`lib/`)

### 6.1 `lib/ScoringConfig.php`

```php
<?php
declare(strict_types=1);

final class ScoringConfig
{
    /** @return array<string,int|float|string> semua parameter rumus (Bagian 4.14) */
    public static function defaults(): array
    {
        return [
            'w_saldo' => 0.35, 'w_anggaran' => 0.40, 'w_komposisi' => 0.25,
            's1_w_r' => 0.35, 's1_w_q' => 0.35, 's1_w_k' => 0.30,
            'runway_penuh_hari' => 60,
            'aman_hingga' => 0.8, 'nilai_di_limit' => 0.7, 'nol_di' => 1.5,
            'laju_bobot_maks' => 0.5, 'hari_min_proyeksi' => 5,
            'toleransi_komposisi' => 0.5,
            'batas_sehat' => 70, 'batas_waspada' => 40,
            'hari_pelicinan' => 10,
            'skor_maks_saldo_habis' => 39,
            'yakin_rendah_hari' => 3, 'yakin_rendah_trx' => 5,
            'yakin_tinggi_hari' => 10, 'yakin_tinggi_trx' => 20,
            'cap_rollover' => 0.5, 'batas_kritis_laju' => 1.2,
            'tingkat_fallback' => 'Tersier',
        ];
    }
}
```

### 6.2 `lib/FinancialHealth.php` (murni, tanpa DB/session/waktu sistem)

Kerangka acuan. Agent boleh merapikan, tetapi hasil numerik harus cocok dengan contoh baku 4.9.

```php
<?php
declare(strict_types=1);

/** Perhitungan skor kesehatan finansial. Murni: tanpa DB, session, atau waktu sistem. */
final class FinancialHealth
{
    /** Nilai pemakaian satu anggaran (0..1) terhadap limit. */
    public static function budgetScore(float $used, float $limit, array $cfg): float
    {
        if ($limit <= 0) return 0.0;
        $u = max(0.0, $used) / $limit;
        $a = $cfg['aman_hingga']; $v = $cfg['nilai_di_limit']; $z = $cfg['nol_di'];
        if ($u <= $a) return 1.0;
        if ($u <= 1.0) return 1.0 - (($u - $a) / (1.0 - $a)) * (1.0 - $v);
        if ($u <= $z)  return $v - (($u - 1.0) / ($z - 1.0)) * $v;
        return 0.0;
    }

    /**
     * Nilai satu anggaran dengan komponen laju.
     * @return array{c:float,c_pakai:float,c_proyeksi:?float,w_laju:float,proyeksi:?float}
     */
    public static function budgetScorePace(float $used, float $limit, int $day, int $daysInMonth, array $cfg): array
    {
        $cPakai = self::budgetScore($used, $limit, $cfg);
        $day = max(1, min($day, $daysInMonth));
        if ($day < $cfg['hari_min_proyeksi'] || $limit <= 0) {
            return ['c' => $cPakai, 'c_pakai' => $cPakai, 'c_proyeksi' => null, 'w_laju' => 0.0, 'proyeksi' => null];
        }
        $proyeksi = $used / $day * $daysInMonth;
        $cProy = self::budgetScore($proyeksi, $limit, $cfg);
        $w = $cfg['laju_bobot_maks'] * ($day / $daysInMonth);
        return ['c' => (1 - $w) * $cPakai + $w * $cProy, 'c_pakai' => $cPakai,
                'c_proyeksi' => $cProy, 'w_laju' => $w, 'proyeksi' => $proyeksi];
    }

    /**
     * Bobot tingkat: urut (urutan, id); n tingkat maka bobot n..1.
     * @param array<int,array{id:int,urutan:int}> $tiers
     * @return array<int,int> tier_id => bobot
     */
    public static function tierWeights(array $tiers): array
    {
        usort($tiers, fn($a, $b) => [$a['urutan'], $a['id']] <=> [$b['urutan'], $b['id']]);
        $n = count($tiers); $w = [];
        foreach ($tiers as $i => $t) { $w[$t['id']] = $n - $i; }
        return $w;
    }

    /**
     * Indikator 1.
     * @param array<int,array{saldo:float,sisa_limit:float}> $books
     * @return array{score:?float,r:?float,q:?float,k:?float}
     */
    public static function saldoIndicator(array $books, float $saldoAwalBulan, float $pengeluaran30h, array $cfg): array
    {
        if (count($books) === 0) return ['score' => null, 'r' => null, 'q' => null, 'k' => null];
        $saldo = 0.0; $sisa = 0.0; $tertutup = 0.0;
        foreach ($books as $b) {
            $saldo += $b['saldo'];
            $sisa += $b['sisa_limit'];
            $tertutup += min(max(0.0, $b['saldo']), $b['sisa_limit']);
        }
        $r = $saldoAwalBulan > 0 ? min(1.0, max(0.0, $saldo / $saldoAwalBulan)) : 0.0;
        $harian = $pengeluaran30h / 30;
        $q = $harian > 0
            ? min(1.0, max(0.0, ($saldo / $harian) / $cfg['runway_penuh_hari']))
            : ($saldo > 0 ? 1.0 : 0.0);
        $k = $sisa > 0 ? $tertutup / $sisa : null;
        if ($k === null) {
            $wr = $cfg['s1_w_r'] / ($cfg['s1_w_r'] + $cfg['s1_w_q']);
            $score = 100 * ($wr * $r + (1 - $wr) * $q);
        } else {
            $score = 100 * ($cfg['s1_w_r'] * $r + $cfg['s1_w_q'] * $q + $cfg['s1_w_k'] * $k);
        }
        return ['score' => $score, 'r' => $r, 'q' => $q, 'k' => $k];
    }

    /**
     * Indikator 2.
     * @param array<int,array{id:int,nama:string,tingkat:string,limit_efektif:float,terpakai:float,bobot:int}> $budgets
     * @return array{score:?float,detail:array}
     */
    public static function anggaranIndicator(array $budgets, int $day, int $daysInMonth, array $cfg): array
    {
        $sumW = 0; $sum = 0.0; $detail = [];
        foreach ($budgets as $b) {
            if ($b['limit_efektif'] <= 0) continue;
            $p = self::budgetScorePace($b['terpakai'], $b['limit_efektif'], $day, $daysInMonth, $cfg);
            $sumW += $b['bobot']; $sum += $b['bobot'] * $p['c'];
            $detail[] = $b + $p + ['u' => $b['terpakai'] / $b['limit_efektif']];
        }
        return ['score' => $sumW > 0 ? 100 * $sum / $sumW : null, 'detail' => $detail];
    }

    /**
     * Indikator 3.
     * @param array<int,array{tingkat:string,spent:float,batas_porsi:?float}> $tiers
     * @return array{score:?float,detail:array}
     */
    public static function komposisiIndicator(array $tiers, array $cfg): array
    {
        $total = 0.0;
        foreach ($tiers as $t) { $total += $t['spent']; }
        if ($total <= 0) return ['score' => null, 'detail' => []];
        $excess = 0.0; $detail = [];
        foreach ($tiers as $t) {
            $p = $t['spent'] / $total;
            $k = $t['batas_porsi'] === null ? 0.0 : max(0.0, $p - $t['batas_porsi'] / 100);
            $excess += $k;
            $detail[] = $t + ['porsi' => $p, 'kelebihan' => $k];
        }
        return ['score' => 100 * (1 - min(1.0, $excess / $cfg['toleransi_komposisi'])), 'detail' => $detail];
    }

    public static function status(?int $score, array $cfg): string
    {
        if ($score === null) return 'Belum ada data';
        if ($score >= $cfg['batas_sehat']) return 'Sehat';
        if ($score >= $cfg['batas_waspada']) return 'Waspada';
        return 'Kritis';
    }

    public static function confidence(int $hariTercatat, int $jumlahTrx, array $cfg): string
    {
        if ($hariTercatat < $cfg['yakin_rendah_hari'] || $jumlahTrx < $cfg['yakin_rendah_trx']) return 'Rendah';
        if ($hariTercatat >= $cfg['yakin_tinggi_hari'] && $jumlahTrx >= $cfg['yakin_tinggi_trx']) return 'Tinggi';
        return 'Sedang';
    }

    /**
     * @param array{books:array,saldo_awal_bulan:float,pengeluaran_30h:float,budgets:array,komposisi:array,
     *              day:int,days_in_month:int,skor_bulan_lalu:?int,hari_tercatat_30h:int,jumlah_trx_30h:int} $in
     * @return array{score:?int,status:string,skor_dasar:?float,dihaluskan:bool,guardrail:bool,keyakinan:string,
     *               indicators:array,detail:array,penyebab_turun:array}
     */
    public static function calculate(array $in, ?array $cfg = null): array
    {
        $cfg = $cfg ?? ScoringConfig::defaults();
        $s1 = self::saldoIndicator($in['books'], $in['saldo_awal_bulan'], $in['pengeluaran_30h'], $cfg);
        $s2 = self::anggaranIndicator($in['budgets'], $in['day'], $in['days_in_month'], $cfg);
        $s3 = self::komposisiIndicator($in['komposisi'], $cfg);

        $parts = ['saldo' => [$s1['score'], $cfg['w_saldo']],
                  'anggaran' => [$s2['score'], $cfg['w_anggaran']],
                  'komposisi' => [$s3['score'], $cfg['w_komposisi']]];
        $sumW = 0.0;
        foreach ($parts as [$s, $w]) { if ($s !== null) $sumW += $w; }

        $ind = []; $dasar = null;
        foreach ($parts as $k => [$s, $w]) {
            $wn = ($s !== null && $sumW > 0) ? $w / $sumW : 0.0;
            $ind[$k] = ['score' => $s === null ? null : round($s, 1), 'weight' => $w, 'weight_norm' => round($wn, 4),
                        'kontribusi' => $s === null ? null : round($wn * $s, 1), 'available' => $s !== null];
            if ($s !== null) $dasar = ($dasar ?? 0.0) + $wn * $s;
        }

        $skor = $dasar; $dihaluskan = false; $guardrail = false;
        if ($skor !== null && $in['skor_bulan_lalu'] !== null && $cfg['hari_pelicinan'] > 0) {
            $a = min(1.0, $in['day'] / $cfg['hari_pelicinan']);
            if ($a < 1.0) { $skor = $a * $skor + (1 - $a) * $in['skor_bulan_lalu']; $dihaluskan = true; }
        }
        $saldoTotal = array_sum(array_column($in['books'], 'saldo'));
        if ($skor !== null && count($in['books']) > 0 && $saldoTotal <= 0 && $skor > $cfg['skor_maks_saldo_habis']) {
            $skor = (float) $cfg['skor_maks_saldo_habis']; $guardrail = true;
        }
        $final = $skor === null ? null : (int) max(0, min(100, round($skor)));

        return ['score' => $final, 'status' => self::status($final, $cfg),
                'skor_dasar' => $dasar === null ? null : round($dasar, 1),
                'dihaluskan' => $dihaluskan, 'guardrail' => $guardrail,
                'keyakinan' => self::confidence($in['hari_tercatat_30h'], $in['jumlah_trx_30h'], $cfg),
                'indicators' => $ind,
                'detail' => ['saldo' => $s1, 'anggaran' => $s2['detail'], 'komposisi' => $s3['detail']],
                'penyebab_turun' => self::penalties($ind, $s1, $s2['detail'], $s3['detail'], $cfg)];
    }

    /** Poin hilang per sumber (Bagian 4.8), urut terbesar. Implementasikan sesuai rumus 4.8. */
    public static function penalties(array $ind, array $s1, array $budgetDetail, array $komposisiDetail, array $cfg): array
    {
        // TODO agent: kembalikan list {sumber, jenis: saldo|anggaran|komposisi, poin_hilang, petunjuk}
        // diurutkan menurun. Total poin_hilang harus = 100 - skor_dasar (toleransi 0,2).
        return [];
    }
}
```

### 6.3 `lib/BudgetPeriod.php` (murni)

```php
final class BudgetPeriod
{
    /** @return array{bawa_sisa:float,limit_efektif:float} */
    public static function next(float $limitDasar, float $limitEfektifLalu, float $terpakaiLalu, float $cap = 0.5): array;
    public static function periodKey(DateTimeInterface $d): string;                 // 'Y-m'
    /** @return string[] kunci periode berurutan, inklusif */
    public static function monthsBetween(string $fromKey, string $toKey): array;
    public static function projectedSpend(float $used, int $day, int $daysInMonth): float;
    /** @return 'Normal'|'Waspada'|'Kritis'|'Terlampaui' */
    public static function paceStatus(float $used, float $limit, int $day, int $daysInMonth): string;
}
```

### 6.4 `lib/KalenderFormat.php` (murni)

```php
final class KalenderFormat
{
    /** 0 menghasilkan ''; 1..999 menghasilkan '<1k'; selain itu round(n/1000) half up dengan pemisah ribuan titik + 'k'. */
    public static function labelK(float $nominal): string;
    /** 0 jika tanpa pengeluaran; selain itu ceil(total / max * 4) dibatasi 1..4. */
    public static function level(float $total, float $maxHarian): int;
}
```
Contoh `labelK`: 0 ke `''`; 999 ke `<1k`; 1000 ke `1k`; 1499 ke `1k`; 1500 ke `2k`; 32000 ke `32k`; 1200000 ke `1.200k`.

### 6.5 Service (membaca DB)

| Class | Tanggung jawab |
|---|---|
| `FinancialHealthService::forUser(int $uid, ?DateTimeImmutable $asOf = null)` | Bangun input `FinancialHealth::calculate()` dari DB (Bagian 4.2), termasuk `skor_bulan_lalu` dari snapshot. Mengembalikan skor, rincian, `komposisi_tingkat`, `anggaran_detail`, `rekomendasi` (`Recommendations::build`), dan `skor_bulan_lalu` |
| `SkorBulananService::ensureSnapshots(int $uid, DateTimeImmutable $today)` / `get(int $uid, string $periode)` | Bagian 4.10. Hanya `INSERT IGNORE` |
| `BudgetPeriodService::ensureForUser(int $uid, ?DateTimeImmutable $today)` | Buat baris `tb_periode_anggaran` yang belum ada (berurutan sampai bulan ini, memakai `BudgetPeriod::next`), lalu panggil `ensureSnapshots`. Idempotent |
| `BudgetPeriodService::updateLimitDasar(...)` | Ubah `limit_dasar` dan `limit_efektif` periode berjalan saja |
| `NotificationService::evaluateBudget(...)` / `evaluateAll(int $uid)` | Bagian 4.12; hanya periode bulan berjalan; `INSERT IGNORE`; kembalikan daftar notifikasi baru |
| `NotificationService::list/unreadCount/markRead/markAllRead/delete` | Selalu filter `user_id` |
| `TransaksiService::create/update/delete` | Bagian 6.6 |
| `DailyExpenseService::month(int $uid, string $periode)` / `search(int $uid, string $q, int $limit)` | Data kalender dan pencarian (Bagian 7.4) |
| `BukuTabunganService::create/update` | Bagian 6.7 |
| `AnggaranService::create/update/delete` | `tingkat_id` boleh kosong (`NULL`) tetapi jika diisi harus milik user; buat baris periode saat membuat; validasi limit dasar <= saldo buku |
| `TingkatService::list/create/update/delete/seedDefaults/ensureDefaults/fallbackTierId` | Aturan di 7.2 |
| `AdminRoleService::promote(int $actorId, int $targetId)` | Bagian 6.8 |

### 6.6 Transaksi: validasi tanggal dan update atomik

**Validasi pada `create` dan `update` (menggantikan aturan "hanya bulan berjalan"):**
1. `nominal > 0`.
2. Tanggal **tidak boleh di masa depan** (maksimal hari ini).
3. Tanggal **tidak boleh sebelum bulan pembuatan buku** tabungan yang dipilih.
4. Jika `anggaran_id` diisi: anggaran milik user, berada pada buku yang sama, dan **punya periode pada bulan transaksi** (bulan transaksi >= periode pertama anggaran). Jika tidak, tolak dengan pesan "Anggaran belum ada pada bulan transaksi. Pilih 'Bebas'."
5. Buku, kategori, dan anggaran milik user.
6. Saldo buku mencukupi (perilaku yang sudah ada dipertahankan).

Transaksi di bulan mana pun boleh ditambah, diubah, dan dihapus. Perubahan pada bulan yang sudah lewat **tidak** mengubah snapshot skor maupun limit/sisa periode (4.10 dan 4.11).

**`TransaksiService::update` (atomik):**

```
beginTransaction
  1. SELECT transaksi lama + buku, JOIN buku.user_id = :uid, FOR UPDATE   (tidak ketemu: error "Transaksi tidak ditemukan")
  2. Validasi 1..5 di atas
  3. Penyesuaian saldo:
       buku sama   : saldo += nominal_lama - nominal_baru
       buku berbeda: buku_lama += nominal_lama ; buku_baru -= nominal_baru
  4. Jika ada saldo hasil < 0: throw "Saldo tidak mencukupi"
  5. UPDATE tb_transaksi SET ... WHERE id = :id           (ID TETAP)
  6. UPDATE saldo buku terkait
  7. Tulis tb_system_logs
commit
catch (Throwable) { rollBack; kembalikan error }
Setelah commit: jika bulan(tanggal) == bulan berjalan maka NotificationService::evaluateBudget untuk anggaran terkait
```

Perilaku `create` yang ada (validasi saldo, log) dipertahankan. Peringatan `budget_warning` **tidak lagi memicu `alert()`**; digantikan notifikasi.

### 6.7 `BukuTabunganService::update` (atomik)

```
beginTransaction
  1. SELECT buku WHERE id AND user_id = :uid FOR UPDATE
  2. Validasi: nama 1..100 karakter (tidak kosong), saldo_awal >= 0
  3. delta = saldo_awal_baru - saldo_awal_lama
  4. saldo_baru = saldo_saat_ini + delta ; jika < 0: throw "Saldo awal terlalu kecil: pengeluaran tercatat melebihi saldo awal tersebut"
  5. UPDATE nama_buku, saldo_awal, saldo_saat_ini
  6. Log (nama lama ke baru; saldo awal lama ke baru)
commit  (rollBack bila gagal)
```
- Jika ada anggaran di buku itu yang `limit_dasar > saldo_baru`, respons memuat `peringatan` (tidak memblokir).
- Hapus buku tidak termasuk.
- Dampak: skor bulan berjalan ikut berubah; snapshot bulan lalu tidak.

### 6.8 `AdminRoleService::promote`

```
1. Ambil actor dari DB (bukan hanya session): harus role = 'admin' DAN is_super_admin = 1, selain itu tolak
2. Ambil target: harus ada, role = 'user'; tolak jika sudah admin
3. Tolak jika target == actor
4. UPDATE tb_user SET role = 'admin' WHERE id = :target AND role = 'user'
5. Log: "Super admin {nama} mengangkat {nama target} menjadi admin"
```
- Tidak ada operasi menurunkan admin, dan `is_super_admin` tidak bisa diubah lewat API.
- Guard admin pada semua endpoint admin memverifikasi `role` dari DB. Perubahan role berlaku untuk sesi target setelah login ulang.

---

## 7. API

### 7.1 Ringkasan endpoint

| Endpoint | Status | Catatan |
|---|---|---|
| `api/tingkat_anggaran.php?action=list/create/update/delete` | BARU | Bagian 7.2 |
| `api/anggaran.php` | UBAH | Terima `tingkat_id` (opsional); respons ditambah field periode |
| `api/buku_tabungan.php` (GET) | UBAH | `budgets[]` ditambah field periode (7.3); panggil `ensureForUser` |
| `api/buku_tabungan.php?action=update` | BARU | Bagian 6.7 |
| `api/transaksi.php?action=update` | BARU | Bagian 6.6. Ganti alur "hapus lalu buat" di frontend |
| `api/transaksi.php?action=calendar&month=YYYY-MM` | BARU | Bagian 7.4 |
| `api/transaksi.php?action=search&q=` | BARU | Bagian 7.4 |
| `api/transaksi.php?action=receipt&id=` | BARU | Mengembalikan `bukti_pengeluaran` satu transaksi milik user |
| `api/notifikasi.php?action=list/unread_count/mark_read/mark_all_read/delete` | BARU | Selalu filter `user_id` |
| `api/kesehatan_finansial.php?mode=me` | BARU | Bagian 7.5 |
| `api/dashboard.php?mode=admin` | UBAH | `average_health_score` dan `compliance_rate` dari service baru |
| `api/admin.php?action=users/user_summary` | UBAH | Skor dari `FinancialHealthService`; `users` menambah `role`, `is_super_admin`, `health_status` |
| `api/admin.php?action=promote` (POST `{id}`) | BARU | Bagian 6.8 |
| `api/auth.php` | UBAH | Register: paksa `role=user` (abaikan input), `seedDefaults`. Login: set `is_super_admin` di sesi, `ensureForUser`, `evaluateAll` untuk role user. Hapus akun: lihat 5.2 |

### 7.2 Aturan tingkat anggaran

- `create`: nama wajib, unik per user (termasuk terhadap nama bawaan), `urutan` 1..20, `batas_porsi` 0..100 atau kosong (tanpa batas).
- `update`: tingkat bawaan hanya boleh mengubah `batas_porsi`; tingkat kustom boleh mengubah `nama_tingkat`, `urutan`, `batas_porsi`.
- `delete`: ditolak untuk `is_default = 1`; ditolak jika masih dipakai anggaran ("Tingkat masih dipakai oleh N anggaran").
- Semua operasi hanya pada tingkat milik `user_id` sesi.

### 7.3 Payload `budgets[]` (di `buku_tabungan.php` dan `anggaran.php`)

```json
{
  "id": 12, "buku_tabungan_id": 3, "nama_anggaran": "Makan",
  "batas_limit": "1000000.00",
  "tingkat_id": null, "nama_tingkat": "Tersier", "tingkat_otomatis": true,
  "limit_dasar": 1000000, "bawa_sisa": 300000, "limit_efektif": 1300000,
  "terpakai_bulan_ini": 1250000, "persen_terpakai": 96.2,
  "status_laju": "Normal", "periode": "2026-12", "periode_pertama": "2026-10",
  "created_at": "...", "updated_at": "..."
}
```
`tingkat_otomatis = true` bila `tingkat_id` NULL. `spent` lama (sepanjang waktu) tidak dipakai lagi. Payload buku juga memuat `created_at` (dipakai batas tanggal minimal di form).

### 7.4 Kalender dan pencarian

`GET api/transaksi.php?action=calendar&month=YYYY-MM` (default bulan berjalan; bulan di masa depan ditolak):

```json
{
  "status": "success",
  "data": {
    "periode": "2026-11", "bulan_lampau": true, "hari_dalam_bulan": 30,
    "hari": [
      {"tanggal": "2026-11-01", "total": 32000, "label_k": "32k", "jumlah": 2, "level": 4}
    ],
    "transaksi": [
      {"id": 101, "tanggal": "2026-11-01", "keterangan": "Makan siang", "nominal": 20000,
       "kategori": "Makanan", "anggaran": "Makan", "tingkat": "Primer", "buku": "Dompet",
       "prioritas": "Kebutuhan", "ada_struk": true}
    ],
    "ringkasan": {"total_bulan": 640000, "hari_tercatat": 18, "rata_rata_harian": 21333,
                  "hari_terboros": {"tanggal": "2026-11-01", "total": 32000}},
    "skor_bulan": {"tersedia": true, "skor": 74, "status": "Sehat", "keyakinan": "Tinggi", "rincian": {}}
  }
}
```
- `hari` hanya berisi hari yang punya pengeluaran; frontend mengisi sisa grid.
- `transaksi` **tanpa** `bukti_pengeluaran` (base64); hanya `ada_struk`. Struk diambil lewat `action=receipt`.
- `rata_rata_harian` = `total_bulan` / jumlah hari yang sudah lewat di bulan itu (bulan lampau: seluruh hari; bulan berjalan: hari berjalan).
- `skor_bulan`: bulan berjalan `null`; bulan lampau dengan snapshot `{tersedia:true,...}`; tanpa snapshot `{tersedia:false, alasan:"sebelum_fitur"|"tanpa_data"}`.
- `label_k` dan `level` dibuat server (`KalenderFormat`). Level relatif terhadap total harian terbesar bulan itu.

`GET api/transaksi.php?action=search&q=...`: minimal 2 karakter, maksimal 20 hasil, urut tanggal terbaru, semua bulan, `LIKE` dengan `ESCAPE` (karakter `%`, `_`, `\` di-escape). Hasil: `id, tanggal, keterangan, nominal`.

### 7.5 Respons `kesehatan_finansial.php?mode=me`

```json
{
  "status": "success",
  "data": {
    "periode": "2026-09", "hari_ke": 15, "hari_total": 30,
    "score": 82, "status": "Sehat", "skor_dasar": 81.6, "dihaluskan": false, "guardrail": false,
    "keyakinan": "Tinggi",
    "indicators": {
      "saldo":     {"score": 76.7, "weight_norm": 0.35, "kontribusi": 26.8, "available": true},
      "anggaran":  {"score": 80.7, "weight_norm": 0.40, "kontribusi": 32.3, "available": true},
      "komposisi": {"score": 90.0, "weight_norm": 0.25, "kontribusi": 22.5, "available": true}
    },
    "anggaran_detail": [
      {"id": 12, "nama": "Hiburan", "tingkat": "Tersier", "bobot": 1, "limit_efektif": 300000,
       "terpakai": 330000, "u": 1.1, "proyeksi": 660000, "c": 0.42}
    ],
    "komposisi_tingkat": [
      {"tingkat": "Primer",   "spent": 1200000, "porsi": 50.0, "batas_porsi": null},
      {"tingkat": "Sekunder", "spent": 600000,  "porsi": 25.0, "batas_porsi": 30},
      {"tingkat": "Tersier",  "spent": 600000,  "porsi": 25.0, "batas_porsi": 20}
    ],
    "penyebab_turun": [
      {"sumber": "Ketahanan saldo", "jenis": "saldo", "poin_hilang": 8.2, "petunjuk": "Q"},
      {"sumber": "Hiburan", "jenis": "anggaran", "poin_hilang": 2.6},
      {"sumber": "Tersier", "jenis": "komposisi", "poin_hilang": 2.5}
    ],
    "rekomendasi": ["Saldo diperkirakan bertahan sekitar 40 hari dengan laju pengeluaran saat ini."],
    "skor_bulan_lalu": {"periode": "2026-08", "score": 74, "status": "Sehat"}
  }
}
```

### 7.6 Konsistensi skor

`dashboard.php`, `admin.php`, dan `kesehatan_finansial.php` **hanya** memanggil `FinancialHealthService` / `FinancialHealth::calculate()`. Hapus semua rumus `(1 - pengeluaran/saldo_awal)` yang tersisa (cari teks `saldo_awal` pada `api/*.php` dan `app.php`).

Aturan admin: rata-rata skor hanya dari user (role `user`) yang skornya tidak `null`. `compliance_rate` = persentase anggaran periode berjalan dengan `terpakai <= limit_efektif`.

---

## 8. FRONTEND (`app.php`)

Fungsi yang ada dan relevan: `loadData`, `updateAllUI`, `renderSidebars`, `showUserPage`, `renderUserDashboard`, `renderUserAccounts`, `renderUserTransactions`, `populateSelectOptions`, `saveAndRefresh`, `editTransaction`, `deleteTransaction`, `viewReceipt`, `showToast`.

### 8.1 State dan pemuatan data

- Tambah state: `tiers`, `notifications`, `unreadCount`, `healthData`, `calendarMonth` (`'YYYY-MM'`), `calendarData`, `searchResults`.
- `loadData()`: ambil data paralel dengan `Promise.all` (kategori, buku, transaksi, tingkat, notifikasi, kesehatan). Untuk admin jangan panggil endpoint khusus user.
- Mapping `budgets`: `limit = limit_efektif`, `limitBase = limit_dasar`, `carry = bawa_sisa`, `spent = terpakai_bulan_ini`, `tingkatId`, `tingkatName`, `tingkatOtomatis`, `paceStatus`, `periodePertama`.
- Semua perhitungan `spent` di `renderUserAccounts` dan `renderUserDashboard` yang memfilter `transactions` sepanjang waktu **diganti** dengan `b.spent`.

### 8.2 Dashboard user

- Ganti kartu "Financial Health Score": angka skor, badge status (Sehat hijau, Waspada kuning, Kritis merah), badge keyakinan data, catatan "dicampur skor bulan lalu" bila `dihaluskan`, catatan "saldo habis" bila `guardrail`.
- Tiga bar indikator dengan **kontribusi poin** dan label kuat/lemah (>= 70 kuat, < 50 lemah).
- Daftar **penyebab penurunan** (maks. 3, dengan poin hilang) dan rekomendasi.
- Teks "Hari ke-X dari Y, {nama bulan}" dan baris "Bulan lalu: {skor} ({status})" bila ada.
- Kartu **Komposisi 30 hari**: stacked bar per tingkat, persen, dan penanda bila melebihi batas.
- Hapus rumus skor lama di `renderUserDashboard`. Hapus banner `u-dashboard-alerts` dan `dismissAlert`; hapus `alert(data.budget_warning_message)`.
- **Tidak ada grafik 7 hari untuk user.**

### 8.3 Tabungan dan Anggaran

- **Buku tabungan:** tombol **Edit** pada kartu buku; reuse `modal-account` (judul "Edit Buku Tabungan"); kolom nama dan saldo awal; pratinjau "Saldo saat ini akan menjadi Rp X". Tampilkan `peringatan` dari server bila ada. Submit memanggil `buku_tabungan.php?action=update`.
- **Modal anggaran:** dropdown **Tingkat** dengan opsi pertama kosong berlabel "Otomatis (Tersier)"; opsi lain = tingkat milik user. User memilih sendiri; tidak ada auto-klasifikasi.
- Kartu anggaran: badge tingkat (anggaran tanpa tingkat: "Tersier (otomatis)" bergaya lebih pudar), progres terhadap `limit_efektif`, teks "Limit dasar X + sisa bulan lalu Y" bila `carry > 0`.
- Validasi klien "limit tidak boleh melebihi saldo buku" memakai **limit dasar**.
- UI kelola tingkat (bagian atau modal "Kelola Tingkat"): tabel tingkat milik user, tambah, ubah, hapus. Tombol hapus nonaktif untuk bawaan. Tampilkan pesan server bila ditolak.

### 8.4 Transaksi: form

- `form-transaction.onsubmit` mode edit memanggil `transaksi.php?action=update` dengan `id`. **Hapus** alur delete lalu create.
- Field **Tanggal**: `max` = hari ini; `min` = tanggal 1 bulan pembuatan buku terpilih (update saat buku berganti). Tidak ada batas "bulan berjalan".
- Dropdown **Anggaran** difilter menurut bulan pada tanggal terpilih: hanya anggaran dengan `periodePertama <= bulan tanggal`; selain itu hanya "Bebas". Filter ulang saat tanggal berubah.
- Saat memilih tanggal bulan yang sudah lewat, tampilkan catatan: "Perubahan pada bulan yang sudah lewat tidak mengubah skor dan limit bulan tersebut."
- Form lebih cepat: urutan field mulai dari Nominal, `inputmode="numeric"`, tanggal default hari ini (atau tanggal hari yang diklik di kalender), ingat pilihan buku/anggaran/kategori terakhir di `localStorage` (bungkus `try/catch`), Prioritas dan Bukti Struk dalam bagian "Detail tambahan" yang dapat dilipat.
- Kolom "Prioritas" tetap hanya sebagai label.

### 8.5 Notifikasi

- Tambah entri `notifications` di `userPages` (ikon `bell`), halaman `u-page-notifications`, dan lencana belum dibaca pada menu samping dan menu bawah.
- Daftar: judul, pesan, waktu, titik penanda belum dibaca. Klik item menandai dibaca. Tombol "Tandai semua dibaca" dan hapus per item.
- Muat ulang pada `loadData` dan `saveAndRefresh`. **Jangan** memakai `setInterval`, pop-up, atau `alert()`. Satu toast boleh muncul bila ada notifikasi baru setelah menyimpan transaksi.

### 8.6 Admin

- Audit Pengguna: kolom **peran** dengan lencana Super Admin / Admin / User; status Sehat/Waspada/Kritis dari `health_status` server (bukan `balance < 1.000.000`).
- Tombol **Jadikan Admin** hanya tampil bila pengguna login adalah super admin dan baris itu berperan `user`. Klik menampilkan konfirmasi, lalu `admin.php?action=promote`, kemudian muat ulang daftar. Server tetap memeriksa hak.
- Dashboard admin memakai nilai API baru.

---

## 9. KALENDER PENGELUARAN (menggantikan tabel)

### 9.1 Penggantian di halaman Transaksi & Kategori

- Di `u-page-transactions`, bagian "Pengeluaran Tercatat" (tabel `u-all-list`, kotak cari `u-trx-search`, paginasi, penanda urut `sort-trx-*`) **diganti** kalender. Kartu Kategori Kustom, Buku Besar, dan Jurnal Penjelas di atasnya **tetap**.
- Hapus: `handleUserTrxSearch`, `changeUserTrxPage`, `renderUserTransactions` (versi tabel), state `userTrxSearch`/`userTrxPage`/`USER_TRX_PAGE_SIZE`. `handleTrxSort` tetap dipakai tabel "Aktivitas Terakhir" di dashboard; hanya penanda `sort-trx-*` yang dihapus.
- Edit, Hapus, dan lihat struk yang dulu ada di tabel pindah ke popup hari.

### 9.2 Tampilan

| Aspek | Rancangan |
|---|---|
| Header | Panah kiri/kanan, judul bulan yang bisa diklik untuk memilih bulan dan tahun, tombol "Bulan Ini". Panah kanan nonaktif di bulan berjalan; panah kiri bebas ke belakang |
| Grid | 7 kolom, awal pekan **Senin** (konstanta bisa diganti), baris minggu sesuai bulan |
| Isi sel | Nomor tanggal dan `Rp. {label_k}` (`Rp. 32k`, `Rp. 1.200k`). Di layar < `sm` awalan "Rp. " dihilangkan agar muat |
| Warna | `level` 0 polos; 1 sampai 4 gradasi indigo (makin pekat makin besar). Nominal tetap tertulis, jangan mengandalkan warna saja |
| Pojok kanan atas | **Bulan lampau:** lencana skor bulan itu dari `skor_bulan` (angka dan status berwarna). Klik membuka ringkasan indikator dari snapshot. Tanpa snapshot: "Skor tidak tersedia". Bulan berjalan: tidak ada lencana (skor langsung ada di Dashboard) |
| Klik hari | Popup/bottom sheet: tanggal, total harian, daftar transaksi (keterangan, kategori, anggaran, tingkat, buku, nominal), tombol **Edit**, **Hapus**, **Lihat struk** (`action=receipt`), dan tombol **Tambah pengeluaran** yang tanggalnya terisi otomatis |
| Hari kosong | Klik membuka popup berisi "Tidak ada pengeluaran" dan tombol Tambah pengeluaran. Hari setelah hari ini nonaktif |
| Ringkasan bawah | Total bulan, hari tercatat, rata-rata harian, hari terboros |
| Pencarian | Kotak di atas kalender (debounce 300 ms, minimal 2 karakter), daftar hasil dari semua bulan; klik hasil memuat bulannya dan membuka popup hari itu |

### 9.3 Aturan perilaku

- Tambah, ubah, dan hapus diperbolehkan di bulan mana pun (Bagian 6.6). Setelah aksi: `loadData()` lalu muat ulang bulan yang sedang tampil.
- Untuk bulan lampau, popup menampilkan catatan: "Perubahan pada bulan yang sudah lewat tidak mengubah skor dan limit bulan tersebut."
- Semua tanggal berupa string `YYYY-MM-DD`; jangan konversi lewat objek `Date` UTC.
- Semua teks dari server melewati `esc()` sebelum masuk `innerHTML`.

---

## 10. RESPONSIF (360 sampai 1280 px)

| Item | Instruksi |
|---|---|
| Navigasi | Sembunyikan dock dan pane samping di bawah `md` (`hidden md:flex`). Tambah **bottom nav** tetap (`md:hidden fixed bottom-0`) berisi 5 item. User: Dashboard, Anggaran, Transaksi, Notifikasi (dengan lencana), Akun. Admin: Dashboard, Kategori, Pengguna, Log, Akun (Panduan Admin dibuka dari halaman Pengaturan) |
| Tombol utama | "Catat Pengeluaran" menjadi FAB (>= 56 px) di atas bottom nav pada layar kecil |
| Ruang konten | `main` diberi `pb-24` di mobile; padding `p-4 md:p-8` |
| Tabel | Bungkus dengan `overflow-x-auto`; hapus kebutuhan gulir halaman. Kolom sekunder boleh disembunyikan di mobile (`hidden md:table-cell`) |
| Kalender | Sel >= 44 px (di 360 px, lebar sel sekitar 46 px); font nominal terkecil yang masih terbaca; popup berupa bottom sheet `max-h-[70vh] overflow-y-auto` di bawah `md` |
| Target sentuh | Semua `button`, tab, ikon aksi: `min-h-[44px] min-w-[44px]` |
| Teks | Hindari `text-[8px]`/`text-[9px]` sebagai satu-satunya teks informasi; minimal 11 sampai 12 px di mobile |
| Grafik SVG | `viewBox` dan `w-full h-auto`; hapus `min-w-[550px]`; kurangi label sumbu di layar sempit |
| Modal | `max-h-[90vh] overflow-y-auto`, `w-full max-w-lg`, `p-4 md:p-8` |
| Grid | Mulai dari 1 kolom, naik ke `md:`/`lg:` |

Uji: tidak ada gulir horizontal (`document.documentElement.scrollWidth <= window.innerWidth`) di 360, 768, dan 1280 px untuk semua halaman user dan admin. Opsional: skrip Playwright untuk memeriksa ini otomatis.

---

## 11. KEAMANAN DAN PERBAIKAN TEKNIS

| ID | Perbaikan |
|---|---|
| K1 | Hapus dropdown "Peran" di form registrasi; **server** menolak/mengabaikan `role=admin` pada registrasi publik (paksa `user`). Admin dan super admin dibuat manual lewat SQL. Verifikasi password memakai `password_hash`/`password_verify`, dan `session_regenerate_id(true)` saat login |
| K2 | Tambah helper `esc(str)` di JS dan terapkan pada semua data pengguna yang masuk template `innerHTML` (nama transaksi, buku, anggaran, kategori, nama/email pengguna, pesan log, pesan notifikasi, hasil pencarian). Ganti `onclick="...('${nama}')"` yang membawa string bebas dengan atribut `data-*` dan event delegation |
| K3 | Perbaiki: ID ganda `sort-user-balance` di header Audit Pengguna; header "Ringkasan Data" yang memanggil `openUserSummary('CURRENT_USER_ID')` (hapus onclick-nya); URL font `wght=300;400;...` menjadi `wght@300;400;...`; kelas Tailwind tidak valid (`indigo-150`, `rose-150`, `hover:bg-indigo-750`, `bg-indigo-650`, `text-m`) diganti kelas valid; hapus kode mati (`preview-list-*`, `.admin-nav`, referensi halaman `database`, `renderDatabaseInspector`); URL logout dan hapus akun `http://localhost/sisajejakuang_v2/` menjadi relatif; di JS cetak nilai PHP dengan `json_encode` / `(int)` |
| K4 | Pastikan `dump_sql` di `admin.php` ikut mengekspor tabel baru (termasuk `tb_skor_bulanan`); `delete_account` menghapus data tabel baru dan menolak penghapusan super admin terakhir (lihat 5.2) |

---

## 12. PENGUJIAN (PHPUnit)

### 12.1 Setup

- `composer require --dev phpunit/phpunit` (dev saja).
- `phpunit.xml`: suite `Unit` dan `Integration`, `<coverage>` mencakup folder `lib/`.
- Integrasi memakai **basis data terpisah** (mis. `sisajejakuang_test`), dibuat dari `database/schema.sql`. Setiap tes dibungkus transaksi lalu `rollBack` di `tearDown`, atau reset seed. **Jangan pernah menjalankan tes pada basis data produksi/hosting.**
- Data seed uji reproduktif; tanggal acuan diinjeksi (`DateTimeImmutable $now` sebagai parameter), jangan memakai waktu sistem langsung.
- Perintah coverage: `XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-html coverage` (atau PCOV).
- **Target: minimal 80% line coverage pada `lib/`.**

### 12.2 Skenario uji (daftar acuan; minimal 40 harus lulus dan terdokumentasi, targetkan semuanya)

**A. Nilai anggaran (Unit)**
- A1. `u = 0` menghasilkan 1
- A2. `u = 0,8` menghasilkan 1
- A3. `u = 0,9` menghasilkan 0,85
- A4. `u = 1,0` menghasilkan 0,7
- A5. `u = 1,25` menghasilkan 0,35
- A6. `u = 1,5` menghasilkan 0
- A7. `u > 1,5` menghasilkan 0
- A8. `limit_efektif <= 0` diabaikan dari S2

**B. Laju (Unit)**
- B1. `d < 5`: `c = c_pakai`, tanpa proyeksi
- B2. Makan pada contoh baku: `c = 0,855`
- B3. Hiburan pada contoh baku: `c = 0,42`
- B4. Hari terakhir bulan: proyeksi sama dengan aktual, tidak mengubah `c`
- B5. `w_laju = 0,5 * d / D`

**C. Indikator saldo (Unit)**
- C1. Contoh baku menghasilkan 76,7 (R, Q, K benar)
- C2. Runway lebih dari 60 hari: `Q = 1`
- C3. Tanpa pengeluaran dan saldo > 0: `Q = 1`
- C4. Saldo 0: `R = 0`, `Q = 0`
- C5. `saldo_awal_bulan = 0`: tidak ada pembagian nol, `R = 0`
- C6. Tanpa buku: S1 tidak tersedia
- C7. Σ sisa limit = 0: K tidak tersedia, bobot R dan Q dinormalkan
- C8. Saldo di bawah sisa limit pada satu buku: `K < 1` (dihitung per buku, tidak bisa saling menutup)

**D. Indikator anggaran (Unit)**
- D1. Contoh baku menghasilkan 80,7
- D2. Tanpa anggaran: S2 tidak tersedia
- D3. Tingkat kustom ke-4: bobot 4, 3, 2, 1
- D4. Ganti tingkat anggaran mengubah bobot dan skor
- D5. Anggaran tanpa tingkat (NULL) memakai bobot Tersier

**E. Indikator komposisi (Unit)**
- E1. Dalam batas menghasilkan 100
- E2. Contoh baku menghasilkan 90
- E3. Semua pengeluaran di Tersier: skor rendah
- E4. Tanpa pengeluaran: tidak tersedia
- E5. Transaksi "Bebas" dihitung sebagai Tersier
- E6. Transaksi pada anggaran tanpa tingkat dihitung sebagai Tersier

**F. Penggabungan (Unit)**
- F1. Contoh baku 4.9: skor 82, Sehat, `skor_dasar` 81,6
- F2. Bobot dinormalkan saat satu indikator tidak tersedia
- F3. Semua indikator tidak tersedia: skor `null`, "Belum ada data"
- F4. Hasil dibatasi 0..100
- F5. Batas status 70, 69, 40, 39
- F6. Pelicinan `d = 5`, dasar 60, bulan lalu 80 menghasilkan 70
- F7. Tanpa pelicinan bila skor bulan lalu `null`
- F8. Tanpa pelicinan pada `d >= 10`
- F9. Batas pengaman: saldo <= 0 membatasi skor maksimal 39 dan `guardrail = true`
- F10. Keyakinan Rendah/Sedang/Tinggi pada nilai batas
- F11. Jumlah kontribusi poin sama dengan `skor_dasar` (toleransi 0,1)

**G. Penjelasan skor (Unit)**
- G1. `penyebab_turun` contoh baku berurutan: Saldo 8,2; Hiburan 2,6; Tersier 2,5
- G2. Total poin hilang sama dengan `100 - skor_dasar` (toleransi 0,2)
- G3. Rekomendasi maksimal 3 dan memakai templat yang benar
- G4. Semua poin hilang < 1: kalimat "terkendali"
- G5. Petunjuk saldo mengikuti prioritas K, Q, R

**H. Sensitivitas (Unit)**
- H1. Pada contoh baku, mengubah tiap parameter bobot/ambang ±10% tetap berstatus Sehat dan selisih skor <= 5 poin
- H2. Bobot indikator yang tidak berjumlah 1 tetap valid (dinormalkan)

**I. Periode (Unit dan Integrasi)**
- I1. `next`: sisa < cap menghasilkan `bawa = sisa`
- I2. `next`: sisa > cap menghasilkan `bawa = 50% limit dasar`
- I3. `next`: bulan lalu jebol menghasilkan `bawa = 0`
- I4. `monthsBetween` melewati Des ke Jan
- I5. `ensureForUser` membuat 3 baris setelah user tidak aktif 2 bulan
- I6. `ensureForUser` dua kali: tidak ada baris ganda
- I7. Edit limit di tengah bulan hanya mengubah periode berjalan
- I8. Anggaran dibuat di tengah bulan: `bawa = 0`, limit penuh
- I9. `paceStatus`: Normal sebelum hari ke-5; Waspada, Kritis, Terlampaui sesuai aturan

**J. Snapshot skor bulanan (Integrasi)**
- J1. Snapshot dibuat saat bulan berganti
- J2. Snapshot dibuat untuk semua bulan yang terlewat
- J3. Merevisi transaksi bulan lalu **tidak mengubah** snapshot
- J4. Merevisi transaksi bulan lalu tidak mengubah limit/sisa bulan berjalan
- J5. Bulan tanpa data tersimpan `NULL`, status "Belum ada data"
- J6. Bulan sebelum `FITUR_SKOR_BULANAN_MULAI`: "tidak tersedia"
- J7. Insert kedua untuk (user, periode) yang sama tidak menimpa nilai lama
- J8. Snapshot memakai data sampai hari terakhir bulan itu (as-of)

**K. Notifikasi (Integrasi)**
- K1. Melewati 80%: tepat satu `BUDGET_80`
- K2. Transaksi berikutnya setelah 80%: tidak ada duplikat
- K3. Melewati 100%: tepat satu `BUDGET_100`
- K4. Lompat 70% ke 110%: hanya `BUDGET_100`
- K5. Bulan berikutnya: jenis yang sama boleh muncul lagi
- K6. Laju Waspada (u < 0,8): satu `BUDGET_WASPADA`
- K7. Laju Kritis (u < 0,8): satu `BUDGET_KRITIS`
- K8. Transaksi bertanggal bulan lampau tidak memicu notifikasi
- K9. `markRead`, `markAllRead`, `delete`, `unreadCount` benar
- K10. User tidak bisa membaca atau menghapus notifikasi user lain

**L. Transaksi (Integrasi)**
- L1. Update mempertahankan ID yang sama
- L2. Update menyesuaikan saldo pada buku yang sama
- L3. Update pindah buku: kedua saldo benar
- L4. Update dengan saldo tidak cukup: rollback total
- L5. Update dengan kegagalan sengaja di tengah proses: rollback
- L6. Update transaksi milik user lain ditolak
- L7. Tanggal masa depan ditolak
- L8. Tanggal sebelum bulan pembuatan buku ditolak
- L9. Anggaran tanpa periode pada bulan transaksi ditolak
- L10. Tambah dan ubah transaksi di bulan lampau diterima, saldo benar
- L11. Pindah tanggal transaksi antar bulan benar
- L12. Hapus transaksi bulan lampau mengembalikan saldo

**M. Tingkat dan anggaran (Integrasi)**
- M1. Nama tingkat unik per user
- M2. Tingkat bawaan tidak dapat dihapus
- M3. Tingkat yang dipakai anggaran tidak dapat dihapus
- M4. User tidak dapat mengubah atau memakai tingkat user lain
- M5. Anggaran dibuat tanpa tingkat: `tingkat_id` tetap `NULL` dan dihitung Tersier
- M6. Mengganti tingkat anggaran memperbarui skor bulan berjalan
- M7. Limit dasar melebihi saldo buku ditolak
- M8. Migrasi tidak mengisi `tingkat_id` anggaran lama

**N. Buku tabungan (Integrasi)**
- N1. Edit nama buku
- N2. Saldo awal naik: saldo saat ini naik sebesar selisih
- N3. Saldo awal turun: saldo saat ini turun sebesar selisih
- N4. Hasil saldo negatif ditolak, data tidak berubah
- N5. Buku milik user lain ditolak
- N6. Rollback saat gagal di tengah proses
- N7. Edit tercatat di log (nilai lama dan baru)
- N8. Snapshot lama tidak berubah setelah edit buku
- N9. Limit anggaran melebihi saldo baru menghasilkan `peringatan`, tanpa memblokir

**O. Kalender (Unit dan Integrasi)**
- O1. `labelK`: 0, 999, 1.000, 1.499, 1.500, 32.000, 1.200.000
- O2. `level` 0 sampai 4 relatif terhadap hari terboros
- O3. Total harian benar; hari kosong tidak muncul di `hari`
- O4. Bulan 28, 29 (Februari kabisat), 30, 31 hari
- O5. Batas bulan pada tengah malam WIB
- O6. `ada_struk` benar dan tidak ada `bukti_pengeluaran` di payload kalender
- O7. `receipt` hanya untuk transaksi milik user
- O8. `skor_bulan` hanya terisi untuk bulan lampau
- O9. Bulan di masa depan ditolak
- O10. Pencarian lintas bulan; karakter `%` dan `_` di-escape; minimal 2 karakter; batas 20 hasil
- O11. Data user lain tidak ikut tampil
- O12. `rata_rata_harian` memakai hari yang sudah lewat

**P. Peran admin (Integrasi)**
- P1. Super admin berhasil mengangkat user menjadi admin
- P2. Admin biasa menolak/ditolak saat mencoba mengangkat
- P3. User biasa ditolak
- P4. Target yang sudah admin ditolak
- P5. Target tidak ada ditolak
- P6. Mengangkat diri sendiri ditolak
- P7. Pengangkatan tercatat di log
- P8. Hak dibaca dari DB, bukan hanya session
- P9. Super admin terakhir tidak bisa menghapus akun

**Q. Keamanan dan konsistensi (Integrasi)**
- Q1. Registrasi dengan `role=admin` menghasilkan user biasa
- Q2. Skor identik di dashboard user, dashboard admin, audit pengguna, dan ringkasan pengguna untuk data uji yang sama
- Q3. Hapus akun menghapus seluruh tabel baru tanpa error

### 12.3 Laporan hasil uji

Isi `docs/hasil-pengujian.md` dengan tabel: `ID | Skenario | Input | Expected | Actual | Status (Lulus/Gagal)`. Setiap kegagalan: catat, perbaiki, uji ulang, dan catat hasil ulangnya.

---

## 13. DOKUMENTASI

| Berkas | Isi |
|---|---|
| `docs/CRUD.md` | Lima modul inti: Tingkat anggaran, Anggaran, Transaksi, Notifikasi, Skor (Read). Tambahan ringkas: edit Buku tabungan dan pengangkatan admin. Per modul tabel: Input, Proses/logika, Output, Tabel DB, dan diagram alur ringkas |
| `docs/SOURCE_CODE.md` | Penjelasan per berkas dan fungsi: seluruh `api/*.php`, `lib/*.php`, dan fungsi JavaScript inti di `app.php` |
| `docs/hasil-pengujian.md` | Bagian 12.3 plus ringkasan coverage dan cara menjalankan |
| `docs/TUTORIAL.md` | Panduan pemakaian user dan admin dengan tangkapan layar aktual: membaca skor, kalender, notifikasi, edit buku, memilih tingkat, mengangkat admin |
| Panduan Admin (di `app.php`) | Perbarui teks rumus skor dan kepatuhan, serta cara mengangkat admin |

---

## 14. FASE KERJA (ikuti urutan)

### Fase 0: Audit
- [ ] Baca `app.php`, `api/*.php`, skema SQL; buat ringkasan tabel dan kolom aktual
- [ ] Laporkan perbedaan asumsi dokumen ini dengan skema asli
- [ ] Siapkan basis data uji dan PHPUnit (12.1), jalankan satu tes contoh

> Prompt: "Baca PANDUAN_PENGEMBANGAN.md, lalu audit seluruh kode dan skema. Jangan ubah apa pun. Hasilkan ringkasan tabel/kolom aktual dan daftar ketidaksesuaian."

### Fase 1: Fondasi data dan rumus
- [ ] Migrasi SQL (Bagian 5), perbarui `schema.sql`, uji hapus akun
- [ ] `lib/autoload.php`, `config.php`, `ScoringConfig`, `FinancialHealth`, `BudgetPeriod`, `Recommendations`, `KalenderFormat`
- [ ] Unit test kelompok A sampai H, dan sebagian I dan O (fungsi murni)
- [ ] `TingkatService`, `BudgetPeriodService`, `FinancialHealthService`, `SkorBulananService`

> Prompt: "Kerjakan Fase 1 sesuai Bagian 4, 5, dan 6. Contoh baku 4.9 harus bernilai 82 dengan penyebab turun Saldo 8,2, Hiburan 2,6, Tersier 2,5. Tulis unit test kelompok A sampai H."

### Fase 2: API dan CRUD
- [ ] `tingkat_anggaran.php`; ubah `anggaran.php` dan `buku_tabungan.php` (payload 7.3, aksi update buku)
- [ ] `transaksi.php`: `update` atomik, validasi tanggal baru, `calendar`, `search`, `receipt`
- [ ] `notifikasi.php`, `kesehatan_finansial.php`
- [ ] Ganti seluruh rumus skor lama di `dashboard.php` dan `admin.php`
- [ ] `AdminRoleService` dan `admin.php?action=promote`; `auth.php` (register aman, seedDefaults, hook login, guard super admin)
- [ ] Tes integrasi kelompok I sampai Q

> Prompt: "Kerjakan Fase 2. Endpoint harus tipis dan memanggil service di lib/. Tambahkan tes integrasi kelompok I sampai Q."

### Fase 3: Antarmuka
- [ ] State dan `loadData` baru (8.1)
- [ ] Dashboard user (8.2), Tabungan dan Anggaran termasuk edit buku dan pilihan tingkat (8.3), form transaksi (8.4)
- [ ] Kalender pengeluaran (Bagian 9) menggantikan tabel
- [ ] Halaman Notifikasi (8.5), penyesuaian admin dan tombol Jadikan Admin (8.6)
- [ ] Terapkan `esc()` (K2) dan bersihkan kode mati (K3) pada bagian yang disentuh

> Prompt: "Kerjakan Fase 3 pada app.php sesuai Bagian 8 dan 9. Jangan menambah library. Hapus banner dan alert peringatan lama. Tidak ada grafik 7 hari."

### Fase 4: Responsif
- [ ] Bottom nav, FAB, tabel menggulir, kalender dan popup adaptif, target sentuh, grafik, modal (Bagian 10)
- [ ] Verifikasi di 360, 768, 1280 px untuk semua halaman user dan admin

> Prompt: "Kerjakan Fase 4 sesuai Bagian 10. Setelah selesai, buktikan tidak ada gulir horizontal di 360, 768, dan 1280 px."

### Fase 5: Keamanan, tes akhir, dokumentasi
- [ ] K1 sampai K4 tuntas
- [ ] Seluruh tes lulus; laporan coverage HTML, minimal 80% pada `lib/`
- [ ] Dokumen di Bagian 13 selesai

### Fase 6 (opsional)
- [ ] M1 ekspor data user (PDF/JSON), M2 pengingat tagihan, M3 pemasukan. Kerjakan hanya jika semua fase di atas selesai dan lulus tes. Bagian 3.N (Possibility) tidak termasuk fase mana pun dan tidak dikerjakan kecuali diminta pemilik proyek

---

## 15. DEFINITION OF DONE

- [ ] Contoh baku 4.9 menghasilkan skor 82 (Sehat) dan penyebab turun sesuai
- [ ] Skor identik di semua halaman untuk data uji yang sama; tidak ada rumus skor lama tersisa di `api/*.php` maupun `app.php`
- [ ] Snapshot skor bulan lampau tidak berubah meski data bulan itu direvisi (terbukti oleh tes)
- [ ] Tambah, ubah, dan hapus transaksi berfungsi di bulan mana pun dengan tiga validasi tanggal
- [ ] Kalender menggantikan tabel pengeluaran; format k benar; lencana skor tampil di bulan lampau; popup berfungsi
- [ ] Buku tabungan bisa diedit; saldo benar; tercatat di log
- [ ] CRUD tingkat anggaran penuh; anggaran tanpa tingkat dihitung Tersier; user bisa memilih tingkat sendiri
- [ ] Rollover berjalan; pemakaian anggaran dihitung per bulan; periode lampau beku
- [ ] Empat jenis notifikasi muncul tepat satu kali per kejadian dan hanya untuk bulan berjalan
- [ ] Ubah transaksi atomik: ID tetap, saldo benar, rollback terbukti oleh tes
- [ ] Super admin bisa mengangkat user menjadi admin; selain super admin ditolak oleh server
- [ ] Tidak ada `alert()` untuk peringatan anggaran, tidak ada banner peringatan lama, tidak ada grafik 7 hari
- [ ] Tidak ada gulir horizontal di 360 sampai 1280 px; elemen interaktif >= 44 x 44 px
- [ ] Registrasi publik tidak bisa membuat admin; data pengguna di-escape
- [ ] Hapus akun dan ekspor SQL mencakup tabel baru
- [ ] Minimal 40 skenario uji lulus; coverage `lib/` >= 80%
- [ ] Dokumentasi Bagian 13 lengkap
- [ ] Skor dan dashboard dimuat dalam 2 detik atau kurang pada data uji

---

## 16. KEPUTUSAN DESAIN YANG DAPAT DIUBAH PEMILIK PROYEK

Agent **tidak boleh mengubah** hal berikut tanpa persetujuan; jika terasa bermasalah, ajukan sebagai pertanyaan.

| Keputusan | Nilai saat ini | Alternatif | Status |
|---|---|---|---|
| Tingkat anggaran tanpa pilihan | Dihitung Tersier (sementara), dibaca saat perhitungan | Dijadikan wajib dipilih | Ditetapkan pemilik |
| Revisi data bulan lalu terhadap limit/sisa bulan berjalan | **Beku** (tidak mengubah) | Hitung ulang berantai | Asumsi, belum dikonfirmasi |
| Skor bulan lampau | Snapshot beku | , | Ditetapkan pemilik |
| Transaksi di bulan mana pun | Diizinkan; tanggal maksimal hari ini; tidak sebelum bulan buku dibuat | Izinkan sebelum buku dibuat | Ditetapkan pemilik (tiga validasi adalah usulan) |
| Batas bawa sisa (rollover) | 50% limit dasar | 100% atau tanpa batas | Usulan |
| Pelicinan awal bulan | 10 hari | `hari_pelicinan = 0` untuk menonaktifkan | Usulan |
| Batas pengaman saldo habis | Skor maksimal 39 | Maksimal 69 | Usulan |
| Bobot kecukupan dana (K) | 0,30 dalam indikator saldo | Dihapus | Usulan |
| Bobot laju | Maksimal 0,5, naik sesuai hari berjalan | Konstanta atau nonaktif | Usulan |
| Edit saldo awal buku | Diizinkan; hasil negatif ditolak; limit > saldo hanya peringatan | Blokir bila limit > saldo | Usulan |
| Format sel `<1k` untuk nominal di bawah Rp1.000 | `<1k` | `0,xk` | Usulan |
| Awal pekan kalender | Senin | Minggu | Usulan |
| Kolom `prioritas` transaksi | Dipertahankan sebagai label | Dihapus | Usulan |
| Rata-rata skor admin | User tanpa data dikeluarkan | Dihitung 0 | Usulan |
| Hak super admin | Hanya mengangkat user menjadi admin; hak lain sama dengan admin | Menurunkan admin, hak tambahan | Ditetapkan pemilik (untuk sekarang) |
