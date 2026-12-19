# SisaJejakUang v2 — Laravel 9 + Inertia.js (Vue 3)

Aplikasi manajemen keuangan pribadi berbasis **Laravel 9**, **Inertia.js**, **Vue 3**, dan **Tailwind CSS** (PHP `8.0.30` + MySQL `db_sisajejakuang`) dengan skor kesehatan finansial v2, kalender pengeluaran harian 7×6 + heatmap, pencatatan transaksi backdate, anggaran bertingkat dengan rollover otomatis, neraca buku besar PDF lokal, serta chat dua arah pengguna ↔ administrator.

*(Versi native PHP sebelumnya diarsipkan utuh di folder `sju_native/` dan dikecualikan dari pelacakan Git.)*

## Fitur Utama

- **Skor Kesehatan Finansial v2:** Agregasi berbobot Ketahanan Saldo (35%), Kepatuhan Anggaran (40%), dan Komposisi Pengeluaran 30 Hari (25%), dilengkapi pelicinan awal bulan, guardrail saldo habis, snapshot bulanan beku (`tb_skor_bulanan`), serta top-3 penyebab turun & rekomendasi.
- **Buku Tabungan & Anggaran Bertingkat:** Multi-buku tabungan dengan proyeksi saldo real-time saat mengubah saldo awal, serta anggaran bertingkat dengan fallback otomatis **Tersier** (`tingkat_id = null`) dan rollover bulanan (`tb_periode_anggaran`).
- **Kalender Pengeluaran Harian & Transaksi Backdate:** Grid 7×6 heatmap intensitas 0–4, pencarian lintas bulan debounce 250ms, bottom sheet harian mobile, transaksi backdate (`>= DATE(buku.created_at)` dan `<= today`), serta unggahan struk privat (`storage/app/private/receipts`).
- **Neraca Buku Besar & Ekspor PDF:** Rekap saldo awal, kredit pengeluaran, dan saldo akhir per rentang tanggal dengan pencetakan PDF client-side (`html2pdf.js`).
- **Mode Administrator & Dual-Mode:** Dashboard ekosistem + grafik SVG 7 hari, audit pengguna + modal ringkasan, promosi peran `Admin` (khusus `Super Admin`), manajemen kategori master, log sistem terpaginasi, ekspor SQL 11 tabel, serta chat inbox live polling 5 detik.

## Prasyarat Lingkungan

- **PHP:** `8.0.30` (`C:\xampp\php\php.exe`)
- **Database:** MySQL / MariaDB (`127.0.0.1:3307`, schema `db_sisajejakuang` dan database uji `sisajejakuang_test`)
- **Node.js & NPM:** Node `v24.x` / NPM (`npm.cmd`)

## Menjalankan Proyek

1. Salin dan sesuaikan `.env` (`DB_HOST=127.0.0.1`, `DB_PORT=3307`, `DB_DATABASE=db_sisajejakuang`, `FITUR_SKOR_BULANAN_MULAI=2026-12`).
2. Pasang dependensi dan jalankan migrasi database idempoten:
   ```powershell
   C:\xampp\php\php.exe C:\ProgramData\ComposerSetup\bin\composer.phar install
   C:\xampp\php\php.exe artisan migrate
   ```
3. Build aset frontend Vue 3 + Vite:
   ```powershell
   npm.cmd install
   npm.cmd run build
   ```
4. Jalankan server lokal (PHP 8.0.30):
   ```powershell
   C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public
   ```

## Pengujian (`artisan test` & Coverage)

Pastikan database uji terpisah `sisajejakuang_test` sudah terpasang sesuai `phpunit.xml`:

```powershell
C:\xampp\php\php.exe artisan test
C:\xampp\php\phpdbg.exe -qrr vendor\bin\phpunit -c phpunit.xml --coverage-text
```

Lihat detail arsitektur kode di [docs/SOURCE_CODE.md](docs/SOURCE_CODE.md) dan laporan pengujian di [docs/hasil-pengujian.md](docs/hasil-pengujian.md).
