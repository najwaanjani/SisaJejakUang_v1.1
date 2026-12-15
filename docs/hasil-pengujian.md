# Laporan Hasil Pengujian — SisaJejakUang v2

Dokumen ini mencatat hasil pengujian unit dan integrasi PHPUnit (mengacu Skenario 1–59 + pengujian layanan tambahan), cakupan kode (`coverage`) pada folder `lib/`, latensi pemuatan dashboard, serta verifikasi antarmuka responsif `360–1280 px`.

---

## 1. Cara Menjalankan Pengujian & Coverage

1. Pastikan MySQL pada host `127.0.0.1:3307` berjalan dan basis data uji terpisah `sisajejakuang_test` telah diisi skema `database/schema.sql`.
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
| Total Suite / Test / Assertion | **67 tests, 184 assertions** | >= 40 skenario |
| Status Eksekusi | **OK (100% Lulus, 0 Gagal/Error/Skip)** | 100% Lulus |
| Waktu Eksekusi PHPDBG | `1,548 detik` (`0,511 detik` tanpa coverage) | — |
| Latensi `loadData('user')` | `118 ms` (0,118 detik) | `<= 2 detik` |
| Line Coverage Total (`lib/`) | **89,18% (1.105 / 1.239 baris)** | >= 80% |

### Rincian Coverage per Kelas (`lib/`)

| Kelas | Line Coverage | Baris Tercakup |
|---|---|---|
| `FinancialHealth` | **98,78%** | 81 / 82 |
| `DashboardService` | **95,98%** | 167 / 174 |
| `FinancialHealthService` | **92,50%** | 148 / 160 |
| `BudgetPeriod` | **91,18%** | 31 / 34 |
| `BudgetPeriodService` | **91,03%** | 71 / 78 |
| `NotificationService` | **90,00%** | 90 / 100 |
| `TingkatService` | **89,29%** | 100 / 112 |
| `TransaksiService` | **87,36%** | 228 / 261 |
| `Recommendations` | **86,84%** | 33 / 38 |
| `SystemLogger` | **85,71%** | 6 / 7 |
| `AuthService` | **79,17%** | 38 / 48 |
| `AnggaranService` | **77,21%** | 105 / 136 |

