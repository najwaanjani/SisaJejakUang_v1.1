# Dokumentasi CRUD & Alur Data — SisaJejakUang v2

Dokumen ini merangkum 8 modul utama beserta input, proses/logika, output JSON, tabel basis data yang terlibat, dan diagram alur ringkas sesuai spesifikasi perbaikan v2 (`PANDUAN_PENGEMBANGAN_baru.md` & `panduan_perbaikan.md`) serta fitur Chat dua arah.

---

## 1. Modul Tingkat Anggaran (`api/tingkat_anggaran.php`, `TingkatService`)

| Aspek | Rincian |
|---|---|
| **Input** | `GET action=list`; `POST action=create` (`nama_tingkat`, `urutan` 1–20, `batas_porsi` 0–100 atau `null`); `POST action=update` (`id`, `nama_tingkat`, `urutan`, `batas_porsi`); `POST/GET action=delete` (`id`). |
| **Proses / Logika** | 1. Validasi sesi (`$_SESSION['user_id']`).<br>2. Pastikan user memiliki 3 tingkat bawaan (`Primer` urutan 1 batas `null`, `Sekunder` urutan 2 batas `30%`, `Tersier` urutan 3 batas `20%`) melalui `TingkatService::ensureDefaults`.<br>3. `create`: validasi panjang nama <= 50 karakter, unik per user (case-insensitive), rentang `urutan` 1–20 dan `batas_porsi` 0–100.<br>4. `update`: jika `is_default = 1`, hanya `batas_porsi` yang boleh diubah; tingkat kustom bisa mengubah nama, urutan, dan batas porsi.<br>5. `delete`: tolak jika `is_default = 1` atau masih dipakai di `tb_anggaran` (`ON DELETE RESTRICT`).<br>6. Helper `fallbackTierId` mengambil ID tingkat bawaan `Tersier` (urutan terbesar) untuk anggaran bertingkat `NULL`.<br>7. Catat aktivitas ke `tb_system_logs`. |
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
| **Input** | `POST action=create` (`buku_tabungan_id`, `nama_anggaran`, `batas_limit`, `tingkat_id` opsional/null); `POST action=update` (`id`, `nama_anggaran`, `batas_limit`, `tingkat_id` opsional/null); `POST/DELETE action=delete` (`id`). Data baca dimuat lewat `GET api/buku_tabungan.php`. |
| **Proses / Logika** | 1. Verifikasi kepemilikan buku tabungan lewat `user_id` sesi.<br>2. Tolak jika `batas_limit <= 0` atau melebihi `saldo_saat_ini` buku terkait.<br>3. Jika `tingkat_id` kosong/`null` saat `create` atau `update`, kolom `tb_anggaran.tingkat_id` disimpan tetap **`NULL`** (tidak dipaksa ke `Sekunder`). Pada tampilan & perhitungan skor, `NULL` ditandai `tingkat_otomatis = true` dan dibaca sebagai tingkat bawaan **`Tersier`**.<br>4. `create`: sisipkan ke `tb_anggaran` dan buat baris `tb_periode_anggaran` bulan berjalan (`bawa_sisa = 0`, `limit_efektif = batas_limit`).<br>5. `update`: ubah `tb_anggaran` dan panggil `BudgetPeriodService::updateLimitDasar()` agar hanya periode bulan berjalan yang diperbarui (`limit_efektif = limit_dasar + bawa_sisa`).<br>6. Saat membaca (`listByBook`), kembalikan `periode_pertama`, `terpakai_bulan_ini`, `persen_terpakai`, dan `status_laju` (`BudgetPeriod::paceStatus`). |
| **Output** | JSON `data` berformat v2: `id, buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id (nullable), tingkat_otomatis (0|1), nama_tingkat, limit_dasar, bawa_sisa, limit_efektif, terpakai_bulan_ini, persen_terpakai, status_laju, periode, periode_pertama`. |
| **Tabel DB** | `tb_buku_tabungan`, `tb_tingkat_anggaran`, `tb_anggaran`, `tb_periode_anggaran`, `tb_transaksi` (agregasi pemakaian), `tb_system_logs`. |

```text
GET buku_tabungan.php ─► ensureDefaults + ensureForUser (backfill rollover 50% cap & snapshot bulan lewat)
   └─► AnggaranService::listByBook ─► tingkat_id NULL => Tersier (tingkat_otomatis=1), hitung terpakai & status_laju

POST anggaran.php (create/update/delete)
   └─► Cek kepemilikan & saldo buku ─► Simpan tb_anggaran (tingkat_id boleh NULL) + sinkron tb_periode_anggaran bulan ini
```

