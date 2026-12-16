# PANDUAN PENGEMBANGAN SisaJejakUang (untuk Agent Coding)

> Baca seluruh file ini di awal setiap sesi. Kerjakan **per fase** (Bagian 13), jangan melompat.
> Jika ada konflik antara file ini dan kode yang sudah ada, **berhenti dan tanyakan**, jangan menebak.

---

## 0. Cara Memakai

1. Simpan file ini di root repositori (mis. `PANDUAN_PENGEMBANGAN.md`) dan minta agent membacanya pada awal tiap sesi.
2. Sebelum menulis kode, agent **wajib membaca** `app.php`, semua `api/*.php`, dan skema SQL yang ada, lalu merangkum: nama tabel, nama kolom, primary key, engine tabel, dan cara koneksi PDO. **Nama tabel dan kolom di dokumen ini adalah asumsi yang harus diverifikasi terhadap skema asli.**
3. Setelah tiap fase: jalankan tes, perbarui dokumentasi, lalu beri ringkasan perubahan.

---

## 1. Konteks Proyek

Aplikasi web manajemen keuangan pribadi **SisaJejakUang**.

| Aspek | Keterangan |
|---|---|
| Backend | PHP native + PDO, MySQL/MariaDB (InnoDB wajib, karena memakai transaksi database) |
| Frontend | Satu halaman `app.php` (SPA sederhana), JavaScript Fetch API, Tailwind CSS (CDN), Lucide icons, html2pdf.js |
| Peran | `user` dan `admin` (session PHP: `user_id`, `name`, `email`, `role`) |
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
│  ├─ anggaran.php  buku_tabungan.php  transaksi.php      (sudah ada, dimodifikasi)
│  ├─ tingkat_anggaran.php  notifikasi.php  kesehatan_finansial.php   (BARU)
├─ lib/
│  ├─ autoload.php
│  ├─ FinancialHealth.php          (murni, tanpa DB)
│  ├─ BudgetPeriod.php             (murni)
│  ├─ Recommendations.php          (murni)
│  ├─ FinancialHealthService.php   (baca DB, bangun input skor)
│  ├─ BudgetPeriodService.php      (ensurePeriods, rollover)
│  ├─ NotificationService.php
│  ├─ TransaksiService.php
│  ├─ AnggaranService.php
│  └─ TingkatService.php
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
8. **Jangan menambah dependensi frontend baru.** Tetap Tailwind CDN, Lucide, html2pdf.
9. **Jangan ubah nama field respons API yang dipakai frontend** kecuali frontend ikut diubah pada fase yang sama.
10. **Catat aksi baru ke `tb_system_logs`** dengan pola log yang sudah ada.
11. **Setiap fungsi publik di `lib/` punya docblock** (deskripsi, `@param`, `@return`).
12. **Jangan dikerjakan (di luar cakupan):** cron/penjadwalan, push notification atau Web Push, email/WhatsApp, ekspor Excel, aplikasi native, template anggaran otomatis, migrasi framework, multi mata uang, utang, PIN/biometrik, transfer antar buku, transaksi berulang, simulasi "bagaimana jika".

---

## 3. Daftar Fitur yang Dikembangkan

### A. Skor kesehatan finansial baru
- A1. Skor 0 sampai 100 dari tiga indikator berbobot: ketahanan saldo (35%), kepatuhan anggaran berbobot tingkat (40%), komposisi pengeluaran 30 hari (25%)
- A2. Status Sehat / Waspada / Kritis
- A3. Skor reset tiap bulan kalender (saldo awal bulan, pemakaian anggaran bulan berjalan)
- A4. Indikator tanpa data dikeluarkan dan bobot dibagi ulang
- A5. Satu modul perhitungan terpusat untuk dashboard user, dashboard admin, audit pengguna, dan ringkasan pengguna
- A6. Rincian tiga indikator beserta label kuat/lemah
- A7. Skor akhir bulan lalu sebagai pembanding
- A8. Rekomendasi singkat (maks. 3) berbasis aturan

### B. Tingkat anggaran
- B1. Tingkat bawaan per user: Primer, Sekunder, Tersier
- B2. CRUD tingkat anggaran milik user (nama unik, bawaan tidak bisa dihapus, hapus ditolak jika masih dipakai)
- B3. Setiap anggaran punya tingkat; anggaran lama diberi tingkat Sekunder
- B4. Batas porsi per tingkat untuk menilai komposisi

### C. Periode bulanan dan rollover anggaran
- C1. Limit anggaran per bulan kalender
- C2. Sisa limit bulan lalu dibawa ke bulan baru (maksimal 50% limit dasar); kelebihan pakai tidak dibawa
- C3. Pembentukan periode otomatis saat login dan saat transaksi (tanpa cron), termasuk bulan yang terlewat
- C4. Pemakaian anggaran dihitung per bulan berjalan, bukan sepanjang waktu

### D. Notifikasi dalam aplikasi
- D1. Empat jenis: anggaran 80%, anggaran 100%, anggaran Waspada, anggaran Kritis (berbasis laju)
- D2. Satu notifikasi per kejadian (tanpa duplikat), reset otomatis tiap bulan
- D3. Halaman Notifikasi: daftar, tandai dibaca, tandai semua dibaca, hapus, lencana jumlah belum dibaca
- D4. Pengganti banner dan `alert()` peringatan lama

### E. Transaksi
- E1. Ubah transaksi atomik (ID tetap, saldo disesuaikan, rollback bila gagal)
- E2. Form catat pengeluaran lebih cepat untuk layar sentuh
- E3. Evaluasi notifikasi dan skor setelah tambah, ubah, hapus

### F. Dashboard dan laporan
- F1. Kartu skor baru di dashboard user
- F2. Komposisi pengeluaran 30 hari per tingkat
- F3. Grafik pengeluaran mingguan untuk user
- F4. Dashboard admin dan audit pengguna memakai skor baru (status dari skor, bukan dari saldo)
- F5. Laporan PDF buku besar tetap berjalan

### G. Tampilan responsif (360 sampai 1280 px)
- G1. Menu bawah (bottom navigation) di layar kecil
- G2. Tabel menggulir di kontainernya sendiri, tanpa gulir horizontal halaman
- G3. Target sentuh minimal 44 x 44 px
- G4. Grafik SVG adaptif dan terbaca di 360 px
- G5. Modal dan form muat di ponsel

