# PANDUAN PERBAIKAN SisaJejakUang

> Implementasi saat ini dikerjakan dengan **panduan lama sampai Fase 5**. Dokumen ini hanya memuat **selisih** yang harus diperbaiki agar sesuai panduan baru.
> **Spesifikasi target** = `PANDUAN_PERBAIKAN.md` (versi baru; fase opsional berlabel M1 sampai M3 dan ada "Possibility 1"). Rumus, SQL, kontrak API, dan daftar tes lengkap ada di sana. Dokumen ini merujuknya sebagai **"v2 §x"** dan tidak menyalinnya ulang.
> **Aturan emas:** ubah hanya yang tercantum di Bagian 2 sampai 6. Bagian 8 adalah daftar yang **tidak boleh disentuh**. Jika ragu, berhenti dan tanyakan.

---

## 0. Cara Memakai

1. Pastikan kedua file ada di repositori: panduan baru (spesifikasi) dan file ini (daftar kerja). Panduan lama dianggap usang kecuali bagian yang tidak tercantum di sini.
2. Kerjakan per tahap (Bagian 7), mulai dari **Tahap P0 (audit, tanpa mengubah apa pun)**.
3. Setelah tiap tahap: jalankan seluruh PHPUnit, laporkan hasil dan coverage, commit, lalu minta persetujuan sebelum tahap berikutnya.

---

## 1. Aturan Kerja Khusus Perbaikan

1. **Cadangkan dulu:** `mysqldump` basis data dan buat branch git `perbaikan-v2`. Commit per langkah.
2. **Jangan mengedit migrasi lama (`002_...`).** Semua perubahan skema lewat berkas baru `database/migrations/003_perbaikan_v2.sql`. Uji di basis data uji dulu, baru basis data kerja.
3. **Jangan menghapus data pengguna.** Perintah `UPDATE` pada data hanya dijalankan setelah pemilik proyek memilih opsi di Bagian 3.
4. **Tes yang sudah ada tetap harus hijau**, kecuali yang ditandai "Ganti" di Bagian 6. Jangan menghapus tes tanpa alasan tercatat di tabel itu.
5. Aturan kerja v2 §2 tetap berlaku (prepared statement, kepemilikan data, endpoint tipis, zona waktu, tanggal sebagai string, `esc()`, parameter rumus di `ScoringConfig`).
6. **Perubahan signature fungsi:** cari semua pemanggil (`grep`) dan perbarui sekaligus. Jangan menyisakan dua versi fungsi yang sama.
7. Catat semua perubahan di `docs/PERBAIKAN_v2.md` (apa, mengapa, file yang disentuh).

---

## 2. Ringkasan Selisih

| Area | Implementasi lama | Target baru | ID |
|---|---|---|---|
| Parameter rumus | Konstanta di kelas `FinancialHealth` / `BudgetPeriod` | Terpusat di `ScoringConfig::defaults()`, diteruskan sebagai `$cfg` | R1 |
| Indikator saldo | Hanya `R` dan `Q` | Ditambah kecukupan dana `K` (per buku) | R2 |
| Indikator anggaran | Hanya pemakaian (`u`) | Ditambah komponen laju/proyeksi | R3 |
| Komposisi, transaksi "Bebas" | Dihitung sebagai tingkat dengan `urutan` terbesar | Dihitung sebagai tingkat fallback (Tersier) | R4 |
| Penggabungan skor | Rata-rata berbobot saja | Ditambah pelicinan awal bulan, batas pengaman saldo habis, `skor_dasar` | R5 |
| Keyakinan data | Tidak ada | Label Rendah/Sedang/Tinggi | R6 |
| Penjelasan skor | Rekomendasi berbasis 5 aturan keparahan | Kontribusi poin, penyebab penurunan, rekomendasi dari poin hilang | R7 |
| Contoh baku | Skor 80 | Skor 82 (data baku baru) | R8 |
| Skor bulan lalu | Dihitung ulang tiap ditampilkan | Snapshot beku di `tb_skor_bulanan` | R9 |
| `tb_anggaran.tingkat_id` | NOT NULL, wajib diisi, anggaran lama diisi Sekunder | Boleh NULL; NULL dibaca sebagai Tersier | T1 sampai T5 |
| Tanggal transaksi | Hanya bulan berjalan; bulan lalu tidak bisa diubah/dihapus | Bulan mana pun, dengan tiga validasi | X1 sampai X4 |
| Notifikasi | Dievaluasi untuk periode transaksi | Hanya bulan berjalan | X3 |
| Tampilan pengeluaran | Tabel (cari, urut, paginasi) dan grafik 7 hari user | Kalender; tanpa grafik 7 hari | K1 sampai K4 |
| Buku tabungan | Tidak bisa diedit | Bisa diedit | B1 |
| Peran admin | Admin dibuat manual | Ada super admin yang bisa mengangkat user | A1 sampai A6 |
| Dashboard user | Kartu skor versi lama | Kartu skor baru | D1 |
| Responsif | Sesuai panduan lama | Ditambah aturan kalender dan popup | S1 |