---

## 3. Modul Transaksi & Kalender (`api/transaksi.php`, `TransaksiService`, `DailyExpenseService`)

| Aspek | Rincian |
|---|---|
| **Input** | `GET` daftar transaksi (`start_date`, `end_date`, `buku_tabungan_id`), `GET action=calendar&month=YYYY-MM`, `GET action=search&q=...&limit=...`, `GET action=receipt&id=...`; `POST action=create` & `update` (`id`, `buku_tabungan_id`, `anggaran_id` opsional, `kategori_id`, `tanggal_transaksi`, `keterangan`, `nominal`, `prioritas`, `bukti_pengeluaran` opsional); `POST action=delete` (`id`). |
| **Proses / Logika** | 1. **Tiga Validasi Tanggal (v2 §6.5 / `X1`)**: tolak tanggal format salah, tolak tanggal di masa depan (`> $today`), tolak tanggal sebelum tanggal pembuatan buku (`DATE(buku.created_at)`), dan tolak jika memilih `anggaran_id` yang belum eksis pada bulan `tanggal_transaksi` (`$periode < periode_pertama`). Transaksi **boleh** ditambah, diubah, atau dihapus pada bulan yang sudah lewat.<br>2. **Bukti Struk**: jika `bukti_pengeluaran` berupa data URI base64, simpan ke `<root>/uploads/receipts/<hash>.<ext>` (path relatif `uploads/receipts/...`).<br>3. **Operasi Atomik**: transaksi DB (`BEGIN`/`COMMIT`/`ROLLBACK` atau `SAVEPOINT`) + `SELECT ... FOR UPDATE` pada `tb_transaksi` & `tb_buku_tabungan` (urut ID untuk cegah deadlock).<br>4. **Dampak Backdate (`X3`)**: perubahan pada bulan lampau tetap memperbarui `saldo_saat_ini` buku, **tidak** mengubah `tb_skor_bulanan` yang sudah dibekukan, **tidak** mengubah limit/sisa periode bulan berjalan (`bawa_sisa`), dan **tidak** memicu notifikasi anggaran. `NotificationService::evaluateBudget()` hanya dijalankan jika `tanggal_transaksi` berada di bulan berjalan.<br>5. **`DailyExpenseService`**: `month()` mengagregasi total harian + label `k` + level intensitas (0–4) + skor snapshot bulan lampau (`skor_bulan`); `search()` mencari keterangan lintas bulan (min. 2 karakter, max. 20 hasil); `receipt()` mengambil bukti struk satu transaksi milik user. |
| **Output** | `create`/`update`: JSON `{ status, message, new_notifications, data: { id, buku_tabungan_id, nominal } }`; `calendar`: JSON `{ periode, bulan_lampau, hari_dalam_bulan, hari, transaksi, ringkasan, skor_bulan }`; `search`: daftar `{ id, tanggal, keterangan, nominal }`; `receipt`: `{ id, bukti_pengeluaran }`. |
| **Tabel DB** | `tb_transaksi`, `tb_buku_tabungan`, `tb_anggaran`, `tb_kategori`, `tb_periode_anggaran`, `tb_notifikasi`, `tb_skor_bulanan`, `tb_system_logs`. |

```text
POST transaksi.php (create/update/delete)
   ├─► Validasi tanggal (<= today & >= DATE(buku.created_at)) + kesesuaian periode anggaran
   ├─► BEGIN / SAVEPOINT ─► SELECT ... FOR UPDATE (transaksi & buku)
   │      ├─► Gagal saldo / exception ─► ROLLBACK penuh
   │      └─► Sukses ─► UPDATE tb_transaksi + sesuaikan saldo tb_buku_tabungan ─► COMMIT
   └─► Jika bulan berjalan ─► NotificationService::evaluateBudget (bulan lampau dilewati)
```

---

## 4. Modul Notifikasi (`api/notifikasi.php`, `NotificationService`)

