# Tahap 1 — Fondasi Laravel + Inertia (Vue 3), Database, & Core Services

**Target Stack:** Laravel 11/12 + Inertia.js (`inertiajs/inertia-laravel`, `@inertiajs/vue3`) + Vue 3 (`<script setup>`) + Tailwind CSS (Vite) + MySQL (`127.0.0.1:3307`, `Asia/Jakarta`).  
**Tingkat Kesulitan:** **Mudah – Sedang** *(fokus PHP/DB murni, belum menyentuh UI Vue/Inertia).*  
**Acuan Kode Asal:** [database/schema.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/schema.sql), [lib/](file:///c:/xampp/htdocs/sisajejakuang_v2/lib), [index.php](file:///c:/xampp/htdocs/sisajejakuang_v2/index.php), [tests/](file:///c:/xampp/htdocs/sisajejakuang_v2/tests).

---

## 1. Setup Proyek Laravel, Vite, & Pengganti CDN

### Langkah Penyesuaian
1. **Inisialisasi Laravel & Paket Backend:**
   - Install `inertiajs/inertia-laravel` via Composer dan terbitkan middleware: `php artisan inertia:middleware`.
   - Aktifkan `HandleInertiaRequests::class` pada kelompok middleware `web` di `bootstrap/app.php`.
2. **Paket Frontend & Penghapusan CDN:**
   - Di kode asal (`app.php`), aplikasi memuat Tailwind CSS, `lucide`, dan `html2pdf.js` melalui CDN. Pada proyek Laravel, install seluruhnya secara lokal lewat NPM agar build deterministik dan cepat:
     ```bash
     npm install @inertiajs/vue3 vue @vitejs/plugin-vue
     npm install -D tailwindcss @tailwindcss/vite
     npm install lucide-vue-next html2pdf.js
     ```
   - Konfigurasi `resources/js/app.js` menggunakan `createInertiaApp` (`resolvePageComponent('./Pages/${name}.vue', ...)`), dan pasang `@vite(['resources/css/app.css', 'resources/js/app.js'])` + `@inertiaHead` + `@inertia` pada `resources/views/app.blade.php`.
   - Tambahkan utility CSS `.chat-scroll` dan font `Plus Jakarta Sans` pada `resources/css/app.css`.
3. **Konfigurasi Zona Waktu & Aplikasi (`Mudah`):**
   - Set `'timezone' => 'Asia/Jakarta'` di `config/app.php`.
   - Buat file `config/sisajejakuang.php` menggantikan [lib/config.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/config.php):
     ```php
     <?php
     return [
         'fitur_skor_bulanan_mulai' => env('FITUR_SKOR_BULANAN_MULAI', '2026-12'),
     ];
     ```
   - Pastikan koneksi MySQL di `config/database.php` menyertakan timezone eksplisit (sepadan dengan `SET time_zone = '+07:00'` di [config/db.php](file:///c:/xampp/htdocs/sisajejakuang_v2/config/db.php)) atau `timezone => '+07:00'`.

---

## 2. Pemindahan Landing Page (`index.php` → Blade)

* **Kondisi Asal:** [index.php](file:///c:/xampp/htdocs/sisajejakuang_v2/index.php) (494 baris) memakai Bootstrap + `assets/css/main.css` + `wow.min.js` + ikon LineIcons (berbeda stack dari Tailwind pada `app.php`).
* **Penyesuaian (`Mudah`):**
  1. Salin folder `assets/` (`css/`, `fonts/`, `img/`, `js/`) ke `public/assets/`.
  2. Pindahkan `index.php` menjadi `resources/views/landing.blade.php` dengan helper `asset('assets/...')`, `auth()->check()`, dan tautan masuk menuju `route('login')` / `route('user.dashboard')` atau `route('admin.dashboard')`.
  3. Daftarkan route `GET /` sebagai Blade view biasa (tidak memakai bundle Inertia Vue agar Bootstrap & Tailwind tidak bentrok CSS).

---

## 3. Migrasi Database (11 Tabel) & Model Eloquent

Konversikan [database/schema.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/schema.sql) ke **Laravel Migrations** (pertahankan nama tabel `tb_*` agar kompatibel bila ingin mengimpor dump atau migrasi data dari `db_sisajejakuang`):

| No | Tabel & Model | Aturan Skema Kritis dari v2 |
|---|---|---|
| 1 | `tb_user` → `App\Models\User` | `role` enum `['admin','user']` default `'user'`, `is_super_admin` boolean default `false`, `email` unique. `$table = 'tb_user'`, `CREATED_AT = 'created_at'`, `UPDATED_AT = 'updated_at'`. |
| 2 | `tb_buku_tabungan` → `BukuTabungan` | `saldo_awal` decimal `(15,2)`, `saldo_saat_ini` decimal `(15,2)`, FK `user_id` cascade delete. |
| 3 | `tb_tingkat_anggaran` → `TingkatAnggaran` | `urutan` unsigned tinyInteger, `batas_porsi` decimal `(5,2)` nullable, `is_default` boolean, unique `(user_id, nama_tingkat)`, FK `user_id` cascade. |
| 4 | `tb_anggaran` → `Anggaran` | `batas_limit` decimal `(15,2)`, `tingkat_id` **nullable** FK ke `tb_tingkat_anggaran` dengan **`restrictOnDelete()`**, FK `buku_tabungan_id` cascade. |
| 5 | `tb_periode_anggaran` → `PeriodeAnggaran` | `periode` `char(7)`, `limit_dasar`, `bawa_sisa`, `limit_efektif`, `CREATED_AT` saja (`UPDATED_AT = null`), unique `(anggaran_id, periode)`, cascade delete. |
| 6 | `tb_kategori` → `Kategori` | `user_id` **nullable** (`NULL` = `'master'`), `jenis_kategori` enum `['master','kustom']`, cascade delete. |
| 7 | `tb_transaksi` → `Transaksi` | `tanggal_transaksi` date, `nominal` decimal `(15,2)`, `prioritas` enum `['Kebutuhan','Keinginan']`, `bukti_pengeluaran` nullable string, `anggaran_id` nullable (`nullOnDelete`), `buku_tabungan_id`/`kategori_id`/`user_id` cascade. |
| 8 | `tb_notifikasi` → `Notifikasi` | `jenis` enum `['BUDGET_80','BUDGET_100','BUDGET_WASPADA','BUDGET_KRITIS']`, `periode` `char(7)`, `is_read` boolean, unique `(anggaran_id, jenis, periode)`, index `(user_id, is_read, created_at)`, `UPDATED_AT = null`. |
| 9 | `tb_skor_bulanan` → `SkorBulanan` | `periode` `char(7)`, `skor` unsigned tinyInteger nullable, `status`, `keyakinan` nullable, `rincian` text (cast `array`), `CREATED_AT = 'dibuat_pada'`, `UPDATED_AT = null`, unique `(user_id, periode)`. |
| 10 | `tb_chat_messages` → `ChatMessage` | `sender_role` enum `['user','admin']`, `message` text, `is_read` boolean, index `(user_id, id)` & `(user_id, sender_role, is_read)`, `UPDATED_AT = null`. |
| 11 | `tb_system_logs` → `SystemLog` | `actor`, `action`, `status` default `'success'`, `UPDATED_AT = null`. |

> **Catatan Seeder:** Buat `DatabaseSeeder` & `MasterKategoriSeeder` untuk 7+ kategori master default dan akun Super Admin awal (`is_super_admin = true`), serta pertahankan [database/seed_test.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/seed_test.sql) untuk verifikasi contoh baku v2 §4.9 (`82 Sehat`).

---

## 4. Porting `lib/*.php` ke `app/Domain/` dan `app/Services/`

Seluruh logika bisnis v2 dibagi menjadi dua lapisan agar bersih dan tetap mempertahankan presisi rumus serta transaksi database yang ada:

### A. Lapisan Domain Murni → `app/Domain/` *(Tanpa DB/Facade Laravel)*
| Berkas Asal (`lib/`) | Target PSR-4 (`app/Domain/`) | Catatan Penyesuaian |
|---|---|---|
| `ScoringConfig.php` | `App\Domain\ScoringConfig` | Baca konstanta atau izinkan override dari `config('sisajejakuang')`. Tidak boleh ada angka rumus keras di luar kelas ini. |
| `FinancialHealth.php` | `App\Domain\FinancialHealth` | Pertahankan 100% seluruh metode (`budgetScore`, `budgetScorePace`, `tierWeights`, `saldoIndicator` dengan `K`, `anggaranIndicator`, `komposisiIndicator`, `status`, `confidence`, `penalties`, `calculate`). |
| `BudgetPeriod.php` | `App\Domain\BudgetPeriod` | Pertahankan `next`, `periodKey`, `monthsBetween`, `projectedSpend`, `paceStatus`. |
| `Recommendations.php` | `App\Domain\Recommendations` | Pertahankan pembangun maks. 3 kalimat rekomendasi Bahasa Indonesia. |
| `KalenderFormat.php` | `App\Domain\KalenderFormat` | Pertahankan `labelK` dan `level` (0–4). |

### B. Lapisan Service Database → `app/Services/`
Semua kelas service (`AdminRoleService`, `AnggaranService`, `AuthService`, `BudgetPeriodService`, `BukuTabunganService`, `ChatService`, `DailyExpenseService`, `DashboardService`, `FinancialHealthService`, `NotificationService`, `SkorBulananService`, `SystemLogger`, `TingkatService`, `TransaksiService`) dipindahkan ke namespace `App\Services`.

**Strategi Transisi Aman (`Mudah – Sedang`):**
1. **Opsi Cepat & Presisi Tinggi:** Tetap terima `PDO $pdo` (atau sediakan helper `DB::connection()->getPdo()` saat dipanggil dari Controller), lalu ganti pemanggilan `FITUR_SKOR_BULANAN_MULAI` di `SkorBulananService` & `DailyExpenseService` ke `config('sisajejakuang.fitur_skor_bulanan_mulai')` (fallback ke konstanta jika ada).
2. **Perhatian Khusus saat Memakai `DB::transaction()` Laravel:**
   - [TransaksiService.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/TransaksiService.php) (`create`, `update`, `delete`), [BukuTabunganService.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/BukuTabunganService.php) (`update`), dan [AuthService.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/AuthService.php) (`deleteAccount`) menggunakan *manual nested savepoint* (`$pdo->inTransaction()` -> `SAVEPOINT sp_...`) dan **`SELECT ... FOR UPDATE`** dengan pengurutan ID buku (`sort($idsToLock)`) untuk mencegah *deadlock* & *double-spend*.
   - Jika memakai `DB::transaction()` di Laravel, Laravel otomatis mengelola savepoint via PDO; pastikan metode tidak memanggil `commit()`/`rollBack()` manual yang bertabrakan dengan wrapper transaksi test.
3. **Upload Struk:** Refactor `TransaksiService::saveReceipt()` agar menerima `UploadedFile|string|null` dan menyimpan via `Storage::disk('local')->putFile('receipts', ...)` (selain tetap mendukung path relatif eksisting jika masih ada).

---

## 5. Adaptasi & Verifikasi 59 PHPUnit Tests

1. Pindahkan [tests/Unit/](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Unit) (`FinancialHealthTest`, `BudgetPeriodTest`, `SmokeTest`) dan [tests/Integration/](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Integration) (`BudgetPeriodServiceTest`, `SkorBulananServiceTest`, `NotificationServiceTest`, `TransaksiServiceTest`, `P3FeatureCoverageTest`, `ServiceCoverageTest`, `TingkatAndSecurityTest`, `ChatServiceTest`) ke struktur `tests/Unit/` & `tests/Feature/` atau `tests/Integration/` pada `phpunit.xml` Laravel.
2. Gunakan `DatabaseTransactions` atau koneksi DB uji terpisah `sisajejakuang_test` di `.env.testing` (mempertahankan perilaku rollback per-test).
3. **Kriteria Lulus Tahap 1:** Seluruh **59 tests (387 assertions)** harus lulus 100%, contoh baku v2 §4.9 menghasilkan **82 (Sehat)** dengan penyebab turun (`Saldo 8,2`, `Hiburan 2,6`, `Tersier 2,5`), dan coverage `app/Domain/` + `app/Services/` tetap `>= 80%` sebelum melanjutkan ke Tahap 2.
