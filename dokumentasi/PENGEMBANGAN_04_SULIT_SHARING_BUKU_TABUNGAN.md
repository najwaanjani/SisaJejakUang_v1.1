# Pengembangan Fase 4 — Sharing Buku Tabungan dengan User Lain via Undangan Email

**Tingkat Kesulitan:** **Sulit (Arsitektur & Otorisasi Multi-User)** *(mengubah asumsi kepemilikan tunggal `tb_buku_tabungan.user_id = Auth::id()` di seluruh controller, service, dan query keuangan, serta membutuhkan alur undangan email SMTP).*  
**Cakupan Poin Pengembangan:** **Poin 4**.  
**Prasyarat:** Fase 1–3 selesai. Dikerjakan paling akhir agar tidak terjadi konflik berulang dengan perubahan skema di Fase 3.

---

## 1. Desain Arsitektur Kolaborasi Buku Tabungan

Saat ini seluruh sistem mengasumsikan 1 buku tabungan hanya dimiliki dan diakses oleh 1 user (`WHERE b.user_id = ?`). Agar sebuah buku tabungan dapat dibagikan ke user lain secara aman:
1. Pemilik asli (`tb_buku_tabungan.user_id`) tetap menjadi **`owner`** yang berhak mengelola anggota, mencabut akses, dan menghapus buku tabungan.
2. User yang diundang dan menyetujui undangan tercatat sebagai **`collaborator` / `editor`** (atau `viewer` bila hak akses bertingkat dibutuhkan) yang dapat melihat buku, melihat/mencatat transaksi, dan (sesuai peran) mengelola anggaran di buku bersama tersebut.

---

## 2. Perubahan Skema Database & Model

1. **Tabel `tb_buku_tabungan_members`:**
   - `id` (`increments`), `buku_tabungan_id` (`unsignedInteger` FK → `tb_buku_tabungan.id` `ON DELETE CASCADE`), `user_id` (`unsignedInteger` FK → `tb_user.id` `ON DELETE CASCADE`), `role` (`enum('owner', 'editor', 'viewer')`, default `'editor'`), `joined_at` (`timestamp`).
   - Unique index pada `(buku_tabungan_id, user_id)`.
   - Saat buku tabungan dibuat ([BukuTabunganService::create](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Services/BukuTabunganService.php)), otomatis sisipkan baris `owner` untuk pembuat buku (atau gunakan union `b.user_id = ? OR EXISTS (...)` di query akses).
2. **Tabel `tb_buku_tabungan_invitations`:**
   - `id` (`increments`), `buku_tabungan_id` (`unsignedInteger` FK → `tb_buku_tabungan.id` `ON DELETE CASCADE`), `inviter_id` (`unsignedInteger` FK → `tb_user.id` `ON DELETE CASCADE`), `invitee_email` (`string(150)`), `role` (`enum('editor', 'viewer')`, default `'editor'`), `token` (`string(64)` unique), `status` (`enum('pending', 'accepted', 'declined', 'revoked')`), `expires_at` (`timestamp`), `created_at` & `updated_at`.
3. **Pelacakan Aktor Transaksi Bersama (`tb_transaksi.user_id` & `tb_pemasukan.user_id`):**
   - Kolom `user_id` pada `tb_transaksi` (dan `tb_pemasukan`) sudah tersedia! Pada transaksi di buku bersama, `t.user_id` menyimpan ID anggota yang menginput transaksi sehingga riwayat jelas menunjukkan siapa yang mencatat setiap pengeluaran/pemasukan.

---

## 3. Alur Undangan Email (`Laravel Mail` & Routes)

1. **Konfigurasi Mail (`.env` & `config/mail.php`):**
   - Siapkan konfigurasi SMTP (mis. Mailpit/Mailtrap untuk pengujian lokal atau SMTP produksi) dan class `App\Mail\BookShareInvitationMail` (`Mailable`).