---

## 3. Keputusan yang Harus Ditanyakan ke Pemilik Proyek Sebelum Tahap P1

Agent **wajib bertanya** dan menunggu jawaban sebelum menjalankan perubahan data.

| No | Pertanyaan | Opsi | Rekomendasi |
|---|---|---|---|
| Q1 | Anggaran yang tingkatnya otomatis "Sekunder" dari migrasi lama: diapakan? | (A) Reset ke `NULL` sehingga dihitung Tersier. (B) Biarkan Sekunder | A bila data masih data uji; B bila ada anggaran yang sengaja dipilih user. Migrasi lama dan dropdown lama memakai Sekunder sebagai pilihan awal sehingga pilihan sengaja dan pilihan bawaan tidak terbedakan |
| Q2 | Bulan mulai snapshot skor (`FITUR_SKOR_BULANAN_MULAI`) | Default: bulan paling awal di `tb_periode_anggaran` (`SELECT MIN(periode) ...`) | Default. Snapshot bulan yang sudah lewat dihitung dari data saat ini |

---

## 4. Perubahan Kode: Rumus dan Skor (R)

Spesifikasi lengkap: v2 §4 dan §6.1 sampai 6.2. Kerjakan dengan menyesuaikan kode yang sudah ada, bukan menulis ulang dari nol.

| ID | Tindakan | File | Penerimaan |
|---|---|---|---|
| R1 | Buat `lib/ScoringConfig.php` (v2 §6.1). Pindahkan semua konstanta rumus ke sana. `FinancialHealth::budgetScore`, `saldoIndicator`, dan lainnya menerima `$cfg` | `lib/ScoringConfig.php`, `lib/FinancialHealth.php`, `lib/BudgetPeriod.php` | Tidak ada angka rumus tersisa di luar `ScoringConfig`; semua pemanggil diperbarui |
| R2 | Indikator saldo: tambah `K` per buku (`books[]` berisi `saldo` dan `sisa_limit`); bobot 0,35/0,35/0,30; bila `K = null` bobot R dan Q dinormalkan (v2 §4.3) | `lib/FinancialHealth.php`, `lib/FinancialHealthService.php` | Contoh baku v2 §4.9: S1 = 76,7 |
| R3 | Indikator anggaran: tambah `budgetScorePace` (komponen laju); `calculate` menerima `day` dan `days_in_month` (v2 §4.4) | sama | Contoh baku: S2 = 80,7; Makan 0,855; Hiburan 0,42 |
| R4 | Komposisi: transaksi "Bebas" dan transaksi pada anggaran bertingkat NULL dihitung sebagai tingkat fallback; hapus aturan "tingkat dengan urutan terbesar" (v2 §4.5, §4.13) | `lib/FinancialHealthService.php` | Contoh baku: S3 = 90 |
| R5 | Penggabungan: tambah pelicinan awal bulan, batas pengaman saldo habis, keluaran `skor_dasar`, `dihaluskan`, `guardrail` (v2 §4.6) | `lib/FinancialHealth.php` | Contoh pelicinan: d=5, dasar 60, bulan lalu 80 menghasilkan 70 |
| R6 | Tambah `FinancialHealth::confidence()` dan keluaran `keyakinan`; service menghitung `hari_tercatat_30h` dan `jumlah_trx_30h` (v2 §4.7) | sama | Batas Rendah/Sedang/Tinggi benar |
| R7 | Implementasikan `penalties()` (poin hilang) dan ganti isi `Recommendations::build` agar berbasis poin hilang (v2 §4.8). Hapus lima aturan rekomendasi lama | `lib/FinancialHealth.php`, `lib/Recommendations.php` | Contoh baku: penyebab teratas Saldo 8,2, Hiburan 2,6, Tersier 2,5; total poin hilang = 100 - skor_dasar |
| R8 | Ganti data dan nilai harapan pada tes contoh baku (80 menjadi 82) dan seed uji (v2 §4.9) | `tests/`, `database/seed_test.sql` | Tes contoh baku hijau |
| R9 | Snapshot skor bulanan: buat `SkorBulananService` (hanya `INSERT IGNORE`), panggil dari `BudgetPeriodService::ensureForUser`; ganti `skor_bulan_lalu` agar dibaca dari snapshot, bukan dihitung ulang. Logika as-of yang sudah ada **dipakai ulang** untuk membuat snapshot (v2 §4.10) | `lib/SkorBulananService.php`, `lib/BudgetPeriodService.php`, `lib/FinancialHealthService.php` | Revisi transaksi bulan lalu tidak mengubah snapshot |

