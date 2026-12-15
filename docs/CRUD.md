# Dokumentasi CRUD & Alur Data — SisaJejakUang v2

Dokumen ini merangkum 5 modul utama beserta input, proses/logika, output JSON, tabel basis data yang terlibat, dan diagram alur ringkas.

---

## 1. Modul Tingkat Anggaran (`api/tingkat_anggaran.php`, `TingkatService`)

| Aspek | Rincian |
|---|---|
| **Input** | `GET action=list`; `POST action=create` (`nama_tingkat`, `urutan` 1–20, `batas_porsi` 0–100 atau `null`); `POST action=update` (`id`, `nama_tingkat`, `urutan`, `batas_porsi`); `POST/GET action=delete` (`id`). |
| **Proses / Logika** | 1. Validasi sesi (`$_SESSION['user_id']`).<br>2. Pastikan user memiliki 3 tingkat bawaan (`Primer` urutan 1 batas `null`, `Sekunder` urutan 2 batas `30%`, `Tersier` urutan 3 batas `20%`) melalui `TingkatService::ensureDefaults`.<br>3. `create`: validasi panjang nama <= 50 karakter, unik per user (case-insensitive), rentang `urutan` 1–20 dan `batas_porsi` 0–100.<br>4. `update`: jika `is_default = 1`, hanya `batas_porsi` yang boleh diubah; tingkat kustom bisa mengubah nama, urutan, dan batas porsi.<br>5. `delete`: tolak jika `is_default = 1` atau masih dipakai di `tb_anggaran` (`ON DELETE RESTRICT`).<br>6. Catat aktivitas ke `tb_system_logs`. |
| **Output** | JSON `{ status: 'success'|'error', message?, data?: array|object }` dengan kolom `id, user_id, nama_tingkat, urutan, batas_porsi, is_default, usage_count`. |
| **Tabel DB** | `tb_tingkat_anggaran`, `tb_anggaran` (cek pemakaian saat `list`/`delete`), `tb_system_logs`. |

```text
Request (list/create/update/delete)
   └─► Cek $_SESSION['user_id'] ─► TingkatService::ensureDefaults()
         ├─► create/update ─► Validasi unik & rentang ─► INSERT / UPDATE tb_tingkat_anggaran
         └─► delete ─► Cek is_default=0 & usage_count=0 ─► DELETE tb_tingkat_anggaran
```

---

## 2. Modul Anggaran (`api/anggaran.php`, `AnggaranService`, `BudgetPeriodService`)

| Aspek | Rincian |
|---|---|
| **Input** | `POST action=create` (`buku_tabungan_id`, `nama_anggaran`, `batas_limit`, `tingkat_id` opsional); `POST action=update` (`id`, `nama_anggaran`, `batas_limit`, `tingkat_id` opsional); `POST/DELETE action=delete` (`id`). Data baca dimuat lewat `GET api/buku_tabungan.php`. |
| **Proses / Logika** | 1. Verifikasi kepemilikan buku tabungan lewat `user_id` sesi.<br>2. Tolak jika `batas_limit <= 0` atau melebihi `saldo_saat_ini` buku terkait.<br>3. Jika `tingkat_id` kosong pada `create`, otomatis pakai ID tingkat bawaan `Sekunder` milik user.<br>4. `create`: sisipkan ke `tb_anggaran` dan buat baris `tb_periode_anggaran` bulan berjalan (`bawa_sisa = 0`, `limit_efektif = batas_limit`).<br>5. `update`: ubah `tb_anggaran` dan panggil `BudgetPeriodService::updateLimitDasar()` agar hanya periode bulan berjalan yang diperbarui (`limit_efektif = limit_dasar + bawa_sisa`).<br>6. Saat membaca (`listByBook`), hitung `terpakai_bulan_ini`, `persen_terpakai`, dan `status_laju` (`BudgetPeriod::paceStatus`). |
| **Output** | JSON `data` berformat 7.3: `id, buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, nama_tingkat, limit_dasar, bawa_sisa, limit_efektif, terpakai_bulan_ini, persen_terpakai, status_laju, periode`. |
| **Tabel DB** | `tb_buku_tabungan`, `tb_tingkat_anggaran`, `tb_anggaran`, `tb_periode_anggaran`, `tb_transaksi` (agregasi pemakaian), `tb_system_logs`. |

