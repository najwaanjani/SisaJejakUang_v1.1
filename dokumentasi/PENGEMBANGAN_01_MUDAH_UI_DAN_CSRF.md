# Pengembangan Fase 1 — Penyesuaian Cepat: CSRF Delete, Kalender Tanggal Merah, & Laporan Collapsible

**Tingkat Kesulitan:** **Mudah** *(tidak mengubah skema database; fokus pada verifikasi middleware CSRF, tampilan komponen kalender, dan UI interaktif Vue 3).*  
**Cakupan Poin Pengembangan:** **Poin 2**, **Poin 5**, dan **Poin 7**.  
**Target Stack:** Laravel 9 (`PHP 8.0.30`) + Inertia.js (`@inertiajs/vue3`) + Vue 3 + Tailwind CSS.

---

## 1. Poin 2 — Penggunaan CSRF Token Saat `DELETE` Data

### Kondisi Saat Ini
* Seluruh route penghapusan (`DELETE /accounts/{buku}`, `DELETE /budgets/{anggaran}`, `DELETE /tiers/{tingkat}`, `DELETE /transactions/{transaksi}`, `DELETE /categories/{kategori}`, `DELETE /notifications/{id}`, `DELETE /admin/categories/{kategori}`, dan `DELETE /settings/account`) di [routes/web.php](file:///c:/xampp/htdocs/sisajejakuang_v2/routes/web.php) berada di dalam grup middleware `web` yang mengaktifkan `\App\Http\Middleware\VerifyCsrfToken::class` ([app/Http/Kernel.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Http/Kernel.php)).
* Seluruh aksi hapus di frontend Vue 3 memakai `router.delete(...)` dari `@inertiajs/vue3` (misalnya pada [Accounts.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Pages/User/Accounts.vue), [CalendarDayModal.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/Calendar/CalendarDayModal.vue), [Notifications.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Pages/User/Notifications.vue), dan [AccountSettingsForm.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/AccountSettingsForm.vue)), yang secara otomatis membaca cookie `XSRF-TOKEN` dan mengirim header `X-XSRF-TOKEN`.

### Langkah Penyesuaian
1. **Pastikan Meta Tag CSRF Tersedia di Root View ([resources/views/app.blade.php](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/views/app.blade.php)):**
   - Tambahkan `<meta name="csrf-token" content="{{ csrf_token() }}">` di dalam `<head>` sebagai cadangan standar apabila ada modul JS atau komponen mendatang yang memakai `fetch()`/`axios` di luar Inertia.
2. **Audit Seluruh Endpoint & Aksi Hapus:**
   - Pastikan tidak ada pemanggilan `DELETE` memakai `fetch()` mentah tanpa header `X-CSRF-TOKEN` atau `X-XSRF-TOKEN`, serta pastikan `VerifyCsrfToken::$except` tetap kosong (`[]`).
   - Pastikan tidak ada tombol hapus melalui link `GET`.
3. **Tambahkan Pengujian Verifikasi CSRF `DELETE`:**
   - Pada Feature Test (`tests/Feature/`), tambahkan uji dengan middleware `VerifyCsrfToken` aktif untuk memastikan `DELETE /transactions/{id}` dan `DELETE /accounts/{id}` **ditolak (`419`)** apabila header/token CSRF tidak dikirim atau tidak valid, dan **berhasil (`302`)** bila token valid disertakan.

---

## 2. Poin 5 — Perbaikan Kalender: Kolom Tanggal Warna Merah

### Kondisi Saat Ini
* Pada [ExpenseCalendarCard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/Calendar/ExpenseCalendarCard.vue), grid kalender memiliki 7 kolom (`Sen` – `Min`). Saat ini header `Min` memakai `text-slate-400` dan nomor tanggal pada sel memakai `text-slate-700` (kecuali `isToday` yang memakai `text-indigo-700`).

### Langkah Penyesuaian
1. **Deteksi Kolom Minggu / Tanggal Merah di Computed `calendarCells` ([ExpenseCalendarCard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/Calendar/ExpenseCalendarCard.vue)):**
   - Hitung indeks hari dalam pekan untuk setiap tanggal:
     ```javascript
     const dayOfWeek = new Date(`${dateStr}T00:00:00`).getDay(); // 0 = Minggu
     const isSunday = dayOfWeek === 0;
     ```
   - *(Opsional terukur)* Tambahkan dukungan daftar hari libur nasional (`holidaysMap` berdasarkan `YYYY-MM-DD`) sehingga `const isRedDate = isSunday || Boolean(holidaysMap[dateStr])`.
2. **Styling Header & Angka Tanggal:**
   - Pada header hari ke-7 (`Min`), ubah warna teks dari `text-slate-400` menjadi `text-rose-600`.
   - Pada sel tanggal (`cell.isRedDate`), ubah warna angka tanggal menjadi `text-rose-600` (tetap pertahankan ring biru `ring-indigo-500` bila `cell.isToday`, serta pastikan angka tanggal merah tetap kontras terhadap latar *heatmap* level 0–4).
   - Beri latar halus kolom Minggu saat `level === 0` (mis. `bg-rose-50/35 border-rose-100`) agar kolom tanggal merah terlihat jelas sejak pandangan pertama tanpa mengaburkan intensitas pengeluaran (`level 1–4`).

---

## 3. Poin 7 — Laporan Mendalam Dapat Dilipat dan Dibuka (*Collapsible*)

### Kondisi Saat Ini
* Pada [User/Dashboard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Pages/User/Dashboard.vue), tiga bagian laporan mendalam:
  1. **Penyebab Skor Turun** (`topPenalties`),
  2. **Rekomendasi Prioritas** (`topRecommendations`), dan
  3. **Komposisi Pengeluaran 30 Hari per Tingkat** (`compositionList`)
  selalu dirender dalam keadaan terbuka.

### Langkah Penyesuaian
1. **Tambahkan State & Persistensi Preferensi User di [User/Dashboard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Pages/User/Dashboard.vue):**
   - Gunakan state reaktif (mis. `showInsightDetails` untuk bagian *Penyebab Skor Turun + Rekomendasi Prioritas*, dan `showComposition` untuk *Komposisi Pengeluaran 30 Hari*, atau masing-masing independen).
   - Simpan status buka/tutup ke `localStorage` (mis. key `ssju_dash_collapse_insights` & `ssju_dash_collapse_comp`) agar pilihan pengguna tetap diingat saat pindah halaman atau login ulang.
2. **Tombol Toggle Aksesibel (`min-h-[44px]`):**
   - Tambahkan tombol header interaktif dengan ikon `ChevronDown` / `ChevronUp` dari `lucide-vue-next` dan atribut `aria-expanded` pada kedua blok laporan.
   - Saat dalam keadaan terlipat (*collapsed*), tetap tampilkan ringkasan singkat satu baris (misalnya `"3 penyebab turun & 3 rekomendasi tersembunyi — klik untuk buka"` atau total pengeluaran 30 hari) agar pengguna tetap punya konteks sebelum membuka detailnya.

---

## 4. Checklist Kelulusan Fase 1
- [ ] Meta tag `<meta name="csrf-token">` terpasang di [app.blade.php](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/views/app.blade.php) dan Feature Test membuktikan request `DELETE` tanpa token CSRF ditolak (`419`).
- [ ] Kolom hari Minggu (`Min`) dan angka tanggalnya pada [ExpenseCalendarCard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Components/Calendar/ExpenseCalendarCard.vue) tampil berwarna merah dengan kontras jelas di seluruh *heatmap* level 0–4.
- [ ] Blok **Penyebab Skor Turun**, **Rekomendasi Prioritas**, dan **Komposisi Pengeluaran 30 Hari** di [User/Dashboard.vue](file:///c:/xampp/htdocs/sisajejakuang_v2/resources/js/Pages/User/Dashboard.vue) bisa dilipat dan dibuka mulus tanpa error konsol maupun overflow mobile (`360px`).
- [ ] Build Vite (`npm.cmd run build`) dan seluruh PHPUnit suite (`C:\xampp\php\php.exe artisan test`) lulus 100%.
