# Tahap 4 — Frontend Vue 3: Kalender Pengeluaran, Transaksi Backdate, Buku Besar PDF & QA Akhir

**Prasyarat:** Tahap 3 selesai (Layout, Dashboard, Tabungan/Anggaran, Admin, dan Chat sudah berjalan di Vue 3 + Inertia).  
**Tingkat Kesulitan:** **Sedang – Sulit** *(modul dengan interaksi tanggal, modal bertingkat, bottom sheet responsif, PDF client-side, dan verifikasi regresi akhir).*  
**Acuan Kode Asal:** [app.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app.php) (Kalender `#u-calendar-card`, `#modal-calendar-day`, `#modal-snapshot-summary`, `#modal-transaction`, Buku Besar & PDF) & [lib/DailyExpenseService.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/DailyExpenseService.php).

---

## 1. Halaman Transaksi & Kalender (`Pages/User/Transactions.vue`)

Halaman ini menggabungkan 3 bagian besar:

### A. Grid Atas: Kategori Kustom & Neraca Buku Besar
1. **`CustomCategoriesCard.vue`:**
   - Form tambah kategori kustom (`POST /categories`) dan daftar badge kategori milik user beserta tombol hapus (`DELETE /categories/{id}`).
2. **`GeneralLedgerCard.vue` + `LedgerDetailModal.vue` + `LedgerPdfPreviewModal.vue`:**
   - Filter rentang tanggal `ledgerStart` .. `ledgerEnd` (default awal bulan berjalan s.d. hari ini).
   - Perhitungan per buku tabungan: `Saldo Awal` pada `startDate`, `Total Kredit (Pengeluaran)` selama rentang, dan `Saldo Akhir`.
   - Tombol **Lihat Rincian** membuka daftar jurnal per buku; tombol **Cetak PDF** membuka pratinjau ukuran surat dan menjalankan `html2pdf()` dari paket NPM `html2pdf.js` lokal (menggantikan `<script>` CDN).

### B. Kalender Pengeluaran Bulanan (`Components/Calendar/ExpenseCalendarCard.vue`)
Menggantikan tabel transaksi penuh lama sesuai `K2`–`K3` v2:
1. **Header & Pencarian Lintas Bulan:**
   - Input pencarian `#u-cal-search` ter-debounce `250 ms` (min. 2 karakter) memanggil `GET /transactions/search?q=...`.
   - Dropdown hasil pencarian menampilkan keterangan, tanggal, & nominal (`-Rp ...`). Saat diklik:
     1. Tutup dropdown & kosongkan input.
     2. Jika bulan hasil (`YYYY-MM`) berbeda dari bulan aktif, lakukan partial reload Inertia:
        ```javascript
        router.get('/transactions', { month: targetYm }, {
            preserveState: true,
            preserveScroll: true,
            only: ['calendar'],
            onSuccess: () => openDayModal(row.tanggal)
        });
        ```
     3. Langsung buka Bottom Sheet / Modal tanggal tersebut.
2. **Navigasi Bulan & Lencana Snapshot Bulan Lampau:**
   - Tombol **`<`** (`shiftMonth(-1)`), `<input type="month" :max="currentYm">`, tombol **`>`** (disabled jika `activeYm >= currentYm`), dan tombol **Hari Ini**.
   - **Lencana Skor Bulan Ini (`calendar.skor_bulan`):**
     - Bila bulan berjalan: badge biru `Bulan Berjalan`.
     - Bila bulan lampau & `tersedia === true`: tombol badge berwarna status (`Skor Bulan Ini: 82 (Sehat)`), diklik membuka **`SnapshotSummaryModal.vue`** (menampilkan `keyakinan`, skor 3 indikator, top-3 `penyebab_turun`, dan catatan periode).
     - Bila `alasan === 'sebelum_fitur'`: badge *Sebelum fitur skor bulanan*; bila `alasan === 'tanpa_data'`: *Skor: Tanpa data*.
3. **Grid Kalender 7 Kolom (Senin – Minggu):**
   - Hitung offset hari pertama bulan: `(new Date(yr, mo - 1, 1).getDay() + 6) % 7`.
   - Setiap sel tanggal menampilkan nomor tanggal, jumlah transaksi (`2x` pada `sm:` ke atas), dan ringkasan `label_k` (`25k`, `1,2jt`).
   - Pewarnaan berdasarkan `level` (0–4), ring biru pada `dateStr === todayStr`, serta status `disabled` untuk tanggal masa depan (`dateStr > todayStr`).
4. **Ringkasan Bulan (4 Kartu):** Total Bulan, Hari Tercatat, Rata-Rata Harian, dan Hari Terboros.

---

## 2. Bottom Sheet Rincian Harian & Modal Foto Struk

1. **`Components/Calendar/CalendarDayModal.vue` (`S1`):**
   - Menggunakan kontainer bottom sheet responsif pada mobile:
     ```html
     <div class="fixed inset-0 z-[60] flex items-end md:items-center justify-center p-0 md:p-4 bg-slate-900/60">
       <div class="bg-white rounded-t-[2rem] md:rounded-[2rem] w-full max-w-lg max-h-[70vh] md:max-h-[85vh] overflow-y-auto ...">
     ```
   - Menampilkan tanggal lengkap, total pengeluaran hari tersebut, peringatan kuning jika `calendar.bulan_lampau === true` (*"Perubahan pada bulan yang sudah lewat tidak mengubah skor dan limit bulan tersebut."*), daftar kartu transaksi harian (buku, anggaran, tingkat, kategori, prioritas), tombol **Struk** (bila `ada_struk`), **Edit**, **Hapus**, dan tombol **`+ Tambah Pengeluaran Tanggal Ini`** (mengirim `prefillDate = activeDay` ke `TransactionFormModal`).