Respons `kesehatan_finansial.php?mode=me` ditambah field (v2 §7.5): `skor_dasar`, `dihaluskan`, `guardrail`, `keyakinan`, `anggaran_detail`, `penyebab_turun`, dan kontribusi poin pada `indicators`. Field lama tidak dihapus, hanya ditambah.

---

## 5. Perubahan Kode: Fitur dan Antarmuka

### 5.1 Tingkat anggaran (T)

| ID | Tindakan | Penerimaan |
|---|---|---|
| T1 | `tingkat_id` boleh NULL (lewat migrasi 003). `AnggaranService::create/update` tidak lagi menolak anggaran tanpa tingkat; bila `tingkat_id` diisi, harus milik user | Membuat anggaran tanpa tingkat berhasil dan tetap NULL |
| T2 | Tambah `TingkatService::fallbackTierId($uid)` (tingkat bawaan bernama `ScoringConfig['tingkat_fallback']`). Dipakai di bobot S2, komposisi S3, dan payload. Penentuan dilakukan **saat dibaca** (`COALESCE`), bukan dengan mengisi data | Anggaran NULL berbobot Tersier di S2 |
| T3 | Data lama: jalankan sesuai jawaban Q1 | Sesuai jawaban |
| T4 | Payload anggaran tambah `tingkat_otomatis` (true bila NULL), `nama_tingkat` (Tersier bila NULL), `periode_pertama` ('YYYY-MM') (v2 §7.3) | Frontend menerima field baru |
| T5 | UI: opsi pertama dropdown tingkat menjadi **"Otomatis (Tersier)"** bernilai kosong; **hapus pra-pilih Sekunder**. Badge anggaran NULL tampil "Tersier (otomatis)" bergaya pudar | Tidak ada nilai awal Sekunder di form |

### 5.2 Transaksi (X)

| ID | Tindakan | Penerimaan |
|---|---|---|
| X1 | Hapus aturan "hanya bulan berjalan" (`ALLOW_BACKDATE_CLOSED_PERIOD` dan pesan penolakan bulan ditutup) pada create, update, **dan delete**. Ganti dengan validasi v2 §6.6: tanggal tidak di masa depan; tidak sebelum bulan pembuatan buku; anggaran milik user, satu buku, dan punya periode pada bulan transaksi | Transaksi bulan lampau bisa ditambah, diubah, dihapus; saldo benar |
| X2 | Form: `max` tanggal = hari ini, `min` = tanggal 1 bulan pembuatan buku terpilih; dropdown anggaran difilter dengan `periodePertama <= bulan tanggal`; tampilkan catatan saat memilih bulan lampau (v2 §8.4) | Tidak ada batas "bulan berjalan" di form |
| X3 | Notifikasi hanya untuk periode bulan berjalan: evaluasi dilewati bila bulan transaksi bukan bulan berjalan (v2 §4.12) | Transaksi bertanggal lampau tidak membuat notifikasi |
| X4 | Pastikan tidak ada kode yang menghitung ulang `tb_periode_anggaran` bulan lampau saat transaksi lama direvisi (periode lampau beku) | Limit dan sisa bulan berjalan tidak berubah setelah revisi bulan lalu |

