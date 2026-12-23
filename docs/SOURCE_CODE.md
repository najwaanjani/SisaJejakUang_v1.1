# Dokumentasi Source Code — SisaJejakUang v2

Dokumen ini menjelaskan struktur dan fungsi seluruh file backend (`lib/*.php`, `api/*.php`, `database/`) serta fungsi inti JavaScript di [app.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app.php) setelah tahap perbaikan P1–P5.

---

## 1. Lapisan Konfigurasi, Domain & Service (`lib/*.php`)

### `lib/config.php` & `lib/autoload.php`
- `lib/config.php` — Mendefinisikan konstanta `FITUR_SKOR_BULANAN_MULAI = '2026-12'` sebagai batas awal pembuatan snapshot skor bulanan.
- `lib/autoload.php` — Memuat `lib/config.php`, menetapkan timezone `Asia/Jakarta`, dan mendaftarkan `spl_autoload_register` untuk seluruh kelas di `lib/`.

### `lib/ScoringConfig.php`
- `defaults(): array` — Sumber tunggal seluruh parameter rumus v2 (bobot indikator `0.35/0.40/0.25`, bobot sub-saldo `R/Q/K = 0.35/0.45/0.20`, bobot laju `w_laju = 0.40` mulai hari ke-5, pelicinan `hari_pelicinan = 10`, batas saldo habis `skor_maks_saldo_habis = 39`, ambang status `70/40`, toleransi komposisi `0.50`, ambang keyakinan data, dan `tingkat_fallback = 'Tersier'`). Tidak ada angka rumus yang ditanam keras di luar file ini.

### `lib/FinancialHealth.php`
Kelas domain murni perhitungan skor kesehatan finansial (tanpa ketergantungan DB/sesi/waktu sistem).
- `budgetScore(float $used, float $limit, ?array $cfg = null): float` — Nilai kepatuhan (`0.0..1.0`) berdasar rasio `u = used / limit`.
- `budgetScorePace(float $used, float $limit, int $day, int $daysInMonth, ?array $cfg = null): array` — Mengembalikan `c`, `c_pakai`, `c_proyeksi`, `w_laju`, dan `proyeksi` (`c = (1 - w_laju)*c_pakai + w_laju*c_proyeksi` mulai hari ke-5; `w_laju = 0` pada hari 1–4).
- `tierWeights(array $tiers): array` — Mengurutkan tingkat menurut `(urutan, id)` lalu memberi bobot menurun `N..1`.
- `saldoIndicator(array $books, float $saldoAwalBulan, float $pengeluaran30h, ?array $cfg = null): array` — Mengembalikan `score, r, q, k, min_buku_rasio, r_runway_hari`. Jika total saldo `<= 0` maka `score = 0.0`.
- `anggaranIndicator(array $budgets, int $day, int $daysInMonth, ?array $cfg = null): array` — Skor kepatuhan berbobot tingkat menggunakan `budgetScorePace`.
- `komposisiIndicator(array $tiers, ?array $cfg = null): array` — Skor komposisi 30 hari terhadap `batas_porsi` tiap tingkat.
- `status(?int $score, ?array $cfg = null): string` — Memetakan skor ke `'Sehat'`, `'Waspada'`, `'Kritis'`, atau `'Belum ada data'`.
- `confidence(int $hariTercatat, int $jumlahTrx, ?array $cfg = null): string` — Mengklasifikasikan keyakinan data (`'Rendah'`, `'Sedang'`, `'Tinggi'`).
- `penalties(array $ind, array $s1, array $budgetDetail, array $komposisiDetail, ?array $cfg = null): array` — Menghitung daftar penyebab skor turun (`poin_hilang`) terurut menurun.
- `calculate(array $in, ?array $cfg = null): array` — Menghitung skor akhir dengan pembagian ulang bobot, pelicinan awal bulan, guardrail saldo habis, status, keyakinan, dan penyebab turun.

### `lib/BudgetPeriod.php`
Kelas domain murni perhitungan rollover bulanan dan status laju pengeluaran.
- `next(...)`, `periodKey(...)`, `monthsBetween(...)`, `projectedSpend(...)`, `paceStatus(...)` (membaca ambang hari & batas laju dari `ScoringConfig`).

