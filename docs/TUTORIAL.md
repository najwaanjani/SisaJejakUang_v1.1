# Panduan Pemakaian — SisaJejakUang v2

Panduan ini menjelaskan alur penggunaan SisaJejakUang v2 untuk **Pengguna (User)** dan **Administrator (Admin)**, disertai cara membaca **Skor Kesehatan Finansial**, **Notifikasi Anggaran**, serta tampilan antarmuka aktual desktop dan mobile.

---

## A. Panduan Pengguna (User)

### 1. Registrasi & Login
1. Buka aplikasi melalui browser (`app.php` atau melalui halaman beranda `index.php`).
2. Pada tab **Daftar Akun**, masukkan **Nama Lengkap**, **Email**, dan **Password** (akun baru otomatis terdaftar sebagai pengguna biasa).
3. Masuk melalui tab **Masuk (Login)**. Saat login, sistem otomatis menyinkronkan periode anggaran bulanan, menghitung rollover sisa limit bulan lalu (maks. 50% limit dasar), dan mengevaluasi notifikasi terbaru.

---

### 2. Dashboard Kesehatan Finansial (Desktop & Mobile)

![Dashboard Pengguna Desktop](screenshots/user-dashboard-desktop.png)

#### Cara Membaca Skor Kesehatan Finansial (0–100)
Skor dihitung terpusat di server berdasarkan kondisi periode berjalan (`Hari ke-X dari Y`) menggunakan 3 indikator berbobot:

1. **Ketahanan Saldo (Bobot 35%)**
   - Mengukur rasio saldo saat ini terhadap saldo awal bulan (`R`) dan perkiraan daya tahan saldo (*runway*) hingga 60 hari ke depan berdasarkan rata-rata pengeluaran 30 hari terakhir (`Q`).
2. **Kepatuhan Anggaran (Bobot 40%)**
   - Menilai kepatuhan pemakaian terhadap **limit efektif** bulan berjalan di setiap pos anggaran, dengan bobot prioritas mengikuti urutan tingkat (**Primer** paling besar, diikuti **Sekunder**, **Tersier**, dan tingkat kustom).
   - Pemakaian `<= 80%` memperoleh nilai penuh; di atas `80%` nilai turun bertahap hingga `0` pada pemakaian `>= 150%`.
3. **Komposisi Pengeluaran 30 Hari (Bobot 25%)**
   - Mengukur porsi pengeluaran selama 30 hari terakhir per tingkat anggaran dibandingkan batas porsi masing-masing (bawaan: **Sekunder maks. 30%**, **Tersier maks. 20%**). Transaksi tanpa anggaran (**Bebas**) dikelompokkan ke tingkat urutan terbesar.

> **Keterangan Label Status:**
> - **Sehat (70–100):** Kondisi saldo, disiplin anggaran, dan komposisi pengeluaran berada di jalur aman.
> - **Waspada (40–69):** Ada pos anggaran atau porsi pengeluaran yang mulai mendekati/melewati batas ideal.
> - **Kritis (0–39):** Beberapa anggaran terlampaui atau ketahanan saldo sangat rendah.
> - **Belum ada data (`—`):** Belum ada buku tabungan, anggaran, maupun pengeluaran.

Di dalam kartu skor juga ditampilkan:
- **Perbandingan Bulan Lalu:** Skor akhir bulan sebelumnya sebagai acuan perkembangan.
- **Label Indikator:** Setiap indikator menampilkan label **Kuat** (`>= 75`), **Cukup** (`50–74`), atau **Lemah** (`< 50`).
- **Rekomendasi Cerdas (maks. 3 kalimat):** Prioritas saran tindakan berdasarkan anggaran yang terlampaui, tingkat yang melebihi porsi, laju kritis/waspada, atau proyeksi runway saldo `< 30 hari`.
- **Komposisi 30 Hari & Tren 7 Hari:** Grafik porsi pengeluaran per tingkat dan garis pengeluaran harian 7 hari terakhir (pada layar mobile `360 px`, label sumbu X ditampilkan selang-seling agar mudah dibaca).

#### Tampilan Mobile (`< 768 px`)

![Dashboard Pengguna Mobile](screenshots/user-dashboard-mobile.png)

Pada layar ponsel, sidebar disembunyikan otomatis dan diganti dengan **navigasi bawah 5 menu** (`Beranda`, `Anggaran`, `Transaksi`, `Notifikasi` dengan badge jumlah belum dibaca, dan `Akun`) serta tombol cepat mengambang (**`+`**) untuk mencatat pengeluaran.

---

### 3. Buku Tabungan, Tingkat Anggaran & Rollover

![Tabungan dan Anggaran](screenshots/user-accounts-tiers.png)