### 5.3 Kalender menggantikan tabel (K)

| ID | Tindakan | Penerimaan |
|---|---|---|
| K1 | Tambah `lib/KalenderFormat.php` (`labelK`, `level`) dan `lib/DailyExpenseService.php`; endpoint `transaksi.php?action=calendar`, `search`, `receipt` (v2 §6.4, §7.4) | `labelK`: 999 menjadi `<1k`, 1.500 menjadi `2k`, 1.200.000 menjadi `1.200k`; payload kalender tanpa `bukti_pengeluaran` |
| K2 | Di halaman Transaksi & Kategori, ganti bagian "Pengeluaran Tercatat" (tabel, kotak cari, paginasi, penanda urut `sort-trx-*`) dengan kalender (v2 §9). Hapus fungsi dan state yang tidak terpakai (`handleUserTrxSearch`, `changeUserTrxPage`, `renderUserTransactions` versi tabel, `userTrxSearch`, `userTrxPage`, `USER_TRX_PAGE_SIZE`). **`handleTrxSort` tetap** (dipakai tabel Aktivitas Terakhir di dashboard) | Tabel lama hilang; Edit, Hapus, struk tersedia di popup hari |
| K3 | Lencana skor di pojok kanan atas kalender untuk bulan lampau, dari snapshot; "Skor tidak tersedia" bila tidak ada (v2 §9.2) | Bulan berjalan tanpa lencana |
| K4 | **Hapus grafik pengeluaran 7 hari untuk user** bila sudah dibuat di dashboard user (kartu, fungsi render, dan elemen terkait). Grafik 7 hari di dashboard **admin** tidak disentuh | Tidak ada grafik 7 hari di halaman user |

### 5.4 Buku tabungan bisa diedit (B)

| ID | Tindakan | Penerimaan |
|---|---|---|
| B1 | Tambah `BukuTabunganService::update`, endpoint `buku_tabungan.php?action=update`, dan tombol Edit pada kartu buku (reuse `modal-account`, pratinjau saldo baru) (v2 §6.7, §8.3). Selisih saldo awal menyesuaikan `saldo_saat_ini`; hasil negatif ditolak; limit > saldo baru hanya `peringatan`; tercatat di log | Tes kelompok N v2 §12.2 hijau |

### 5.5 Super admin dan peran (A)

| ID | Tindakan | Penerimaan |
|---|---|---|
| A1 | Kolom `tb_user.is_super_admin` (migrasi 003). Tetapkan super admin **manual** lewat SQL (jangan lewat API atau registrasi) | Satu akun super admin ada |
| A2 | `AdminRoleService::promote` dan `admin.php?action=promote` (v2 §6.8) | Hanya super admin yang berhasil; hak dibaca dari DB |
| A3 | `admin.php?action=users` mengembalikan `role`, `is_super_admin`, `health_status`; UI Audit Pengguna: lencana peran dan tombol "Jadikan Admin" hanya untuk super admin pada baris user (v2 §8.6) | Tombol tidak tampil untuk admin biasa |
| A4 | `auth.php`: simpan `is_super_admin` di sesi saat login; register tetap memaksa `role=user` | Registrasi `role=admin` menjadi user |
| A5 | Guard semua endpoint admin membaca `role` dari DB, bukan hanya sesi | Perubahan role berlaku di server |
| A6 | Hapus akun ditolak bila akun itu satu-satunya super admin | Tes P9 v2 hijau |

### 5.6 Dashboard user (D)

| ID | Tindakan | Penerimaan |
|---|---|---|
| D1 | Perbarui kartu skor: kontribusi poin per indikator, daftar penyebab penurunan (maks. 3), rekomendasi, badge keyakinan, catatan "dicampur skor bulan lalu" bila `dihaluskan`, catatan "saldo habis" bila `guardrail`, dan baris "Bulan lalu" dari snapshot (v2 §8.2). Kartu komposisi per tingkat tetap | Tampilan sesuai contoh respons v2 §7.5 |

### 5.7 Responsif tambahan (S)

