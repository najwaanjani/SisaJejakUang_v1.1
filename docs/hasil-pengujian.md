# Laporan Hasil Pengujian — SisaJejakUang v2

Dokumen ini mencatat hasil pengujian unit dan integrasi PHPUnit pasca perbaikan v2 (kelompok tes `A–H`, `J1–J8`, `K8`, `L7–L12`, `M5–M8`, `N1–N9`, `O1–O12`, `P1–P9`, `Q3`, `E2/E6`, serta pengujian tetap dari rilis awal), cakupan kode (`coverage`) pada folder `lib/`, latensi pemuatan halaman pengguna, dan verifikasi responsif antarmuka `360–1280 px`.

---

## 1. Cara Menjalankan Pengujian & Coverage

1. Pastikan MySQL pada host `127.0.0.1:3307` berjalan dan basis data uji terpisah `sisajejakuang_test` telah diisi skema [database/schema.sql](file:///c:/xampp/htdocs/sisajejakuang_v2/database/schema.sql).
2. Jalankan rangkaian PHPUnit lengkap:
   ```powershell
   C:\xampp\php\php.exe c:\xampp\htdocs\sisajejakuang_v2\vendor\bin\phpunit -c c:\xampp\htdocs\sisajejakuang_v2\phpunit.xml
   ```
3. Jalankan laporan coverage HTML & teks menggunakan `phpdbg`:
   ```powershell
   C:\xampp\php\phpdbg.exe -qrr c:\xampp\htdocs\sisajejakuang_v2\vendor\bin\phpunit -c c:\xampp\htdocs\sisajejakuang_v2\phpunit.xml --coverage-text --coverage-html c:\xampp\htdocs\sisajejakuang_v2\coverage
   ```

---

## 2. Ringkasan Eksekusi & Code Coverage (`lib/`)

| Metrik | Hasil Aktual | Target |
|---|---|---|
| Total Test / Assertion PHPUnit | **59 tests, 387 assertions** | Lengkap A–Q + Chat |
| Status Eksekusi | **OK (100% Lulus, 0 Gagal/Error/Skip)** | 100% Lulus |
| Waktu Eksekusi PHPUnit / PHPDBG | `2,686 detik` (`9,161 detik` dengan coverage HTML) | — |
| Latensi `loadData('user')` | `180 ms` (0,180 detik — 7 fetch paralel) | `<= 2 detik` |
| Line Coverage Total (`lib/`) | **91,77% (1.772 / 1.931 baris)** | >= 80% |

### Rincian Line Coverage per Kelas (`lib/`)

| Kelas | Line Coverage | Baris Tercakup |
|---|---|---|
| `ScoringConfig` | **100,00%** | 26 / 26 |
| `KalenderFormat` | **100,00%** | 10 / 10 |
| `FinancialHealth` | **99,62%** | 263 / 264 |
| `FinancialHealthService` | **96,92%** | 189 / 195 |
| `SkorBulananService` | **96,83%** | 61 / 63 |
| `DailyExpenseService` | **96,77%** | 120 / 124 |
| `DashboardService` | **96,02%** | 169 / 176 |
| `AdminRoleService` | **94,87%** | 37 / 39 |
| `BudgetPeriodService` | **92,50%** | 74 / 80 |
| `BudgetPeriod` | **91,67%** | 33 / 36 |
| `BukuTabunganService` | **90,12%** | 73 / 81 |
| `NotificationService` | **90,00%** | 90 / 100 |
| `ChatService` | **89,83%** | 53 / 59 |
| `Recommendations` | **88,52%** | 54 / 61 |
| `TransaksiService` | **88,43%** | 237 / 268 |
| `TingkatService` | **87,90%** | 109 / 124 |
| `SystemLogger` | **85,71%** | 6 / 7 |
| `AuthService` | **82,46%** | 47 / 57 |
| `AnggaranService` | **76,51%** | 114 / 149 |

---

## 3. Ringkasan Kelompok Pengujian v2 (`tests/`)

| Berkas Uji | Cakupan Skenario & Verifikasi | Status |
|---|---|---|
| [tests/Unit/FinancialHealthTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Unit/FinancialHealthTest.php) | Kelompok **A–H** v2: `budgetScore`, komponen `K` kecukupan dana terhadap sisa limit, penalti saldo `<= 0`, gabungan laju `budgetScorePace` (`w_laju=0` hari 1–4 vs `0.40` hari `>=5`), pelicinan awal bulan (hari 1–9), guardrail saldo habis (`<= 39`), keyakinan data (`Rendah`/`Sedang`/`Tinggi`), `penalties` penyebab turun, dan **contoh baku v2 §4.9 = 82 (Sehat)** dengan penyebab turun Saldo `8,2`, Hiburan `2,6`, Tersier `2,5`. | Lulus |
| [tests/Unit/BudgetPeriodTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Unit/BudgetPeriodTest.php) | Rollover sisa limit (`50%` cap), proyeksi laju, dan pergeseran bulan lintas tahun. | Lulus |
| [tests/Integration/SkorBulananServiceTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Integration/SkorBulananServiceTest.php) | Kelompok **J1–J8**, **D5**, **E6**: snapshot bulan lampau tercipta saat rollover, **membeku setelah backdate edit/hapus transaksi**, kasus `tanpa_data`, batas `FITUR_SKOR_BULANAN_MULAI`, konsistensi 4 endpoint skor, serta penulisan `seed_test.sql` menghasilkan **82 (Sehat)**. | Lulus |
| [tests/Integration/BudgetPeriodServiceTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Integration/BudgetPeriodServiceTest.php) | Idempotensi `ensureForUser`, rollover berantai, update limit dasar hanya mengubah bulan berjalan, serta anggaran baru tengah bulan (`bawa_sisa = 0`). | Lulus |
| [tests/Integration/NotificationServiceTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Integration/NotificationServiceTest.php) | Trigger `BUDGET_80`, `BUDGET_100`, `BUDGET_WASPADA`, `BUDGET_KRITIS`, anti-duplikat per periode, isolasi antar pengguna, dan **K8**: transaksi bulan lampau tidak memicu notifikasi. | Lulus |
| [tests/Integration/TransaksiServiceTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Integration/TransaksiServiceTest.php) | Pembaruan atomik saldo (create/update/delete + pindah buku + rollback), penolakan akses lintas user, dan kelompok **L7–L12**: menerima tanggal bulan lampau (`>= DATE(buku.created_at)`), menolak tanggal masa depan & sebelum pembuatan buku, serta tidak mengubah `bawa_sisa`/`limit_efektif` periode bulan berjalan. | Lulus |
| [tests/Integration/P3FeatureCoverageTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Integration/P3FeatureCoverageTest.php) | Kelompok **M5–M8** (tingkat anggaran `NULL` tetap tersimpan, dibaca otomatis `Tersier`, `fallbackTierId`), **N1–N9** (`KalenderFormat::labelK`/`level`, `DailyExpenseService::month/search/receipt`), **O1–O12** (`BukuTabunganService::create/update/delete` termasuk hitung ulang saldo atomik & log), **P1–P9** (`AdminRoleService::requireAdminFromDb`, `promoteToAdmin`, penolakan user & admin biasa, proteksi super admin terakhir pada `AuthService::deleteAccount`, serta `E2` pembersihan `tb_skor_bulanan`), dan **Q3** (`database/seed_test.sql`). | Lulus |
| [tests/Integration/ServiceCoverageTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Integration/ServiceCoverageTest.php) | CRUD lengkap `AnggaranService`, `TingkatService`, `TransaksiService`, simpan bukti struk ke `uploads/receipts/`, `DashboardService::adminOverview/userOverview/adminUsers/adminUserSummary`, dan `AuthService::deleteAccount`. | Lulus |
| [tests/Integration/TingkatAndSecurityTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Integration/TingkatAndSecurityTest.php) | Unik nama tingkat per user, larangan hapus tingkat bawaan/terpakai, keamanan lintas user, penolakan registrasi `role=admin`, serta konsistensi skor di seluruh layanan. | Lulus |
| [tests/Integration/ChatServiceTest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/tests/Integration/ChatServiceTest.php) | Chat dua arah user↔admin (`send`, `markRead`, `unreadForUser`, `conversations`), penolakan pesan kosong/>2.000 karakter & target admin, batas 200 pesan kronologis, isolasi antar user, serta penghapusan `tb_chat_messages` saat `AuthService::deleteAccount`. | Lulus |

---

## 4. Verifikasi Antarmuka Browser (`360 px`, `768 px`, `1280 px`)

Pengujian headless Chromium CDP (`verify_responsive.mjs` & `verify_chat_integration.mjs`) pada seluruh tampilan Auth, 5 halaman User, 7 halaman Admin (termasuk Chat Pengguna), dan seluruh modal menghasilkan **`ALL_VIEWPORT_CHECKS_PASSED`** & **`CHAT_INTEGRATION_UI_OK`**:
- **Overflow horizontal**: `0` (`scrollWidth === innerWidth`) pada `360×780`, `768×1024`, dan `1280×800`.
- **Dashboard User**: kartu skor v2 lengkap (keyakinan data, catatan pelicinan/guardrail, penyebab turun), komposisi 30 hari full-width, `#u-weekly-chart` sudah dihapus (`present: false`).
- **Kalender Pengeluaran**: grid 7 kolom ter-render (`31` sel tanggal pada bulan 31 hari, tombol aktif s.d. hari berjalan), modal rincian harian `#modal-calendar-day` tampil sebagai bottom sheet (`max-h-[70vh]`) pada `360 px` tanpa overflow.
- **Chat Pengguna ↔ Admin**: tombol chat User berada di kanan bawah (`bottom-36 right-4` pada mobile di atas tombol `+` tanpa tumpang tindih; `md:bottom-6 md:right-6` di desktop), alur kirim/balas pesan + tombol pintas **Chat** pada header mobile Admin berfungsi dengan `0` overflow.
- **Form Anggaran & Edit Buku**: dropdown `#add-budget-tingkat` ber-default `""` (`Otomatis (Tersier)`), modal `#modal-account` mendukung buat & edit buku dengan pratinjau saldo.
- **Dashboard Admin & Audit Pengguna**: grafik tren 7 hari Admin (`#admin-weekly-chart`) aktif dan kolom `Peran` tersedia.
- **Console / Runtime Error**: `0` uncaught exception; seluruh user & log uji otomatis dibersihkan pasca eksekusi.
