# Laporan Perbaikan SisaJejakUang v2 (`P0–P5`)

Dokumen ini merangkum seluruh tahapan perbaikan pada repositori `sisajejakuang_v2` (branch `perbaikan-v2`) yang menyelaraskan implementasi lama dengan spesifikasi target [PANDUAN_PENGEMBANGAN_baru.md](file:///c:/xampp/htdocs/sisajejakuang_v2/dokumentasi/PANDUAN_PENGEMBANGAN_baru.md) mengikuti rencana eksekusi berurutan [panduan_perbaikan.md](file:///c:/xampp/htdocs/sisajejakuang_v2/dokumentasi/panduan_perbaikan.md).

---

## 1. Keputusan Pemilik Proyek (Tahap P0)

| Kode | Keputusan | Ketetapan yang Diterapkan |
|---|---|---|
| **Spec Target** | Dokumen acuan perbaikan | `dokumentasi/PANDUAN_PENGEMBANGAN_baru.md` |
| **Q1** | Anggaran lama dengan tingkat default `Sekunder` | **Opsi A**: seluruh anggaran bertingkat `Sekunder` bawaan dikembalikan menjadi `NULL` (dikelompokkan sebagai **Tersier** otomatis; `36/36` baris di basis data aktif disesuaikan) |
| **Q2** | Periode awal fitur snapshot skor bulanan | `FITUR_SKOR_BULANAN_MULAI = '2026-12'` pada [lib/config.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/config.php) |
| **A1** | Akun Super Admin perdana | `admin@email.com` (`id = 1`, `is_super_admin = 1`) |

---

## 2. Ringkasan Eksekusi per Tahap

### Tahap P1 — Basis Data & Konfigurasi (`ebceff0`)
- Pencadangan basis data aktif `db_sisajejakuang` sebelum migrasi.
- Penambahan [lib/config.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/config.php) dan pembaruan [lib/autoload.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/autoload.php).
- Pembuatan migrasi idempoten [database/migrations/003_perbaikan_v2.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/migrations/003_perbaikan_v2.sql) (memperbolehkan `tb_anggaran.tingkat_id NULL`, membuat tabel `tb_skor_bulanan`, menambah `tb_user.is_super_admin`) tanpa menyentuh `002_pengembangan_v2.sql`, serta sinkronisasi [database/schema.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/schema.sql).

### Tahap P2 — Rumus Skor v2 & Snapshot Beku (`8c3494d`)
- **`R1–R9`**: Pemusatan parameter rumus pada [lib/ScoringConfig.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/ScoringConfig.php); pembaruan `FinancialHealth` (komponen kecukupan saldo `K`, pemaduan laju `budgetScorePace`, pelicinan hari 1–9, guardrail saldo habis `<= 39`, keyakinan data, daftar penyebab turun `penyebab_turun`, dukungan `tingkat_id = NULL` -> `Tersier`).
- Snapshot bulanan beku pada [lib/SkorBulananService.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/SkorBulananService.php) (`INSERT IGNORE` sekali per periode tanpa pernah update ulang), dipicu otomatis oleh `BudgetPeriodService::ensureForUser`.
- Penambahan [database/seed_test.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/seed_test.sql) dan pembaruan unit test [tests/Unit/FinancialHealthTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Unit/FinancialHealthTest.php) (`A–H`, contoh baku v2 §4.9 = **82 Sehat**) serta integrasi [tests/Integration/SkorBulananServiceTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Integration/SkorBulananServiceTest.php) (`J1–J8`).

### Tahap P3 — Layanan Backend, API & Tes Integrasi (`2d89fc6`)
- **`T1/T2/T4`**: `AnggaranService` menyimpan `tingkat_id = NULL` secara eksplisit serta mengembalikan flag `tingkat_otomatis` dan `periode_pertama`.
- **`X1/X3/X4`**: `TransaksiService` menghapus batas `ALLOW_BACKDATE_CLOSED_PERIOD`, menerapkan 3 validasi tanggal lintas bulan, membatasi evaluasi notifikasi hanya pada transaksi bulan berjalan, serta menjaga `bawa_sisa`/`limit_efektif` berjalan tidak berubah akibat transaksi lampau.
- **`K1`**: Penambahan `KalenderFormat` & `DailyExpenseService` serta endpoint `api/transaksi.php?action=calendar|search|receipt`.
- **`B1`**: Penambahan `BukuTabunganService` serta `POST api/buku_tabungan.php?action=update` untuk mengedit nama dan `saldo_awal` buku tabungan secara atomik.
- **`A2/A4/A5/A6` & `E1/E2`**: Penambahan `AdminRoleService::requireAdminFromDb` & `promoteToAdmin`, proteksi penghapusan Super Admin terakhir pada `AuthService::deleteAccount`, pembersihan `tb_skor_bulanan` saat hapus akun, pembaruan `api/admin.php` (`action=promote` + ekspor `tb_skor_bulanan` di `dump_sql`), serta `tests/Integration/P3FeatureCoverageTest.php`.

### Tahap P4 — Antarmuka Pengguna di `app.php` (`235ed70`)
- **`D1`**: Kartu skor menampilkan badge keyakinan data, catatan pelicinan/guardrail, kontribusi poin tiap indikator, serta top-3 penyebab turun.
- **`K4`**: Penghapusan grafik pengeluaran 7 hari pada dashboard User; kartu **Komposisi 30 Hari** tampil *full-width*, sedangkan `#admin-weekly-chart` di dashboard Admin tetap dipertahankan.
- **`K2/K3/S1`**: Penggantian tabel pengeluaran dengan Kalender Pengeluaran bulanan (`#u-calendar-card`), pencarian lintas bulan, modal snapshot bulan lampau, serta popup/bottom sheet rincian harian (`max-h-[70vh]` pada `< md`).
- **`B1/T5/X2/A3/E3`**: Mode edit buku tabungan + pratinjau proyeksi saldo, default tingkat anggaran `"Otomatis (Tersier...)"`, kelonggaran tanggal backdate transaksi + filter anggaran menurut `periode_pertama`, kolom **Peran** & tombol **Jadikan Admin** khusus Super Admin, serta sanitasi `esc()` & delegated event listeners.

### Tahap P5 — Regresi Akhir & Dokumentasi (tahap ini)
- Pengambilan ulang tangkapan layar v2 di [docs/screenshots/](file:///c:/xampp/htdocs/sisajejakuang_v2/docs/screenshots/).
- Pembaruan [docs/CRUD.md](file:///c:/xampp/htdocs/sisajejakuang_v2/docs/CRUD.md), [docs/SOURCE_CODE.md](file:///c:/xampp/htdocs/sisajejakuang_v2/docs/SOURCE_CODE.md), [docs/hasil-pengujian.md](file:///c:/xampp/htdocs/sisajejakuang_v2/docs/hasil-pengujian.md), [docs/TUTORIAL.md](file:///c:/xampp/htdocs/sisajejakuang_v2/docs/TUTORIAL.md), dan teks Panduan Admin di [app.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app.php).

---

## 3. Verifikasi Checklist Akhir (Bagian 10 `panduan_perbaikan.md`)

- [x] Contoh baku v2 §4.9 menghasilkan skor **82 (Sehat)**; penyebab turun: Saldo `8,2`, Hiburan `2,6`, Tersier `2,5` (teruji di `FinancialHealthTest` & `SkorBulananServiceTest`).
- [x] Seluruh konstanta rumus terpusat di [lib/ScoringConfig.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/ScoringConfig.php).
- [x] Snapshot skor bulan lampau pada `tb_skor_bulanan` tidak berubah setelah transaksi bulan tersebut diedit atau dihapus (`SkorBulananServiceTest`).
- [x] Anggaran tanpa tingkat tersimpan sebagai `tingkat_id = NULL`, dihitung otomatis sebagai **Tersier**, dan form default memilih `"Otomatis (Tersier...)"`.
- [x] Transaksi mendukung tambah, ubah, dan hapus lintas bulan dengan 3 validasi; konstanta `ALLOW_BACKDATE_CLOSED_PERIOD` telah dihapus total.
- [x] Transaksi bertanggal lampau tidak memicu notifikasi dan tidak mengubah `bawa_sisa`/`limit_efektif` bulan berjalan.
- [x] Kalender menggantikan tabel transaksi penuh (format `k`, lencana skor bulan lampau, popup/bottom sheet harian berfungsi); grafik 7 hari di dashboard User dihapus.
- [x] Buku tabungan dapat diedit (`nama_buku` dan `saldo_awal`), saldo saat ini dihitung ulang secara atomik, dan perubahan tercatat ke `tb_system_logs`.
- [x] Super Admin dapat mengangkat pengguna menjadi Admin; admin biasa/user ditolak (`403`); Super Admin terakhir tidak dapat dihapus.
- [x] Seluruh pengujian PHPUnit lulus (**`56 tests, 360 assertions`**) dengan line coverage `lib/` **`91,77%`** (`>= 80%`).
- [x] Verifikasi headless Chrome CDP menunjukkan `0` gulir horizontal di **`360 px`**, **`768 px`**, dan **`1280 px`**.
- [x] Dokumentasi (`CRUD.md`, `SOURCE_CODE.md`, `hasil-pengujian.md`, `TUTORIAL.md`, `PERBAIKAN_v2.md`) dan tangkapan layar diperbarui.