Laporan HTML lengkap tersedia di folder [coverage/](file:///c:/xampp/htdocs/sisajejakuang_v2/coverage/index.html).

---

## 3. Tabel Hasil Pengujian Skenario (1–59 + Uji Tambahan)

| ID | Skenario | Input | Expected | Actual | Status |
|---|---|---|---|---|---|
| 1 | `budgetScore` u=0 menghasilkan 1 | `used=0, limit=1000000` | `1.0` | `1.0` | Lulus |
| 2 | u=0,8 menghasilkan 1 | `used=800000, limit=1000000` | `1.0` | `1.0` | Lulus |
| 3 | u=0,9 menghasilkan 0,85 | `used=900000, limit=1000000` | `0.85` | `0.85` | Lulus |
| 4 | u=1,0 menghasilkan 0,7 | `used=1000000, limit=1000000` | `0.7` | `0.7` | Lulus |
| 5 | u=1,25 menghasilkan 0,35 | `used=1250000, limit=1000000` | `0.35` | `0.35` | Lulus |
| 6 | u=1,5 menghasilkan 0 | `used=1500000, limit=1000000` | `0.0` | `0.0` | Lulus |
| 7 | u>1,5 menghasilkan 0 | `used=2000000, limit=1000000` | `0.0` | `0.0` | Lulus |
| 8 | `limit_efektif <= 0` diabaikan dari S2 | `[[0, 500000, 3], [1000000, 0, 1]]` | `100.0` | `100.0` | Lulus |
| 9 | Indikator saldo kasus normal | `saldo=3,2jt, awal=5jt, peng30h=1,5jt` | `82.0` | `82.0` | Lulus |
| 10 | Runway melebihi 60 hari: Q=1 | `saldo=10jt, awal=10jt, peng30h=1,5jt` | `100.0` | `100.0` | Lulus |
| 11 | Tanpa pengeluaran & saldo > 0: Q=1 | `saldo=2jt, awal=2jt, peng30h=0` | `100.0` | `100.0` | Lulus |
| 12 | Saldo 0: R dan Q = 0 | `saldo=0, awal=1jt, peng30h=500rb` | `0.0` | `0.0` | Lulus |
| 13 | `saldo_awal_bulan = 0`: aman dari div-zero, R=0 | `saldo=1jt, awal=0, peng30h=500rb` | `50.0` | `50.0` | Lulus |
| 14 | Tanpa buku: S1 tidak tersedia | `hasBooks=false` | `null` | `null` | Lulus |
| 15 | S2 berbobot tingkat (contoh 4.6) | 4 anggaran contoh baku 4.6 | `78.89` (dibulatkan `78.9`) | `78.89` | Lulus |
| 16 | Tanpa anggaran: S2 tidak tersedia | `budgets=[]` | `null` | `null` | Lulus |
| 17 | Tingkat kustom ke-4: bobot 4,3,2,1 | 4 tingkat urut `(1..4)` | `[4, 3, 2, 1]` | `[4, 3, 2, 1]` | Lulus |
| 18 | S3 dalam batas menghasilkan 100 | `Primer 60%, Sekunder 25%, Tersier 15%` | `100.0` | `100.0` | Lulus |
| 19 | S3 tersier melebihi (contoh 4.6) | `800rb, 250rb (30%), 450rb (20%)` | `80.0` | `80.0` | Lulus |
| 20 | S3 seluruh pengeluaran di tersier | `Tersier 100% (batas 20%)` | `0.0` | `0.0` | Lulus |
| 21 | S3 tanpa pengeluaran: tidak tersedia | semua `spent=0` | `null` | `null` | Lulus |
| 22 | Transaksi Bebas masuk tingkat terendah | Bebas 500rb + Tersier 500rb (`20%`) | `40.0` | `40.0` | Lulus |
| 23 | Bobot dibagi ulang saat indikator null | hanya S1 tersedia (`100`) | skor `100`, S2 & S3 `available=false` | `100`, `available=false` | Lulus |
| 24 | Semua indikator null => skor null | tanpa buku/anggaran/transaksi | `null`, `'Belum ada data'` | `null`, `'Belum ada data'` | Lulus |
| 25 | Hasil dibatasi `0..100` | kasus terbaik & terburuk ekstrem | `0 <= score <= 100` | `100` dan `0` | Lulus |
| 26 | Batas status `70, 69, 40, 39` | nilai batas kategori status | `'Sehat','Waspada','Waspada','Kritis'` | sesuai expected | Lulus |
| 27 | Contoh baku 4.6 menghasilkan 80 Sehat | data lengkap contoh baku 4.6 | `score=80, status='Sehat'` | `80`, `'Sehat'` | Lulus |
| 28 | `next`: sisa < cap => bawa = sisa | `dasar=1jt, efLalu=1jt, terpakai=800rb` | `bawa=200rb, ef=1,2jt` | `200000`, `1200000` | Lulus |
| 29 | `next`: sisa > cap => bawa = 50% dasar | `dasar=1jt, efLalu=1jt, terpakai=100rb` | `bawa=500rb, ef=1,5jt` | `500000`, `1500000` | Lulus |
| 30 | `next`: bulan lalu jebol => bawa 0 | `dasar=1jt, efLalu=1jt, terpakai=1,3jt` | `bawa=0, ef=1jt` | `0`, `1000000` | Lulus |
| 31 | `monthsBetween` melewati pergantian tahun | `'2026-11' .. '2027-02'` | 4 bulan berurutan | `['2026-11','2026-12','2027-01','2027-02']` | Lulus |
| 32 | `ensureForUser` buat 3 baris setelah 2 bln | anggaran dibuat Okt, dicek Des | 3 baris dengan rollover berantai | 3 baris sesuai | Lulus |
| 33 | `ensureForUser` idempoten dipanggil 2x | panggil `ensureForUser` 2x | tidak ada baris ganda | tetap 1 baris/periode | Lulus |
| 34 | Edit limit tengah bulan ubah periode ini | `updateLimitDasar` Des saat Nov ada | Nov utuh, Des berubah | Nov tetap, Des terbarui | Lulus |
| 35 | Anggaran dibuat tengah bulan: bawa 0 | buat anggaran baru & evaluasi | `bawa_sisa = 0` | `0.0` | Lulus |
| 36 | `paceStatus`: Normal sebelum hari ke-5 | hari ke-4, pemakaian tinggi (< limit) | `'Normal'` | `'Normal'` | Lulus |
| 37 | `paceStatus`: Waspada, Kritis, Terlampaui | hari ke-15/30 dgn rasio proyeksi | `'Waspada'`, `'Kritis'`, `'Terlampaui'` | sesuai expected | Lulus |
| 38 | Melewati 80%: tepat satu `BUDGET_80` | pakai 850rb dari limit 1jt | 1 `BUDGET_80` di DB | 1 baris `BUDGET_80` | Lulus |
| 39 | Transaksi berikutnya >=80% tdk duplikat | tambah trx ke 950rb di bulan sama | tidak ada notifikasi baru | 0 notifikasi baru | Lulus |
| 40 | Melewati 100%: tepat satu `BUDGET_100` | pakai 1,05jt dari limit 1jt | 1 `BUDGET_100` tanpa duplikat | 1 `BUDGET_100` | Lulus |
| 41 | Lompat 70% ke 110%: hanya `BUDGET_100` | transaksi tunggal naikkan u ke 1,1 | hanya `BUDGET_100` tercipta | hanya `BUDGET_100` | Lulus |
| 42 | Bulan berikutnya: jenis sama boleh lagi | `BUDGET_80` di Jan, uji ulang di Feb | `BUDGET_80` Feb tercipta | 2 total (`Jan` + `Feb`) | Lulus |
| 43 | Laju Waspada (`u < 0,8`): satu `BUDGET_WASPADA` | hari ke-10/30, terpakai 36% (`u=0,36`) | tepat 1 `BUDGET_WASPADA` | tepat 1 `BUDGET_WASPADA` | Lulus |
| 44 | Laju Kritis (`u < 0,8`): satu `BUDGET_KRITIS` | hari ke-10/30, terpakai 45% (`u=0,45`) | tepat 1 `BUDGET_KRITIS` | tepat 1 `BUDGET_KRITIS` | Lulus |
| 45 | `markRead`, `markAllRead`, `delete`, `unreadCount` | 2 notifikasi unread | hitungan & status baca akurat | sesuai expected | Lulus |
| 46 | User tak bisa baca/hapus notif user lain | User B coba akses notif User A | ditolak (`false`), notif A utuh | `false`, notif A tetap ada | Lulus |
| 47 | Update transaksi pertahankan ID yang sama | `TransaksiService::update` pada trx #1 | ID tetap sama | ID identik | Lulus |
| 48 | Update sesuaikan saldo pada buku yang sama | nominal diubah 200rb -> 350rb | selisih -150rb di buku yg sama | saldo buku tepat | Lulus |
| 49 | Update pindah buku: kedua saldo benar | pindah dari Buku A ke Buku B | Buku A pulih +200rb, Buku B -150rb | kedua saldo tepat | Lulus |
| 50 | Update saldo tdk cukup: rollback total | ubah nominal melebihi saldo buku | exception, transaksi & saldo utuh | rollback 100% | Lulus |
| 51 | Update gagal tengah proses: rollback total | hook lempar exception pasca-UPDATE | semua perubahan kembali ke semula | rollback 100% | Lulus |
| 52 | Update transaksi milik user lain ditolak | User B mencoba update trx User A | `RuntimeException` | ditolak `RuntimeException` | Lulus |
| 53 | Tanggal luar bulan berjalan ditolak | tanggal bulan lalu / masa depan | `InvalidArgumentException` | ditolak | Lulus |
| 54 | Nama tingkat unik per user | dua user sama nama; 1 user duplikat | lintas user boleh, per user tolak | sesuai expected | Lulus |
| 55 | Tingkat bawaan tdk dapat dihapus | `TingkatService::delete` pada Sekunder | `InvalidArgumentException` | ditolak | Lulus |
| 56 | Tingkat masih dipakai tdk dapat dihapus | tingkat kustom terhubung anggaran | `InvalidArgumentException` | ditolak | Lulus |
| 57 | User tdk boleh ubah tingkat user lain | User B update tingkat User A | `RuntimeException` | ditolak | Lulus |
| 58 | Registrasi publik `role=admin` ditolak | `AuthService::register(..., role=>'admin')` | `InvalidArgumentException` | ditolak | Lulus |
| 59 | Skor identik di User, Admin, Audit, Summary | 1 set data uji dibaca 4 layanan | `ForUser == UserDash == AdminUsers == Summary` | seluruhnya identik | Lulus |
| T1 | DB integrasi contoh baku 4.6 (`FinancialHealthService`) | seed DB contoh 4.6 per 2026-12-15 | `S1=82, S2=78.9, S3=80, Skor=80` | `82`, `78.9`, `80`, `80` | Lulus |
| T2 | Hapus akun (`AuthService::deleteAccount`) | akun dengan buku, tingkat, anggaran, periode, trx, notif | terhapus tanpa bentrok FK | seluruh data terhapus | Lulus |
| T3 | CRUD & batas saldo `AnggaranService` + CRUD `TingkatService` | create, guard melebihi saldo, update, delete | operasi CRUD konsisten & aman | Lulus | Lulus |
| T4 | CRUD & simpan struk `TransaksiService` + `DashboardService::adminOverview` | create, list, delete, simpan struk PNG, overview admin | saldo pulih, struk ke `uploads/receipts/`, statistik valid | Lulus | Lulus |
| T5 | Uji responsif browser (`360×780`, `768×1024`, `1280×800`) | Auth, 5 halaman User, 6 halaman Admin, modal | `scrollWidth <= innerWidth`, bottom nav/FAB `<768px`, touch target `>=44px` | 0 overflow di semua viewport | Lulus |