### H. Keamanan dan perbaikan teknis
- H1. Registrasi publik tidak boleh membuat admin
- H2. Escape semua data pengguna sebelum masuk `innerHTML`
- H3. Perbaikan bug kecil (ID ganda, URL hardcode, font, kelas Tailwind tidak valid, kode mati)
- H4. Ekspor SQL admin dan hapus akun mencakup tabel baru

### I. Pengujian dan dokumentasi
- I1. PHPUnit dengan basis data uji terpisah, minimal 40 skenario
- I2. Laporan code coverage (target 80% line coverage pada `lib/`)
- I3. Dokumentasi CRUD lima modul, dokumentasi source code, laporan hasil uji, buku tutorial

### J. Opsional (hanya jika semua di atas selesai)
- J1. Ekspor data milik user (PDF/JSON, bukan Excel)
- J2. Pengingat tagihan sebagai jenis notifikasi kelima
- J3. Pencatatan pemasukan

---

## 4. SPESIFIKASI RUMUS SKOR (final)

### 4.1 Bahan data (per user, per tanggal acuan `asOf`, default hari ini)

| Data | Sumber |
|---|---|
| `saldo_sekarang` | jumlah `saldo_saat_ini` semua buku user |
| `saldo_awal_bulan` | buku dibuat sebelum tanggal 1 bulan acuan: `saldo_saat_ini + pengeluaran buku itu bulan ini`. Buku dibuat bulan ini: `saldo_awal` |
| `pengeluaran_30h` | total transaksi 30 hari terakhir (termasuk hari acuan) |
| `budgets[]` | per anggaran: `limit_efektif` (periode berjalan), `terpakai` (bulan berjalan), `bobot` tingkat |
| `komposisi[]` | per tingkat: `spent` 30 hari, `batas_porsi` |

### 4.2 Indikator 1: Ketahanan Saldo (bobot 0,35)

```
R      = clamp(saldo_sekarang / saldo_awal_bulan, 0, 1)      ; jika saldo_awal_bulan <= 0 maka R = 0
harian = pengeluaran_30h / 30
Q      = harian > 0 ? clamp((saldo_sekarang / harian) / 60, 0, 1)
                    : (saldo_sekarang > 0 ? 1 : 0)
S1     = 100 * (0,5*R + 0,5*Q)
```
Jika user belum punya buku tabungan: `S1 = tidak tersedia`.

### 4.3 Indikator 2: Kepatuhan Anggaran berbobot tingkat (bobot 0,40)

Nilai per anggaran, `u = terpakai / limit_efektif`:

| `u` | `c` |
|---|---|
| <= 0,8 | 1 |
| 0,8 sampai 1,0 | turun linear 1 menjadi 0,7 |
| 1,0 sampai 1,5 | turun linear 0,7 menjadi 0 |
| > 1,5 | 0 |

Bobot tingkat: urutkan tingkat milik user menurut `(urutan, id)`; dengan `n` tingkat, tingkat ke-`i` (mulai 0) berbobot `n - i`. Tiga tingkat bawaan: Primer 3, Sekunder 2, Tersier 1. Tingkat kustom otomatis ikut.

```
S2 = 100 * Σ(bobot * c) / Σ(bobot)
```
Anggaran dengan `limit_efektif <= 0` diabaikan. Tanpa anggaran: `S2 = tidak tersedia`.

### 4.4 Indikator 3: Komposisi Pengeluaran 30 hari (bobot 0,25)

```
p_t        = spent_t / total_spent
kelebihan  = Σ max(0, p_t − batas_porsi_t/100)        ; tingkat dengan batas NULL dilewati
S3         = 100 * (1 − min(1, kelebihan / 0,5))
```
Transaksi tanpa anggaran ("Bebas") dihitung sebagai tingkat dengan `urutan` terbesar (prioritas terendah). Tanpa pengeluaran 30 hari: `S3 = tidak tersedia`.

### 4.5 Skor akhir dan status

```
Skor = round( Σ(bobot_i * S_i) / Σ(bobot_i yang tersedia) ), dibatasi 0..100
```
Semua tidak tersedia maka skor `null` dan status `Belum ada data`.

| Skor | Status |
|---|---|
| >= 70 | Sehat |
| 40 sampai 69 | Waspada |
| < 40 | Kritis |

### 4.6 Contoh baku (WAJIB jadi test)

Saldo awal bulan 5.000.000, saldo sekarang 3.200.000, pengeluaran 30h 1.500.000 (primer 800.000, sekunder 250.000, tersier 450.000).
Anggaran: Makan (primer, u 0,90), Transport (primer, u 0,75), Jajan (sekunder, u 0,95), Hiburan (tersier, u 1,50).

Hasil: S1 = 82; S2 = 78,9; S3 = 80; **Skor = 80, Sehat**.

### 4.7 Rollover (reset bulanan)

```
sisa(m-1)        = max(0, limit_efektif(m-1) − terpakai(m-1))
bawa(m)          = min(sisa(m-1), 0,5 * limit_dasar)
limit_efektif(m) = limit_dasar + bawa(m)
```
- Bulan pertama anggaran dibuat: `bawa = 0`.
- Pemakaian berlebih tidak dibawa.
- Limit dasar untuk bulan yang di-backfill memakai `tb_anggaran.batas_limit` saat ini.
- Edit limit di tengah bulan hanya mengubah baris bulan berjalan: `limit_dasar` baru, `limit_efektif = limit_dasar + bawa_sisa`.
- Validasi "limit tidak boleh melebihi saldo buku" berlaku pada **limit dasar**.

### 4.8 Status anggaran berbasis laju (untuk notifikasi Waspada/Kritis)

```
proyeksi = terpakai / hari_berjalan * hari_dalam_bulan
Normal   : hari_berjalan < 5, atau proyeksi < limit
Waspada  : proyeksi >= limit
Kritis   : proyeksi >= 1,2 * limit
Terlampaui : terpakai >= limit    (ditangani notifikasi 100%, bukan Waspada/Kritis)
```

### 4.9 Aturan pemicu notifikasi

| Jenis | Kondisi | Catatan |
|---|---|---|
| `BUDGET_80` | `u >= 0,8` dan `u < 1` | satu kali per (anggaran, periode) |
| `BUDGET_100` | `u >= 1` | satu kali per (anggaran, periode) |
| `BUDGET_WASPADA` | `u < 0,8` dan laju Waspada | satu kali per (anggaran, periode) |
| `BUDGET_KRITIS` | `u < 0,8` dan laju Kritis | satu kali per (anggaran, periode) |

