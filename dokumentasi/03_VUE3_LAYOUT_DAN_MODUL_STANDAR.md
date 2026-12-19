# Tahap 3 — Frontend Vue 3 (Inertia): Persistent Layout & Modul Standar

**Prasyarat:** Tahap 2 selesai (seluruh route, controller, `HandleInertiaRequests` shared props, dan endpoint chat siap).  
**Tingkat Kesulitan:** **Sedang – Sulit** *(memecah sebagian besar HTML + Vanilla JS dari [app.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app.php) menjadi komponen Vue 3 reaktif tanpa manipulasi `innerHTML` manual).*  
**Cakupan Modul:** Auth, Persistent Layout, User Dashboard, Tabungan/Anggaran/Tingkat, Notifikasi, User Settings, seluruh Halaman Admin, dan Widget/Halaman Chat. *(Modul Kalender Pengeluaran + Form Transaksi Backdate + Neraca Buku Besar PDF dipisah ke Tahap 4 agar lebih fokus).*

---

## 1. Desain Persistent Layout (`resources/js/Layouts/AppLayout.vue`)

Pada Vue + Inertia, layout **tidak ikut hancur** saat berpindah halaman (sangat penting agar widget Chat User & interval polling 5 detik tetap mulus). Set `defineOptions({ layout: AppLayout })` pada seluruh halaman terautentikasi:

### Komponen Struktur Layout
1. **Desktop/Tablet (`md:` ke atas, `>= 768px`) — Double-Pane Sidebar:**
   - **Pane 1 (Dock Ikon `w-16 md:w-20` `bg-indigo-600`):** Logo wallet, ikon menu aktif dinamis (`usePage().url`), badge unread merah pada ikon *Notifikasi* (User) dan *Chat Pengguna* (Admin), tombol **Ubah Mode Tampilan** (muncul bila `auth.user.role === 'admin'`), serta tombol **Logout** (`router.post('/logout')`).
   - **Pane 2 (`w-60 bg-white border-r`):** Judul `"Menu Pengguna"` / `"Menu Admin"`, daftar tautan `<Link>`, dan tombol aksi bawah penuh: **`+ Catat Pengeluaran`** (Mode User, memicu modal global transaksi atau event bus) atau **`Ekspor SQL`** (Mode Admin, link `<a href="/admin/export-sql">`).
2. **Header Mobile (`< 768px`):**
   - Judul `SisaJejakUang` + subjudul mode aktif.
   - Di kanan atas Mode Admin: tombol pintas **Chat** (`<Link href="/admin/chats">` lengkap dengan `#mobile-admin-chat-badge`) + tombol **SQL** + tombol **Ubah Mode** (`Ke User`).
3. **Bottom Navigation Mobile (`< 768px`, `grid-cols-5`):**
   - **Mode User (5 slot):** Beranda (`/dashboard`), Anggaran (`/accounts`), Transaksi (`/transactions`), Notifikasi (`/notifications` + badge unread), Akun (`/settings`).
   - **Mode Admin (5 slot):** Dashboard (`/admin/dashboard`), Kategori (`/admin/categories`), Pengguna (`/admin/users`), Log (`/admin/logs`), Akun (`/admin/settings`, ikut aktif saat berada di `/admin/guide`).
   - Semua tombol minimum tinggi sentuh **`min-h-[44px]`**.
4. **Mobile FAB `+` (`bottom-20 right-4 md:hidden`):**
   - Hanya tampil di Mode User untuk membuka Modal Catat Pengeluaran cepat.
5. **Toast Notification Global (`Components/ToastBanner.vue`):**
   - Memantau `$page.props.flash` (`success`, `error`, `info`, `warning`) via `watch()` dan hilang otomatis setelah 3 detik.
6. **Floating User Chat Widget (`Components/UserChatWidget.vue`):**
   - Hanya dirender bila `auth.user.role === 'user'` **dan** sedang tidak berada di mode admin (`/admin/*`).
   - **Posisi wajib kanan bawah anti-tabrakan mobile:** `fixed bottom-36 right-4 md:bottom-6 md:right-6 z-[45] flex flex-col items-end` *(tepat di atas FAB `+` `bottom-20` dan Bottom Nav pada `< 768px`)*.

