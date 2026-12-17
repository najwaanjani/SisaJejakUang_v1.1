# Panduan Pemakaian — SisaJejakUang v2

Panduan ini menjelaskan alur penggunaan SisaJejakUang v2 untuk **Pengguna (User)**, **Administrator (Admin)**, dan **Super Admin**, disertai cara membaca **Skor Kesehatan Finansial v2**, **Kalender Pengeluaran**, **Buku Tabungan**, serta **Notifikasi Anggaran**.

---

## A. Panduan Pengguna (User)

### 1. Registrasi & Login
1. Buka aplikasi melalui browser (`app.php` atau melalui halaman beranda `index.php`).
2. Pada tab **Daftar Akun**, masukkan **Nama Lengkap**, **Email**, dan **Password** (akun baru otomatis terdaftar sebagai pengguna biasa).
3. Masuk melalui tab **Masuk (Login)**. Saat login, sistem menyinkronkan periode anggaran bulan berjalan, menyimpan snapshot beku skor bulan sebelumnya ke `tb_skor_bulanan` (jika periode `>= FITUR_SKOR_BULANAN_MULAI`), dan mengevaluasi notifikasi anggaran terbaru.

---

### 2. Dashboard Kesehatan Finansial (Desktop & Mobile)

![Dashboard Pengguna Desktop](screenshots/user-dashboard-desktop.png)

#### Cara Membaca Skor Kesehatan Finansial v2 (0–100)
Skor dihitung terpusat di server berdasarkan kondisi periode berjalan (`Hari ke-X dari Y`) menggunakan 3 indikator berbobot:

1. **Ketahanan & Kecukupan Saldo (Bobot 35%)**
   - Mengukur rasio saldo saat ini terhadap saldo awal bulan (`R`), perkiraan daya tahan saldo (*runway*) hingga 60 hari (`Q`), serta kecukupan dana tiap buku tabungan terhadap sisa limit anggaran di buku tersebut (`K`). Jika total saldo seluruh buku `<= Rp 0`, indikator saldo menjadi `0`.
2. **Kepatuhan Anggaran Berbobot Tingkat & Laju (Bobot 40%)**
   - Menggabungkan kepatuhan pemakaian aktual dan proyeksi laju akhir bulan (`w_laju = 40%` mulai hari ke-5), dengan bobot prioritas mengikuti urutan tingkat (**Primer** paling besar, diikuti **Sekunder**, **Tersier**, dst.). Anggaran tanpa tingkat otomatis dikelompokkan sebagai **Tersier**.
3. **Komposisi Pengeluaran 30 Hari (Bobot 25%)**
   - Mengukur porsi pengeluaran 30 hari terakhir per tingkat dibandingkan batas porsi masing-masing (bawaan: **Sekunder maks. 30%**, **Tersier maks. 20%**). Transaksi **Bebas** maupun anggaran tanpa tingkat otomatis masuk ke tingkat **Tersier**.

> **Fitur Penjelas & Perlindungan Skor v2:**
> - **Status Skor:** **Sehat (70–100)**, **Waspada (40–69)**, **Kritis (0–39)**, atau **Belum ada data (`—`)**.
> - **Keyakinan Data:** Lencana **Rendah**, **Sedang**, atau **Tinggi** berdasar jumlah hari dan transaksi tercatat selama 30 hari terakhir.
> - **Pelicinan Awal Bulan:** Pada hari ke-1 s.d. ke-9 (jika skor bulan lalu tersedia), skor dipadukan bertahap dengan skor bulan sebelumnya untuk mencegah lonjakan ekstrem di awal bulan.
> - **Guardrail Saldo Habis:** Apabila total saldo tabungan `<= Rp 0`, skor akhir dibatasi maksimal **39 (Kritis)**.
> - **Penyebab Skor Turun & Rekomendasi:** Menampilkan hingga 3 sumber penyumbang pengurangan poin terbesar beserta saran perbaikan praktis, disertai kartu **Komposisi Pengeluaran 30 Hari** satu kolom penuh (*full-width*).

