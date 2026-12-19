# Laporan Hasil Pengujian — SisaJejakUang v2 (Laravel 9 + Inertia Vue 3)

Dokumen ini mencatat hasil pengujian terintegrasi pasca migrasi ke **Laravel 9 (`PHP 8.0.30`) + Inertia.js + Vue 3**: pengujian Unit & Integration Domain/Services, Laravel Feature Tests HTTP/Inertia, uji concurrency atomik database, serta audit browser responsif Chrome headless (`360×780`, `768×1024`, `1280×800`).

---

## 1. Perintah Pengujian & Verifikasi

Pastikan MySQL pada host `127.0.0.1:3307` berjalan dan database uji terpisah `sisajejakuang_test` sudah terpasang:

```powershell
C:\xampp\php\php.exe artisan test
C:\xampp\php\phpdbg.exe -qrr vendor\bin\phpunit -c phpunit.xml --coverage-text
npm.cmd run build
```

---

## 2. Ringkasan Eksekusi & Code Coverage (`App\Domain` & `App\Services`)

| Metrik | Hasil Aktual | Target |
|---|---|---|
| Total Test / Assertion (`artisan test` / `phpunit`) | **75 tests, 640 assertions** | Lulus 100% |
| Status Eksekusi | **OK (75 passed, 0 Gagal/Error/Skip)** | 100% Lulus |
| Waktu Eksekusi (`artisan test` / `phpdbg` coverage) | `4,78 detik` / `6,65 detik` | — |
| Line Coverage Total (`App\Domain` & `App\Services`) | **92,58% (1.784 / 1.927 baris)** | >= 80% |
| Build Produksi Vite (`npm.cmd run build`) | **Sukses (1.921 modul, chunk `Transactions` 53,23 kB)** | 0 Error |

### Rincian Line Coverage per Kelas

| Kelas | Line Coverage | Baris Tercakup |
|---|---|---|
| `App\Domain\KalenderFormat` | **100,00%** | 10 / 10 |
| `App\Domain\ScoringConfig` | **100,00%** | 26 / 26 |
| `App\Domain\FinancialHealth` | **99,62%** | 263 / 264 |
| `App\Services\FinancialHealthService` | **97,95%** | 191 / 195 |
| `App\Services\DashboardService` | **97,16%** | 171 / 176 |
| `App\Services\DailyExpenseService` | **96,77%** | 120 / 124 |
| `App\Services\NotificationService` | **96,00%** | 96 / 100 |
| `App\Services\SkorBulananService` | **95,71%** | 67 / 70 |
| `App\Services\AdminRoleService` | **94,87%** | 37 / 39 |
| `App\Services\BudgetPeriodService` | **92,50%** | 74 / 80 |
| `App\Domain\BudgetPeriod` | **91,67%** | 33 / 36 |
| `App\Domain\Recommendations` | **90,16%** | 55 / 61 |
| `App\Services\BukuTabunganService` | **90,12%** | 73 / 81 |
| `App\Services\ChatService` | **89,83%** | 53 / 59 |
| `App\Services\TingkatService` | **88,71%** | 110 / 124 |
| `App\Services\TransaksiService` | **88,48%** | 238 / 269 |
| `App\Services\SystemLogger` | **85,71%** | 6 / 7 |
| `App\Services\AuthService` | **82,46%** | 47 / 57 |
| `App\Services\AnggaranService` | **76,51%** | 114 / 149 |

---

## 3. Ringkasan Suite Pengujian (`tests/`)

| Suite / Berkas Uji | Cakupan Pengujian | Status |
|---|---|---|
| `tests/Unit/` (`BudgetPeriodTest`, `FinancialHealthTest`, `SmokeTest`) | Rumus v2 (contoh baku 82 Sehat, pelicinan, guardrail, rollover, format kalender, timezone `+07:00`) | Lulus |
| `tests/Integration/` (8 file service test) | CRUD transaksi, lock `FOR UPDATE`, rollback, rollover periode, snapshot beku `tb_skor_bulanan`, notifikasi, chat 2 arah, tingkat anggaran & role guard | Lulus |
| `tests/Feature/FoundationSetupTest.php` | Landing page `/`, Inertia `/app`, konfigurasi Laravel timezone & MySQL | Lulus |
| `tests/Feature/AuthAndRoleTest.php` | Register memaksa `user`, login hooks (`ensureDefaults`, `ensureForUser`, `evaluateAll`), Dual-Mode admin, `403` guard & `promote` super admin, larangan hapus super admin terakhir | Lulus |
| `tests/Feature/FinanceAndChatControllerTest.php` | Buku Tabungan, Anggaran `tingkat_id = null`, pencarian & struk privat (`403` intruder), CSRF & isolasi chat, ekspor SQL 11 tabel, admin pages | Lulus |
| `tests/Feature/BackdateAndInertiaPropsTest.php` | CRUD backdate `POST/PUT/DELETE /transactions` di bulan lampau (0 notifikasi, snapshot beku & `bawa_sisa` utuh), verifikasi `assertInertia` halaman | Lulus |

---

## 4. Uji Concurrency & Keamanan

- **Double-Spend Multi-Proses (`TransaksiService::create`):** Dua worker PHP paralel mengirim transaksi masing-masing Rp 700.000 ke buku bersaldo Rp 1.000.000 — tepat **1 transaksi berhasil**, **1 ditolak** (`Saldo buku tabungan tidak mencukupi untuk transaksi ini.`), saldo akhir tepat **Rp 300.000**, serta memicu tepat **1 notifikasi `BUDGET_80`**.
- **Keamanan Aplikasi:**
  - Tidak ada penggunaan `v-html` pada seluruh template Vue 3 (`resources/js/**/*.vue`).
  - Seluruh form Inertia dan endpoint `/chat/*` berada di dalam grup middleware `web` (`VerifyCsrfToken`) + autentikasi sesi DB.
  - Berkas foto struk disimpan di storage privat dengan validasi kepemilikan `tb_buku_tabungan.user_id`.

---

## 5. Audit Browser Headless & Responsif (`360×780`, `768×1024`, `1280×800`)

Pengujian otomatis melalui Chrome headless (`CDP`) terhadap server Laravel + bundle produksi `vite build` menghasilkan **15/15 cek lulus (`ALL_BROWSER_QA_PASSED`)**:
- **Zero Horizontal Overflow (`scrollWidth <= innerWidth`):** Terverifikasi di `360px`, `768px`, dan `1280px` pada Landing `/`, Auth `/app`, seluruh 5 halaman User, Modal Kalender Harian (`#modal-calendar-day`), Modal Transaksi Backdate (`#modal-transaction`), dan seluruh 7 halaman Admin.
- **Tata Letak Mobile `360×780`:** Bottom Navigation 5 slot memiliki tinggi sentuh `>= 44px`, `#user-chat-widget` posisinya selalu berada di atas FAB `+` tanpa tumpang tindih (`chatAboveFab = true`).
- **Konsol & Jaringan:** `0` console error / uncaught exception dan `0` respons HTTP >= 500.