2. **`Components/Transactions/ReceiptViewerModal.vue`:**
   - Memuat gambar dari `/transactions/${trxId}/receipt` (route terotorisasi di Tahap 2) atau URL preview lokal.

---

## 3. Modal Form Catat & Edit Transaksi (`Components/Transactions/TransactionFormModal.vue`)

Letakkan modal ini di dalam `AppLayout.vue` (atau via composable state global) agar bisa dibuka baik dari tombol **Catat Pengeluaran** / FAB mobile `+` di halaman mana pun maupun dari dalam popup kalender tanggal lampau:

1. **Batas Tanggal Dinamis (`X2`):**
   - `max = todayStr` (tidak pernah melebihi hari ini).
   - `min = selectedAccount.created_at.slice(0, 10)` (mengikuti buku tabungan yang sedang dipilih; berubah reaktif saat dropdown buku tabungan diganti).
2. **Filter Target Anggaran Berdasar Bulan Transaksi:**
   - Computed `eligibleBudgets`: saring `selectedAccount.budgets` hanya yang memenuhi `!b.periode_pertama || b.periode_pertama <= selectedDateMonth`.
   - Selalu sertakan opsi pertama **`null` → `"Bebas (Tanpa Anggaran)"`**. Jika anggaran yang tadinya dipilih menjadi tidak eligible setelah tanggal dimundurkan ke bulan sebelumnya, reset otomatis ke `"Bebas"`.
3. **Catatan Bulan Lampau & Memori Pilihan Terakhir:**
   - Jika `form.tanggal_transaksi.slice(0, 7) < currentYm`, tampilkan box peringatan `#trx-past-month-note`.
   - Simpan pilihan terakhir (`ssju_last_acc`, `ssju_last_budget`, `ssju_last_cat`) ke `localStorage` untuk mempercepat input transaksi berikutnya.
4. **Upload Foto Struk Multipart:**
   - Pakai `<input type="file" accept="image/*">` dengan validasi client maks. `2 MB` dan `URL.createObjectURL(file)` untuk preview sebelum disubmit memakai `form.post('/transactions')` atau `router.post('/transactions/${id}', { _method: 'put', ... })` *(catatan Inertia: gunakan POST + `_method: 'put'` saat mengirim file `FormData` pada mode edit)*.
5. **Sinkronisasi Kalender Pasca-Submit:**
   - Pada callback `onSuccess`, perbarui `month` jika user mencatat transaksi di bulan lain agar kalender langsung menampilkan tanggal tersebut.

---

## 4. Verifikasi & QA Akhir Menyeluruh

Setelah Tahap 4 selesai diimplementasikan, jalankan 4 lapis pengujian berikut:

### Lapis 1 — Laravel PHPUnit & Feature Tests
1. Seluruh 59 test domain & service (`FinancialHealthTest` contoh baku **82 Sehat**, `SkorBulananServiceTest`, `TransaksiServiceTest`, `P3FeatureCoverageTest`, `ChatServiceTest`) tetap lulus 100%.
2. Feature Test HTTP & Inertia baru:
   - `assertInertia()` memverifikasi props seluruh halaman User & Admin (`Dashboard`, `Accounts`, `Transactions`, `Notifications`, `Admin\Users`, `Admin\Chats`).
   - Pengujian integrasi endpoint backdate (`POST/PUT/DELETE /transactions` di bulan lampau tidak memicu notifikasi dan tidak mengubah `tb_skor_bulanan` atau `bawa_sisa` bulan berjalan).
   - Pengujian hak akses (user biasa dilarang ke `/admin/*` & melihat struk milik user lain; admin biasa dilarang `promote`).

### Lapis 2 — Pengujian *Concurrency* & Keamanan
1. Jalankan ulang uji *concurrency* (double-spend `create`, dead-lock lintas buku `update`, double-refund `delete`, tabrakan edit `saldo_awal` vs transaksi, dan login simultan terhadap snapshot/notifikasi).
2. Verifikasi tidak ada celah XSS (otomatis terproteksi template Vue `{{ }}` tanpa `v-html`), CSRF aktif di semua form & AJAX chat, dan upload struk hanya bisa diakses pemilik transaksi.

### Lapis 3 — Verifikasi Antarmuka & Responsif (`360×780`, `768×1024`, `1280×800`)
Jalankan uji browser headless (Playwright / Puppeteer / Chrome CDP) terhadap build produksi `npm run build`:
* **Zero Horizontal Overflow** (`scrollWidth <= innerWidth`) pada Landing Page `/`, Auth, seluruh 5 halaman User, seluruh 7 halaman Admin, dan seluruh modal.
* **Mobile `360px`:**
  - Bottom Navigation 5 menu tampil dengan tinggi sentuh `>= 44px`, sidebar desktop tersembunyi.
  - Tombol **Chat** kanan bawah User (`bottom-36 right-4`) tidak menutupi **FAB `+`** (`bottom-20 right-4`) maupun Bottom Nav.
  - Popup kalender `#modal-calendar-day` membuka sebagai **bottom sheet** (`max-h-[70vh]`) dan tidak terpotong.
* **Console / Network:** `0` uncaught JS error, `0` failed asset/chunk Vite, dan `0` HTTP 500.

### Lapis 4 — Pembaruan Dokumentasi Pasca-Migrasi
* Perbarui `README.md`, `docs/SOURCE_CODE.md`, dan `docs/hasil-pengujian.md` agar mencerminkan struktur direktori Laravel (`app/`, `routes/`, `resources/js/`), perintah `php artisan migrate --seed`, `npm run build`, dan hasil akhir `php artisan test`.