2. **Controller & Routes (`User\BookShareController`):**
   - `POST /accounts/{buku}/invitations` — hanya **pemilik buku (`owner`)** yang boleh mengundang email lain; tolak jika mengundang email sendiri atau user sudah menjadi anggota; buat token acak `Str::random(64)` kedaluwarsa 7 hari, kirim email undangan berisi tautan bertanda tangan/token (`/invitations/{token}`).
   - `GET /invitations/{token}` — menampilkan halaman/konfirmasi undangan:
     - Jika penerima belum login, arahkan ke `/app` (login/register dengan email undangan) dan simpan URL `intended` agar otomatis kembali ke halaman terima undangan setelah login.
     - Validasi tegas bahwa `strtolower(Auth::user()->email) === strtolower($invitation->invitee_email)` agar link tidak bisa diklaim akun lain.
   - `POST /invitations/{token}/accept` & `POST /invitations/{token}/decline` — menambahkan baris ke `tb_buku_tabungan_members` secara atomik dan menandai undangan `accepted`/`declined`.
   - `DELETE /accounts/{buku}/members/{user}` & `DELETE /accounts/{buku}/invitations/{invitation}` — pemilik mencabut akses kolaborator atau membatalkan undangan pending.

---

## 4. Refaktor Otorisasi & Dampak Perhitungan Keuangan (Bagian Paling Kritis)

Seluruh pengecekan kepemilikan tunggal harus diperbarui secara seragam melalui satu helper/Policy terpusat (`BukuTabunganPolicy` & `BookAccessService::accessibleBookIds(PDO $pdo, int $userId)`):

1. **Controllers & Policies:**
   - [AccountController.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Http/Controllers/User/AccountController.php): `update` & `destroy` buku tabungan tetap **hanya untuk `owner`**; tampilan daftar buku (`index`) menampilkan buku milik sendiri + buku yang dibagikan (diberi badge **"Dibagikan oleh {nama}"** / **"Pemilik"**).
   - [BudgetController.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Http/Controllers/User/BudgetController.php) & [AnggaranService.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Services/AnggaranService.php): izinkan `owner` dan `editor` mengelola anggaran pada buku bersama.
   - [TransactionController.php](file:///c:/xampp/htdocs/sisajejakuang_v2/app/Http/Controllers/User/TransactionController.php):
     - **Receipt (`/transactions/{transaksi}/receipt`):** ubah guard `abort_if` menjadi pengecekan apakah `Auth::id()` adalah `owner` atau anggota `tb_buku_tabungan_members` pada `transaksi.buku_tabungan_id`.
     - **Create / Update / Delete transaksi & pemasukan:** izinkan `owner` dan `editor`; tolak `viewer` dengan `403`.
2. **Services & Query Agregasi (`JOIN tb_buku_tabungan`):**
   - Ganti kondisi `WHERE b.user_id = ?` menjadi helper filter akses bersama (`b.user_id = ? OR EXISTS (SELECT 1 FROM tb_buku_tabungan_members m WHERE m.buku_tabungan_id = b.id AND m.user_id = ?)`) di:
     - `TransaksiService` (`validateReferences`, `list`, `create`, `update`, `delete`),
     - `DailyExpenseService` (`month`, `search`, `receipt`),
     - `BudgetPeriodService` (`ensureForUser`),
     - `NotificationService` (evaluasi notifikasi anggaran buku bersama untuk semua anggota terkait),
     - `DashboardService` (`userOverview`) & `FinancialHealthService` (`forUser` — tetapkan aturan bisnis yang konsisten: buku bersama ikut dihitung ke saldo/kepatuhan anggotanya dengan bobot proporsional atau penuh sesuai desain, dan tetap dijaga agar tidak terjadi double counting pada `adminOverview`!).
   - Catat nama penginput (`creator_name`) di kartu transaksi harian, buku besar, dan log audit (`SystemLogger`) saat buku digunakan oleh lebih dari 1 pengguna.

---

## 5. Checklist Kelulusan Fase 4
- [ ] Migrasi `tb_buku_tabungan_members` & `tb_buku_tabungan_invitations` berjalan mulus dan tetap menjaga kompatibilitas buku lama tanpa kolaborator.
- [ ] Pemilik buku dapat mengirim undangan via email (`Mail::fake()` lulus di Feature Test dan email link terverifikasi), serta user tujuan dapat menerima/menolak undangan.
- [ ] User lain dengan email berbeda tidak dapat mengklaim token undangan (`403`), dan user di luar anggota buku tetap ditolak mengakses buku, transaksi, maupun struk (`403`/`404`).
- [ ] Kolaborator `editor` dapat mencatat/mengedit transaksi di buku bersama dengan saldo buku terpotong atomik (`FOR UPDATE`) serta memicu log aktor yang akurat, sementara `viewer` hanya baca.
- [ ] Perhitungan `adminOverview` tidak menghitung ganda saldo buku bersama di ekosistem, dan seluruh test PHPUnit + audit UI responsif (`360px`–`1280px`) lulus 100%.
