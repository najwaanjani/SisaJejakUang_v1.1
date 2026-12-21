# Pengembangan Fase 2 — Efisiensi Storage Foto, Grafik Bulanan User, & Ekspor Rekapan Nilai ("Your Money Trail")

**Tingkat Kesulitan:** **Sedang** *(melibatkan optimasi berkas gambar, query agregasi harian sebulan penuh, desain grafik responsif, serta kartu ekspor skor bulanan).*  
**Cakupan Poin Pengembangan:** **Poin 1**, **Poin 6**, **Poin 8** *(kerangka pilihan 2 ekspor)*, dan **Poin 9**.  
**Prasyarat:** Fase 1 selesai (`PENGEMBANGAN_01_MUDAH_UI_DAN_CSRF.md`).

---

## 1. Poin 1 — Efisiensi Ukuran File & Lokasi Penyimpanan Foto Struk

### Kondisi Saat Ini
* Di [TransactionController.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Http/Controllers/User/TransactionController.php#L151-L218), unggahan baru disimpan ke `storage/app/private/receipts/`, tetapi file mentah disimpan apa adanya (hingga 2 MB di client / 5 MB di [SaveTransactionRequest.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Http/Requests/User/SaveTransactionRequest.php)).
* Saat transaksi di-update dengan foto baru, mencentang `hapus_bukti`, atau transaksi dihapus, berkas fisik lama di disk belum ikut dihapus. Selain itu, masih ada file legacy di `public/uploads/receipts/`.
* **Catatan Lingkungan PHP `8.0.30`:** Pada `C:\xampp\php\php.exe` saat ini ekstensi `gd` tidak aktif secara default, sehingga kompresi sisi client (HTML5 Canvas) wajib diimplementasikan dan kompresi server dibuat kondisional bila `extension_loaded('gd')`.

### Langkah Penyesuaian
1. **Kompresi & Resize Client-Side ([TransactionFormModal.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/Transactions/TransactionFormModal.vue)):**
   - Saat user memilih foto (`onFileChange`), gambar di-load ke `Image` / `createImageBitmap`, di-resize proporsional ke dimensi maksimum `1280px` (sisi terpanjang), lalu dikonversi melalui `<canvas>.toBlob(..., 'image/webp' / 'image/jpeg', 0.78)` sebelum dimasukkan ke `FormData`.
   - Tampilkan perbandingan ukuran asli vs setelah kompresi (mis. `1,8 MB → 145 KB`) pada pratinjau form. Pertahankan fallback file asli jika file berupa `image/svg+xml` atau ukuran sudah `<= 150 KB`.
2. **Standarisasi Lokasi Storage Privat & Pembersihan File Lama ([TransactionController.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Http/Controllers/User/TransactionController.php) & [TransaksiService.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Services/TransaksiService.php)):**
   - Simpan seluruh foto struk dalam struktur rapi `private/receipts/{user_id}/{YYYY-MM}/{hash}.webp` (atau `.jpg`/`.png`) di disk `local` (`storage/app/private/receipts/...`).
   - Saat `update()` mengganti foto / menghapus foto (`hapus_bukti`) dan saat `destroy()` menghapus transaksi, hapus file lama di disk jika transaksi sudah selesai commit (`Storage::disk('local')->delete($oldPath)`).
   - Sediakan command Artisan sekali jalan (`php artisan sju:migrate-receipts`) untuk memindahkan file legacy dari `public/uploads/receipts/` ke `storage/app/private/receipts/` agar tidak lagi terbuka langsung di folder `public/`.
   - Jika server mengaktifkan `gd` (`extension_loaded('gd')`), tambahkan validasi ulang + re-encode di server sebagai lapisan efisiensi kedua dan pengaman metadata EXIF.

---

## 2. Poin 6 — Grafik Bulanan pada Dashboard User (Sumbu X = Hari Bulan Tersebut, Sumbu Y = Pengeluaran)

### Kondisi Saat Ini
* Saat ini [DashboardService::userOverview()](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Services/DashboardService.php#L137-L216) hanya mengembalikan skor, komposisi 30 hari, total saldo, pengeluaran bulan ini, dan 10 transaksi terakhir (grafik harian user memang belum ada pada v2).

### Langkah Penyesuaian
1. **Backend — Agregasi Harian Bulan Berjalan ([DashboardService.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Services/DashboardService.php)):**
   - Pada `userOverview()`, bangun array lengkap seluruh hari di bulan `$today` (`1` s.d. `hariTotal`, yaitu `28`, `29`, `30`, atau `31`):
     ```sql
     SELECT DAY(t.tanggal_transaksi) AS hari, COALESCE(SUM(t.nominal), 0) AS total
     FROM tb_transaksi t
     JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
     WHERE b.user_id = ?
       AND t.tanggal_transaksi >= ?
       AND t.tanggal_transaksi < ?
     GROUP BY DAY(t.tanggal_transaksi)
     ```
   - Kembalikan key baru `monthly_daily_trend`: berisi `periode` (`YYYY-MM`), `days_in_month` (`28..31`), dan array `[ ['day' => 1, 'date' => '2026-12-01', 'amount' => 0.0], ... ]` hingga tanggal terakhir bulan tersebut.
2. **Frontend — Komponen Grafik Bulanan Responsif (`Components/User/MonthlyExpenseChart.vue`):**
   - Render grafik garis/batang SVG responsif di [User/Dashboard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Pages/User/Dashboard.vue):
     - **Sumbu X:** seluruh nomor hari pada bulan berjalan (`1` s.d. `28/29/30/31`). Di viewport mobile (`< 520px`), tampilkan tick label interval terukur (mis. `1, 5, 10, 15, 20, 25, 31`) agar teks tidak bertumpuk, sementara semua titik hari tetap memiliki *tooltip* interaktif saat disentuh/di-hover.
     - **Sumbu Y:** skala nominal pengeluaran (`Rp 0`, setengah maksimum, nilai maksimum bulan tersebut dalam format ringkas `formatIDR` / `labelK`).
     - Tandai posisi hari ini agar pengguna langsung melihat laju pengeluaran sepanjang bulan.

---

## 3. Poin 8 (Pilihan 2 Ekspor) & Poin 9 (Ekspor Rekapan Nilai *"Your Money Trail"*)

### Kondisi Saat Ini
* Saat ini [GeneralLedgerCard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/Transactions/GeneralLedgerCard.vue) hanya memiliki satu tombol **Cetak PDF** yang membuka [LedgerPdfPreviewModal.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/Transactions/LedgerPdfPreviewModal.vue).

### Langkah Penyesuaian
1. **Menu Pilihan 2 Jenis Ekspor (Poin 8):**
   - Ubah tombol tunggal ekspor menjadi dropdown/modal **Ekspor Laporan** dengan 2 pilihan:
     1. **Ekspor Data Transaksi (CSV / Excel)** *(implementasi penuh Excel multi-tabel di Fase 3 — Poin 10; pada Fase 2 dapat langsung mendukung CSV transaksi atau diarahkan ke modal baru)*.
     2. **Ekspor Rekapan Nilai ("Your Money Trail")**.
2. **Backend — Endpoint Data Rekapan Skor Tahunan (`User\TransactionController` / `SkorBulananService`):**
   - Tambahkan endpoint/prop (mis. `GET /transactions/score-recap?year=YYYY`) yang mengambil 12 bulan (`01..12`) untuk tahun terpilih dari `tb_skor_bulanan` milik `Auth::id()`.
   - Jika satu bulan tidak memiliki skor (`null` atau tidak ada baris di `tb_skor_bulanan`), kirim `score: null`, `label: 'Belum ada nilai'`.
3. **Frontend — Desain Fun *"Your Money Trail"* (`Components/Exports/MoneyTrailRecapModal.vue`):**
   - Tampilkan pemilih tahun (`<select>` tahun tersedia) dan pratinjau kartu berdesain *fun* / ekspresif siap unduh:
     - **Header Kartu Utama:** satu kotak banner menonjol berjudul **`"Your Money Trail"`** dengan identitas tahun, nama pengguna, dan ringkasan warna-warni.
     - **Grid 12 Kotak Bulanan (`grid-cols-2 sm:grid-cols-3 md:grid-cols-4`):** setiap bulan (`Januari` – `Desember`) tampil sebagai kartu/kotak berisi ikon/badge status & angka skor besar (`0–100`), warna pastel sesuai status (`Sehat` hijau zamrud, `Waspada` kuning amber, `Kritis` merah mawar), dan **untuk bulan tanpa nilai tampilkan teks `"Belum ada nilai"`** dengan gaya kartu netral.
   - Tombol **Unduh Kartu (PNG / PDF):** gunakan `html2canvas` (tersedia langsung melalui dependensi `html2pdf.js` di `package.json`) atau `html2pdf.js` untuk mengekspor area `#your-money-trail-card` menjadi file `Your_Money_Trail_{year}.png` / `.pdf`.

---

## 4. Checklist Kelulusan Fase 2
- [ ] Upload foto struk beresolusi besar otomatis terkompresi signifikan sebelum/saat simpan, tersimpan di `storage/app/private/receipts/`, dan file lama terhapus saat update/delete.
- [ ] Feature Test memastikan grafik bulanan Dashboard User mengirim tepat `28–31` titik hari sesuai bulan berjalan dan cocok dengan total pengeluaran harian di database.
- [ ] Grafik bulanan pada [User/Dashboard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Pages/User/Dashboard.vue) menampilkan hari `1..N` di sumbu X dan nominal di sumbu Y tanpa horizontal overflow pada `360px`, `768px`, dan `1280px`.
- [ ] Modal **Your Money Trail** menampilkan kotak judul `"Your Money Trail"`, 12 kotak nilai bulanan dengan fallback `"Belum ada nilai"`, dan dapat diunduh bersih.