| ID | Tindakan | Penerimaan |
|---|---|---|
| S1 | Kalender dan popup: sel >= 44 px (di 360 px sekitar 46 px), awalan "Rp. " dihilangkan di bawah `sm`, popup menjadi bottom sheet `max-h-[70vh]` di bawah `md` (v2 §10) | Tidak ada gulir horizontal di 360, 768, 1280 px |

### 5.8 Keamanan dan ekspor (E)

| ID | Tindakan |
|---|---|
| E1 | `admin.php?action=dump_sql` ikut mengekspor `tb_skor_bulanan` dan kolom baru |
| E2 | `delete_account` menghapus data `tb_skor_bulanan` tanpa error (uji ulang urutan cascade) |
| E3 | Semua teks baru dari server (nama tingkat, keterangan di popup, hasil pencarian, rekomendasi) melewati `esc()` sebelum `innerHTML` |

---

## 6. Pemetaan Tes: Mana yang Tetap, Diganti, dan Baru

Nomor mengacu daftar tes panduan lama.

| Tes lama | Tindakan | Catatan |
|---|---|---|
| 1 sampai 8 (nilai anggaran, limit <= 0) | **Tetap** | Sesuaikan hanya signature (`$cfg`) |
| 9 (indikator saldo normal) | **Ganti** | Hasil kini memuat `K`; data baku v2 §4.9 |
| 10 sampai 14 (runway, tanpa pengeluaran, saldo 0, saldo awal 0, tanpa buku) | **Tetap** | Ubah bentuk input menjadi `books[]` |
| 15 (S2 berbobot, 78,9) | **Ganti** | Menjadi 80,7 (komponen laju) |
| 16, 17 (tanpa anggaran, tingkat ke-4) | **Tetap** | |
| 18, 20, 21 (komposisi dalam batas, semua Tersier, tanpa pengeluaran) | **Tetap** | |
| 19 (komposisi, 80) | **Ganti** | Menjadi 90 (data baku baru) |
| 22 (Bebas = tingkat terendah) | **Ganti** | Menjadi Bebas = tingkat fallback; tambah kasus anggaran bertingkat NULL |
| 23 sampai 26 (renormalisasi, semua null, clamp, batas status) | **Tetap** | |
| 27 (contoh baku 80) | **Ganti** | Menjadi 82 (Sehat) |
| 28 sampai 37 (periode, rollover, laju) | **Tetap** | |
| 38 sampai 46 (notifikasi) | **Tetap** | |
| 47 sampai 52 (update transaksi atomik, saldo, rollback, kepemilikan) | **Tetap** | |
| 53 (tanggal di luar bulan berjalan ditolak) | **Ganti** | Diganti kelompok L7 sampai L12 v2 §12.2 (masa depan ditolak, sebelum buku ditolak, tanpa periode ditolak, bulan lampau diterima) |
| 54 sampai 57 (tingkat) | **Tetap** | |
| 58 (register admin ditolak) | **Tetap** | |
| 59 (skor identik di semua konsumen) | **Tetap** | Nilai harapan ikut berubah |
| **Baru** | **Tambah** | Kelompok B, F6 sampai F11, G, H, J, K8, L7 sampai L12, M5 sampai M8, N, O, P, dan Q3 dari v2 §12.2 |

Hasil akhir: tabel `docs/hasil-pengujian.md` diperbarui; coverage `lib/` tetap minimal 80%.

---

## 7. Tahap Kerja Perbaikan

### Tahap P0: Audit selisih (JANGAN ubah apa pun)
- [ ] Baca kode, skema, dan tes yang ada; bandingkan dengan Bagian 2 sampai 6
- [ ] Tandai tiap ID (R1 sampai S1, E1 sampai E3) sebagai: sudah sesuai, perlu diubah, atau tidak ada
- [ ] Cari sisa kode lama dengan pencarian ini: `ALLOW_BACKDATE_CLOSED_PERIOD`, `u-all-list`, `u-trx-search`, `handleUserTrxSearch`, `changeUserTrxPage`, `sort-trx-`, `Sekunder` (pada default form atau backfill), `7 hari` / `weekly` pada dashboard user, `skor_bulan_lalu`, `saldo_awal` pada rumus skor di `api/*.php`
- [ ] Ajukan pertanyaan Q1 dan Q2 (Bagian 3) dan tunggu jawaban

