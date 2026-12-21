# Pengembangan Fase 3 — Fitur Pemasukan Buku Tabungan & Ekspor Excel Detail Multi-Tabel

**Tingkat Kesulitan:** **Sulit** *(menambah tabel baru di database, mutasi saldo atomik pemasukan, pembaruan neraca & health service, serta generasi spreadsheet Excel `.xlsx` / CSV multi-tabel dengan subtotal bertingkat).*  
**Cakupan Poin Pengembangan:** **Poin 3** dan **Poin 10** *(melengkapi **Poin 8** untuk pilihan ekspor data detail)*.  
**Prasyarat:** Fase 2 selesai. **Poin 3 wajib diselesaikan lebih dulu sebelum Poin 10**, karena Poin 10 membutuhkan data tanggal & nominal pemasukan.

---

## 1. Poin 3 — Fitur Pemasukan pada Buku Tabungan (Manual/Otomatis + Form 2 Kolom)

### Alasan Perubahan Skema
Saat ini tabel `tb_buku_tabungan` hanya menyimpan `saldo_awal` dan `saldo_saat_ini`, tanpa catatan historis penambahan saldo/pemasukan. Untuk mendukung riwayat pemasukan dan kolom **tanggal pemasukan & nominal pemasukan** pada ekspor Excel (Poin 10), diperlukan tabel transaksi pemasukan tersendiri.

### Langkah Penyesuaian

1. **Migrasi & Model Database Baru (`tb_pemasukan`):**
   - Buat migrasi `create_tb_pemasukan_table`:
     - `id` (`increments`), `user_id` (`unsignedInteger` FK → `tb_user.id` `ON DELETE CASCADE`), `buku_tabungan_id` (`unsignedInteger` FK → `tb_buku_tabungan.id` `ON DELETE CASCADE`).
     - `nominal` (`decimal(15,2)`), `tanggal_pemasukan` (`date`), `keterangan` (`string(255)` nullable), `mode_input` (`enum('manual', 'otomatis')`, default `'manual'`), `jadwal_otomatis` (`enum('sekali', 'bulanan')` atau flag rutin bila mode otomatis), `created_at` & `updated_at`.
     - Index pada `(buku_tabungan_id, tanggal_pemasukan)`.
   - Buat Model `app/Models/Pemasukan.php` beserta relasi ke `User` dan `BukuTabungan`.

2. **Backend Service & Endpoint (`App\Services\PemasukanService`, `User\IncomeController`):**
   - Buat `PemasukanService::batchAdd(PDO $pdo, int $userId, array $entries, string $tanggal, string $mode, ?string $keterangan, string $actor)`:
     - Gunakan transaksi DB (`SAVEPOINT` / `beginTransaction`) dan kunci `SELECT ... FROM tb_buku_tabungan WHERE id = ? AND user_id = ? FOR UPDATE`.
     - Untuk setiap baris buku tabungan dengan nominal `> 0`:
       - Sisipkan baris ke `tb_pemasukan`.
       - Tambahkan saldo buku: `UPDATE tb_buku_tabungan SET saldo_saat_ini = saldo_saat_ini + ? WHERE id = ?`.
     - Baris buku yang dikosongkan atau diisi `0` diperlakukan sebagai `0` (tidak gagal, dan bisa dilewati pencatatannya tanpa error validasi).
     - Catat ke `SystemLogger::write(...)`.
   - Tambahkan dukungan jadwal otomatis opsional (mis. pengecekan saat login `ensureScheduledIncomes` atau Artisan command scheduler untuk pemasukan rutin bulanan apabila mode `otomatis` dipilih user).
   - **Sinkronisasi Rumus Neraca & Skor Kesehatan:**
     - Pada [FinancialHealthService.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Services/FinancialHealthService.php), perhitungkan pemasukan dalam rekonstruksi historis `saldoSekarang` / `saldoAwalBulan` (`saldo_awal + total_pemasukan_sebelumnya - total_pengeluaran_sebelumnya`).
     - Pada perhitungan Neraca Buku Besar, ubah rumus menjadi:  
       `Saldo Awal Periode + Total Pemasukan Periode - Total Pengeluaran Periode = Saldo Akhir Periode`.

3. **Frontend — Tombol & Modal Form 2 Kolom di [User/Accounts.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Pages/User/Accounts.vue):**
   - Tambahkan **1 tombol** di header halaman Buku Tabungan (mis. **`+ Tambah Pemasukan`**).
   - Klik tombol membuka modal `IncomeBatchModal.vue` berisi:
     - Pemilih mode **Manual** / **Otomatis** + tanggal pemasukan (default hari ini, maks. hari ini) + keterangan opsional.
     - **Tabel 2 Kolom:**
       - **Kolom 1:** barisan seluruh nama buku tabungan milik user (beserta info saldo saat ini).
       - **Kolom 2:** input textbox nominal (format Rupiah titik ribuan) untuk masing-masing buku tabungan; **jika tidak menginput apa-apa (kosong), otomatis dianggap `0`**.
   - Submit mengirim `POST /incomes/batch` dan me-refresh prop `accounts` di halaman `/accounts` secara reaktif.

---

## 2. Poin 10 — Ekspor Data Detail ke Excel (Menggantikan PDF) & Opsi CSV