---

## 2. Daftar Halaman & Komponen Vue 3 pada Tahap 3

### A. Autentikasi (`Pages/Auth/LoginRegister.vue`)
* Menggunakan layout terpisah (tanpa `AppLayout`).
* Tab switch **Masuk** (`useForm` ke `POST /login`) dan **Daftar** (`useForm` ke `POST /register`), menampilkan error validasi field langsung di bawah input.

### B. Mode User (`Pages/User/...`)
1. **`Pages/User/Dashboard.vue`:**
   - **Kartu Skor Kesehatan Finansial v2:**
     - Angka skor (`0–100` atau `—`), warna & badge status (`Sehat` / `Waspada` / `Kritis` / `Belum ada data`).
     - Badge **Keyakinan Data** (`Tinggi` / `Sedang` / `Rendah`).
     - Meta periode (`Hari ke-X dari Y, Bulan Tahun`) & perbandingan `Bulan lalu`.
     - Catatan khusus bila `dihaluskan === true` (menampilkan `skor_dasar`) atau `guardrail === true` (saldo tabungan habis/minus).
     - Daftar **3 Indikator Berbobot** (`Ketahanan Saldo 35%`, `Kepatuhan Anggaran 40%`, `Komposisi 30 Hari 25%`) beserta nilai, label `Kuat`/`Cukup`/`Lemah`, & `+kontribusi poin`.
     - Daftar **Top-3 Penyebab Skor Turun** (`penyebab_turun`) & **Top-3 Rekomendasi**.
   - **Kartu Komposisi Pengeluaran 30 Hari (Full-Width):** Bar bertumpuk + legenda per tingkat + tanda `Melebihi batas X%`. **Jangan buat** grafik pengeluaran 7 hari user (sudah dihapus sesuai `K4`).
   - **4 Kartu Statistik & 5 Transaksi Terakhir:** Saldo Tersedia, Pengeluaran Bulan Ini, Total Anggaran, Kebutuhan vs Keinginan, tabel ringkas dengan tombol lihat struk + sorting Client/Server.
2. **`Pages/User/Accounts.vue`:**
   - Header + tombol **Kelola Tingkat** & **Buat Buku Tabungan**.
   - Grid kartu buku tabungan: nama, `saldo_saat_ini`, tanggal buat/ubah, tombol **Edit Buku** (`pencil`), tombol **`+` Tambah Anggaran**, dan accordion daftar **Alokasi Anggaran Bulan Ini**.
   - Badge tingkat anggaran otomatis: jika `b.tingkat_otomatis === true`, tampilkan label **`Tersier (otomatis)`** berwarna abu-abu pudar.
   - **Modal Terkait (bisa dipecah ke `Components/Accounts/...`):**
     - `AccountModal.vue`: mode Tambah (`POST /accounts`) dan Edit (`PUT /accounts/{id}`) dengan input formatter Rupiah titik ribuan (`formatIDR`) & **pratinjau proyeksi `saldo_saat_ini` real-time** (`newInitial - (acc.initial - acc.current)` + peringatan merah jika hasil `< 0`).
     - `BudgetModal.vue`: dropdown `#add-budget-tingkat` **tidak `required`** dan opsi pertamanya adalah **`""` → `"Otomatis (Tersier — diabaikan jika ada anggaran lebih penting)"`** sebagai nilai default form tambah anggaran (`T5`).
     - `ManageTiersModal.vue`: tabel & form CRUD tingkat (`POST/PUT/DELETE /tiers`), menonaktifkan ubah nama/urutan/hapus pada tingkat `is_default === 1`.
3. **`Pages/User/Notifications.vue`:**
   - Tombol **Tandai Semua Dibaca** (`router.post('/notifications/read-all')`), daftar kartu notifikasi (`BUDGET_100`, `BUDGET_KRITIS`, `BUDGET_80`, `BUDGET_WASPADA`), klik kartu untuk `mark_read`, tombol hapus per item.