#### Tampilan Mobile (`< 768 px`)

![Dashboard Pengguna Mobile](screenshots/user-dashboard-mobile.png)

Pada layar ponsel, sidebar digantikan **navigasi bawah 5 menu** (`Beranda`, `Anggaran`, `Transaksi`, `Notifikasi`, dan `Akun`) serta tombol cepat mengambang (**`+`**) untuk mencatat pengeluaran.

---

### 3. Buku Tabungan, Edit Buku & Tingkat Anggaran

![Tabungan dan Anggaran](screenshots/user-accounts-tiers.png)

1. Buka menu **Tabungan & Anggaran**.
2. Klik **Buat Buku Tabungan** untuk menambah dompet/rekening dan saldo awalnya.
3. Klik ikon pensil (**Edit Buku Tabungan**) pada kartu buku tabungan untuk mengubah **Nama Buku Tabungan** atau **Saldo Awal**. Sistem langsung memproyeksikan **saldo saat ini** (`saldo_awal baru - total transaksi buku`) dan mencatat pembaruan ke log sistem.
4. Klik **`+`** di kartu buku tabungan untuk membuat **Anggaran**. Kolom **Tingkat Anggaran** bersifat **opsional** — secara default terpilih **Otomatis (Tersier — diabaikan jika ada anggaran lebih penting)**. Anggaran tanpa pilihan tingkat akan bertanda **Tersier (otomatis)**.
5. **Rollover Bulanan:** Saat berganti bulan, sisa positif limit efektif bulan lalu otomatis dibawa maksimal **50% dari limit dasar** (`0` jika bulan lalu melebihi limit).
6. Klik **Kelola Tingkat** untuk menambah tingkat kustom atau mengubah `batas_porsi` tingkat bawaan.

---

### 4. Kalender Pengeluaran, Pencarian Lintas Bulan, Backdate & Buku Besar

![Kalender Pengeluaran Desktop](screenshots/user-calendar-desktop.png)

1. Buka menu **Transaksi & Kalender**.
2. **Kalender Pengeluaran Bulanan**:
   - Tiap tanggal menampilkan ringkasan pengeluaran format ringkas (misal `25k`, `1,2jt`) dengan intensitas warna harian dan penanda hari berjalan.
   - Gunakan navigasi bulan (`<`, input bulan, `>`, atau tombol **Hari Ini**) untuk meninjau riwayat pengeluaran bulan-bulan sebelumnya.
   - Saat melihat **bulan yang sudah lewat**, bagian atas kalender menampilkan lencana **Skor Bulan Ini** (klik untuk membuka modal snapshot beku dari `tb_skor_bulanan`), atau keterangan *Sebelum fitur skor bulanan* / *Tanpa data skor*.
   - Ketik minimal 2 karakter pada kotak **Cari pengeluaran lintas bulan** untuk menemukan transaksi dari seluruh periode dan langsung melompat ke tanggalnya.
3. **Popup / Bottom Sheet Rincian Harian**:

![Popup Rincian Harian Kalender Mobile](screenshots/user-calendar-mobile.png)

   - Klik salah satu sel tanggal pada kalender untuk membuka popup (tampil sebagai *bottom sheet* dari bawah pada layar ponsel) berisi daftar transaksi tanggal tersebut, tombol **Lihat Struk**, **Edit**, **Hapus**, serta tombol **Tambah Pengeluaran Tanggal Ini**.
4. **Catat & Edit Pengeluaran (Mendukung Bulan Lampau / Backdate)**:
   - Tanggal transaksi dapat dipilih mulai dari **tanggal dibuatnya buku tabungan** hingga **hari ini** (`<= today`).
   - Pilihan target **Anggaran** otomatis disaring hanya menampilkan pos yang sudah ada pada bulan tanggal transaksi (atau **Bebas**).
   - Perubahan transaksi pada bulan lampau menyesuaikan **saldo buku tabungan saat ini**, namun **tidak mengubah** skor snapshot maupun limit/sisa anggaran bulan berjalan serta **tidak memicu** notifikasi.