### `lib/Recommendations.php`
- `build(array $ctx): array` — Menyusun hingga 3 kalimat rekomendasi berbasis keparahan (anggaran `Terlampaui`, tingkat melebihi `batas_porsi`, laju `Kritis`/`Waspada`, dan estimasi runway `< 30` hari), termasuk saat `guardrail = true`.

### `lib/KalenderFormat.php`
Helper murni tampilan kalender harian.
- `labelK(float $nominal): string` — Memformat nominal menjadi label ringkas (`0`, `500`, `25k`, `1,2jt`).
- `level(float $nominal, float $maxHarian): int` — Menentukan level warna intensitas harian (`0..4`).

### `lib/SkorBulananService.php`
Pengelolaan snapshot beku skor bulanan pada `tb_skor_bulanan`.
- `get(PDO $pdo, int $userId, string $periode): ?array` — Mengambil satu snapshot beserta decode JSON `rincian`.
- `ensurePreviousMonth(PDO $pdo, int $userId, ?DateTimeImmutable $today = null): void` — Jika bulan sebelumnya `>= FITUR_SKOR_BULANAN_MULAI` belum memiliki baris di `tb_skor_bulanan`, menghitung kondisi per akhir bulan tersebut dan menyisipkannya sekali (`INSERT IGNORE`) tanpa pernah meng-`UPDATE` snapshot yang sudah ada.

### `lib/TingkatService.php`
- `seedDefaults`, `ensureDefaults`, `getDefaultSekunderId`, **`fallbackTierId`** (mengambil ID tingkat `Tersier` / urutan terbesar), `list`, `create`, `update`, `delete`.

### `lib/BudgetPeriodService.php`
- `ensureForUser`, `ensurePeriodOnCreate`, `updateLimitDasar` — Memastikan seluruh periode bulanan dan memanggil `SkorBulananService::ensurePreviousMonth()` saat rollover memasuki bulan baru.

### `lib/FinancialHealthService.php`
- `forUser(PDO $pdo, int $userId, ?DateTimeImmutable $asOf = null, bool $includeLastMonth = true, bool $ensureCurrent = true): array` — Mengagregasi data buku (beserta `sisa_limit`), pengeluaran 30 hari + hari/transaksi tercatat, anggaran (`tingkat_id NULL => Tersier`), membaca `skor_bulan_lalu` dari `SkorBulananService::get()`, memanggil `FinancialHealth::calculate()` dan `Recommendations::build()`.

### `lib/AnggaranService.php`
- `listByBook`, `create`, `update`, `delete` — Menyimpan `tingkat_id` sebagai `NULL` bila kosong, menyinkronkan `tb_periode_anggaran` bulan berjalan, dan mengembalikan `tingkat_otomatis` serta `periode_pertama`.

### `lib/TransaksiService.php`
- `validateDate`, `saveReceipt`, `list`, `create`, `update`, `delete` — Mendukung transaksi lintas bulan (`>= DATE(buku.created_at)` dan `<= today`) dengan validasi kesesuaian `periode_pertama` anggaran, update saldo atomik + `SAVEPOINT` + `SELECT ... FOR UPDATE`, serta pemicuan `NotificationService::evaluateBudget()` hanya untuk bulan berjalan.

### `lib/DailyExpenseService.php`
- `month(PDO $pdo, int $userId, ?string $periode = null, ?DateTimeImmutable $today = null): array` — Data kalender bulanan (agregasi harian `label_k` & `level`, daftar transaksi, `ringkasan`, dan `skor_bulan`).
- `search(PDO $pdo, int $userId, string $q, int $limit = 20): array` — Pencarian transaksi lintas semua bulan berdasarkan keterangan (min. 2 karakter).
- `receipt(PDO $pdo, int $userId, int $trxId): ?string` — Mengambil bukti struk transaksi milik user.

### `lib/BukuTabunganService.php`
- `list`, `create`, `update` (mengubah `nama_buku` dan `saldo_awal` serta menghitung ulang `saldo_saat_ini = saldo_awal - total_transaksi` secara atomik, tolak bila negatif), `delete`.