| Aspek | Rincian |
|---|---|
| **Input** | `GET/POST action=list`; `action=unread_count`; `POST action=mark_read` (`id`); `POST action=mark_all_read`; `POST/GET action=delete` (`id`). Evaluasi berjalan otomatis saat login user dan transaksi bulan berjalan. |
| **Proses / Logika** | 1. Hitung rasio pemakaian `u = terpakai / limit_efektif` pada bulan berjalan dan proyeksi akhir bulan (`BudgetPeriod::paceStatus`, mulai hari ke-5): `BUDGET_100` (`u >= 1.0`), `BUDGET_80` (`0.8 <= u < 1.0`), `BUDGET_KRITIS` (`u < 0.8` & pace `Kritis`), `BUDGET_WASPADA` (`u < 0.8` & pace `Waspada`).<br>2. Sisipkan via `INSERT IGNORE` dengan kunci unik `(user_id, anggaran_id, jenis, periode)`.<br>3. Semua query baca/ubah/hapus wajib memfilter `user_id = ?`. |
| **Output** | JSON daftar notifikasi terurut (`is_read ASC, created_at DESC, id DESC`) beserta `unread_count`. |
| **Tabel DB** | `tb_notifikasi`, `tb_anggaran`, `tb_periode_anggaran`, `tb_transaksi`. |

---

## 5. Modul Skor Kesehatan Finansial & Snapshot (`api/kesehatan_finansial.php`, `FinancialHealth`, `FinancialHealthService`, `SkorBulananService`)

| Aspek | Rincian |
|---|---|
| **Input** | `GET api/kesehatan_finansial.php?mode=me`, `GET api/dashboard.php?mode=user|admin`, `GET api/admin.php?action=users|user_summary`, serta pemanggilan internal `SkorBulananService::ensurePreviousMonth()` dari `BudgetPeriodService::ensureForUser()`. |
| **Proses / Logika** | Seluruh parameter rumus berada terpusat di `ScoringConfig::defaults()`:<br>1. **Indikator 1 — Ketahanan & Kecukupan Saldo (`w_saldo = 0.35`)**: `R = min(1, saldo / saldo_awal_bulan)`, `Q = min(1, (saldo / (pengeluaran_30h / 30)) / 60)`, **`K = min(1, min_buku(saldo_buku / sisa_limit_buku))`**. Nilai dasar `0.35*R + 0.45*Q + 0.20*K` (atau `0.5*R + 0.5*Q` bila `sisa_limit = 0`), **plus pembatasan saldo minus/habis** (`saldo_total <= 0 => S1 = 0`).<br>2. **Indikator 2 — Kepatuhan Anggaran Berbobot Tingkat & Laju (`w_anggaran = 0.40`)**: menggabungkan nilai pakai aktual `c_pakai` dan proyeksi akhir bulan `c_proyeksi` (`w_laju = 0.40` mulai hari ke-5) dengan pembobotan menurun `N..1` per tingkat; anggaran `tingkat_id = NULL` masuk ke `Tersier`.<br>3. **Indikator 3 — Komposisi 30 Hari (`w_komposisi = 0.25`)**: pengeluaran tanpa anggaran (`Bebas`) dan anggaran `NULL` dikelompokkan ke `Tersier`; toleransi kelebihan porsi `0.50`.<br>4. **Pelicinan Awal Bulan & Guardrail**: hari ke-1 s.d. ke-9 memadukan skor bulan ini dan `skor_bulan_lalu` (`a = min(1, day / 10)`). Jika seluruh buku bersaldo `<= 0`, skor akhir dibatasi maks. `39` (`guardrail = true`).<br>5. **Keyakinan & Penyebab Turun**: klasifikasi `Rendah`/`Sedang`/`Tinggi` (hari & transaksi 30h) serta peringkat poin hilang `penyebab_turun` per sumber.<br>6. **Snapshot Beku (`tb_skor_bulanan`)**: saat memasuki bulan baru (`>= FITUR_SKOR_BULANAN_MULAI`), skor akhir bulan sebelumnya disisipkan satu kali (`INSERT IGNORE`) dan **tidak pernah di-UPDATE**, walau transaksi bulan lampau diedit belakangan. |
| **Output** | JSON `{ periode, hari_ke, hari_total, score, status, skor_dasar, dihaluskan, guardrail, keyakinan, indicators, anggaran_detail, komposisi_tingkat, penyebab_turun, rekomendasi, skor_bulan_lalu }`. |
| **Tabel DB** | `tb_buku_tabungan`, `tb_tingkat_anggaran`, `tb_anggaran`, `tb_periode_anggaran`, `tb_transaksi`, `tb_skor_bulanan`. |

---

## 6. Modul Buku Tabungan (`api/buku_tabungan.php`, `BukuTabunganService`)