1. Buka menu **Tabungan & Anggaran**.
2. Klik **Buat Buku Tabungan** untuk menambah dompet/rekening beserta saldo awalnya.
3. Klik **`+`** di kartu buku tabungan untuk membuat **Anggaran** dan pilih **Tingkat Anggaran** (*Primer*, *Sekunder*, *Tersier*, atau tingkat kustom).
4. **Rollover Bulanan:** Saat berganti bulan, sisa limit efektif bulan lalu yang positif otomatis dibawa ke bulan baru maksimal **50% dari limit dasar** (0 jika bulan lalu melebihi limit). Edit limit di tengah bulan hanya memengaruhi periode berjalan.
5. Klik **Kelola Tingkat** untuk membuat tingkat kustom baru (urutan `1–20`, batas porsi `%` opsional) atau mengubah batas porsi tingkat bawaan. Tingkat bawaan atau yang masih dipakai anggaran tidak dapat dihapus.

---

### 4. Mencatat & Mengubah Transaksi serta Buku Besar

1. Klik **Catat Pengeluaran** (atau tombol **`+`** pada mobile).
2. Isi berurutan mulai dari **Nominal (Rp)**, **Keterangan**, **Buku Tabungan**, **Target Anggaran** (atau `Bebas`), **Kategori**, dan **Tanggal Transaksi** (hanya diizinkan dalam bulan berjalan hingga hari ini).
3. Buka bagian **Detail tambahan** jika ingin memilih prioritas (*Kebutuhan*/*Keinginan*) atau mengunggah foto bukti struk (tersimpan otomatis di `uploads/receipts/`).
4. Untuk memperbaiki kesalahan input di bulan berjalan, klik **Edit** pada tabel **Pengeluaran Tercatat**. Pembaruan berjalan secara atomik: ID transaksi tetap, saldo buku lama dipulihkan dan buku baru disesuaikan, serta batal penuh bila saldo tidak mencukupi.
5. Pada panel **Buku Besar**, gunakan filter rentang tanggal, lihat rincian jurnal per buku, atau klik **Cetak PDF** untuk pratinjau dan unduh laporan buku besar.

---

### 5. Halaman Notifikasi Anggaran

![Halaman Notifikasi](screenshots/user-notifications.png)

Notifikasi muncul **tanpa popup mengganggu** di halaman **Notifikasi** (lencana angka merah pada ikon lonceng menandakan jumlah belum dibaca).

| Jenis Notifikasi | Kondisi Pemicu | Frekuensi |
|---|---|---|
| **BUDGET_80** | Pemakaian mencapai `80% – 99,9%` dari limit efektif | Maks. 1x per anggaran per bulan |
| **BUDGET_100** | Pemakaian mencapai `>= 100%` dari limit efektif | Maks. 1x per anggaran per bulan |
| **BUDGET_WASPADA** | Pemakaian `< 80%` (mulai hari ke-5), proyeksi akhir bulan melewati limit | Maks. 1x per anggaran per bulan |
| **BUDGET_KRITIS** | Pemakaian `< 80%` (mulai hari ke-5), proyeksi akhir bulan `>= 120%` limit | Maks. 1x per anggaran per bulan |

Gunakan tombol **Tandai Dibaca**, **Tandai Semua Dibaca**, atau ikon **Hapus** pada setiap kartu notifikasi.

---

## B. Panduan Administrator (Admin)

### 1. Beralih Mode & Dashboard Global

![Dashboard Admin Desktop](screenshots/admin-dashboard-desktop.png)

- Admin memiliki tombol **Ubah Mode Tampilan** di dock kiri (desktop) atau header kanan atas (mobile) untuk berpindah antara **Mode Admin** dan **Mode User**.
- **Dashboard Global Admin** menampilkan total transaksi hari ini, jumlah pengguna terdaftar, total saldo ekosistem, **Skor Kesehatan Ekosistem** (rata-rata skor pengguna yang sudah memiliki data), rasio kepatuhan anggaran terhadap limit efektif bulan berjalan (dengan target kepatuhan yang dapat diatur), komparasi Kebutuhan vs Keinginan, grafik tren 7 hari ekosistem, dan 5 log aktivitas terakhir.

### 2. Master Kategori, Audit Pengguna, Log & Ekspor SQL

![Audit Pengguna Admin](screenshots/admin-users-audit.png)

- **Master Kategori:** Menambah atau menghapus kategori global yang tersedia bagi seluruh pengguna.
- **Audit Pengguna:** Mencari berdasarkan email, mengurutkan menurut nama atau total saldo, serta melihat **Skor** dan **Status Kesehatan Finansial** (`Sehat`, `Waspada`, `Kritis`, `Belum ada data`) yang konsisten dengan dashboard pengguna. Klik **Lihat Detail** untuk membuka ringkasan per pengguna tanpa membuka data transaksi mentah.
- **Log Sistem:** Memantau riwayat operasional sistem lengkap dengan paginasi.
- **Ekspor SQL:** Klik **Ekspor SQL** pada panel menu (atau tombol **SQL** di header mobile Admin) untuk mengunduh cadangan penuh seluruh 9 tabel database (`tb_user`, `tb_buku_tabungan`, `tb_tingkat_anggaran`, `tb_anggaran`, `tb_periode_anggaran`, `tb_kategori`, `tb_transaksi`, `tb_notifikasi`, `tb_system_logs`).