### `lib/AdminRoleService.php`
- `requireAdminFromDb(PDO $pdo, int $userId): array` — Verifikasi peran admin langsung dari `tb_user` dan sinkronisasi sesi.
- `promote(PDO $pdo, int $actorId, int $targetId): array` — Mengangkat `user` menjadi `admin` khusus oleh `is_super_admin = 1` dan menulis audit log.

### `lib/ChatService.php`
- `send(...)` — Menyimpan pesan chat baru (`user` ke admin atau `admin` ke user target `role='user'`) dengan panjang maksimal 2.000 karakter UTF-8.
- `markRead(...)` — Menandai pesan dari pihak lawan pada satu percakapan sebagai sudah dibaca (`is_read = 1`).
- `history(...)` — Mengambil maksimal 200 pesan terbaru secara kronologis (`ORDER BY id ASC`) untuk percakapan pengguna terkait.
- `unreadForUser(...)` & `conversations(...)` — Menghitung badge belum dibaca pengguna serta menyusun daftar percakapan seluruh pengguna untuk administrator.

### `lib/NotificationService.php`, `lib/AuthService.php`, `lib/DashboardService.php`, `lib/SystemLogger.php`
- `NotificationService` — Evaluasi 4 notifikasi unik per periode berjalan + CRUD baca/hapus milik user.
- `AuthService` — `register()` aman (menolak `role != 'user'`) dan `deleteAccount()` yang menolak penghapusan `is_super_admin = 1` terakhir sebelum menghapus seluruh dependensi FK termasuk `tb_skor_bulanan` dan `tb_chat_messages`.
- `DashboardService` — Statistik admin (`adminOverview`, `adminUsers` lengkap dengan `role` & `is_super_admin`, `adminUserSummary`) dan `userOverview`.
- `SystemLogger` — Penulisan `tb_system_logs`.

---

## 2. Lapisan Endpoint API (`api/*.php`)

| Berkas | Tanggung Jawab |
|---|---|
| `api/auth.php` | `login` (menyimpan `is_super_admin` ke sesi, menjalankan `ensureForUser`, `ensurePreviousMonth`, & `evaluateAll`), `register`, `logout`, `delete_account`, `update_account`, `check`. |
| `api/tingkat_anggaran.php` | `list`, `create`, `update`, `delete` melalui `TingkatService`. |
| `api/buku_tabungan.php` | `GET` daftar buku + `budgets` dari `AnggaranService::listByBook`; `POST` `create`, `update`, `delete` melalui `BukuTabunganService`. |
| `api/anggaran.php` | `create`, `update`, `delete` melalui `AnggaranService` (mendukung `tingkat_id: null`). |
| `api/transaksi.php` | `GET` (`list`, `action=calendar`, `action=search`, `action=receipt`) dan `POST` (`create`, `update`, `delete`). |
| `api/notifikasi.php` | `list`, `unread_count`, `mark_read`, `mark_all_read`, `delete` melalui `NotificationService`. |
| `api/chat.php` | Endpoint chat dua arah `send`, `mark_read`, `history`, `unread`, `conversations` melalui `ChatService` dengan verifikasi peran DB & proteksi CSRF `X-CSRF-Token`. |
| `api/kesehatan_finansial.php` | `GET ?mode=me` memanggil `FinancialHealthService::forUser`. |
| `api/dashboard.php` | `GET ?mode=user` dan `?mode=admin` (verifikasi `AdminRoleService::requireAdminFromDb`). |
| `api/kategori.php` | Kategori master (admin terverifikasi DB via `AdminRoleService::requireAdminFromDb`) & kategori kustom user. |
| `api/admin.php` | Endpoint khusus admin terverifikasi DB: `logs`, `users`, `user_summary`, `promote` (khusus `is_super_admin = 1`), dan `dump_sql` (mengekspor seluruh 11 tabel termasuk `tb_skor_bulanan` dan `tb_chat_messages`). |

---

## 3. Lapisan Database (`database/`)

