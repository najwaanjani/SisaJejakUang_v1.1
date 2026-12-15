# Dokumentasi Source Code — SisaJejakUang v2

Dokumen ini menjelaskan struktur dan fungsi seluruh file backend (`lib/*.php`, `api/*.php`) serta fungsi inti JavaScript di `app.php`.

---

## 1. Lapisan Service & Domain (`lib/*.php`)

### `lib/autoload.php`
Mengatur timezone default PHP ke `Asia/Jakarta` dan mendaftarkan `spl_autoload_register` untuk memuat kelas sederhana dari folder `lib/` secara otomatis.

### `lib/FinancialHealth.php`
Kelas domain murni perhitungan skor kesehatan finansial (tanpa dependensi database/sesi/waktu sistem).
- `budgetScore(float $used, float $limit): float` — Menghitung nilai kepatuhan satu pos anggaran (`0.0..1.0`) berdasarkan rasio pemakaian `u = used / limit`.
- `tierWeights(array $tiers): array` — Mengurutkan tingkat menurut `(urutan, id)` lalu memberi bobot menurun `N..1`.
- `saldoIndicator(bool $hasBooks, float $saldoSekarang, float $saldoAwalBulan, float $pengeluaran30h): ?float` — Menghitung skor Ketahanan Saldo (`0..100`) atau `null` jika tidak memiliki buku tabungan.
- `anggaranIndicator(array $budgets): ?float` — Menghitung skor Kepatuhan Anggaran berbobot tingkat (`0..100`) atau `null` jika tidak ada anggaran valid (`limit_efektif > 0`).
- `komposisiIndicator(array $tiers): ?float` — Menghitung skor Komposisi Pengeluaran 30 hari terhadap `batas_porsi` tiap tingkat (`0..100`) atau `null` bila belum ada pengeluaran.
- `status(?int $score): string` — Memetakan skor ke `'Sehat'` (`>=70`), `'Waspada'` (`40..69`), `'Kritis'` (`<40`), atau `'Belum ada data'` (`null`).
- `calculate(array $in): array` — Menggabungkan ketiga indikator dengan pembagian ulang bobot otomatis saat ada indikator yang bernilai `null`.

### `lib/BudgetPeriod.php`
Kelas domain murni perhitungan rollover bulanan dan proyeksi laju pengeluaran.
- `next(float $limitDasar, float $limitEfektifLalu, float $terpakaiLalu): array` — Menghitung `bawa_sisa` (`min(sisaLalu, 0.5 * limitDasar)`) dan `limit_efektif` untuk bulan baru.
- `periodKey(DateTimeInterface $d): string` — Memformat tanggal ke kunci periode `YYYY-MM`.
- `monthsBetween(string $fromKey, string $toKey): array` — Menghasilkan daftar periode inklusif berurutan (mendukung pergantian tahun).
- `projectedSpend(float $used, int $day, int $daysInMonth): float` — Memproyeksikan pemakaian hingga akhir bulan.
- `paceStatus(float $used, float $limit, int $day, int $daysInMonth): string` — Mengembalikan `'Terlampaui'`, `'Normal'` (sebelum hari ke-5 atau proyeksi aman), `'Waspada'`, atau `'Kritis'` (proyeksi `>= 1.2 * limit`).

### `lib/Recommendations.php`
Pembangun daftar rekomendasi berbasis aturan (maksimal 3 kalimat berbahasa Indonesia).
- `build(array $ctx): array` — Mengurutkan rekomendasi berdasarkan keparahan: (1) anggaran `Terlampaui`, (2) tingkat melebihi `batas_porsi`, (3) anggaran berstatus laju `Kritis`/`Waspada`, (4) estimasi ketahanan saldo `< 30` hari, dan pesan default positif bila seluruhnya terkendali.

### `lib/SystemLogger.php`
Helper audit aktivitas terpusat.
- `write(PDO $pdo, string $actor, string $action, string $status = 'success'): void` — Menulis entri log ke `tb_system_logs` dengan pemotongan panjang string yang aman.

### `lib/TingkatService.php`
Pengelolaan CRUD `tb_tingkat_anggaran` per pengguna.
- `seedDefaults(PDO $pdo, int $userId): void` — Menyisipkan `Primer` (1, `null`), `Sekunder` (2, `30%`), `Tersier` (3, `20%`) dengan `INSERT IGNORE`.
- `ensureDefaults(PDO $pdo, int $userId): void` — Lazy initialization tingkat bawaan untuk user lama.
- `getDefaultSekunderId(PDO $pdo, int $userId): int` — Mengambil ID tingkat bawaan `Sekunder`.
- `list(PDO $pdo, int $userId): array` — Daftar tingkat milik user beserta `usage_count`.
- `create(PDO $pdo, int $userId, string $nama, int $urutan, ?float $batasPorsi): array` — Validasi nama unik per user, rentang urutan & batas porsi, lalu insert.
- `update(PDO $pdo, int $userId, int $id, string $nama, int $urutan, ?float $batasPorsi): array` — Mengubah tingkat kustom atau hanya `batas_porsi` untuk tingkat bawaan.
- `delete(PDO $pdo, int $userId, int $id): string` — Menolak penghapusan tingkat bawaan dan tingkat yang masih dipakai di `tb_anggaran`.