4. **`Pages/User/Settings.vue`:**
   - Form edit nama, email, password opsional (`PUT /settings/account`), tombol Logout, dan tombol **Hapus Akun Permanen** (`DELETE /settings/account`) dengan konfirmasi ganda.

### C. Mode Admin (`Pages/Admin/...`)
1. **`Pages/Admin/Dashboard.vue`:**
   - 4 KPI card (Transaksi Hari Ini, Total Pengguna, Total Saldo Ekosistem, Skor Rata-Rata).
   - Lingkaran SVG **Skor Kesehatan Ekosistem** (`admin-health-circle`), bar **Rasio Kepatuhan Anggaran** vs target lokal (`localStorage` `ssju_v6_compliance_target`), komparasi Kebutuhan vs Keinginan, **`WeeklyLineChart.vue`** (grafik SVG 7 hari Admin dipertahankan), dan 5 log aktivitas terbaru.
2. **`Pages/Admin/Chats.vue`:**
   - Layout 2 kolom (`grid-cols-1 lg:grid-cols-[minmax(16rem,0.8fr)_minmax(0,1.7fr)]`).
   - Sidebar daftar percakapan pengguna + badge jumlah pesan user yang belum dibaca.
   - Panel kanan: riwayat pesan (bubble biru pengirim sendiri, putih lawan bicara, `whitespace-pre-wrap break-words`), form balas `textarea` maks. 2.000 karakter + tombol Kirim.
3. **`Pages/Admin/Users.vue`:**
   - Search email, sort Nama/Saldo, paginasi.
   - Tabel 6 kolom termasuk kolom **Peran** (`Super Admin` ungu, `Admin` indigo, `User` abu-abu).
   - Tombol **Jadikan Admin** (`router.post('/admin/users/${u.id}/promote')`) hanya dirender bila `auth.user.is_super_admin === true && u.role === 'user'`.
   - Tombol **Lihat Detail** membuka `UserSummaryModal.vue` (fetch JSON `GET /admin/users/{id}/summary`).
4. **`Pages/Admin/Categories.vue`**, **`Pages/Admin/Logs.vue`**, **`Pages/Admin/Guide.vue`**, & **`Pages/Admin/Settings.vue`:**
   - CRUD kategori master, tabel log audit berpaginasi (memakai `<Link>` Inertia untuk halaman), halaman panduan admin v2 + chat, dan pengaturan akun admin (termasuk tombol mobile **Buka Panduan Admin**).

---

## 3. Implementasi Chat Polling di Vue 3 (`Composables/useChatPolling.js`)

```javascript
// Pola ringkas lifecycle polling aman di Vue 3
onMounted(() => {
    if (isUserMode.value) refreshUserChat();
    timer = setInterval(async () => {
        if (inFlight.value) return;
        inFlight.value = true;
        try {
            if (isUserMode.value) await refreshUserChat();
            else if (isAdminChatsPage.value) await refreshAdminChat();
            else if (isAdminMode.value) await loadAdminConversations();
        } finally {
            inFlight.value = false;
        }
    }, 5000);
});
onUnmounted(() => clearInterval(timer));
```
* Karena Vue otomatis meng-escape interpolasi `{{ message.message }}`, risiko XSS seperti pada `innerHTML` otomatis hilang tanpa butuh fungsi `esc()` manual.

---

## 4. Checklist Kelulusan Tahap 3
- [ ] Seluruh navigasi Sidebar, Bottom Nav Mobile 5 menu, dan Dual-Mode Admin ↔ User berjalan mulus tanpa *full page reload*.
- [ ] Kartu Skor User Dashboard v2 cocok persis dengan output server (termasuk pelicinan, guardrail, keyakinan, top-3 penyebab turun) dan tidak ada grafik 7 hari User.
- [ ] Form Anggaran ber-default `"Otomatis (Tersier...)"`, Edit Buku menampilkan proyeksi saldo, dan Super Admin dapat mempromosikan User menjadi Admin.
- [ ] Chat widget mobile berada di kanan bawah di atas FAB `+` tanpa overlap, dan alur kirim-balas 2 arah User ↔ Admin berhasil.