> Prompt: "Baca PANDUAN_PENGEMBANGAN_SisaJejakUang.md (target) dan PANDUAN_PERBAIKAN_v1_ke_v2.md. Lakukan Tahap P0: audit kode, skema, dan tes saat ini terhadap daftar ID. Jangan ubah apa pun. Hasilkan tabel status per ID dan ajukan Q1 dan Q2."

### Tahap P1: Database dan konfigurasi
- [ ] Cadangkan DB dan buat branch `perbaikan-v2`
- [ ] Tulis dan uji `003_perbaikan_v2.sql` (Bagian 9)
- [ ] Jalankan `UPDATE` data lama sesuai jawaban Q1
- [ ] Isi `FITUR_SKOR_BULANAN_MULAI` sesuai jawaban Q2; perbarui `schema.sql`
- [ ] Tetapkan super admin manual (A1)

> Prompt: "Kerjakan Tahap P1 sesuai Bagian 1, 3, dan 9. Jangan mengedit migrasi 002. Berhenti setelah selesai dan laporkan."

### Tahap P2: Rumus dan snapshot (lib) beserta tesnya
- [ ] R1 sampai R9
- [ ] Perbarui dan tambah tes sesuai Bagian 6 (kelompok A sampai H, J)
- [ ] Contoh baku harus bernilai 82 dan penyebab turun sesuai

> Prompt: "Kerjakan Tahap P2: R1 sampai R9. Perbarui tes yang ditandai Ganti dan tambah tes baru. Contoh baku 4.9 harus menghasilkan 82."

### Tahap P3: Backend (API dan service)
- [ ] T1, T2, T4; X1, X3, X4; K1; B1 (service dan endpoint); A2, A4, A5, A6; E1, E2
- [ ] Tes integrasi kelompok K8, L7 sampai L12, M5 sampai M8, N, O, P

### Tahap P4: Frontend
- [ ] T5; X2; K2, K3, K4; B1 (UI); A3; D1; S1; E3
- [ ] Verifikasi di 360, 768, 1280 px

### Tahap P5: Regresi, dokumentasi, verifikasi akhir
- [ ] Seluruh PHPUnit hijau dan coverage `lib/` >= 80%
- [ ] Perbarui `docs/CRUD.md` (tambah edit buku dan pengangkatan admin), `docs/SOURCE_CODE.md` (berkas baru), `docs/hasil-pengujian.md`, `docs/TUTORIAL.md` (kalender, memilih tingkat, edit buku, mengangkat admin, tangkapan layar baru), teks Panduan Admin di `app.php`
- [ ] Tulis `docs/PERBAIKAN_v2.md`
- [ ] Jalankan Checklist Akhir (Bagian 10)

---

## 8. Yang TIDAK Perlu Diubah (jangan disentuh)

Bagian dari implementasi lama berikut sudah sesuai panduan baru:

- **Tabel dan logika periode/rollover:** `tb_periode_anggaran`, `BudgetPeriod::next`, `monthsBetween`, `paceStatus`, `ensureForUser` (hanya ditambah pemanggilan snapshot), batas bawa 50%
- **Tabel dan CRUD tingkat anggaran:** per user, bawaan tidak bisa dihapus, tingkat yang dipakai tidak bisa dihapus, `ensureDefaults`/`seedDefaults`
- **Notifikasi:** tabel `tb_notifikasi`, empat jenis, anti-duplikat `UNIQUE`, halaman Notifikasi, lencana belum dibaca, aturan lompat 70% ke 110% (hanya penambahan syarat bulan berjalan di X3)
- **Update transaksi atomik** dan seluruh logika penyesuaian saldo, rollback, dan kepemilikan
- **Fungsi nilai pemakaian anggaran** (`budgetScore`) dan bobot tingkat (`tierWeights`)
- **Status Sehat/Waspada/Kritis** dan ambangnya
- **Skor yang sama di semua halaman** (satu sumber via service) dan penghapusan rumus skor lama
- **Registrasi aman, `esc()`, perbaikan bug kecil, URL relatif**, dan struktur PHPUnit, basis data uji, serta pengukuran coverage
- **Bottom nav, FAB, tabel menggulir, target sentuh 44 px**, kecuali penambahan kalender di S1
- **Grafik 7 hari di dashboard admin**, laporan PDF buku besar, kategori, log, dan ekspor SQL (kecuali E1)
- **Struktur dokumentasi** di `docs/` (hanya isinya diperbarui)
- **Kolom `prioritas` transaksi** sebagai label