| Aspek | Rincian |
|---|---|
| **Input** | `GET api/buku_tabungan.php` (daftar buku + `budgets`); `POST api/buku_tabungan.php` (`action=create` atau default: `nama_buku`, `saldo_awal`); `POST api/buku_tabungan.php?action=update` (`id`, `nama_buku`, `saldo_awal`); `POST/DELETE action=delete` (`id`). |
| **Proses / Logika** | 1. `create`: validasi `nama_buku` tidak kosong (maks. 50 karakter) dan `saldo_awal >= 0`; simpan buku dengan `saldo_saat_ini = saldo_awal`; tulis log sistem.<br>2. `update` (**`B1`**): dalam transaksi DB + `SELECT ... FOR UPDATE`, kunci baris buku milik `user_id`, validasi nama baru & `saldo_awal >= 0`, hitung total transaksi aktual buku (`SUM(nominal)` di `tb_transaksi`) dan set **`saldo_saat_ini = saldo_awal - total_transaksi`**. Tolak dengan rollback bila hasil `saldo_saat_ini < 0`. Catat log perubahan (termasuk selisih saldo awal).<br>3. `delete`: tolak jika buku bukan milik user, hapus buku dan catat log. |
| **Output** | JSON `{ status: 'success'|'error', message, data: { id, nama_buku, saldo_awal, saldo_saat_ini } }`. |
| **Tabel DB** | `tb_buku_tabungan`, `tb_transaksi` (read-only aggregasi saat edit), `tb_system_logs`. |

---

## 7. Modul Peran Admin & Super Admin (`api/admin.php`, `api/auth.php`, `AdminRoleService`, `AuthService`)

| Aspek | Rincian |
|---|---|
| **Input** | `POST api/admin.php?action=promote` (`user_id` target); `POST api/auth.php?action=delete_account`; seluruh endpoint admin (`api/admin.php`, `api/dashboard.php?mode=admin`, `api/kategori.php` create/delete). |
| **Proses / Logika** | 1. **Verifikasi Peran dari DB (`A2`, `AdminRoleService::requireAdminFromDb`)**: setiap endpoint admin memeriksa `role` & `is_super_admin` langsung dari `tb_user` (bukan hanya `$_SESSION`), sekaligus menyegarkan `$_SESSION['role']` dan `$_SESSION['is_super_admin']` jika berubah.<br>2. **Pengangkatan Admin (`A4/A5`, `AdminRoleService::promote`)**: hanya diizinkan bila pemanggil memiliki `is_super_admin = 1` (admin biasa & user ditolak dengan HTTP 403). Target harus ada dan ber-`role = 'user'`; diperbarui ke `role = 'admin'` (`is_super_admin` tetap `0`) dan dicatat ke `tb_system_logs`.<br>3. **Proteksi Hapus Akun (`A6`, `AuthService::deleteAccount`)**: di dalam transaksi + `FOR UPDATE`, tolak jika pemanggil adalah `is_super_admin = 1` terakhir di sistem. |
| **Output** | JSON `{ status: 'success', message, data: { id, role, is_super_admin } }` pada `promote`, atau HTTP `403` / `400` jika tidak berwenang. |
| **Tabel DB** | `tb_user`, `tb_system_logs`. |

---

## 8. Modul Chat Pengguna ↔ Administrator (`api/chat.php`, `ChatService`)

| Aspek | Rincian |
|---|---|
| **Input** | `POST action=send` (`message`, dan `user_id` bila pengirim `admin`, wajib header `X-CSRF-Token`); `POST action=mark_read` (`user_id` bila `admin`, wajib `X-CSRF-Token`); `GET action=history` (`user_id` bila `admin`); `GET action=unread` (khusus `user`); `GET action=conversations` (khusus `admin`). |
| **Proses / Logika** | 1. Validasi `$_SESSION['user_id']` dan baca peran aktual (`'user'` / `'admin'`) langsung dari `tb_user`.<br>2. Seluruh request `POST` diverifikasi dengan `hash_equals($_SESSION['chat_csrf_token'], $_SERVER['HTTP_X_CSRF_TOKEN'])` (`403` bila tidak cocok).<br>3. `ChatService::send`: validasi teks non-kosong maks. 2.000 karakter UTF-8, pastikan target percakapan ber-`role = 'user'`, simpan ke `tb_chat_messages`.<br>4. `ChatService::markRead`: menandai pesan dari pihak lawan sebagai `is_read = 1`.<br>5. `ChatService::history`: mengambil maksimal 200 pesan terbaru secara kronologis (`ORDER BY id ASC`), terisolasi per `user_id`.<br>6. `ChatService::conversations`: daftar seluruh pengguna `role = 'user'` beserta cuplikan pesan terakhir dan hitungan pesan belum dibaca. |
| **Output** | JSON `{ status: 'success'|'error', data?, message? }` dengan HTTP status `200`, `201`, `400`, `401`, `403`, `404`, `405`, `422`, atau `500`. |
| **Tabel DB** | `tb_chat_messages`, `tb_user`. |
