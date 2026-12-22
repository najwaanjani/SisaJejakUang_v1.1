# Dokumentasi Source Code — SisaJejakUang v2 (Laravel 9 + Inertia Vue 3)

Dokumen ini memetakan arsitektur kode aplikasi pasca migrasi penuh dari native PHP ke **Laravel 9 (`PHP 8.0.30`) + Inertia.js + Vue 3 + Vite + Tailwind CSS**.

---

## 1. Struktur Direktori Utama

- `app/Domain/` — Aturan bisnis murni dan perhitungan deterministik (tanpa dependensi DB/HTTP).
- `app/Services/` — Layanan domain & transaksi atomik PDO (`SELECT ... FOR UPDATE`, `SAVEPOINT`, rollback).
- `app/Models/` — 14 model Eloquent terpetakan ke tabel `tb_*` di `db_sisajejakuang` (termasuk `Pemasukan`, `BukuTabunganMember`, dan `BukuTabunganInvitation`).
- `app/Http/Middleware/` — Proteksi role (`EnsureAdmin`, `EnsureSuperAdmin`) & shared data Inertia (`HandleInertiaRequests`).
- `app/Http/Requests/` — FormRequest validasi input Auth, User (`StoreBatchIncomeRequest`, `StoreBookShareInviteRequest`, dll.), Category, dan Chat.
- `app/Http/Controllers/` — Controller Inertia, email invitation (`BookShareController` + `BookShareInvitationMail`), pemasukan batch (`IncomeController`), & endpoint JSON (`AuthController`, `ChatController`, `User/*`, `Admin/*`).
- `routes/web.php` — Definisi 59 route aplikasi (Landing, Guest Auth, User Mode + Incomes/Sharing/Exports, Chat, dan Prefix `/admin`).
- `database/migrations/` — Migrasi idempoten (`hasTable` guard + penyesuaian `uq_notif_user` untuk kolaborasi) yang kompatibel penuh dengan skema `db_sisajejakuang`.
- `resources/views/` — `landing.blade.php` (halaman publik Bootstrap) & `app.blade.php` (root container `@inertia` + `@vite`).
- `resources/js/` — Aplikasi SPA Vue 3 (`Layouts/`, `Pages/`, `Components/`, `Composables/`, `Utils/`).

---

## 2. Backend Laravel (`app/`, `config/`, `routes/`)

### Konfigurasi & Middleware
- `config/app.php` & `config/database.php`: timezone `Asia/Jakarta` dan sesi MySQL `+07:00`.
- `config/sisajejakuang.php`: konfigurasi fallback legacy `FITUR_SKOR_BULANAN_MULAI` (snapshot dihitung dinamis berdasarkan transaksi tercatat via `SkorBulananService::ensureSnapshots` dan command `sju:backfill-scores`).
- `config/inertia.php`: mengaktifkan `testing.ensure_pages_exist = true` untuk memverifikasi keberadaan seluruh komponen Vue 3 saat pengujian Feature test.
- `app/Http/Middleware/EnsureAdmin.php` & `EnsureSuperAdmin.php`: mengecek kolom `role` dan `is_super_admin` secara langsung dari database per request.
- `app/Http/Middleware/HandleInertiaRequests.php`: membagikan `auth.user`, `flash` (`success`, `error`, `info`, `warning`, `new_notifications`), dan `badges` (`unread_notifications`, `unread_chat_user`, `unread_chat_admin`).
- `app/Exceptions/Handler.php`: menjamin endpoint JSON (`/chat/*`, `/transactions/search`, `/admin/users/*/summary`) selalu merespons JSON saat terjadi exception.

### Domain & Services (`app/Domain/`, `app/Services/`)
- `app/Domain/`: `ScoringConfig`, `FinancialHealth`, `BudgetPeriod`, `Recommendations`, `KalenderFormat`.
- `app/Services/`: `AdminRoleService`, `AnggaranService`, `AuthService`, `BookAccessService`, `BudgetPeriodService`, `BukuTabunganService`, `ChatService`, `DailyExpenseService`, `DashboardService`, `ExcelExportService`, `FinancialHealthService`, `NotificationService`, `PemasukanService`, `SkorBulananService`, `SystemLogger`, `TingkatService`, `TransaksiService`.