```text
GET buku_tabungan.php ─► ensureDefaults + ensureForUser (backfill rollover 50% cap)
   └─► AnggaranService::listByBook ─► Hitung terpakai bulan ini & status_laju

POST anggaran.php (create/update/delete)
   └─► Cek kepemilikan & saldo buku ─► Simpan tb_anggaran + sinkron tb_periode_anggaran bulan ini
```

---

## 3. Modul Transaksi (`api/transaksi.php`, `TransaksiService`)

| Aspek | Rincian |
|---|---|
| **Input** | `GET` (`start_date`, `end_date`, `buku_tabungan_id` opsional); `POST action=create` & `POST action=update` (`id` pada update, `buku_tabungan_id`, `anggaran_id` opsional, `kategori_id`, `tanggal_transaksi`, `keterangan`, `nominal`, `prioritas`, `bukti_pengeluaran` opsional); `POST action=delete` (`id`). |
| **Proses / Logika** | 1. Validasi tanggal (`Y-m-d` `Asia/Jakarta`): tolak tanggal di luar bulan berjalan (`ALLOW_BACKDATE_CLOSED_PERIOD = false`) maupun di masa depan.<br>2. Verifikasi kepemilikan buku, kategori, dan kesesuaian `anggaran_id` pada buku.<br>3. Jika `bukti_pengeluaran` berupa data URI base64, simpan ke `<root>/uploads/receipts/<hash>.<ext>` (path relatif `uploads/receipts/...`).<br>4. Gunakan transaksi DB (`BEGIN`/`COMMIT`/`ROLLBACK`, atau `SAVEPOINT` bila transaksi sudah aktif) dan `SELECT ... FOR UPDATE`:<br>&nbsp;&nbsp;- `create`: cek `saldo_saat_ini >= nominal`, insert `tb_transaksi`, kurangi saldo buku.<br>&nbsp;&nbsp;- `update`: pertahankan `id` transaksi, kunci buku lama & baru (urut ID untuk mencegah deadlock), validasi saldo cukup, update baris transaksi, sesuaikan selisih saldo buku lama dan baru secara atomik.<br>&nbsp;&nbsp;- `delete`: tolak transaksi bulan tertutup, pulihkan saldo buku, hapus baris transaksi.<br>5. Setelah commit, panggil `BudgetPeriodService::ensureForUser()` dan `NotificationService::evaluateBudget()` pada anggaran terdampak. |
| **Output** | JSON `{ status, message, new_notifications: [...], data: { id, buku_tabungan_id, nominal } }` pada `create`/`update`; daftar transaksi berurutan terbaru pada `GET`. |
| **Tabel DB** | `tb_transaksi`, `tb_buku_tabungan`, `tb_anggaran`, `tb_kategori`, `tb_periode_anggaran`, `tb_notifikasi`, `tb_system_logs`. |

```text
POST transaksi.php (create/update/delete)
   ├─► Validasi tanggal bulan berjalan & kepemilikan referensi
   ├─► BEGIN / SAVEPOINT ─► SELECT ... FOR UPDATE (transaksi & buku)
   │      ├─► Gagal saldo / exception ─► ROLLBACK penuh
   │      └─► Sukses ─► UPDATE tb_transaksi + sesuaikan saldo tb_buku_tabungan ─► COMMIT
   └─► NotificationService::evaluateBudget ─► Kembalikan new_notifications
```

---

## 4. Modul Notifikasi (`api/notifikasi.php`, `NotificationService`)

| Aspek | Rincian |
|---|---|
| **Input** | `GET/POST action=list`; `action=unread_count`; `POST action=mark_read` (`id`); `POST action=mark_all_read`; `POST/GET action=delete` (`id`). Evaluasi pemicu dijalankan otomatis saat login user dan setelah simpan/ubah transaksi. |
| **Proses / Logika** | 1. `evaluateBudget`: hitung rasio pemakaian `u = terpakai / limit_efektif` dan proyeksi akhir bulan (`BudgetPeriod::paceStatus`, mulai hari ke-5):<br>&nbsp;&nbsp;- `u >= 1.0` -> `BUDGET_100`<br>&nbsp;&nbsp;- `0.8 <= u < 1.0` -> `BUDGET_80`<br>&nbsp;&nbsp;- `u < 0.8` dan `pace = 'Kritis'` -> `BUDGET_KRITIS`<br>&nbsp;&nbsp;- `u < 0.8` dan `pace = 'Waspada'` -> `BUDGET_WASPADA`<br>2. Sisipkan dengan `INSERT IGNORE` berdasarkan kunci unik `(user_id, anggaran_id, jenis, periode)` agar tiap jenis muncul maksimal satu kali per anggaran per bulan.<br>3. Seluruh endpoint baca/ubah/hapus memfilter `WHERE user_id = ?` (mencegah akses lintas pengguna). |
| **Output** | JSON daftar notifikasi terurut (`is_read ASC, created_at DESC, id DESC`) beserta `unread_count`. |
| **Tabel DB** | `tb_notifikasi`, `tb_anggaran`, `tb_periode_anggaran`, `tb_transaksi`. |