- Lompat dari <80% langsung >=100% hanya membuat `BUDGET_100`.
- Anti-duplikat dijamin oleh `UNIQUE (anggaran_id, jenis, periode)` dengan `INSERT IGNORE`; notifikasi dianggap "dibuat" hanya bila `rowCount() == 1`.
- Mengubah atau menghapus transaksi **tidak** menghapus notifikasi yang sudah ada.
- Evaluasi dipanggil: setelah transaksi dibuat atau diubah (setelah commit), dan saat login.

### 4.10 Parameter yang bisa disetel (jadikan konstanta, bukan angka tersebar)

| Konstanta | Nilai awal |
|---|---|
| `W_SALDO / W_ANGGARAN / W_KOMPOSISI` | 0,35 / 0,40 / 0,25 |
| `RUNWAY_PENUH_HARI` | 60 |
| `TOLERANSI_KOMPOSISI` | 0,5 |
| `BATAS_SEHAT / BATAS_WASPADA` | 70 / 40 |
| `CAP_ROLLOVER` | 0,5 |
| `HARI_MIN_PROYEKSI` | 5 |
| `BATAS_KRITIS_LAJU` | 1,2 |
| Batas porsi bawaan | Primer: tanpa batas, Sekunder: 30%, Tersier: 20% |

---

## 5. DATABASE

### 5.1 Migrasi `database/migrations/002_pengembangan_v2.sql`

> **VERIFIKASI dulu:** nama tabel (`tb_user`, `tb_buku_tabungan`, `tb_anggaran`, `tb_transaksi`), nama primary key (`id`), dan engine (harus InnoDB). Sesuaikan jika berbeda. Buat migrasi idempotent bila memungkinkan.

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

-- 3) Kolom tingkat di anggaran
ALTER TABLE tb_anggaran ADD COLUMN tingkat_id INT NULL AFTER batas_limit;

UPDATE tb_anggaran a
JOIN tb_buku_tabungan b ON b.id = a.buku_tabungan_id
JOIN tb_tingkat_anggaran t ON t.user_id = b.user_id AND t.nama_tingkat = 'Sekunder' AND t.is_default = 1
SET a.tingkat_id = t.id
WHERE a.tingkat_id IS NULL;

ALTER TABLE tb_anggaran
  MODIFY tingkat_id INT NOT NULL,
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
```

### 5.2 Catatan penting database

- **Hapus akun:** `ON DELETE RESTRICT` pada `tb_anggaran.tingkat_id` bisa bentrok dengan urutan cascade saat user dihapus. Setelah migrasi, **uji `delete_account`**. Jika error, hapus eksplisit di `auth.php` dalam satu transaksi dengan urutan: notifikasi, periode, transaksi, anggaran, buku tabungan, kategori, tingkat, log, user.
- Kolom `prioritas` (Kebutuhan/Keinginan) di `tb_transaksi` **dipertahankan hanya sebagai label tampilan**; tidak dipakai dalam skor.
- Tingkat bawaan per user dibuat juga saat registrasi (`TingkatService::seedDefaults($userId)`) dan secara lazy (`ensureDefaults`) saat endpoint terkait dibaca, agar user lama aman.
- Perbarui `database/schema.sql` agar sama dengan hasil migrasi.

---

## 6. BACKEND (`lib/`)

### 6.1 `lib/FinancialHealth.php` (murni, tanpa DB/session)

```php
<?php
declare(strict_types=1);

/**
 * Perhitungan skor kesehatan finansial. Kelas ini murni: tanpa DB, session, atau waktu sistem.
 */
final class FinancialHealth
{
    public const W_SALDO = 0.35;
    public const W_ANGGARAN = 0.40;
    public const W_KOMPOSISI = 0.25;
    public const RUNWAY_PENUH_HARI = 60;
    public const TOLERANSI_KOMPOSISI = 0.5;
    public const BATAS_SEHAT = 70;
    public const BATAS_WASPADA = 40;

    /** Nilai kepatuhan satu anggaran (0..1) dari pemakaian terhadap limit efektif. */
    public static function budgetScore(float $used, float $limit): float
    {
        if ($limit <= 0) return 0.0;
        $u = max(0.0, $used) / $limit;
        if ($u <= 0.8) return 1.0;
        if ($u <= 1.0) return 1.0 - (($u - 0.8) / 0.2) * 0.3;
        if ($u <= 1.5) return 0.7 - (($u - 1.0) / 0.5) * 0.7;
        return 0.0;
    }

    /**
     * Bobot tingkat: urut (urutan, id); n tingkat maka bobot n..1.
     * @param array<int,array{id:int,urutan:int}> $tiers
     * @return array<int,int> tier_id => bobot
     */
    public static function tierWeights(array $tiers): array
    {
        usort($tiers, fn($a, $b) => [$a['urutan'], $a['id']] <=> [$b['urutan'], $b['id']]);
        $n = count($tiers);
        $w = [];
        foreach ($tiers as $i => $t) { $w[$t['id']] = $n - $i; }
        return $w;
    }

    /** Indikator 1. Null jika user belum punya buku tabungan. */
    public static function saldoIndicator(bool $hasBooks, float $saldoSekarang, float $saldoAwalBulan, float $pengeluaran30h): ?float
    {
        if (!$hasBooks) return null;
        $r = $saldoAwalBulan > 0 ? min(1.0, max(0.0, $saldoSekarang / $saldoAwalBulan)) : 0.0;
        $harian = $pengeluaran30h / 30;
        $q = $harian > 0
            ? min(1.0, max(0.0, ($saldoSekarang / $harian) / self::RUNWAY_PENUH_HARI))
            : ($saldoSekarang > 0 ? 1.0 : 0.0);
        return 100 * (0.5 * $r + 0.5 * $q);
    }

    /**
     * Indikator 2.
     * @param array<int,array{limit_efektif:float,terpakai:float,bobot:int}> $budgets
     */
    public static function anggaranIndicator(array $budgets): ?float
    {
        $sumW = 0; $sum = 0.0;
        foreach ($budgets as $b) {
            if ($b['limit_efektif'] <= 0) continue;
            $sumW += $b['bobot'];
            $sum  += $b['bobot'] * self::budgetScore($b['terpakai'], $b['limit_efektif']);
        }
        return $sumW > 0 ? 100 * $sum / $sumW : null;
    }