---

## 9. Migrasi `database/migrations/003_perbaikan_v2.sql`

> **VERIFIKASI dulu:** nama constraint di basis data (`SHOW CREATE TABLE tb_anggaran;`), nama tabel `tb_user`, serta apakah `tb_skor_bulanan` atau `is_super_admin` sudah ada. MySQL tidak mendukung `ADD COLUMN IF NOT EXISTS` (MariaDB mendukung), jadi cek `information_schema` sebelum `ALTER`.

```sql
-- 1) tingkat_id boleh NULL (NULL dibaca sebagai Tersier saat perhitungan)
ALTER TABLE tb_anggaran DROP FOREIGN KEY fk_anggaran_tingkat;   -- sesuaikan nama constraint aktual
ALTER TABLE tb_anggaran MODIFY tingkat_id INT NULL;
ALTER TABLE tb_anggaran
  ADD CONSTRAINT fk_anggaran_tingkat FOREIGN KEY (tingkat_id)
  REFERENCES tb_tingkat_anggaran(id) ON DELETE RESTRICT;

-- 2) HANYA setelah pemilik memilih opsi A pada Q1:
--    kembalikan anggaran yang otomatis bertingkat Sekunder menjadi NULL
-- UPDATE tb_anggaran a
-- JOIN tb_tingkat_anggaran t ON t.id = a.tingkat_id
-- SET a.tingkat_id = NULL
-- WHERE t.is_default = 1 AND t.nama_tingkat = 'Sekunder';

-- 3) Snapshot skor bulanan (beku: hanya INSERT, tidak pernah UPDATE)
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

-- 4) Super admin
ALTER TABLE tb_user ADD COLUMN is_super_admin TINYINT(1) NOT NULL DEFAULT 0;
-- Tetapkan super admin default (ganti email, jalankan manual):
-- UPDATE tb_user SET role = 'admin', is_super_admin = 1 WHERE email = 'ISI_EMAIL_SUPER_ADMIN';
```

Konfigurasi: tambahkan `FITUR_SKOR_BULANAN_MULAI` di `lib/config.php` (default: hasil `SELECT MIN(periode) FROM tb_periode_anggaran`).

Snapshot bulan yang sudah lewat dibuat otomatis saat login atau transaksi berikutnya (lewat `ensureForUser`). Skrip backfill untuk semua user bersifat opsional.

---

## 10. Checklist Akhir Perbaikan

- [ ] Contoh baku v2 §4.9 menghasilkan skor **82 (Sehat)**; penyebab turun: Saldo 8,2, Hiburan 2,6, Tersier 2,5
- [ ] Tidak ada angka rumus di luar `ScoringConfig`
- [ ] Snapshot skor bulan lampau tidak berubah setelah merevisi data bulan itu (terbukti oleh tes)
- [ ] Anggaran tanpa tingkat dibuat berhasil, tetap NULL, dan dihitung Tersier; tidak ada pra-pilih Sekunder di form
- [ ] Transaksi bisa ditambah, diubah, dan dihapus di bulan mana pun dengan tiga validasi; tidak ada sisa aturan "bulan berjalan"
- [ ] Transaksi bertanggal lampau tidak memicu notifikasi, dan limit/sisa bulan berjalan tidak berubah karenanya
- [ ] Kalender menggantikan tabel pengeluaran; format k benar; lencana skor bulan lampau; popup berfungsi; tidak ada grafik 7 hari di halaman user
- [ ] Buku tabungan bisa diedit; saldo benar; tercatat di log
- [ ] Super admin bisa mengangkat user menjadi admin; admin biasa dan user ditolak oleh server; super admin terakhir tidak bisa dihapus
- [ ] Seluruh tes lama yang berstatus Tetap tetap hijau; tes Ganti dan Baru hijau; coverage `lib/` >= 80%
- [ ] Tidak ada gulir horizontal di 360, 768, 1280 px
- [ ] Dokumentasi dan `docs/PERBAIKAN_v2.md` diperbarui