### Ketentuan Khusus yang Harus Dipenuhi
1. Menggantikan ekspor PDF pada Neraca Buku Besar ([GeneralLedgerCard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/Transactions/GeneralLedgerCard.vue) & [LedgerPdfPreviewModal.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/Transactions/LedgerPdfPreviewModal.vue)) dengan **ekspor Excel (`.xlsx`)** serta dukungan **CSV** (sesuai Poin 8).
2. Dari satu tabel besar, **pecah tabel sesuai jumlah buku tabungan** (mis. masing-masing buku memiliki blok tabel atau worksheet sendiri pada file Excel `.xlsx`).
3. Setiap tabel buku tabungan **harus** memuat:
   - Kolom **Tanggal Pemasukan** dan **Nominal Pemasukan** *(nilai kosong/null → **`0`**)*.
   - Seluruh **data pengeluaran** seperti pada versi PDF sebelumnya (`Tanggal`, `Keterangan`, `Kategori`, `Prioritas`, `Anggaran`, `Nominal Pengeluaran`, dll. — nilai kosong/null → **`0`**).
4. Tersedia **pertotalan (subtotal/ringkasan)** bertingkat:
   - **Total per Buku Tabungan** (Total Pemasukan, Total Pengeluaran, Saldo Awal & Saldo Akhir),
   - **Total per Bulan** (agregasi pemasukan & pengeluaran bulanan di dalam rentang),
   - **Total per Tahun** (agregasi pemasukan & pengeluaran tahunan).
5. **Aturan ketat nilai kosong:** **Tidak boleh ada kolom nominal yang bernilai `null` atau kosong** — wajib dikonversi menjadi angka **`0`**.

### Langkah Penyesuaian
1. **Instalasi Paket Generator Excel (Kompatibel PHP `8.0.30`):**
   - **Opsi Backend (direkomendasikan untuk akurasi & keamanan tipe numeric):** pasang `phpoffice/phpspreadsheet` (versi kompatibel PHP 8.0, memanfaatkan ekstensi `zip` + `xml` yang sudah aktif di XAMPP PHP `8.0.30`).
   - **Opsi Frontend:** atau pasang paket NPM `exceljs` / `xlsx` apabila ekspor tetap dibangkitkan di sisi browser.
2. **Service Pembangun Data Laporan (`App\Services\ExcelExportService`):**
   - Query gabungan `tb_pemasukan` + `tb_transaksi` untuk rentang `start_date..end_date`, dikelompokkan per `buku_tabungan_id`.
   - Bangun struktur baris terurut kronologis per buku tabungan, memastikan fungsi pembantu `floatOrZero($val): float` mengubah seluruh `null`/`''` menjadi `0.0` pada kolom nominal pemasukan dan nominal pengeluaran.
   - Hitung tiga tingkat agregasi:
     - **Ringkasan Per Tahun** (`year => [pemasukan, pengeluaran, selisih]`),
     - **Ringkasan Per Bulan** (`YYYY-MM => [pemasukan, pengeluaran, selisih]`),
     - **Subtotal Per Buku Tabungan** (`saldo_awal`, `total_pemasukan`, `total_pengeluaran`, `saldo_akhir`).
   - Pada Excel `.xlsx`, buat sheet terpisah per buku tabungan **atau** sheet *Ringkasan Neraca (Per Tahun & Per Bulan)* + sheet/tabel terpecah untuk setiap buku tabungan; untuk `.csv`, ekspor baris flat dengan kolom `Nama Buku`, `Tahun`, `Bulan`, `Tanggal Pemasukan`, `Nominal Pemasukan`, `Tanggal Pengeluaran`, `Keterangan`, `Kategori`, `Prioritas`, `Nominal Pengeluaran`, serta baris ringkasan subtotal.
3. **Route & UI ([web.php](file:///c:/xampp/htdocs/sisajejakuang_v2/routes/web.php), [GeneralLedgerCard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/Transactions/GeneralLedgerCard.vue)):**
   - Tambahkan endpoint `GET /transactions/export-excel` dan `GET /transactions/export-csv` dengan parameter `start_date` dan `end_date`.
   - Hapus ketergantungan cetak PDF pada [GeneralLedgerCard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/Transactions/GeneralLedgerCard.vue) (pindahkan/pertahankan `html2pdf.js` hanya jika diperlukan untuk *Your Money Trail* di Fase 2) dan ganti dengan modal **Pratinjau & Unduh Excel / CSV** yang juga menampilkan pratinjau tabel terpecah per buku, subtotal per bulan, dan subtotal per tahun.

---

## 3. Checklist Kelulusan Fase 3
- [ ] Tabel `tb_pemasukan` bermigrasi aman ke `db_sisajejakuang` dan `sisajejakuang_test`.
- [ ] Form 2 kolom pemasukan di [Accounts.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Pages/User/Accounts.vue) menerima input kosong sebagai `0`, menambah saldo buku secara atomik (`FOR UPDATE`), dan lolos uji concurrency multi-proses.
- [ ] Ekspor Excel (`.xlsx`) dan CSV memecah tabel per buku tabungan, memuat kolom tanggal & nominal pemasukan + data pengeluaran, memiliki total per buku, per bulan, dan per tahun, serta tidak ada satu pun sel nominal bernilai `null`/kosong (semua terganti `0`).
- [ ] Seluruh PHPUnit suite lama & Feature Test baru untuk Pemasukan dan Ekspor Excel lulus 100%.