    /**
     * Indikator 3.
     * @param array<int,array{spent:float,batas_porsi:?float}> $tiers
     */
    public static function komposisiIndicator(array $tiers): ?float
    {
        $total = 0.0;
        foreach ($tiers as $t) { $total += $t['spent']; }
        if ($total <= 0) return null;
        $excess = 0.0;
        foreach ($tiers as $t) {
            if ($t['batas_porsi'] === null) continue;
            $excess += max(0.0, $t['spent'] / $total - $t['batas_porsi'] / 100);
        }
        return 100 * (1 - min(1.0, $excess / self::TOLERANSI_KOMPOSISI));
    }

    public static function status(?int $score): string
    {
        if ($score === null) return 'Belum ada data';
        if ($score >= self::BATAS_SEHAT) return 'Sehat';
        if ($score >= self::BATAS_WASPADA) return 'Waspada';
        return 'Kritis';
    }

    /**
     * @param array{has_books:bool,saldo_sekarang:float,saldo_awal_bulan:float,pengeluaran_30h:float,budgets:array,komposisi:array} $in
     * @return array{score:?int,status:string,indicators:array}
     */
    public static function calculate(array $in): array
    {
        $s1 = self::saldoIndicator($in['has_books'], $in['saldo_sekarang'], $in['saldo_awal_bulan'], $in['pengeluaran_30h']);
        $s2 = self::anggaranIndicator($in['budgets']);
        $s3 = self::komposisiIndicator($in['komposisi']);

        $parts = [
            'saldo'     => [$s1, self::W_SALDO],
            'anggaran'  => [$s2, self::W_ANGGARAN],
            'komposisi' => [$s3, self::W_KOMPOSISI],
        ];
        $sumW = 0.0; $sum = 0.0; $ind = [];
        foreach ($parts as $k => [$s, $w]) {
            $ind[$k] = ['score' => $s === null ? null : round($s, 1), 'weight' => $w, 'available' => $s !== null];
            if ($s !== null) { $sumW += $w; $sum += $w * $s; }
        }
        $score = $sumW > 0 ? (int) max(0, min(100, round($sum / $sumW))) : null;
        return ['score' => $score, 'status' => self::status($score), 'indicators' => $ind];
    }
}
```

### 6.2 `lib/BudgetPeriod.php` (murni)

Fungsi yang harus ada (implementasi sesuai Bagian 4.7 dan 4.8):

```php
final class BudgetPeriod
{
    public const CAP_ROLLOVER = 0.5;
    public const HARI_MIN_PROYEKSI = 5;
    public const BATAS_KRITIS_LAJU = 1.2;

    /** @return array{bawa_sisa:float,limit_efektif:float} */
    public static function next(float $limitDasar, float $limitEfektifLalu, float $terpakaiLalu): array;

    public static function periodKey(DateTimeInterface $d): string;               // 'Y-m'
    /** @return string[] kunci periode berurutan, inklusif, mis. ['2026-10','2026-11','2026-12'] */
    public static function monthsBetween(string $fromKey, string $toKey): array;
    public static function projectedSpend(float $used, int $day, int $daysInMonth): float;
    /** @return 'Normal'|'Waspada'|'Kritis'|'Terlampaui' */
    public static function paceStatus(float $used, float $limit, int $day, int $daysInMonth): string;
}
```

### 6.3 `lib/Recommendations.php` (murni)

`Recommendations::build(array $ctx): array` menghasilkan maksimal 3 kalimat Indonesia, urut tingkat keparahan:

1. Anggaran `Terlampaui`: "Anggaran {nama} sudah melewati limit bulan ini."
2. Tingkat melebihi batas porsi: "Pengeluaran {tingkat} sudah {p}% dari total, melebihi batas {b}%."
3. Anggaran laju Waspada/Kritis: "Pengeluaran anggaran {nama} diperkirakan melewati limit sebelum akhir bulan."
4. Runway saldo < 30 hari: "Saldo diperkirakan bertahan sekitar {n} hari dengan laju pengeluaran saat ini."
5. Jika tidak ada: "Kondisi keuangan Anda terkendali. Pertahankan kebiasaan ini."

### 6.4 Service (membaca DB)

| Class | Tanggung jawab |
|---|---|
| `FinancialHealthService::forUser(int $uid, ?DateTimeImmutable $asOf = null)` | Bangun input untuk `FinancialHealth::calculate()`, mendukung `asOf` (untuk skor bulan lalu: saldo = `saldo_saat_ini + transaksi setelah asOf`, 30 hari berakhir di `asOf`, memakai baris periode bulan itu). Juga mengembalikan `komposisi_tingkat`, `rekomendasi`, `skor_bulan_lalu` |
| `BudgetPeriodService::ensureForUser(int $uid, ?DateTimeImmutable $today)` | Buat baris `tb_periode_anggaran` yang belum ada, berurutan dari periode terakhir sampai bulan ini, memakai `BudgetPeriod::next`. Idempotent (`INSERT IGNORE`) |
| `BudgetPeriodService::updateLimitDasar(...)` | Ubah `limit_dasar` dan `limit_efektif` periode berjalan saja |
| `NotificationService::evaluateBudget(...)` / `evaluateAll(int $uid)` | Terapkan Bagian 4.9; `INSERT IGNORE`; kembalikan daftar notifikasi baru |
| `NotificationService::list/unreadCount/markRead/markAllRead/delete` | Selalu filter `user_id` |
| `TransaksiService::create/update/delete` | Lihat 6.5 |
| `AnggaranService::create/update/delete` | Tingkat wajib; buat baris periode saat membuat; validasi limit dasar <= saldo buku |
| `TingkatService::list/create/update/delete/seedDefaults/ensureDefaults` | Aturan di 7.2 |

### 6.5 `TransaksiService::update` (atomik)

```
beginTransaction
  1. SELECT transaksi lama + buku, JOIN buku.user_id = :uid, FOR UPDATE    (tidak ketemu: error "Transaksi tidak ditemukan")
  2. Validasi: nominal > 0; tanggal dalam bulan berjalan dan tidak di masa depan; buku & anggaran & kategori milik user
  3. Hitung penyesuaian saldo:
       buku sama   : saldo += nominal_lama - nominal_baru
       buku berbeda: buku_lama += nominal_lama ; buku_baru -= nominal_baru
  4. Jika ada saldo hasil < 0: throw "Saldo tidak mencukupi"
  5. UPDATE tb_transaksi SET ... WHERE id = :id            (ID TETAP)
  6. UPDATE saldo buku terkait
  7. Tulis tb_system_logs