5. **Buku Besar & PDF**: gunakan filter rentang tanggal pada kartu **Neraca Buku Besar** atau klik **Cetak PDF**.

---

### 5. Halaman Notifikasi Anggaran

![Halaman Notifikasi](screenshots/user-notifications.png)

Notifikasi dievaluasi hanya untuk periode **bulan berjalan** tanpa mengganggu popup:

| Jenis Notifikasi | Kondisi Pemicu (Bulan Berjalan) | Frekuensi |
|---|---|---|
| **BUDGET_80** | Pemakaian mencapai `80% – 99,9%` dari limit efektif | Maks. 1x per anggaran per bulan |
| **BUDGET_100** | Pemakaian mencapai `>= 100%` dari limit efektif | Maks. 1x per anggaran per bulan |
| **BUDGET_WASPADA** | Pemakaian `< 80%` (mulai hari ke-5), proyeksi akhir bulan melewati limit | Maks. 1x per anggaran per bulan |
| **BUDGET_KRITIS** | Pemakaian `< 80%` (mulai hari ke-5), proyeksi akhir bulan `>= 120%` limit | Maks. 1x per anggaran per bulan |

---

### 6. Chat dengan Administrator (Pengguna)

- Pengguna (`role = 'user'`) memiliki **tombol chat mengambang biru** di **kanan bawah** layar (pada layar ponsel berada tepat di atas tombol `+` agar tetap mudah dijangkau tanpa menghalangi tombol transaksi maupun navigasi bawah).
- Lencana angka merah menandakan jumlah balasan admin yang belum dibaca.
- Klik tombol chat untuk membuka jendela percakapan, mengirim pesan (maks. 2.000 karakter), dan otomatis menandai balasan admin sebagai sudah dibaca. Pesan baru disegarkan otomatis tiap 5 detik.

---

## B. Panduan Administrator & Super Admin

### 1. Beralih Mode & Dashboard Global Admin

![Dashboard Admin Desktop](screenshots/admin-dashboard-desktop.png)

- Admin dan Super Admin dapat berpindah antara **Mode Admin** dan **Mode User** melalui tombol **Ubah Mode Tampilan**.
- **Dashboard Global Admin** menampilkan statistik ekosistem (transaksi hari ini, total pengguna, total saldo ekosistem, rata-rata skor kesehatan pengguna, rasio kepatuhan anggaran, komparasi Kebutuhan vs Keinginan, **grafik tren 7 hari ekosistem**, dan log aktivitas terbaru).

### 2. Chat Pengguna, Audit Pengguna, Pengangkatan Admin & Ekspor SQL

![Audit Pengguna Admin](screenshots/admin-users-audit.png)

- **Chat Pengguna:** Buka menu **Chat Pengguna** di sidebar desktop (atau tombol **Chat** pada header mobile Admin) untuk melihat daftar pengguna beserta badge pesan belum dibaca, membaca riwayat percakapan (maks. 200 pesan terakhir), dan membalas pesan secara langsung.
- **Tabel Audit Pengguna** menampilkan kolom **Peran** (`Super Admin`, `Admin`, `User`), status kesehatan, skor, saldo, dan tombol **Lihat Detail** (agregat privat tanpa rincian transaksi mentah).
- **Mengangkat Pengguna Menjadi Admin (Khusus Super Admin):**
  1. Akun dengan status **Super Admin** melihat tombol **Jadikan Admin** pada baris pengguna biasa (`User`).
  2. Klik **Jadikan Admin** dan konfirmasi untuk mengubah peran menjadi `Admin` (aktivitas tercatat ke `tb_system_logs`). Admin biasa dan User ditolak server (`403`).
  3. Akun Super Admin terakhir dilindungi sistem dan tidak dapat dihapus permanen.
- **Ekspor SQL:** tombol **Ekspor SQL** mengunduh cadangan penuh seluruh 11 tabel aktif (termasuk `tb_skor_bulanan`, `tb_chat_messages`, dan kolom `is_super_admin`).