- [database/schema.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/schema.sql) — Skema penuh 11 tabel (`tb_user` dengan `is_super_admin`, `tb_buku_tabungan`, `tb_tingkat_anggaran`, `tb_anggaran` dengan `tingkat_id NULL`, `tb_periode_anggaran`, `tb_kategori`, `tb_transaksi`, `tb_notifikasi`, `tb_skor_bulanan`, `tb_chat_messages`, `tb_system_logs`).
- [database/migrations/003_perbaikan_v2.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/migrations/003_perbaikan_v2.sql) — Migrasi idempoten v2 perbaikan (`tingkat_id` nullable, tabel `tb_skor_bulanan`, kolom `is_super_admin`).
- [database/migrations/004_chat_messages.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/migrations/004_chat_messages.sql) & [database/chat_messages.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/chat_messages.sql) — Definisi tabel `tb_chat_messages`.
- [database/seed_test.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/seed_test.sql) — Seed uji contoh baku v2 §4.9 (nilai skor target **82 Sehat**).

---

## 4. Fungsi JavaScript Inti di `app.php`

| Kelompok | Fungsi Inti |
|---|---|
| **Keamanan & Utilitas** | `esc(str)` (`innerHTML` ter-escape di semua template), `safeSetText`, `safeSetHTML`, `formatIDR`, `formatDate`, `toLocalDateStr`, `showToast`, `setupDelegatedListeners`. |
| **Autentikasi & Sesi** | `switchTab`, `handleAuthSubmit`, `handleEditAccountSubmit`, `handleLogout`, `handleDeleteAccount`. |
| **Navigasi & Responsif** | `renderSidebars` (dock desktop, pane link, `#mobile-bottom-nav`, toggle `#mobile-fab-trx` & `#mobile-admin-chat-btn`, sinkronisasi `#mobile-top-header`), `switchRole`, `showUserPage`, `showAdminPage`, `openModal`, `closeModal`. |
| **Data Loader & State** | `loadData(targetRole)` (mengambil kategori, buku, transaksi, tingkat, notifikasi, skor kesehatan, dan data kalender `calendarMonth` dalam `Promise.all`), `saveAndRefresh`, `getMonthNameID`. |
| **Dashboard User** | `renderUserDashboard` (skor v2, keyakinan data, catatan pelicinan/guardrail, kontribusi 3 indikator, top-3 penyebab turun, rekomendasi, komposisi 30 hari full-width tanpa grafik 7 hari user). |
| **Tabungan, Anggaran & Tingkat** | `renderUserAccounts`, `openCreateAccountModal`, `openEditAccountModal`, `updateAccountBalancePreview`, `openAddBudgetModal`, `openEditBudgetModal`, `deleteBudget`, `openManageTiersModal`, `renderTiersTable`, `editTier`, `deleteTier`, `populateBudgetTierSelect` (default `Otomatis (Tersier)`). |
| **Kalender, Transaksi & Buku Besar** | `loadExpenseCalendar`, `renderExpenseCalendar`, `shiftCalendarMonth`, `jumpCalendarMonth`, `resetCalendarToCurrentMonth`, `openCalendarDayModal` (bottom sheet `< md`), `openSnapshotSummaryModal`, `handleCalendarSearchInput`, `openNewTransactionModal`, `applyTrxDateBounds`, `handleTrxDateOrAccountChange`, `editTransaction`, `deleteTransaction`, `viewReceipt`, `renderUserLedger`, `viewLedgerDetails`, `previewLedgerPDF`, `downloadLedgerPDF`. |
| **Notifikasi & Kategori** | `renderUserNotifications`, `markNotificationRead`, `markAllNotificationsRead`, `deleteNotification`, `renderUserCategoriesList`, `deleteUserCategory`. |
| **Chat Pengguna ↔ Admin** | `chatApi`, `formatChatTimestamp`, `renderChatMessages`, `setChatBadge`, `refreshUserChat`, `toggleUserChat`, `loadAdminChatConversations`, `openAdminChat`, `refreshAdminChat`, `submitChatMessage`, `setupChatForms`, `startChatUpdates` (polling 5 detik). |
| **Mode Admin** | `loadAdminEcosystemStats`, `renderAdminEcosystemStats` (termasuk `#admin-weekly-chart`), `loadAdminUsers`, `renderAdminUsersTable` (`roleBadgeHtml`, tombol `Jadikan Admin` untuk `is_super_admin`), `promoteUserToAdmin`, `openUserSummary`, `renderUserSummary`, `loadAdminLogs`, `downloadSQLScript`. |