### `lib/BudgetPeriodService.php`
Sinkronisasi baris periode bulanan di `tb_periode_anggaran`.
- `ensureForUser(PDO $pdo, int $userId, ?DateTimeImmutable $today = null): void` — Membuat dan melakukan *backfill* rollover berantai untuk seluruh bulan yang terlewat hingga bulan `$today`.
- `ensurePeriodOnCreate(PDO $pdo, int $anggaranId, float $batasLimit, ?DateTimeImmutable $today = null): void` — Inisialisasi periode bulan berjalan saat anggaran baru dibuat (`bawa_sisa = 0`).
- `updateLimitDasar(PDO $pdo, int $anggaranId, float $newLimitDasar, ?DateTimeImmutable $today = null): void` — Memperbarui `limit_dasar` dan `limit_efektif` hanya pada periode berjalan.

### `lib/FinancialHealthService.php`
Orkestrasi data basis data untuk perhitungan skor kesehatan finansial terpusat.
- `forUser(PDO $pdo, int $userId, ?DateTimeImmutable $asOf = null, bool $includeLastMonth = true): array` — Mengumpulkan data buku tabungan, pengeluaran 30 hari dan 7 hari, bobot tingkat, pemakaian anggaran periode acuan, komposisi 30 hari (transaksi tanpa anggaran masuk ke tingkat urutan terbesar), menghitung skor lewat `FinancialHealth::calculate`, menyusun rekomendasi lewat `Recommendations::build`, serta merekonstruksi skor akhir bulan sebelumnya (`skor_bulan_lalu`).

### `lib/NotificationService.php`
Evaluasi pemicu peringatan anggaran dan CRUD `tb_notifikasi`.
- `evaluateBudget(PDO $pdo, int $userId, int $anggaranId, ?DateTimeImmutable $today = null): array` — Mengecek rasio pemakaian dan laju anggaran, lalu menyisipkan notifikasi `BUDGET_100`, `BUDGET_80`, `BUDGET_KRITIS`, atau `BUDGET_WASPADA` secara idempoten (`INSERT IGNORE`).
- `evaluateAll(PDO $pdo, int $userId, ?DateTimeImmutable $today = null): array` — Mengevaluasi semua anggaran milik user.
- `list(PDO $pdo, int $userId): array` — Daftar notifikasi milik user.
- `unreadCount(PDO $pdo, int $userId): int` — Jumlah notifikasi belum dibaca.
- `markRead(PDO $pdo, int $userId, int $notifId): bool`, `markAllRead(PDO $pdo, int $userId): int`, `delete(PDO $pdo, int $userId, int $notifId): bool` — Pembaruan status baca dan penghapusan milik user.

### `lib/AnggaranService.php`
Pengelolaan CRUD anggaran berorientasi periode berjalan.
- `listByBook(PDO $pdo, int $userId, int $bukuTabunganId, ?DateTimeImmutable $today = null): array` — Payload lengkap format 7.3 per buku tabungan.
- `create(...)`, `update(...)`, `delete(...)` — Validasi kepemilikan buku & saldo, pengelolaan `tb_periode_anggaran`, dan pencatatan log sistem.

### `lib/TransaksiService.php`
Pengelolaan transaksi atomik dengan perlindungan `SELECT ... FOR UPDATE` dan transaksi DB / `SAVEPOINT`.
- `validateDate(string $tanggal, ?DateTimeImmutable $today = null): string` — Validasi format tanggal, tolak tanggal masa depan serta bulan yang sudah ditutup (`ALLOW_BACKDATE_CLOSED_PERIOD = false`).
- `saveReceipt(?string $buktiRaw, ?string $rootDir = null): ?string` — Mendekode gambar struk base64 ke `<root>/uploads/receipts/`.
- `list(...)`, `create(...)`, `update(...)`, `delete(...)` — Operasi CRUD transaksi dengan pembaruan saldo buku tabungan atomik, rollback penuh bila gagal, serta pemicuan `NotificationService::evaluateBudget`.

### `lib/AuthService.php`
- `register(PDO $pdo, array $input): int` — Registrasi aman (menolak `role != 'user'`, hash password dengan `password_hash`, seed kategori bawaan dan `TingkatService::seedDefaults`).
- `deleteAccount(PDO $pdo, int $userId, string $email): void` — Penghapusan akun menyeluruh dalam transaksi DB/savepoint mengikuti urutan dependensi FK (`tb_notifikasi` -> `tb_periode_anggaran` -> `tb_transaksi` -> `tb_anggaran` -> `tb_buku_tabungan` -> `tb_tingkat_anggaran` -> `tb_kategori` -> `tb_user`).