### Controllers (`app/Http/Controllers/`)
- `AuthController.php`: `showApp`, `login` (menjalankan `TingkatService::ensureDefaults`, `PemasukanService::ensureScheduledIncomes`, `BudgetPeriodService::ensureForUser`, `NotificationService::evaluateAll` bagi `user`), `register` (memaksa `role = 'user'`), `updateAccount`, `deleteAccount` (menjaga aturan super admin terakhir), dan `logout`.
- `ChatController.php`: `adminIndex`, `conversations`, `history`, `unread`, `send`, dan `markRead` dengan isolasi riwayat `user_id` dan proteksi CSRF `web`.
- `User/`: `DashboardController`, `AccountController`, `IncomeController` (`batchStore` 2 kolom dengan substitusi nominal kosong ke `0`), `BookShareController` (`invite` via `BookShareInvitationMail`, `showInvitation`, `accept`, `decline`, `removeMember`, `revokeInvitation`), `BudgetController`, `TierController`, `TransactionController` (termasuk `search` JSON, `scoreRecap`, `ledgerPreview`, `exportExcel` `.xlsx` OpenSpout, `exportCsv`, dan `receipt` dengan akses kolaboratif `BookAccessService::canView`), `CustomCategoryController`, `NotificationController`, dan `SettingsController`.
- `Admin/`: `DashboardController`, `UserAuditController` (`index`, `summary` JSON, `promote` khusus `super_admin`), `MasterCategoryController`, `LogController` (`paginate(10)`), `DatabaseExportController` (`streamDownload` seluruh tabel termasuk pemasukan & kolaborasi), dan `PageController` (`guide`, `settings`).

---

## 3. Frontend Vue 3 (`resources/js/`)

### Layout, Composables & Komponen Global
- `Layouts/AppLayout.vue`: Double-Pane Sidebar desktop/tablet, Header Mobile (termasuk pintasan Chat Admin + SQL + Dual-Mode switch), Bottom Navigation Mobile 5 slot (`min-h-[44px]`), FAB `+` User Mode, `ToastBanner.vue`, dan `UserChatWidget.vue` (`bottom-36 right-4 md:bottom-6 md:right-6 z-[45]`).
- `Composables/useChatPolling.js`: interval polling 5 detik dengan `inFlight` guard dan sinkronisasi badge unread.
- `Composables/useToastBus.js` & `Composables/useQuickTransactionModal.js`: antrean toast global & pemicu modal transaksi lintas halaman.
- `Utils/formatters.js`: `formatIDR`, `parseIDRInput`, `formatIDRInputDigits`, `formatDateID`, `formatDateTimeID`, `getMonthNameID`, `todayJakartaYmd`.

### Halaman (`resources/js/Pages/`)
- `Auth/LoginRegister.vue`: tab Masuk & Daftar.
- `User/Dashboard.vue`: Kartu Skor Kesehatan Finansial v2, Komposisi 30 Hari full-width, 4 kartu statistik, dan 5 transaksi terakhir beserta pratinjau struk (`ReceiptPreviewModal.vue`).
- `User/Accounts.vue`: grid buku tabungan pribadi & bersama (badge peran `owner`/`editor`/`viewer`), banner undangan tertunda, tombol `+ Tambah Pemasukan` (`IncomeBatchModal.vue` form 2 kolom + jadwal bulanan otomatis), `BookShareModal.vue`, riwayat pemasukan, accordion anggaran bulan berjalan (`Tersier (otomatis)`), serta `AccountModal.vue`, `BudgetModal.vue`, dan `ManageTiersModal.vue`.
- `User/InvitationAccept.vue`: halaman konfirmasi terima/tolak undangan kolaborasi via tautan email bertoken.
- `User/Transactions.vue`: menggabungkan `CustomCategoriesCard.vue`, `GeneralLedgerCard.vue` (`LedgerDetailModal.vue`, `LedgerExcelPreviewModal.vue`, ekspor `.xlsx` OpenSpout & `.csv` per buku tabungan + pemasukan + rekap bulan/tahun tanpa sel nominal `null`, serta `MoneyTrailRecapModal.vue`), `ExpenseCalendarCard.vue` (heatmap 7×6 + pencarian 250ms), `CalendarDayModal.vue` (bottom sheet responsif `max-h-[70vh]` dengan info pencatat `creator_name` & proteksi UI viewer), `SnapshotSummaryModal.vue`, dan `TransactionFormModal.vue`.
- `User/Notifications.vue` & `User/Settings.vue`: notifikasi budget + pengaturan akun (`AccountSettingsForm.vue`).
- `Admin/`: `Dashboard.vue` (`WeeklyLineChart.vue`), `Chats.vue`, `Users.vue` (`UserSummaryModal.vue`), `Categories.vue`, `Logs.vue`, `Guide.vue`, dan `Settings.vue`.