commit
catch (Throwable) { rollBack; kembalikan error }
Setelah commit: BudgetPeriodService::ensureForUser; NotificationService::evaluateBudget untuk anggaran terkait
```

Aturan tanggal: `create` dan `update` hanya menerima tanggal di bulan berjalan (konstanta `ALLOW_BACKDATE_CLOSED_PERIOD = false`). Transaksi bulan yang sudah ditutup tidak dapat diubah atau dihapus (pesan jelas ke user). Ini menjaga rantai rollover tetap konsisten.

Perilaku `create` yang sudah ada (validasi saldo, `budget_warning`, log) dipertahankan, tetapi `budget_warning` **tidak lagi memicu `alert()`**; digantikan notifikasi.

---

## 7. API

### 7.1 Ringkasan endpoint

| Endpoint | Status | Catatan |
|---|---|---|
| `api/tingkat_anggaran.php?action=list/create/update/delete` | BARU | Bagian 7.2 |
| `api/anggaran.php` | UBAH | Terima `tingkat_id`; respons ditambah field periode |
| `api/buku_tabungan.php` (GET) | UBAH | `budgets[]` ditambah field periode (7.3). Panggil `ensureForUser` |
| `api/transaksi.php?action=update` | BARU | Atomik (6.5). Ganti alur "hapus lalu buat" di frontend |
| `api/notifikasi.php?action=list/unread_count/mark_read/mark_all_read/delete` | BARU | Selalu filter `user_id` |
| `api/kesehatan_finansial.php?mode=me` | BARU | Bagian 7.4 |
| `api/dashboard.php?mode=admin` | UBAH | `average_health_score` dan `compliance_rate` dari service baru |
| `api/admin.php?action=users/user_summary` | UBAH | `health_score` dan status dari `FinancialHealthService` |
| `api/auth.php` | UBAH | Register: tolak `role=admin`, `seedDefaults`. Login: `ensureForUser` + `evaluateAll` untuk role user |

### 7.2 Aturan tingkat anggaran

- `create`: nama wajib, unik per user (tidak boleh sama dengan nama tingkat milik user itu, termasuk bawaan), `urutan` 1..20, `batas_porsi` 0..100 atau kosong (tanpa batas).
- `update`: tingkat bawaan hanya boleh mengubah `batas_porsi`; tingkat kustom boleh mengubah `nama_tingkat`, `urutan`, `batas_porsi`.
- `delete`: ditolak untuk `is_default = 1`; ditolak jika masih dipakai anggaran ("Tingkat masih dipakai oleh N anggaran").
- Semua operasi hanya pada tingkat milik `user_id` sesi.

### 7.3 Payload `budgets[]` (di `buku_tabungan.php` dan `anggaran.php`)

```json
{
  "id": 12, "buku_tabungan_id": 3, "nama_anggaran": "Makan",
  "batas_limit": "1000000.00",
  "tingkat_id": 5, "nama_tingkat": "Primer",
  "limit_dasar": 1000000, "bawa_sisa": 300000, "limit_efektif": 1300000,
  "terpakai_bulan_ini": 1250000, "persen_terpakai": 96.2,
  "status_laju": "Normal", "periode": "2026-12",
  "created_at": "...", "updated_at": "..."
}
```
`spent` lama (sepanjang waktu) tidak dipakai lagi.

### 7.4 Respons `kesehatan_finansial.php?mode=me`

```json
{
  "status": "success",
  "data": {
    "periode": "2026-12", "hari_ke": 7, "hari_total": 31,
    "score": 80, "status": "Sehat",
    "indicators": {
      "saldo":     {"score": 82.0, "weight": 0.35, "available": true},
      "anggaran":  {"score": 78.9, "weight": 0.40, "available": true},
      "komposisi": {"score": 80.0, "weight": 0.25, "available": true}
    },
    "komposisi_tingkat": [
      {"tingkat_id": 4, "nama": "Primer",   "spent": 800000, "porsi": 53.3, "batas_porsi": null},
      {"tingkat_id": 5, "nama": "Sekunder", "spent": 250000, "porsi": 16.7, "batas_porsi": 30},
      {"tingkat_id": 6, "nama": "Tersier",  "spent": 450000, "porsi": 30.0, "batas_porsi": 20}
    ],
    "rekomendasi": ["Pengeluaran Tersier sudah 30% dari total, melebihi batas 20%."],
    "skor_bulan_lalu": {"periode": "2026-11", "score": 74, "status": "Sehat"}
  }
}
```

### 7.5 Konsistensi skor

`dashboard.php`, `admin.php`, dan `kesehatan_finansial.php` **hanya** memanggil `FinancialHealthService` / `FinancialHealth::calculate()`. Hapus semua rumus `(1 - pengeluaran/saldo_awal)` yang tersisa. Cari dengan pencarian teks `saldo_awal` pada `api/*.php` dan `app.php`.

Aturan admin: rata-rata skor hanya dari user (role `user`) yang skornya tidak `null`. `compliance_rate` = persentase anggaran periode berjalan dengan `terpakai <= limit_efektif`.

---

## 8. FRONTEND (`app.php`)

Fungsi yang ada dan relevan: `loadData`, `updateAllUI`, `renderSidebars`, `showUserPage`, `renderUserDashboard`, `renderUserAccounts`, `renderUserTransactions`, `populateSelectOptions`, `saveAndRefresh`, `editTransaction`, `showToast`.

### 8.1 State dan pemuatan data

- Tambah state: `tiers`, `notifications`, `unreadCount`, `healthData`.
- `loadData()`: ambil data paralel dengan `Promise.all` (kategori, buku, transaksi, tingkat, notifikasi, kesehatan). Untuk admin, jangan panggil endpoint khusus user.
- Mapping `budgets`: `limit = limit_efektif`, `limitBase = limit_dasar`, `carry = bawa_sisa`, `spent = terpakai_bulan_ini`, `tingkatId`, `tingkatName`, `paceStatus`.
- Semua perhitungan `spent` di `renderUserAccounts` dan `renderUserDashboard` yang memfilter `transactions` sepanjang waktu **diganti** dengan `b.spent`.

### 8.2 Dashboard user (F1, F2, F3, A6, A7, A8)

- Ganti kartu "Financial Health Score": angka skor, badge status (Sehat hijau, Waspada kuning, Kritis merah), tiga bar indikator dengan label kuat/lemah (>= 70 kuat, < 50 lemah), teks "Hari ke-X dari Y, {nama bulan}", baris "Bulan lalu: {skor} ({status})" bila ada, daftar rekomendasi (maks. 3).
- Hapus rumus skor lama di `renderUserDashboard`.
- Kartu **Komposisi 30 hari**: stacked bar per tingkat, tampilkan persen dan penanda bila melebihi batas.
- Kartu **Pengeluaran 7 hari terakhir** (SVG line chart, hitung di klien dari `transactions`); gunakan ulang pola SVG dashboard admin tetapi responsif (8.6).
- Hapus banner `u-dashboard-alerts` (limit-exceeded, low-balance, low-budget) dan seluruh `dismissAlert`; peringatan kini lewat Notifikasi. Hapus `alert(data.budget_warning_message)` pada submit transaksi.

### 8.3 Tabungan dan Anggaran

- Modal anggaran: tambah dropdown **Tingkat** (default Sekunder).
- Kartu anggaran: badge tingkat, progres terhadap `limit_efektif`, teks "Limit dasar X + sisa bulan lalu Y" bila `carry > 0`.
- Validasi klien "limit tidak boleh melebihi saldo buku" memakai **limit dasar**.
- UI kelola tingkat (di halaman ini, bagian atau modal "Kelola Tingkat"): tabel tingkat milik user, tambah, ubah, hapus. Tombol hapus nonaktif untuk bawaan. Tampilkan pesan server bila ditolak.

### 8.4 Transaksi (E1, E2)

- `form-transaction.onsubmit` mode edit: panggil `api/transaksi.php?action=update` dengan `id`. **Hapus** alur delete lalu create.
- Form lebih cepat: urutan field mulai dari Nominal, `inputmode="numeric"`, tanggal default hari ini dan dibatasi `min` awal bulan, `max` hari ini; ingat pilihan buku/anggaran/kategori terakhir di `localStorage` (bungkus `try/catch`); field Prioritas dan Bukti Struk dalam bagian "Detail tambahan" yang dapat dilipat.
- Kolom "Prioritas" di tabel tetap tampil sebagai label.

### 8.5 Notifikasi (D3, D4)

- Tambah entri `notifications` di `userPages` (ikon `bell`), halaman `u-page-notifications`, dan lencana jumlah belum dibaca pada menu samping dan menu bawah.
- Daftar: judul, pesan, waktu, titik penanda belum dibaca. Klik item menandai dibaca. Tombol "Tandai semua dibaca" dan ikon hapus per item.
- Muat ulang notifikasi pada `loadData` dan `saveAndRefresh`. **Jangan** memakai `setInterval`, pop-up, atau `alert()`. Toast tunggal boleh muncul saat ada notifikasi baru setelah menyimpan transaksi.

### 8.6 Admin

- Status badge audit pengguna dari `health_status` server (tiga warna), bukan `balance < 1.000.000`.
- Dashboard admin memakai nilai API baru.

---

## 9. RESPONSIF (360 sampai 1280 px)

| Item | Instruksi |
|---|---|
| Navigasi | Sembunyikan dock dan pane samping di bawah `md` (`hidden md:flex`). Tambah **bottom nav** tetap (`md:hidden fixed bottom-0`) berisi 5 item. User: Dashboard, Anggaran, Transaksi, Notifikasi (dengan lencana), Akun. Admin: Dashboard, Kategori, Pengguna, Log, Akun (Panduan Admin dapat dibuka dari halaman Pengaturan) |
| Tombol utama | Tombol "Catat Pengeluaran" menjadi FAB (>= 56 px) di atas bottom nav pada layar kecil |
| Ruang konten | `main` diberi `pb-24` di mobile agar tidak tertutup bottom nav; padding `p-4 md:p-8` |
| Tabel | Bungkus dengan `overflow-x-auto`; hapus kebutuhan gulir halaman. Boleh menyembunyikan kolom sekunder di mobile (`hidden md:table-cell`) |
| Target sentuh | Semua `button`, tab, ikon aksi: `min-h-[44px] min-w-[44px]` |
| Teks | Hindari `text-[8px]`/`text-[9px]` sebagai satu-satunya teks informasi; minimal 11 sampai 12 px di mobile |
| Grafik SVG | Gunakan `viewBox` dan `w-full h-auto`, hapus `min-w-[550px]`; kurangi jumlah label sumbu di layar sempit |
| Modal | `max-h-[90vh] overflow-y-auto`, `w-full max-w-lg`, `p-4 md:p-8` |
| Grid | Mulai dari 1 kolom, naik ke `md:`/`lg:` |

Uji: tidak ada gulir horizontal pada halaman (`document.documentElement.scrollWidth <= window.innerWidth`) di 360, 768, dan 1280 px untuk semua halaman user dan admin. Opsional: skrip Playwright yang memeriksa ini otomatis.

---

## 10. KEAMANAN DAN PERBAIKAN TEKNIS

| ID | Perbaikan |
|---|---|
| H1 | Hapus dropdown "Peran" di form registrasi; **server** menolak `role=admin` pada registrasi publik (abaikan input role, paksa `user`). Admin dibuat manual lewat SQL/seed. Verifikasi password memakai `password_hash`/`password_verify`, dan `session_regenerate_id(true)` saat login |
| H2 | Tambah helper `esc(str)` di JS dan terapkan pada semua data pengguna yang masuk template `innerHTML` (nama transaksi, buku, anggaran, kategori, nama/email pengguna, pesan log). Ganti `onclick="...('${nama}')"` yang membawa string bebas dengan atribut `data-*` + event delegation |
| H3 | Perbaiki: ID ganda `sort-user-balance` di header Audit Pengguna; header "Ringkasan Data" yang memanggil `openUserSummary('CURRENT_USER_ID')` (hapus onclick-nya); URL font `wght=300;400;...` menjadi `wght@300;400;...`; kelas Tailwind tidak valid (`indigo-150`, `rose-150`, `hover:bg-indigo-750`, `bg-indigo-650`, `text-m`) diganti kelas valid; hapus kode mati (`preview-list-*`, `.admin-nav`, referensi halaman `database`, `renderDatabaseInspector`); URL logout dan hapus akun `http://localhost/sisajejakuang_v2/` menjadi relatif; di JS cetak nilai PHP dengan `json_encode` / `(int)` |
| H4 | Pastikan `dump_sql` di `admin.php` ikut mengekspor tabel baru; `delete_account` menghapus data tabel baru (lihat 5.2) |

---

## 11. PENGUJIAN (PHPUnit)

### 11.1 Setup

- `composer require --dev phpunit/phpunit` (dev saja).
- `phpunit.xml`: suite `Unit` dan `Integration`, `<coverage>` mencakup folder `lib/`.
- Integrasi memakai **basis data terpisah** (mis. `sisajejakuang_test`), dibuat dari `database/schema.sql`. Setiap tes dibungkus transaksi lalu `rollBack` di `tearDown`, atau reset seed. **Jangan pernah menjalankan tes pada basis data produksi/hosting.**
- Data seed uji reproduktif (`database/seed_test.sql` atau seeder PHP): user, buku, tingkat bawaan, anggaran, transaksi dengan tanggal relatif terhadap tanggal tetap yang diinjeksi (jangan memakai waktu sistem langsung; terima `DateTimeImmutable $now` sebagai parameter).
- Perintah coverage: `XDEBUG_MODE=coverage vendor/bin/phpunit --coverage-html coverage` (atau PCOV).
- **Target: minimal 80% line coverage pada `lib/`.**

### 11.2 Skenario uji (minimal 40; berikut daftar acuan)

**Skor (Unit)**
1. `budgetScore` u=0 menghasilkan 1
2. u=0,8 menghasilkan 1
3. u=0,9 menghasilkan 0,85
4. u=1,0 menghasilkan 0,7
5. u=1,25 menghasilkan 0,35
6. u=1,5 menghasilkan 0
7. u>1,5 menghasilkan 0
8. limit_efektif <= 0 diabaikan dari S2
9. Indikator saldo kasus normal
10. Runway melebihi 60 hari: Q = 1 (dibatasi)
11. Tanpa pengeluaran dan saldo > 0: Q = 1
12. Saldo 0: R dan Q = 0
13. `saldo_awal_bulan` = 0: tidak ada pembagian nol, R = 0
14. Tanpa buku: S1 tidak tersedia
15. S2 berbobot tingkat (contoh 4.6 menghasilkan 78,9)
16. Tanpa anggaran: S2 tidak tersedia
17. Tingkat kustom ke-4: bobot 4,3,2,1
18. S3 dalam batas menghasilkan 100
19. S3 tersier melebihi (contoh 4.6 menghasilkan 80)
20. S3 seluruh pengeluaran di tersier: skor rendah
21. S3 tanpa pengeluaran: tidak tersedia
22. Transaksi "Bebas" dihitung sebagai tingkat terendah
23. Bobot dibagi ulang saat satu indikator tidak tersedia
24. Semua indikator tidak tersedia menghasilkan skor null dan "Belum ada data"
25. Hasil dibatasi 0..100
26. Batas status: 70, 69, 40, 39
27. Contoh baku 4.6 menghasilkan 80 Sehat

**Periode (Unit dan Integrasi)**
28. `next`: sisa < cap menghasilkan bawa = sisa
29. `next`: sisa > cap menghasilkan bawa = 50% limit dasar
30. `next`: bulan lalu jebol menghasilkan bawa 0
31. `monthsBetween` melewati pergantian tahun (Des ke Jan)
32. `ensureForUser` membuat 3 baris setelah user tidak aktif 2 bulan
33. `ensureForUser` dipanggil dua kali: tidak ada baris ganda
34. Edit limit di tengah bulan hanya mengubah periode berjalan
35. Anggaran dibuat di tengah bulan: bawa 0
36. `paceStatus`: Normal sebelum hari ke-5
37. `paceStatus`: Waspada dan Kritis sesuai proyeksi; Terlampaui bila terpakai >= limit

**Notifikasi (Integrasi)**
38. Melewati 80%: tepat satu `BUDGET_80`
39. Transaksi berikutnya setelah 80%: tidak ada duplikat
40. Melewati 100%: tepat satu `BUDGET_100`
41. Lompat 70% ke 110%: hanya `BUDGET_100`
42. Bulan berikutnya: jenis yang sama boleh muncul lagi
43. Laju Waspada (u < 0,8): satu `BUDGET_WASPADA`
44. Laju Kritis (u < 0,8): satu `BUDGET_KRITIS`
45. `markRead`, `markAllRead`, `delete`, `unreadCount` benar
46. User tidak bisa membaca atau menghapus notifikasi user lain

**Transaksi atomik (Integrasi)**
47. Update mempertahankan ID yang sama
48. Update menyesuaikan saldo pada buku yang sama
49. Update pindah buku: kedua saldo benar
50. Update dengan saldo tidak cukup: rollback total, tidak ada yang berubah
51. Update dengan kegagalan sengaja di tengah proses: rollback
52. Update transaksi milik user lain ditolak
53. Tanggal di luar bulan berjalan ditolak

**Tingkat dan keamanan (Integrasi)**
54. Nama tingkat unik per user
55. Tingkat bawaan tidak dapat dihapus
56. Tingkat yang masih dipakai tidak dapat dihapus
57. User tidak dapat mengubah tingkat user lain
58. Registrasi `role=admin` ditolak
59. Skor yang sama pada dashboard user, dashboard admin, audit pengguna, dan ringkasan pengguna untuk data uji yang sama

### 11.3 Laporan hasil uji

Isi `docs/hasil-pengujian.md` dengan tabel: `ID | Skenario | Input | Expected | Actual | Status (Lulus/Gagal)`. Setiap kegagalan: catat, perbaiki, uji ulang, dan catat hasil ulangnya.

---

## 12. DOKUMENTASI

| Berkas | Isi |
|---|---|
| `docs/CRUD.md` | Lima modul: Tingkat anggaran, Anggaran, Transaksi, Notifikasi, Skor (Read). Per modul tabel: Input, Proses/logika, Output, Tabel DB, dan diagram alur ringkas |
| `docs/SOURCE_CODE.md` | Penjelasan per berkas dan fungsi: seluruh `api/*.php`, `lib/*.php`, dan fungsi JavaScript inti di `app.php` |
| `docs/hasil-pengujian.md` | Bagian 11.3 plus ringkasan coverage dan cara menjalankan |
| `docs/TUTORIAL.md` | Panduan pemakaian untuk user dan admin dengan tangkapan layar aktual, termasuk cara membaca skor dan notifikasi |
| Panduan Admin (di `app.php`) | Perbarui teks yang menyebut rumus skor dan kepatuhan agar sesuai rumus baru |

---

## 13. FASE KERJA (ikuti urutan)

### Fase 0: Audit
- [ ] Baca `app.php`, `api/*.php`, skema SQL; buat ringkasan tabel dan kolom aktual
- [ ] Laporkan perbedaan asumsi dokumen ini dengan skema asli
- [ ] Siapkan basis data uji dan PHPUnit (11.1), jalankan satu tes contoh

> Prompt: "Baca PANDUAN_PENGEMBANGAN.md, lalu audit seluruh kode dan skema. Jangan ubah apa pun. Hasilkan ringkasan tabel/kolom aktual dan daftar ketidaksesuaian."

### Fase 1: Fondasi data dan rumus
- [ ] Migrasi SQL (Bagian 5), perbarui `schema.sql`, uji hapus akun
- [ ] `lib/autoload.php`, `FinancialHealth`, `BudgetPeriod`, `Recommendations`
- [ ] Unit test skenario 1 sampai 37
- [ ] `TingkatService`, `BudgetPeriodService`, `FinancialHealthService`

> Prompt: "Kerjakan Fase 1 sesuai Bagian 4, 5, dan 6. Tulis unit test untuk skenario 1 sampai 37, dan pastikan contoh baku 4.6 bernilai 80."

### Fase 2: API dan CRUD
- [ ] `tingkat_anggaran.php`, ubah `anggaran.php` dan `buku_tabungan.php` (payload 7.3)
- [ ] `transaksi.php?action=update` atomik (6.5) dan evaluasi notifikasi
- [ ] `notifikasi.php`, `kesehatan_finansial.php`
- [ ] Ganti seluruh rumus skor lama di `dashboard.php` dan `admin.php`
- [ ] `auth.php`: register aman, seedDefaults, hook login
- [ ] Tes integrasi skenario 38 sampai 59

> Prompt: "Kerjakan Fase 2. Endpoint harus tipis dan memanggil service di lib/. Tambahkan tes integrasi untuk skenario 38 sampai 59."

### Fase 3: Antarmuka
- [ ] State dan `loadData` baru (8.1)
- [ ] Dashboard user (8.2), Tabungan dan Anggaran (8.3), Transaksi (8.4)
- [ ] Halaman Notifikasi (8.5), penyesuaian admin (8.6)
- [ ] Terapkan `esc()` (H2) dan bersihkan kode mati (H3) pada bagian yang disentuh

> Prompt: "Kerjakan Fase 3 pada app.php sesuai Bagian 8. Jangan menambah library. Hapus banner dan alert peringatan lama."

### Fase 4: Responsif
- [ ] Bottom nav, FAB, tabel menggulir, target sentuh, grafik adaptif, modal (Bagian 9)
- [ ] Verifikasi di 360, 768, 1280 px untuk semua halaman user dan admin

> Prompt: "Kerjakan Fase 4 sesuai Bagian 9. Setelah selesai, buktikan tidak ada gulir horizontal di 360, 768, dan 1280 px."

### Fase 5: Keamanan, tes akhir, dokumentasi
- [ ] H1 sampai H4 tuntas
- [ ] Seluruh tes lulus; laporan coverage HTML, minimal 80% pada `lib/`
- [ ] Dokumen di Bagian 12 selesai

### Fase 6 (opsional)
- [ ] J1 ekspor data user (PDF/JSON), J2 pengingat tagihan, J3 pemasukan. Kerjakan hanya jika semua fase di atas selesai dan lulus tes

---

## 14. DEFINITION OF DONE

- [ ] Skor identik di semua halaman untuk data uji yang sama
- [ ] Contoh baku 4.6 menghasilkan 80 (Sehat)
- [ ] Tidak ada rumus skor lama tersisa di `api/*.php` maupun `app.php`
- [ ] CRUD tingkat anggaran penuh; anggaran lama bertingkat Sekunder
- [ ] Rollover berjalan; pemakaian anggaran dihitung per bulan
- [ ] Empat jenis notifikasi muncul tepat satu kali per kejadian; tidak ada duplikat
- [ ] Ubah transaksi atomik: ID tetap, saldo benar, rollback terbukti oleh tes
- [ ] Tidak ada `alert()` untuk peringatan anggaran dan tidak ada banner peringatan lama
- [ ] Tidak ada gulir horizontal di 360 sampai 1280 px; elemen interaktif >= 44 x 44 px
- [ ] Registrasi publik tidak bisa membuat admin; data pengguna di-escape
- [ ] Hapus akun dan ekspor SQL mencakup tabel baru
- [ ] Minimal 40 skenario uji lulus; coverage `lib/` >= 80%
- [ ] Dokumentasi Bagian 12 lengkap
- [ ] Skor dan dashboard dimuat dalam 2 detik atau kurang pada data uji

---

## 15. KEPUTUSAN DESAIN YANG DAPAT DIUBAH PEMILIK PROYEK

Agent **tidak boleh mengubah** hal berikut tanpa persetujuan; jika terasa bermasalah, ajukan sebagai pertanyaan.

| Keputusan | Nilai saat ini | Alternatif |
|---|---|---|
| Batas bawa sisa (rollover) | 50% limit dasar | 100% atau tanpa batas |
| Tingkat untuk anggaran lama | Sekunder | Primer |
| Transaksi bulan yang sudah ditutup | Ditolak (ubah, hapus, tambah mundur) | Hitung ulang rantai periode ke depan |
| Kolom `prioritas` transaksi | Dipertahankan sebagai label | Dihapus |
| Transaksi tanpa anggaran di komposisi | Tingkat terendah | Dikeluarkan dari komposisi |
| Anggaran dibuat di tengah bulan | Limit penuh, tanpa prorata | Prorata |
| Rata-rata admin | User tanpa data dikeluarkan | Dihitung 0 |