### `lib/DashboardService.php`
- `adminOverview(PDO $pdo, ?DateTimeImmutable $today = null): array` — Statistik ekosistem admin (transaksi hari ini, total user, total saldo, rata-rata skor user yang memiliki skor, kepatuhan anggaran periode berjalan, komparasi Kebutuhan vs Keinginan, tren 7 hari).
- `userOverview(PDO $pdo, int $userId, ?DateTimeImmutable $today = null): array` — Agregasi saldo, pengeluaran bulan ini, total limit, skor kesehatan (`FinancialHealthService::forUser`), komposisi prioritas, dan 10 transaksi terakhir.
- `adminUsers(PDO $pdo, ?DateTimeImmutable $today = null): array` — Daftar pengguna beserta skor & status konsisten dengan dashboard user.
- `adminUserSummary(PDO $pdo, int $targetId, ?DateTimeImmutable $today = null): array` — Ringkasan keuangan satu user untuk modal audit admin.

---

## 2. Lapisan Endpoint API (`api/*.php`)

| Berkas | Tanggung Jawab |
|---|---|
| `api/auth.php` | Autentikasi (`login` dengan `session_regenerate_id(true)` + hook rollover/notifikasi saat login user, `register` lewat `AuthService::register`, `logout`, `delete_account` lewat `AuthService::deleteAccount`, `update_account`, `check`). |
| `api/tingkat_anggaran.php` | Endpoint tipis untuk `list`, `create`, `update`, `delete` memanggil `TingkatService`. |
| `api/buku_tabungan.php` | `GET` memastikan tingkat & periode lalu memuat buku berserta `budgets` berformat 7.3 dari `AnggaranService::listByBook`; `POST`/`DELETE` untuk buat & hapus buku tabungan. |
| `api/anggaran.php` | Endpoint tipis `create`, `update`, `delete` memanggil `AnggaranService`. |
| `api/transaksi.php` | Endpoint tipis `GET` list dan `POST` `create`/`update`/`delete` memanggil `TransaksiService`. |
| `api/notifikasi.php` | Endpoint tipis `list`, `unread_count`, `mark_read`, `mark_all_read`, `delete` memanggil `NotificationService`. |
| `api/kesehatan_finansial.php` | Endpoint baca `?mode=me` memanggil `FinancialHealthService::forUser`. |
| `api/dashboard.php` | Endpoint `?mode=user` dan `?mode=admin` memanggil `DashboardService` (tanpa query OCR). |
| `api/kategori.php` | Kelola kategori master (khusus admin) dan kategori kustom (milik user). |
| `api/admin.php` | Endpoint khusus admin: `logs`, `users` (`DashboardService::adminUsers`), `user_summary` (`DashboardService::adminUserSummary`), dan `dump_sql` (mengekspor seluruh 9 tabel skema v2 termasuk `tb_tingkat_anggaran`, `tb_periode_anggaran`, `tb_notifikasi`). |

---

## 3. Fungsi JavaScript Inti di `app.php`

| Kelompok | Fungsi Inti |
|---|---|
| **Keamanan & Utilitas** | `esc(str)` (escape HTML untuk template `innerHTML`), `safeSetText`, `safeSetHTML`, `formatIDR`, `formatDate`, `toLocalDateStr`, `showToast`, `setupDelegatedListeners`. |
| **Autentikasi & Sesi** | `switchTab`, `handleAuthSubmit`, `handleEditAccountSubmit`, `handleLogout`, `handleDeleteAccount`. |
| **Navigasi & Responsif** | `renderSidebars` (mengisi dock desktop, pane link, `#mobile-bottom-nav`, toggle `#mobile-fab-trx`, sinkronisasi `#mobile-top-header`), `switchRole`, `showUserPage`, `showAdminPage`, `openModal`, `closeModal`. |
| **Data Loader & State** | `loadData(targetRole)` (mengambil dashboard, buku tabungan, tingkat anggaran, transaksi, kategori, kesehatan finansial, dan notifikasi), `saveAndRefresh`, `getMonthNameID`. |
| **Dashboard User & Grafik** | `renderUserDashboard` (kartu skor terpusat, status, 3 indikator, `Hari ke-X`, `Bulan lalu`, rekomendasi, komposisi 30 hari, grafik 7 hari), `renderWeeklyLineChartSvg` (SVG adaptif desktop & 360 px). |
| **Tabungan, Anggaran & Tingkat** | `renderUserAccounts`, `openAddBudgetModal`, `openEditBudgetModal`, `deleteBudget`, `openManageTiersModal`, `renderTiersTable`, `editTier`, `deleteTier`, `populateBudgetTierSelect`. |
| **Transaksi & Buku Besar** | `openNewTransactionModal`, `applyTrxDateBounds`, `editTransaction`, `deleteTransaction`, `renderUserTransactions`, `renderUserLedger`, `viewLedgerDetails`, `previewLedgerPDF`, `downloadLedgerPDF`. |
| **Notifikasi & Kategori** | `renderUserNotifications`, `markNotificationRead`, `markAllNotificationsRead`, `deleteNotification`, `renderUserCategoriesList`, `deleteUserCategory`. |
| **Mode Admin** | `loadAdminEcosystemStats`, `renderAdminEcosystemStats`, `loadAdminUsers`, `renderAdminUsersTable`, `openUserSummary`, `renderUserSummary`, `loadAdminLogs`, `renderAdminDashboardLogs`, `renderAdminLogsFullTable`, `downloadSQLScript`. |