```text
Login User / Simpan-Ubah Transaksi
   └─► NotificationService::evaluateBudget()
         ├─► u >= 100% ─► BUDGET_100
         ├─► 80% <= u < 100% ─► BUDGET_80
         └─► u < 80% & hari >= 5 ─► pace Kritis/Waspada ─► BUDGET_KRITIS / BUDGET_WASPADA
               └─► INSERT IGNORE tb_notifikasi (unik user+anggaran+jenis+periode)
```

---

## 5. Modul Skor Kesehatan Finansial — Read (`api/kesehatan_finansial.php`, `api/dashboard.php`, `FinancialHealthService`, `FinancialHealth`)

| Aspek | Rincian |
|---|---|
| **Input** | `GET api/kesehatan_finansial.php?mode=me`, `GET api/dashboard.php?mode=user`, `GET api/dashboard.php?mode=admin`, dan `GET api/admin.php?action=users|user_summary` (mengambil `user_id` dari sesi / parameter `id` untuk admin). |
| **Proses / Logika** | 1. **Indikator 1 — Ketahanan Saldo (`W = 0.35`)**: `S1 = 100 * (0.5*R + 0.5*Q)`, dengan `R = min(1, saldo_sekarang / saldo_awal_bulan)` dan `Q = min(1, (saldo_sekarang / (pengeluaran_30h / 30)) / 60)`. Null jika tidak punya buku.<br>2. **Indikator 2 — Kepatuhan Anggaran (`W = 0.40`)**: rata-rata tertimbang `budgetScore(terpakai, limit_efektif) * 100` dengan bobot tingkat `N..1` (`urutan, id`). Kurva `<=0.8 => 1`, `0.8..1.0 => 1..0.7`, `1.0..1.5 => 0.7..0`, `>1.5 => 0`.<br>3. **Indikator 3 — Komposisi Pengeluaran 30 Hari (`W = 0.25`)**: pengeluaran tanpa anggaran (`Bebas`) masuk ke tingkat urutan terbesar; `S3 = 100 * (1 - min(1, excess / 0.5))` atas total kelebihan `porsi - batas_porsi`.<br>4. Indikator `null` dikeluarkan dan bobot dibagi ulang proporsional. Status: `>=70` **Sehat**, `40..69` **Waspada**, `<40` **Kritis**, semua `null` -> **Belum ada data**.<br>5. `FinancialHealthService::forUser` juga membangun `rekomendasi` (maks. 3 kalimat via `Recommendations::build`), `pengeluaran_7h`, dan `skor_bulan_lalu` (rekonstruksi historis per akhir bulan sebelumnya). |
| **Output** | JSON `{ score, status, periode, hari_ke, hari_total, indicators: { saldo, anggaran, komposisi }, rekomendasi, komposisi_tingkat, daily_7d, skor_bulan_lalu }`. |
| **Tabel DB** | `tb_buku_tabungan`, `tb_tingkat_anggaran`, `tb_anggaran`, `tb_periode_anggaran`, `tb_transaksi` (read-only + lazy init periode berjalan). |

```text
Request Dashboard User / Kesehatan Finansial / Admin Audit
   └─► FinancialHealthService::forUser($pdo, $userId, $asOf)
         ├─► Agregasi Saldo, 30h, Anggaran (tb_periode_anggaran), Komposisi per Tingkat
         ├─► FinancialHealth::calculate() ─► Skor 0..100 + Status + Rincian 3 Indikator
         ├─► Recommendations::build() ─► Maks. 3 Rekomendasi Prioritas
         └─► Rekonstruksi $prevAsOf ─► skor_bulan_lalu
```
