# Dokumentasi Lengkap Sistem CRUD Per Fitur — SisaJejakUang v2

Dokumen ini merangkum seluruh fitur **CRUD (Create, Read, Update, Delete)** serta fitur analitik pada **Halaman Autentikasi, Halaman Pengguna (User), dan Halaman Administrator (Admin)** berbasis **Laravel 9 + Inertia.js + Vue 3**. Setiap fitur dijelaskan dengan **Route**, **Kode Controller**, **Query SQL**, **Daftar Variabel & Fungsinya**, **Rumus / Formula** (bila ada), serta **Contoh Alur Perhitungan** agar mudah dikonversi ke dokumen `.docx`.

---

## Ringkasan Peta Halaman & Fitur

| Kelompok Halaman | Daftar Fitur yang Didokumentasikan |
|---|---|
| **Autentikasi & Akun** | Register, Login & Domain Hooks, Logout, Update Profil, Hapus Akun |
| **User: Dashboard (`/dashboard`)** | Ringkasan Saldo & Tren Harian, Skor Kesehatan Finansial v2 (`S1`, `S2`, `S3`, Pelicinan, Guardrail), 5 Transaksi Terakhir & Struk |
| **User: Buku Tabungan (`/accounts`)** | CRUD Buku Tabungan, Pemasukan Batch 2 Kolom & Jadwal Otomatis Bulanan, Kolaborasi / Sharing via Email, CRUD Anggaran & Rollover, CRUD Tingkat Anggaran |
| **User: Transaksi & Kalender (`/transactions`)** | CRUD Transaksi Pengeluaran (Atomik & Backdate), Kalender Harian & Snapshot Skor Lampau, Pencarian Lintas Bulan, CRUD Kategori Kustom, Neraca Buku Besar + Ekspor Excel/CSV + *Your Money Trail* |
| **User: Notifikasi (`/notifications`)** | Evaluasi Peringatan Anggaran Kolaboratif, Baca & Hapus Notifikasi |
| **User: Pengaturan (`/settings`)** | Halaman Pengaturan Akun User |
| **Lintas Halaman** | Chat Dua Arah User ↔ Admin (`/chat/*`) |
| **Admin: Dashboard (`/admin/dashboard`)** | Statistik Global Ekosistem, Rerata Skor & Kepatuhan Anggaran, Log Terbaru |
| **Admin: Chat (`/admin/chats`)** | Daftar Percakapan & Balas Pesan User |
| **Admin: Audit Pengguna (`/admin/users`)** | Audit Daftar User, Modal Ringkasan Finansial User, Promote Admin oleh Super Admin |
| **Admin: Kategori Master (`/admin/categories`)** | CRUD Kategori Global Sistem |
| **Admin: Log & Ekspor (`/admin/logs`, `/admin/export-sql`)** | Audit Log Terpaginasi & Ekspor Dump SQL 14 Tabel |
| **Admin: Panduan & Pengaturan (`/admin/guide`, `/admin/settings`)** | Halaman Panduan Admin & Pengaturan Akun Admin |

---

# BAGIAN A — AUTENTIKASI & PENGELOLAAN SESI

## A.1 Halaman Autentikasi (`/app`) — Fitur Login, Register, & Logout

### 1. Daftar Route

| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/` | Closure (`view('landing')`) | `web` | `landing` |
| `GET` | `/app` | `AuthController@showApp` | `guest` | `login` |
| `POST` | `/login` | `AuthController@login` | `guest` | `login.attempt` |
| `POST` | `/register` | `AuthController@register` | `guest` | `register.attempt` |
| `POST` | `/logout` | `AuthController@logout` | `auth` | `logout` |

### 2. Kode Controller (`app/Http/Controllers/AuthController.php`)

```php
public function showApp(Request $request): Response
{
    $tab = $request->query('tab') === 'register' ? 'register' : 'login';

    return Inertia::render('Auth/LoginRegister', [
        'initialTab' => $tab,
    ]);
}

public function login(LoginRequest $request): RedirectResponse
{
    $credentials = $request->only('email', 'password');
    $pdo = $this->pdo();

    if (!Auth::attempt($credentials)) {
        $email = trim((string) $request->input('email', ''));
        SystemLogger::write($pdo, $email !== '' ? $email : 'Guest', 'Percobaan login gagal', 'failed');

        return back()
            ->withErrors(['email' => 'Email atau Password salah.'])
            ->withInput($request->only('email'))
            ->with('error', 'Email atau Password salah.');
    }

    $request->session()->regenerate();
    $user = Auth::user();

    if ($user && $user->role === 'user') {
        $uid = (int) $user->id;
        TingkatService::ensureDefaults($pdo, $uid);
        PemasukanService::ensureScheduledIncomes($pdo, $uid);
        BudgetPeriodService::ensureForUser($pdo, $uid);
        NotificationService::evaluateAll($pdo, $uid);
    }

    SystemLogger::write($pdo, (string) ($user?->email ?? 'Guest'), 'Login berhasil', 'success');

    if ($user && $user->role === 'admin') {
        return redirect()->route('admin.dashboard');
    }

    return redirect()->route('user.dashboard');
}

public function register(RegisterRequest $request): RedirectResponse
{
    $payload = [
        'name' => $request->validated('name'),
        'email' => $request->validated('email'),
        'password' => $request->validated('password'),
        'role' => 'user', // Registrasi publik selalu dipaksa menjadi 'user'
    ];

    return $this->runMutation(function () use ($payload) {
        AuthService::register($this->pdo(), $payload);
        return redirect()->route('login', ['tab' => 'login'])
            ->with('success', 'Pendaftaran berhasil. Silakan login.');
    }, 'Pendaftaran berhasil. Silakan login.');
}

public function logout(Request $request): SymfonyResponse
{
    SystemLogger::write($this->pdo(), $this->actor($request), 'Logout berhasil', 'success');

    Auth::logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();

    $request->session()->flash('info', 'Logout berhasil.');
    return Inertia::location('/');
}
```

### 3. Query SQL Utama (`AuthService::register`)

```sql
-- 1. Cek duplikasi email
SELECT id FROM tb_user WHERE email = ?;

-- 2. Simpan user baru (role selalu dipaksa 'user')
INSERT INTO tb_user (name, email, password, role) VALUES (?, ?, ?, 'user');

-- 3. Seed 2 kategori kustom awal & 3 tingkat bawaan
INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori) VALUES (?, ?, 'kustom');
INSERT IGNORE INTO tb_tingkat_anggaran (user_id, nama_tingkat, urutan, batas_porsi, is_default)
VALUES (?, ?, ?, ?, 1);

-- 4. Catat audit log
INSERT INTO tb_system_logs (actor, action, status) VALUES (?, ?, ?);
```

### 4. Daftar Variabel & Fungsinya (`AuthController` & `AuthService`)
- `$tab` = variabel untuk menentukan tab awal yang aktif pada halaman Auth (`'login'` atau `'register'`).
- `$credentials` = array berisi `'email'` dan `'password'` yang diinput user untuk proses `Auth::attempt()`.
- `$pdo` = objek koneksi PDO langsung ke database MySQL yang dipakai oleh service domain.
- `$user` = objek model pengguna aktif dari `Auth::user()` setelah login atau dari `$request->user()`.
- `$uid` = ID integer milik pengguna aktif (`(int) $user->id`) yang dipakai saat menjalankan *hook* login user.
- `$payload` = array data registrasi (`name`, `email`, `password`, dan `'role' => 'user'`) dari `RegisterRequest`.
- `$requestedRole` = peran yang dikirim pada input registrasi untuk memastikan registrasi publik selalu ditolak jika bukan `'user'`.
- `$hashedPassword` = string *hash* kata sandi hasil `password_hash($password, PASSWORD_DEFAULT)` sebelum disimpan ke `tb_user`.
- `$newUserId` = ID integer akun yang baru dibuat oleh `lastInsertId()` untuk *seeding* 2 kategori kustom awal dan 3 tingkat anggaran bawaan.

### 5. Penjelasan & Contoh Alur
- Saat **Register**, meskipun payload mencoba mengirim `role = 'admin'`, `AuthController` memaksa `'role' => 'user'` (dan `AuthService::register` menolak selain `'user'`). Otomatis ditanamkan 2 kategori awal (`Kopi & Nongkrong`, `Skincare`) serta 3 tingkat anggaran (`Primer`, `Sekunder`, `Tersier`).
- Saat **Login sebagai `user`**, sistem otomatis menjalankan 4 inisialisasi berurutan: `ensureDefaults` → `ensureScheduledIncomes` (materialisasi pemasukan bulanan berulang) → `ensureForUser` (rollover periode anggaran + snapshot `tb_skor_bulanan` lampau) → `evaluateAll` (peringatan limit anggaran).
- Saat **Logout**, `Inertia::location('/')` memaksa navigasi halaman penuh ke Blade `landing.blade.php` (`409` + header `X-Inertia-Location: /` pada request Inertia).

---

# BAGIAN B — HALAMAN PENGGUNA (USER)

## B.1 Halaman Dashboard User (`/dashboard`) — Fitur Ringkasan & Tren Harian

### 1. Daftar Route

| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/dashboard` | `User\DashboardController@index` | `auth` | `user.dashboard` |

### 2. Kode Controller (`app/Http/Controllers/User/DashboardController.php`)

```php
public function index(Request $request): Response
{
    $uid = (int) $request->user()->id;
    $pdo = $this->pdo();

    TingkatService::ensureDefaults($pdo, $uid);
    PemasukanService::ensureScheduledIncomes($pdo, $uid);
    BudgetPeriodService::ensureForUser($pdo, $uid);

    return Inertia::render('User/Dashboard', [
        'overview' => DashboardService::userOverview($pdo, $uid),
        'health' => FinancialHealthService::forUser($pdo, $uid),
    ]);
}
```

### 3. Query SQL (`DashboardService::userOverview`)

Kondisi akses buku (`$bookCond` dari `BookAccessService::accessSqlCondition('b')`) menyertakan buku milik pribadi **maupun** buku yang dibagikan kepada user (`tb_buku_tabungan_members`):

```sql
-- 1. Total Saldo Saat Ini & Saldo Awal (Buku Pribadi + Buku Bersama)
SELECT COALESCE(SUM(b.saldo_saat_ini), 0), COALESCE(SUM(b.saldo_awal), 0)
FROM tb_buku_tabungan b
WHERE (b.user_id = ? OR EXISTS (
    SELECT 1 FROM tb_buku_tabungan_members btm
    WHERE btm.buku_tabungan_id = b.id AND btm.user_id = ?
));

-- 2. Total Pengeluaran Bulan Berjalan
SELECT COALESCE(SUM(t.nominal), 0)
FROM tb_transaksi t
JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
WHERE (<bookCond>) AND t.tanggal_transaksi >= ? AND t.tanggal_transaksi < ?;

-- 3. Total Limit Efektif Seluruh Anggaran Bulan Berjalan
SELECT COALESCE(SUM(COALESCE(p.limit_efektif, a.batas_limit)), 0)
FROM tb_anggaran a
JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
LEFT JOIN tb_periode_anggaran p ON p.anggaran_id = a.id AND p.periode = ?
WHERE <bookCond>;

-- 4. Komparasi Kebutuhan vs Keinginan
SELECT t.prioritas, COALESCE(SUM(t.nominal), 0) AS total
FROM tb_transaksi t
JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
WHERE <bookCond>
GROUP BY t.prioritas;

-- 5. 10 Transaksi Terbaru (ditampilkan 5 teratas & dapat disortir di UI)
SELECT t.*, b.nama_buku, k.nama_kategori, u.name AS creator_name
FROM tb_transaksi t
JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
JOIN tb_kategori k ON t.kategori_id = k.id
LEFT JOIN tb_user u ON t.user_id = u.id
WHERE <bookCond>
ORDER BY t.tanggal_transaksi DESC, t.id DESC
LIMIT 10;

-- 6. Tren Pengeluaran Harian Sepanjang Bulan (hari ke-1 s.d. akhir bulan)
SELECT DAY(t.tanggal_transaksi) AS hari, COALESCE(SUM(t.nominal), 0) AS total
FROM tb_transaksi t
JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
WHERE (<bookCond>) AND t.tanggal_transaksi >= ? AND t.tanggal_transaksi < ?
GROUP BY DAY(t.tanggal_transaksi);
```

### 4. Daftar Variabel & Fungsinya (`DashboardController` & `DashboardService::userOverview`)
- `$uid` = ID integer pengguna aktif yang sedang membuka halaman dashboard.
- `$today` = objek `DateTimeImmutable` tanggal hari ini pada zona waktu `Asia/Jakarta` sebagai tanggal acuan statistik.
- `$periode` = string periode bulan berjalan berformat `'YYYY-MM'` (mis. `'2026-12'`).
- `$monthStart` / `$nextMonthStart` = batas tanggal awal bulan berjalan (`YYYY-MM-01`) dan awal bulan berikutnya untuk rentang filter query SQL.
- `$bookCond` = fragmen kondisi SQL (`BookAccessService::accessSqlCondition('b')`) agar buku pribadi maupun buku bersama ikut dihitung.
- `$totalBalance` = total akumulasi saldo tersedia (`SUM(b.saldo_saat_ini)`) dari seluruh buku yang dapat diakses user.
- `$initialBalance` = total akumulasi saldo awal (`SUM(b.saldo_awal)`) dari seluruh buku yang dapat diakses user.
- `$monthlyExpense` = total nominal pengeluaran user (`SUM(t.nominal)`) sepanjang bulan berjalan.
- `$totalBudgetLimits` = total seluruh limit efektif anggaran (`COALESCE(p.limit_efektif, a.batas_limit)`) pada bulan berjalan.
- `$needs` / `$wants` = masing-masing total nominal transaksi dengan prioritas `'Kebutuhan'` dan `'Keinginan'`.
- `$recentTransactions` = daftar maksimal 10 transaksi terbaru (beserta nama buku, kategori, dan nama pembuat) untuk kartu Aktivitas Terakhir.
- `$daysInMonth` = jumlah hari kalender pada bulan berjalan (`28..31`).
- `$dailyAmounts` / `$monthlyDailyTrend` = array peta pengeluaran per tanggal (`1..$daysInMonth`) dan struktur siap pakai grafik tren harian.

### 5. Contoh Perhitungan
Misalkan pada Desember 2026 (31 hari), User A punya 1 buku pribadi (`saldo_saat_ini = Rp 2.500.000`) dan 1 buku bersama (`saldo_saat_ini = Rp 1.500.000`), total transaksi Desember `Rp 650.000`, dan total limit efektif 2 anggaran (`Rp 1.000.000 + Rp 500.000`):
- `total_balance` = `2.500.000 + 1.500.000` = **Rp 4.000.000**
- `monthly_expense` = **Rp 650.000**
- `total_budget_limits` = **Rp 1.500.000**
- `monthly_daily_trend`: array berisi 31 elemen (`day: 1..31`), hari tanpa transaksi bernilai `0.0`.

---

## B.2 Halaman Dashboard User (`/dashboard`) — Fitur Skor Kesehatan Finansial v2

Fitur ini dihitung secara deterministik oleh `FinancialHealthService::forUser()` dan kelas murni `App\Domain\FinancialHealth` + `App\Domain\ScoringConfig`.

### 1. Query Rekonstruksi Data (`FinancialHealthService::forUser`)

```sql
-- 1. Rekonstruksi saldo pada tanggal acuan ($asOf) dengan memperhitungkan mutasi setelah asOf
SELECT b.id, b.saldo_awal, b.saldo_saat_ini, b.created_at
FROM tb_buku_tabungan b WHERE <bookCond>;

SELECT COALESCE(SUM(nominal), 0) FROM tb_transaksi WHERE buku_tabungan_id = ? AND tanggal_transaksi >= ?;
SELECT COALESCE(SUM(nominal), 0) FROM tb_pemasukan WHERE buku_tabungan_id = ? AND tanggal_pemasukan >= ?;
SELECT COALESCE(SUM(nominal), 0) FROM tb_transaksi WHERE buku_tabungan_id = ? AND tanggal_transaksi >= ? AND tanggal_transaksi < ?;
SELECT COALESCE(SUM(nominal), 0) FROM tb_pemasukan WHERE buku_tabungan_id = ? AND tanggal_pemasukan >= ? AND tanggal_pemasukan < ?;

-- 2. Statistik pengeluaran 30 hari terakhir & keyakinan data
SELECT COALESCE(SUM(t.nominal), 0) AS total_30h,
       COUNT(DISTINCT t.tanggal_transaksi) AS hari_30h,
       COUNT(t.id) AS trx_30h
FROM tb_transaksi t
JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
WHERE (<bookCond>) AND t.tanggal_transaksi >= ? AND t.tanggal_transaksi < ?;

-- 3. Daftar anggaran + limit efektif bulan berjalan + realisasi terpakai
SELECT a.id, a.buku_tabungan_id, a.nama_anggaran, a.batas_limit, a.tingkat_id,
       p.limit_dasar, p.bawa_sisa, p.limit_efektif,
       COALESCE((SELECT SUM(t.nominal) FROM tb_transaksi t
                 WHERE t.anggaran_id = a.id AND t.tanggal_transaksi >= ? AND t.tanggal_transaksi < ?), 0) AS terpakai
FROM tb_anggaran a
JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
LEFT JOIN tb_periode_anggaran p ON p.anggaran_id = a.id AND p.periode = ?
WHERE (<bookCond>) AND (? = 0 OR a.created_at <= ? OR p.id IS NOT NULL);

-- 4. Komposisi pengeluaran 30 hari per tingkat (anggaran Bebas / NULL masuk fallback Tersier)
SELECT a.tingkat_id AS raw_tid, COALESCE(SUM(t.nominal), 0) AS total
FROM tb_transaksi t
JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
LEFT JOIN tb_anggaran a ON t.anggaran_id = a.id
WHERE (<bookCond>) AND t.tanggal_transaksi >= ? AND t.tanggal_transaksi < ?
GROUP BY a.tingkat_id;
```

### 2. Rumus / Formula (`App\Domain\FinancialHealth` & `ScoringConfig`)

**Parameter Default (`ScoringConfig::defaults()`):**
- Bobot indikator: $w_{\text{saldo}} = 0.35$, $w_{\text{anggaran}} = 0.40$, $w_{\text{komposisi}} = 0.25$.
- Indikator 1 (`S1`): $w_R = 0.35$, $w_Q = 0.35$, $w_K = 0.30$, `runway_penuh_hari` = $60$ hari.
- Indikator 2 (`S2`): `aman_hingga` $a = 0.80$, `nilai_di_limit` $v = 0.70$, `nol_di` $z = 1.50$, `hari_min_proyeksi` = $5$, `laju_bobot_maks` = $0.50$.
- Indikator 3 (`S3`): `toleransi_komposisi` = $0.50$ (default batas porsi: `Primer` = bebas/`null`, `Sekunder` = `30%`, `Tersier` = `20%`).
- Ambang status: `Sehat` ($\ge 70$), `Waspada` ($40\text{–}69$), `Kritis` ($< 40$).
- `hari_pelicinan` = $10$ hari, `skor_maks_saldo_habis` = $39$.

#### A. Rekonstruksi Saldo per Buku
Untuk setiap buku:
$$\text{Saldo}(asOf) = \text{saldo\_saat\_ini} + \text{trxAfter} - \text{incomeAfter}$$
$$\text{SaldoAwalBulan} = \begin{cases} \text{Saldo}(asOf) + \text{spentMonth} - \text{incomeMonth}, & \text{jika buku dibuat sebelum awal bulan} \\ \text{saldo\_awal}, & \text{jika buku dibuat pada bulan acuan atau sesudahnya} \end{cases}$$

#### B. Indikator 1 — Ketahanan & Kecukupan Saldo ($S_1$)
- **Retensi ($R$):** $R = \min\left(1,\ \max\left(0,\ \dfrac{\text{SaldoTotal}}{\text{SaldoAwalBulan}}\right)\right)$ (atau $0$ bila $\text{SaldoAwalBulan} \le 0$)
- **Runway ($Q$):** dengan $\text{harian} = \dfrac{\text{Pengeluaran30h}}{30}$:
  $$Q = \begin{cases} \min\left(1,\ \max\left(0,\ \dfrac{\text{SaldoTotal} / \text{harian}}{60}\right)\right), & \text{harian} > 0 \\ 1, & \text{harian} = 0 \text{ dan SaldoTotal} > 0 \\ 0, & \text{lainnya} \end{cases}$$
- **Kecukupan Sisa Limit ($K$):** untuk tiap buku hitung $\text{sisaLimit}_i = \sum \max(0,\ \text{limitEfektif} - \text{terpakai})$ dan $\text{tertutup}_i = \min(\max(0, \text{saldo}_i),\ \text{sisaLimit}_i)$.
  $$K = \dfrac{\sum \text{tertutup}_i}{\sum \text{sisaLimit}_i} \quad (\text{jika } \sum \text{sisaLimit}_i > 0,\text{ jika } 0 \text{ maka } K = \text{null})$$
- **Skor $S_1$:**
  - Jika $K \neq \text{null}$: $S_1 = 100 \times (0.35 R + 0.35 Q + 0.30 K)$
  - Jika $K = \text{null}$: bobot $w_R, w_Q$ dinormalisasi ($0.5 R + 0.5 Q$), $S_1 = 100 \times (0.5 R + 0.5 Q)$

#### C. Indikator 2 — Kepatuhan Anggaran & Laju ($S_2$)
Untuk setiap anggaran dengan rasio $u = \dfrac{\text{used}}{\text{limit}}$:
$$c_{\text{score}}(u) = \begin{cases} 1.0, & u \le 0.8 \\ 1.0 - \dfrac{u - 0.8}{0.2} \times 0.3, & 0.8 < u \le 1.0 \\ 0.7 - \dfrac{u - 1.0}{0.5} \times 0.7, & 1.0 < u \le 1.5 \\ 0.0, & u > 1.5 \end{cases}$$
- Jika $\text{day} < 5$: $c = c_{\text{pakai}}$.
- Jika $\text{day} \ge 5$: $\text{proyeksi} = \dfrac{\text{terpakai}}{\text{day}} \times \text{daysInMonth}$, $w_{\text{laju}} = 0.5 \times \dfrac{\text{day}}{\text{daysInMonth}}$, dan:
  $$c = (1 - w_{\text{laju}})\,c_{\text{pakai}} + w_{\text{laju}}\,c_{\text{proyeksi}}$$
- Urutkan tingkat user berdasarkan `(urutan, id)`: $n$ tingkat mendapat bobot berturut-turut $n, n-1, \dots, 1$ (contoh: Primer = $3$, Sekunder = $2$, Tersier/tanpa tingkat = $1$).
  $$S_2 = 100 \times \dfrac{\sum (\text{bobot}_j \times c_j)}{\sum \text{bobot}_j}$$

#### D. Indikator 3 — Komposisi Pengeluaran 30 Hari ($S_3$)
Untuk total pengeluaran 30 hari $T > 0$, tiap tingkat memiliki porsi $p_k = \dfrac{\text{spent}_k}{T}$ dan kelebihan $k_k = \max\left(0,\ p_k - \dfrac{\text{batas\_porsi}_k}{100}\right)$ (0 jika `batas_porsi` = `null`). Total kelebihan $\text{excess} = \sum k_k$:
$$S_3 = 100 \times \left(1 - \min\left(1,\ \dfrac{\text{excess}}{0.5}\right)\right)$$

#### E. Agregasi Akhir, Pelicinan, Guardrail, & Keyakinan
1. **Normalisasi Bobot Dinamis:** Jika ada indikator bernilai `null`, hanya bobot indikator tersedia yang dijumlahkan ($\sum w_{\text{tersedia}}$), lalu $w_{\text{norm},m} = \dfrac{w_m}{\sum w_{\text{tersedia}}}$.
   $$\text{SkorDasar} = \sum w_{\text{norm},m} \times S_m$$
2. **Pelicinan Awal Bulan:** Bila `skor_bulan_lalu` tersedia dan $\text{day} < 10$, maka $\alpha = \dfrac{\text{day}}{10}$ dan:
   $$\text{Skor} = \alpha \times \text{SkorDasar} + (1 - \alpha) \times \text{SkorBulanLalu}$$
3. **Guardrail Saldo Habis:** Bila $\text{SaldoTotal} \le 0$ dan hasil $> 39$, skor dipaksa turun menjadi maksimal **39 (`Kritis`)**.
4. **Keyakinan Data:**
   - `Rendah`: $\text{hari\_30h} < 3$ atau $\text{trx\_30h} < 5$
   - `Tinggi`: $\text{hari\_30h} \ge 10$ dan $\text{trx\_30h} \ge 20$
   - `Sedang`: selain keduanya.

### 3. Daftar Variabel & Fungsinya (`FinancialHealthService` & `FinancialHealth`)
- `$asOf` / `$asOfDate` / `$dayAfterAsOf` = tanggal acuan perhitungan skor (`YYYY-MM-DD`), dan tanggal H+1 untuk merekonstruksi saldo mundur bila `$asOf` historis.
- `$hariKe` / `$hariTotal` = urutan hari ke-berapa dalam bulan acuan (`$day`) dan total hari dalam bulan kalender tersebut (`$daysInMonth`).
- `$start30d` = tanggal awal jendela geser 30 hari terakhir (`$asOf - 29 hari`).
- `$isHistorical` / `$historicalFlag` = penanda apakah skor dihitung untuk tanggal lampau (`1`) atau hari ini (`0`), agar anggaran yang dibuat sesudah tanggal acuan tidak ikut dihitung.
- `$trxAfter` / `$incomeAfter` = total pengeluaran dan pemasukan sesudah tanggal `$asOf` untuk mengembalikan `saldo_saat_ini` ke nilai saldo pada tanggal `$asOf` (`$balAtAsOf`).
- `$saldoSekarang` = total saldo seluruh buku tabungan pada tanggal acuan `$asOf` (`$saldoTotal`).
- `$saldoAwalBulan` = estimasi total saldo awal bulan berjalan hasil rekonstruksi (`$balAtAsOf + $spentMonth - $incomeMonth` untuk buku lama, atau `saldo_awal` untuk buku baru).
- `$pengeluaran30h` / `$hariTercatat30h` / `$jumlahTrx30h` = total nominal transaksi, jumlah hari unik bertransaksi, dan jumlah transaksi dalam 30 hari terakhir (penentu level `keyakinan`: `Rendah`, `Sedang`, atau `Tinggi`).
- `$s1`, `$r`, `$q`, `$k` = hasil Indikator 1 (*Ketahanan & Kecukupan Saldo*) beserta 3 komponen pembentuknya: Retensi (`$r`), Runway (`$q`), dan Kecukupan Sisa Limit (`$k`).
- `$s2`, `$budgetsInput`, `$weights`, `$proyeksi`, `$w` = hasil Indikator 2 (*Kepatuhan Anggaran*), daftar input anggaran, bobot tingkat (`Primer=3, Sekunder=2, Tersier=1`), proyeksi akhir bulan, dan bobot laju (`$w_laju`).
- `$s3`, `$spentByTier`, `$komposisiInput`, `$excess` = hasil Indikator 3 (*Komposisi Pengeluaran 30 Hari*), total belanja per tingkat, serta akumulasi kelebihan porsi (`$excess`).
- `$dasar` / `$skor` / `$final` = skor mentah tertimbang sebelum pelicinan, skor setelah pelicinan & guardrail, dan skor bulat akhir (`0..100`).
- `$skorBulanLaluInt` / `$a` / `$dihaluskan` = skor snapshot bulan sebelumnya, rasio bobot pelicinan awal bulan (`min(1, $day / 10)`), dan boolean penanda apakah pelicinan aktif.
- `$guardrail` = boolean bernilai `true` bila saldo total $\le 0$ sehingga skor dipaksa turun menjadi maksimal `39` (`Kritis`).
- `$rekomendasi` / `$list` (penalties) = daftar penyebab penurunan skor (poin hilang per sumber) dan saran aksi otomatis dari `Recommendations::build()`.

### 4. Contoh Alur Perhitungan Skor Kesehatan Finansial
Misal pada **tanggal 15** dari **30 hari** (`hari_30h = 12`, `trx_30h = 22`), User B memiliki:
- 1 Buku (`saldo_awal_bulan = Rp 5.000.000`, `saldo = Rp 3.000.000`), `pengeluaran_30h = Rp 2.000.000`.
- 1 Anggaran `Makan` (Primer, `bobot = 3`, `limit_efektif = Rp 2.000.000`, `terpakai = Rp 1.000.000`, `sisa_limit = Rp 1.000.000`).
- Komposisi 30 hari: `Primer Rp 1.600.000` (80%), `Sekunder Rp 400.000` (20%, batas 30%), `Tersier Rp 0` (0%, batas 20%).

**Langkah Hitung:**
1. **$S_1$ (Ketahanan Saldo):**
   - $R = \min(1, 3.000.000 / 5.000.000) = 0.60$
   - $\text{harian} = 2.000.000 / 30 = 66.667$; runway $= 3.000.000 / 66.667 = 45\text{ hari}$; $Q = 45 / 60 = 0.75$
   - $\text{tertutup} = \min(3.000.000, 1.000.000) = 1.000.000$; $K = 1.000.000 / 1.000.000 = 1.00$
   - $S_1 = 100 \times (0.35(0.60) + 0.35(0.75) + 0.30(1.00)) = 100 \times (0.21 + 0.2625 + 0.30) = \mathbf{77.25}$
2. **$S_2$ (Kepatuhan Anggaran):**
   - $u_{\text{pakai}} = 1.000.000 / 2.000.000 = 0.50 \le 0.80 \implies c_{\text{pakai}} = 1.0$
   - Proyeksi akhir bulan: $(1.000.000 / 15) \times 30 = 2.000.000 \implies u_{\text{proy}} = 1.00 \implies c_{\text{proy}} = 0.70$
   - $w_{\text{laju}} = 0.50 \times (15 / 30) = 0.25$
   - $c = (1 - 0.25)(1.0) + 0.25(0.70) = 0.75 + 0.175 = 0.925 \implies S_2 = 100 \times 0.925 = \mathbf{92.5}$
3. **$S_3$ (Komposisi):**
   - Primer tidak punya `batas_porsi` (`null` → kelebihan `0`); Sekunder $20\% \le 30\%$ (`0`); Tersier $0\% \le 20\%$ (`0`).
   - $\text{excess} = 0 \implies S_3 = \mathbf{100.0}$
4. **Skor Akhir:**
   - $\text{SkorDasar} = (0.35 \times 77.25) + (0.40 \times 92.5) + (0.25 \times 100.0) = 27.0375 + 37.0 + 25.0 = 89.0375 \approx \mathbf{89}$ (`Sehat`, keyakinan `Tinggi`).
   - Karena `day = 15 >= 10`, pelicinan tidak aktif, dan saldo $> 0$ sehingga guardrail tidak aktif.

---

## B.3 Halaman Buku Tabungan & Anggaran (`/accounts`)

### B.3.1 Fitur CRUD Buku Tabungan

#### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/accounts` | `User\AccountController@index` | `auth` | `accounts.index` |
| `POST` | `/accounts` | `User\AccountController@store` | `auth` | `accounts.store` |
| `PUT` | `/accounts/{buku}` | `User\AccountController@update` | `auth` | `accounts.update` |
| `DELETE` | `/accounts/{buku}` | `User\AccountController@destroy` | `auth` | `accounts.destroy` |

#### 2. Kode Controller (`app/Http/Controllers/User/AccountController.php`)
```php
public function index(Request $request): Response
{
    $uid = (int) $request->user()->id;
    $pdo = $this->pdo();

    TingkatService::ensureDefaults($pdo, $uid);
    PemasukanService::ensureScheduledIncomes($pdo, $uid);
    BudgetPeriodService::ensureForUser($pdo, $uid);

    return Inertia::render('User/Accounts', [
        'accounts' => $this->userAccountsWithBudgets($uid),
        'tiers' => TingkatService::list($pdo, $uid),
        'pending_invitations' => BookAccessService::pendingInvitationsForEmail($pdo, (string) $request->user()->email),
        'incomes' => PemasukanService::list($pdo, $uid),
    ]);
}

public function store(StoreAccountRequest $request): RedirectResponse
{
    $uid = (int) $request->user()->id;
    $actor = $this->actor($request);

    return $this->runMutation(function () use ($request, $uid, $actor) {
        BukuTabunganService::create(
            $this->pdo(),
            $uid,
            (string) $request->validated('nama_buku'),
            (float) $request->validated('saldo_awal'),
            $actor
        );
    }, 'Buku Tabungan berhasil dibuat.');
}

public function update(UpdateAccountRequest $request, BukuTabungan $buku): RedirectResponse
{
    $uid = (int) $request->user()->id;
    abort_if((int) $buku->user_id !== $uid, 403, 'Buku tabungan bukan milik Anda.');

    $actor = $this->actor($request);

    return $this->runMutation(function () use ($request, $buku, $uid, $actor) {
        $data = BukuTabunganService::update(
            $this->pdo(),
            $uid,
            (int) $buku->id,
            (string) $request->validated('nama_buku'),
            (float) $request->validated('saldo_awal'),
            $actor
        );

        $redirect = back()->with('success', 'Buku Tabungan berhasil diperbarui.');
        if (!empty($data['peringatan'])) {
            $redirect->with('warning', (string) $data['peringatan']);
        }
        return $redirect;
    }, 'Buku Tabungan berhasil diperbarui.');
}

public function destroy(Request $request, BukuTabungan $buku): RedirectResponse
{
    $uid = (int) $request->user()->id;
    abort_if((int) $buku->user_id !== $uid, 403, 'Buku tabungan bukan milik Anda.');

    $nama = (string) $buku->nama_buku;
    $buku->delete();
    SystemLogger::write($this->pdo(), $this->actor($request), "Menghapus Buku Tabungan: {$nama}");

    return back()->with('info', 'Buku Tabungan berhasil dihapus.');
}
```

#### 3. Query SQL (`BukuTabunganService` & `BookAccessService::listAccessibleBooks`)
```sql
-- Create: tambah buku + daftarkan creator sebagai 'owner' di tabel anggota
INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini) VALUES (?, ?, ?, ?);
INSERT IGNORE INTO tb_buku_tabungan_members (buku_tabungan_id, user_id, role) VALUES (?, ?, 'owner');

-- Read: buku milik sendiri + buku kolaborasi beserta peran & pemilik
SELECT b.*, u.name AS owner_name, u.email AS owner_email,
       CASE WHEN b.user_id = ? THEN 'owner' ELSE COALESCE(m.role, 'viewer') END AS access_role
FROM tb_buku_tabungan b
JOIN tb_user u ON b.user_id = u.id
LEFT JOIN tb_buku_tabungan_members m ON m.buku_tabungan_id = b.id AND m.user_id = ?
WHERE (b.user_id = ? OR EXISTS (SELECT 1 FROM tb_buku_tabungan_members btm WHERE btm.buku_tabungan_id = b.id AND btm.user_id = ?))
ORDER BY (b.user_id = ?) DESC, b.id DESC;

-- Update (atomik FOR UPDATE + SAVEPOINT): kunci buku, cek delta saldo, update buku
SELECT id, nama_buku, saldo_awal, saldo_saat_ini FROM tb_buku_tabungan WHERE id = ? AND user_id = ? FOR UPDATE;
UPDATE tb_buku_tabungan SET nama_buku = ?, saldo_awal = ?, saldo_saat_ini = ? WHERE id = ? AND user_id = ?;
SELECT nama_anggaran, batas_limit FROM tb_anggaran WHERE buku_tabungan_id = ? AND batas_limit > ?;
```

#### 4. Daftar Variabel & Fungsinya (`AccountController` & `BukuTabunganService`)
- `$uid` = ID integer pengguna aktif pemilik atau anggota buku tabungan.
- `$actor` = string email/identitas aktor pencatat ke `tb_system_logs`.
- `$namaBuku` / `$namaBukuBaru` = nama buku tabungan (1..100 karakter) yang diinput user saat buat atau ubah buku.
- `$saldoAwal` / `$saldoAwalBaru` = nominal saldo awal (`>= 0`) yang diinput user saat membuat atau mengedit buku tabungan.
- `$newBookId` = ID integer buku tabungan baru hasil `INSERT INTO tb_buku_tabungan` yang langsung didaftarkan sebagai `'owner'` di `tb_buku_tabungan_members`.
- `$namaLama` / `$saldoAwalLama` / `$saldoSaatIniLama` = nilai nama, saldo awal, dan saldo berjalan sebelum buku tabungan diubah (dikunci `FOR UPDATE`).
- `$delta` = selisih antara `$saldoAwalBaru` dan `$saldoAwalLama` untuk menyesuaikan `saldo_saat_ini`.
- `$saldoBaru` = hasil penyesuaian saldo berjalan (`round($saldoSaatIniLama + $delta, 2)`), ditolak jika bernilai `< 0`.
- `$overBudgets` / `$peringatan` = daftar pos anggaran pada buku tersebut yang `batas_limit`-nya melebihi `$saldoBaru` beserta pesan peringatannya (tidak memblokir update).

#### 5. Formula & Contoh Perhitungan Update Saldo Awal
Saat mengedit `saldo_awal` buku yang sudah punya riwayat transaksi:
$$\Delta = \text{saldo\_awal\_baru} - \text{saldo\_awal\_lama}$$
$$\text{saldo\_saat\_ini\_baru} = \text{saldo\_saat\_ini\_lama} + \Delta$$
- **Contoh:** Buku *Gopay* awalnya dibuat dengan `saldo_awal = Rp 1.000.000`, lalu dipakai transaksi `Rp 300.000` sehingga `saldo_saat_ini = Rp 700.000`.
  - Jika diubah ke `saldo_awal = Rp 1.500.000` ($\Delta = +500.000$), maka `saldo_saat_ini` menjadi `700.000 + 500.000` = **Rp 1.200.000**.
  - Jika diturunkan ke `saldo_awal = Rp 200.000` ($\Delta = -800.000$), maka `saldo_saat_ini` menjadi `700.000 - 800.000 = -100.000 < 0` → **ditolak** (`Saldo awal terlalu kecil: pengeluaran tercatat melebihi saldo awal tersebut.`).

---

### B.3.2 Fitur Tambah Pemasukan (Batch 2 Kolom & Otomatis Terjadwal)

#### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `POST` | `/incomes/batch` | `User\IncomeController@batchStore` | `auth` | `incomes.batch_store` |

#### 2. Kode Controller (`app/Http/Controllers/User/IncomeController.php`)
```php
public function batchStore(StoreBatchIncomeRequest $request): RedirectResponse
{
    $uid = (int) $request->user()->id;
    $actor = $this->actor($request);
    $validated = $request->validated();

    return $this->runMutation(function () use ($uid, $actor, $validated) {
        $res = PemasukanService::batchAdd(
            $this->pdo(),
            $uid,
            $validated['entries'],
            $validated['tanggal_pemasukan'] ?? null,
            (string) ($validated['mode_input'] ?? 'manual'),
            (string) ($validated['jadwal_otomatis'] ?? 'sekali'),
            $validated['keterangan'] ?? null,
            $actor
        );

        if (($res['added_count'] ?? 0) === 0) {
            return back()->with('info', 'Tidak ada nominal pemasukan yang diisi (nilai 0 dilewati).');
        }

        $totalFmt = number_format((float) $res['total_nominal'], 0, ',', '.');
        return back()->with('success', "Pemasukan Rp {$totalFmt} berhasil ditambahkan ke {$res['added_count']} buku tabungan.");
    }, 'Pemasukan berhasil disimpan.');
}
```
*(Request `StoreBatchIncomeRequest` otomatis menormalisasi kolom nominal yang kosong `''`/`null` menjadi `0` sebelum validasi.)*

#### 3. Query SQL (`PemasukanService::batchAdd` & `ensureScheduledIncomes`)
```sql
-- Batch Insert Atomik (ID buku diurutkan ascending via ksort untuk cegah deadlock)
SELECT id, nama_buku, saldo_saat_ini, created_at FROM tb_buku_tabungan WHERE id = ? FOR UPDATE;
INSERT INTO tb_pemasukan (user_id, buku_tabungan_id, nominal, tanggal_pemasukan, keterangan, mode_input, jadwal_otomatis)
VALUES (?, ?, ?, ?, ?, ?, ?);
UPDATE tb_buku_tabungan SET saldo_saat_ini = saldo_saat_ini + ? WHERE id = ?;

-- Materialisasi Otomatis Bulanan (Idempoten via UNIQUE KEY uq_pemasukan_auto_month)
SELECT p.id, p.user_id, p.buku_tabungan_id, p.nominal, p.tanggal_pemasukan, p.keterangan
FROM tb_pemasukan p
JOIN tb_buku_tabungan b ON p.buku_tabungan_id = b.id
WHERE <bookCond> AND p.mode_input = 'otomatis' AND p.jadwal_otomatis = 'bulanan'
  AND p.parent_schedule_id IS NULL AND DATE_FORMAT(p.tanggal_pemasukan, '%Y-%m') < ?;

INSERT IGNORE INTO tb_pemasukan
(user_id, buku_tabungan_id, nominal, tanggal_pemasukan, keterangan, mode_input, jadwal_otomatis, parent_schedule_id, periode_auto)
VALUES (?, ?, ?, ?, ?, 'otomatis', 'bulanan', ?, ?);
```

#### 4. Daftar Variabel & Fungsinya (`IncomeController` & `PemasukanService`)
- `$validated` = array payload pemasukan yang sudah dinormalisasi oleh `StoreBatchIncomeRequest` (kolom nominal kosong menjadi `0`).
- `$entries` / `$normalized` = daftar pasangan `['buku_tabungan_id', 'nominal']` dari modal 2 kolom, lalu diagregasi & diurutkan ascending per ID buku (`ksort`) untuk mencegah deadlock.
- `$tanggalRaw` / `$tanggal` = input tanggal pemasukan (`YYYY-MM-DD`, default hari ini) yang divalidasi tidak di masa depan maupun sebelum bulan pembuatan buku.
- `$modeInput` = mode pemasukan yang dipilih user (`'manual'` atau `'otomatis'`).
- `$jadwalOtomatis` = frekuensi pengulangan saat mode `'otomatis'` (`'sekali'` atau `'bulanan'`).
- `$cleanNote` = keterangan pemasukan (maks. 255 karakter; default `'Pemasukan manual'` atau `'Pemasukan otomatis'` bila kosong).
- `$bookId` / `$nom` = ID buku tabungan dan nominal pemasukan pada setiap item batch yang bernilai `> 0`.
- `$totalNominal` / `$items` = total akumulasi nominal pemasukan yang berhasil disimpan dan daftar rincian buku yang bertambah saldonya.
- `$templates` / `$targetYm` / `$targetDate` = daftar template pemasukan `'otomatis'` + `'bulanan'` yang dimaterialisasi ke setiap bulan terlewat (`$targetYm`) pada tanggal `$targetDate` secara idempoten.

#### 5. Aturan Validasi & Contoh Alur
- Pemasukan **harus** pada tanggal `<= today` dan bulannya **tidak boleh lebih awal** dari bulan `created_at` buku tabungan terkait (`validateBookMonth()`). Hanya `owner` dan `editor` yang boleh menambah pemasukan (`viewer` ditolak).
- **Contoh Batch 2 Kolom:** User membuka modal `+ Tambah Pemasukan` dengan 3 buku (*Gopay* saldo Rp 500.000, *BCA* saldo Rp 2.000.000, *Dompet* saldo Rp 100.000). User mengisi *Gopay* = `300.000`, membiarkan *BCA* kosong, dan mengisi *Dompet* = `200.000` dengan mode `otomatis` (`bulanan`) tanggal `2026-10-05`.
  - *BCA* bernilai `0` dilewati tanpa error; *Gopay* menjadi **Rp 800.000**; *Dompet* menjadi **Rp 300.000** (+Rp 200.000 di Okt, lalu otomatis termaterialisasi +Rp 200.000 di Nov & Des saat login / buka halaman menjadi total Rp 700.000 tanpa duplikasi).

---

### B.3.3 Fitur Sharing / Kolaborasi Buku Tabungan via Email

#### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `POST` | `/accounts/{buku}/share/invite` | `User\BookShareController@invite` | `auth` | `accounts.share.invite` |
| `DELETE` | `/accounts/{buku}/share/members/{memberUserId}` | `User\BookShareController@removeMember` | `auth` | `accounts.share.members.remove` |
| `DELETE` | `/accounts/{buku}/share/invitations/{invitationId}` | `User\BookShareController@revokeInvitation` | `auth` | `accounts.share.invitations.revoke` |
| `GET` | `/invitations/{token}` | `User\BookShareController@showInvitation` | `auth` | `invitations.show` |
| `POST` | `/invitations/{token}/accept` | `User\BookShareController@accept` | `auth` | `invitations.accept` |
| `POST` | `/invitations/{token}/decline` | `User\BookShareController@decline` | `auth` | `invitations.decline` |

#### 2. Kode Controller (`app/Http/Controllers/User/BookShareController.php`)
```php
public function invite(StoreBookShareInviteRequest $request, BukuTabungan $buku): RedirectResponse
{
    $uid = (int) $request->user()->id;
    $pdo = $this->pdo();
    abort_if(!BookAccessService::isOwner($pdo, (int) $buku->id, $uid), 403, 'Hanya pemilik buku tabungan yang dapat mengundang anggota.');

    $email = strtolower(trim((string) $request->validated('email')));
    $role = (string) $request->validated('role'); // 'editor' | 'viewer'

    // Cek email diri sendiri & cek apakah sudah jadi anggota aktif, lalu buat token 64-hex (+7 hari)
    $token = bin2hex(random_bytes(32));
    // ... INSERT ke tb_buku_tabungan_invitations & kirim Mail::to($email)->send(new BookShareInvitationMail(...))
}

public function accept(Request $request, string $token): RedirectResponse
{
    // Dalam transaksi FOR UPDATE + SAVEPOINT:
    // 1. Pastikan token ada, invitee_email === $user->email (403 jika akun berbeda), status === 'pending', dan belum expired.
    // 2. Insert/Update peran di tb_buku_tabungan_members dan ubah status undangan menjadi 'accepted'.
}
```
*(Seluruh endpoint mutasi memeriksa peran via `BookAccessService::roleForUser()`: hanya `owner` yang bisa edit/hapus buku dan kelola undangan; `owner` & `editor` bisa catat transaksi/pemasukan/anggaran; `viewer` hanya boleh membaca dan menerima `403` saat mutasi.)*

#### 3. Query SQL Utama (`BookShareController` & `BookAccessService`)
```sql
-- Cabut undangan lama yg masih pending lalu simpan undangan baru (+7 hari)
UPDATE tb_buku_tabungan_invitations SET status = 'revoked'
WHERE buku_tabungan_id = ? AND LOWER(invitee_email) = LOWER(?) AND status = 'pending';

INSERT INTO tb_buku_tabungan_invitations
(buku_tabungan_id, inviter_id, invitee_email, role, token, status, expires_at)
VALUES (?, ?, ?, ?, ?, 'pending', ?);

-- Terima undangan atomik
SELECT i.*, b.nama_buku FROM tb_buku_tabungan_invitations i
JOIN tb_buku_tabungan b ON i.buku_tabungan_id = b.id
WHERE i.token = ? FOR UPDATE;

INSERT INTO tb_buku_tabungan_members (buku_tabungan_id, user_id, role)
VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE role = VALUES(role);

UPDATE tb_buku_tabungan_invitations SET status = 'accepted' WHERE id = ?;

-- Cabut anggota / batalkan undangan
DELETE FROM tb_buku_tabungan_members WHERE buku_tabungan_id = ? AND user_id = ?;
UPDATE tb_buku_tabungan_invitations SET status = 'revoked' WHERE id = ? AND buku_tabungan_id = ? AND status = 'pending';
```

#### 4. Daftar Variabel & Fungsinya (`BookShareController`)
- `$uid` = ID integer pengguna aktif (pemilik buku saat mengundang/mencabut akses, atau penerima saat menerima/menolak undangan).
- `$email` = alamat email calon kolaborator yang diundang (sudah di-`strtolower(trim(...))`), ditolak bila sama dengan email sendiri atau sudah menjadi anggota.
- `$role` = peran kolaborasi yang diberikan kepada penerima undangan (`'editor'` atau `'viewer'`).
- `$expiresAt` = stempel waktu kedaluwarsa undangan (`+7 days` dalam zona waktu `Asia/Jakarta`).
- `$token` = string acak 64 karakter hex (`bin2hex(random_bytes(32))`) sebagai kunci unik tautan persetujuan `/invitations/{token}`.
- `$acceptUrl` / `$mailPayload` / `$mailSent` = tautan penerimaan undangan, payload email untuk `BookShareInvitationMail`, dan penanda status keberhasilan kirim SMTP.
- `$inv` = baris data undangan dari `tb_buku_tabungan_invitations` beserta `nama_buku` dan data pengundang.
- `$state` / `$emailMismatch` = status tampilan halaman undangan (`'pending'`, `'expired'`, `'accepted'`, `'declined'`, `'revoked'`, `'invalid'`) dan penanda ketidakcocokan email login.
- `$memberUserId` / `$invitationId` = ID user kolaborator yang aksesnya dicabut dan ID undangan tertunda yang dibatalkan.

---

### B.3.4 Fitur CRUD Anggaran & Rollover Periode

#### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `POST` | `/budgets` | `User\BudgetController@store` | `auth` | `budgets.store` |
| `PUT` | `/budgets/{anggaran}` | `User\BudgetController@update` | `auth` | `budgets.update` |
| `DELETE` | `/budgets/{anggaran}` | `User\BudgetController@destroy` | `auth` | `budgets.destroy` |

#### 2. Kode Controller (`app/Http/Controllers/User/BudgetController.php`)
```php
public function store(StoreBudgetRequest $request): RedirectResponse
{
    $uid = (int) $request->user()->id;
    $bukuId = (int) $request->validated('buku_tabungan_id');
    if (BookAccessService::roleForUser($this->pdo(), $bukuId, $uid) === 'viewer') {
        abort(403, 'Akses Viewer hanya dapat melihat anggaran.');
    }

    $actor = $this->actor($request);
    $rawTingkat = $request->validated('tingkat_id');
    $tingkatId = ($rawTingkat !== null && $rawTingkat !== '') ? (int) $rawTingkat : null;

    return $this->runMutation(function () use ($request, $uid, $tingkatId, $actor) {
        AnggaranService::create(
            $this->pdo(),
            $uid,
            (int) $request->validated('buku_tabungan_id'),
            (string) $request->validated('nama_anggaran'),
            (float) $request->validated('batas_limit'),
            $tingkatId,
            $actor
        );
    }, 'Anggaran berhasil ditambahkan.');
}

public function update(UpdateBudgetRequest $request, Anggaran $anggaran): RedirectResponse
{
    $uid = (int) $request->user()->id;
    if (BookAccessService::roleForUser($this->pdo(), (int) $anggaran->buku_tabungan_id, $uid) === 'viewer') {
        abort(403, 'Akses Viewer hanya dapat melihat anggaran.');
    }
    // ... memanggil AnggaranService::update(...)
}

public function destroy(Request $request, Anggaran $anggaran): RedirectResponse
{
    $uid = (int) $request->user()->id;
    if (BookAccessService::roleForUser($this->pdo(), (int) $anggaran->buku_tabungan_id, $uid) === 'viewer') {
        abort(403, 'Akses Viewer hanya dapat melihat anggaran.');
    }
    // ... memanggil AnggaranService::delete(...)
}
```

#### 3. Query SQL (`AnggaranService` & `BudgetPeriodService`)
```sql
-- Create: validasi batas_limit <= saldo_saat_ini, simpan anggaran & periode awal (bawa_sisa = 0)
INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id) VALUES (?, ?, ?, ?);
INSERT IGNORE INTO tb_periode_anggaran (anggaran_id, periode, limit_dasar, bawa_sisa, limit_efektif) VALUES (?, ?, ?, 0, ?);

-- Update: ubah tb_anggaran dan hanya update baris periode bulan berjalan (periode lampau tetap utuh)
UPDATE tb_anggaran SET nama_anggaran = ?, batas_limit = ?, tingkat_id = ? WHERE id = ?;
UPDATE tb_periode_anggaran SET limit_dasar = ?, limit_efektif = ? + bawa_sisa WHERE anggaran_id = ? AND periode = ?;

-- Delete (hanya owner/editor buku)
DELETE FROM tb_anggaran WHERE id = ?;
```

#### 4. Daftar Variabel & Fungsinya (`BudgetController`, `AnggaranService`, & `BudgetPeriodService`)
- `$bukuTabunganId` / `$bukuId` = ID integer buku tabungan tempat anggaran dialokasikan.
- `$namaAnggaran` = nama pos anggaran yang diinput user.
- `$batasLimit` = nominal batas limit dasar anggaran yang diinput user (divalidasi tidak boleh melebihi `saldo_saat_ini` buku).
- `$rawTingkat` / `$tingkatId` / `$finalTingkatId` = ID tingkat anggaran opsional dari input (`null` bila kosong, otomatis diperlakukan sebagai fallback `'Tersier'`).
- `$limitDasar` = batas limit dasar anggaran pada periode tertentu (menjadi dasar perhitungan maksimal *rollover* 50%).
- `$bawaSisa` = nominal sisa limit bulan sebelumnya yang berhasil dibawa ke bulan berikutnya (maksimal `0.5 × $limitDasar`).
- `$limitEfektif` = total kapasitas limit aktif bulan berjalan (`$limitDasar + $bawaSisa`).
- `$terpakai` = total nominal transaksi pada anggaran tersebut selama bulan berjalan.
- `$statusLaju` (`paceStatus`) / `$proyeksi` = proyeksi pengeluaran akhir bulan (`($terpakai / $day) × $daysInMonth`) dan label laju (`'Normal'`, `'Waspada'`, `'Kritis'`, `'Terlampaui'`).
- `$cap` = konstanta batas rasio bawa sisa (`ScoringConfig['cap_rollover'] = 0.5`).

#### 5. Formula Rollover & Status Laju (`App\Domain\BudgetPeriod`)
- **Rollover Bulan Berikutnya (dengan `cap_rollover = 0.5` / 50%):**
  $$\text{SisaLalu} = \max(0,\ \text{LimitEfektifLalu} - \text{TerpakaiLalu})$$
  $$\text{BawaSisa} = \min(\text{SisaLalu},\ 0.5 \times \text{LimitDasar})$$
  $$\text{LimitEfektifBaru} = \text{LimitDasar} + \text{BawaSisa}$$
- **Status Laju (`paceStatus`):**
  - Jika $\text{terpakai} \ge \text{limitEfektif}$ → `Terlampaui`.
  - Jika $\text{day} < 5$ → `Normal`.
  - Jika $\text{day} \ge 5$, hitung $\text{Proyeksi} = \dfrac{\text{terpakai}}{\text{day}} \times \text{daysInMonth}$:
    - $\text{Proyeksi} \ge 1.2 \times \text{limitEfektif}$ → `Kritis`
    - $\text{Proyeksi} \ge 1.0 \times \text{limitEfektif}$ → `Waspada`
    - Selain itu → `Normal`.

#### 6. Contoh Perhitungan Rollover & Laju
Anggaran *Makan* punya `limit_dasar = Rp 1.000.000`.
- **Bulan Nov:** `limit_efektif = Rp 1.000.000`, `terpakai = Rp 300.000` → sisa `Rp 700.000`.
- **Masuk Des:** $\text{BawaSisa} = \min(700.000,\ 0.5 \times 1.000.000) = \mathbf{Rp\ 500.000}$, sehingga `limit_efektif` Des = `1.000.000 + 500.000` = **Rp 1.500.000**.
- **Pada hari ke-10 Des** (dari 31 hari), terpakai `Rp 600.000`: $\text{Proyeksi} = (600.000 / 10) \times 31 = \mathbf{Rp\ 1.860.000}$. Karena `1.860.000 >= 1.2 × 1.500.000 (1.800.000)`, status laju = **`Kritis`**.

---

### B.3.5 Fitur CRUD Tingkat Anggaran (`Primer`, `Sekunder`, `Tersier`, & Kustom)

#### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `POST` | `/tiers` | `User\TierController@store` | `auth` | `tiers.store` |
| `PUT` | `/tiers/{tingkat}` | `User\TierController@update` | `auth` | `tiers.update` |
| `DELETE` | `/tiers/{tingkat}` | `User\TierController@destroy` | `auth` | `tiers.destroy` |

#### 2. Kode Controller (`app/Http/Controllers/User/TierController.php`)
- `store()`: memanggil `TingkatService::create($pdo, $uid, $nama, $urutan, $batasPorsi)` dan mencatat log.
- `update()`: memanggil `TingkatService::update($pdo, $uid, $tingkat->id, $nama, $urutan, $batasPorsi)`. **Tingkat bawaan (`is_default = 1`) hanya boleh mengubah `batas_porsi`**, nama dan urutan tetap dikunci.
- `destroy()`: memanggil `TingkatService::delete($pdo, $uid, $tingkat->id)`. Menolak penghapusan tingkat bawaan atau tingkat yang masih dipakai di `tb_anggaran`.

#### 3. Query SQL (`TingkatService`)
```sql
SELECT id FROM tb_tingkat_anggaran WHERE user_id = ? AND LOWER(nama_tingkat) = LOWER(?);
INSERT INTO tb_tingkat_anggaran (user_id, nama_tingkat, urutan, batas_porsi, is_default) VALUES (?, ?, ?, ?, 0);
UPDATE tb_tingkat_anggaran SET nama_tingkat = ?, urutan = ?, batas_porsi = ? WHERE id = ? AND user_id = ?;
SELECT COUNT(*) FROM tb_anggaran WHERE tingkat_id = ?;
DELETE FROM tb_tingkat_anggaran WHERE id = ? AND user_id = ?;
```

#### 4. Daftar Variabel & Fungsinya (`TierController` & `TingkatService`)
- `$uid` = ID integer pengguna pemilik tingkat anggaran.
- `$nama` = nama tingkat anggaran kustom (maks. 50 karakter, unik tidak peka huruf besar/kecil per user).
- `$urutan` = angka prioritas tingkat (`1..20`) yang menentukan bobot kepatuhan pada Indikator 2 skor finansial.
- `$rawBatas` / `$batasPorsi` = persentase batas porsi pengeluaran 30 hari (`0..100` atau `null` jika bebas tanpa batas) untuk Indikator 3.
- `$tingkat` = model `TingkatAnggaran` yang diedit atau dihapus (jika `is_default === 1`, hanya `$batasPorsi` yang boleh diubah).
- `$isDefault` = penanda tingkat bawaan sistem (`Primer`, `Sekunder`, `Tersier`) yang tidak boleh diganti namanya, diubah urutannya, atau dihapus.

---

## B.4 Halaman Transaksi & Kalender (`/transactions`)

### B.4.1 Fitur CRUD Transaksi Pengeluaran & Bukti Struk Privat

#### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/transactions` | `User\TransactionController@index` | `auth` | `transactions.index` |
| `POST` | `/transactions` | `User\TransactionController@store` | `auth` | `transactions.store` |
| `PUT` | `/transactions/{transaksi}` | `User\TransactionController@update` | `auth` | `transactions.update` |
| `DELETE` | `/transactions/{transaksi}` | `User\TransactionController@destroy` | `auth` | `transactions.destroy` |
| `GET` | `/transactions/{transaksi}/receipt` | `User\TransactionController@receipt` | `auth` | `transactions.receipt` |

#### 2. Kode Controller (`app/Http/Controllers/User/TransactionController.php`)
```php
public function store(SaveTransactionRequest $request): RedirectResponse
{
    $uid = (int) $request->user()->id;
    $bukuId = (int) $request->validated('buku_tabungan_id');
    if (BookAccessService::roleForUser($this->pdo(), $bukuId, $uid) === 'viewer') {
        abort(403, 'Akses Viewer hanya diperbolehkan melihat transaksi.');
    }

    $actor = $this->actor($request);
    $payload = $this->prepareTransactionPayload($request);

    return $this->runMutation(function () use ($uid, $payload, $actor) {
        $res = TransaksiService::create($this->pdo(), $uid, $payload, $actor);

        $redirect = back()->with('success', 'Transaksi berhasil dicatat.');
        if (!empty($res['new_notifications'])) {
            $redirect->with('new_notifications', $res['new_notifications']);
        }
        return $redirect;
    }, 'Transaksi berhasil dicatat.');
}

public function update(SaveTransactionRequest $request, Transaksi $transaksi): RedirectResponse
{
    // Cek akses non-viewer di buku asal & buku tujuan, simpan struk baru ke storage/app/private/receipts/{uid}/{YYYY-MM}/,
    // panggil TransaksiService::update(), hapus file struk lama jika diganti/dihapus.
}

public function destroy(Request $request, Transaksi $transaksi): RedirectResponse
{
    // Cek akses non-viewer, panggil TransaksiService::delete() (mengembalikan saldo), dan hapus file struk fisik.
}

public function receipt(Request $request, Transaksi $transaksi): SymfonyResponse
{
    abort_if(
        !BookAccessService::canView($this->pdo(), (int) $transaksi->buku_tabungan_id, (int) $request->user()->id),
        403,
        'Akses bukti struk ditolak.'
    );
    // Kembalikan file dari storage privat (atau fallback base64 / public/uploads/receipts)
}
```

#### 3. Query SQL Atomik (`TransaksiService`)
```sql
-- Create (FOR UPDATE + SAVEPOINT): tidak dibatasi tanggal pembuatan buku, anggaran dicek per YYYY-MM saja
SELECT id FROM tb_kategori WHERE id = ? AND (user_id IS NULL OR user_id = ? OR user_id = (SELECT user_id FROM tb_buku_tabungan WHERE id = ?));
SELECT nama_buku, saldo_saat_ini FROM tb_buku_tabungan WHERE id = ? FOR UPDATE;
INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal, prioritas, bukti_pengeluaran)
VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?);
UPDATE tb_buku_tabungan SET saldo_saat_ini = saldo_saat_ini - ? WHERE id = ?;

-- Update (jika beda buku, kunci dua buku terurut ascending oleh ID untuk mencegah deadlock)
SELECT t.*, b.saldo_saat_ini AS old_book_saldo FROM tb_transaksi t JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id WHERE t.id = ? FOR UPDATE;
SELECT id, saldo_saat_ini FROM tb_buku_tabungan WHERE id IN (?, ?) FOR UPDATE;
UPDATE tb_transaksi SET buku_tabungan_id = ?, anggaran_id = ?, kategori_id = ?, tanggal_transaksi = ?, keterangan = ?, nominal = ?, prioritas = ?, bukti_pengeluaran = ? WHERE id = ?;
-- Jika buku sama: saldo_saat_ini = saldo_saat_ini + (oldNominal - nominal)
-- Jika pindah buku: buku_lama += oldNominal; buku_baru -= nominal

-- Delete (Reversal saldo otomatis)
UPDATE tb_buku_tabungan SET saldo_saat_ini = saldo_saat_ini + ? WHERE id = ?;
DELETE FROM tb_transaksi WHERE id = ?;
```

#### 4. Daftar Variabel & Fungsinya (`TransactionController` & `TransaksiService`)
- `$uid` / `$actor` = ID integer user pencatat transaksi dan email aktor untuk audit log.
- `$bukuTabunganId` / `$oldBukuId` = ID buku tabungan tujuan transaksi saat ini dan ID buku sebelumnya saat update/pindah buku.
- `$anggaranId` / `$oldAnggaranId` = ID anggaran terkait (`null` jika memilih pos `'Bebas'`), serta ID anggaran lama sebelum diedit.
- `$kategoriId` = ID kategori pengeluaran (`tb_kategori`, baik master maupun kustom milik user/pemilik buku).
- `$tanggalRaw` / `$tanggal` = input tanggal transaksi (`YYYY-MM-DD`, divalidasi tidak melebihi tanggal hari ini dan tidak mendahului bulan pembuatan pos anggaran bila memilih anggaran tertentu).
- `$keterangan` = deskripsi transaksi pengeluaran yang diinput user.
- `$nominal` / `$oldNominal` = nominal pengeluaran baru (`> 0`) dan nominal sebelumnya untuk menghitung selisih koreksi saldo (`$delta = $oldNominal - $nominal`).
- `$prioritas` = kategori prioritas transaksi (`'Kebutuhan'` atau `'Keinginan'`).
- `$targetFolder` / `$file` / `$buktiPath` / `$oldBukti` = lokasi penyimpanan privat (`private/receipts/{uid}/{YYYY-MM}`), file unggahan struk, path relatif struk baru, dan path struk lama yang dihapus saat diganti/dihapus.
- `$idsToLock` / `$lockedBooks` = daftar ID `[bukuLama, bukuBaru]` yang diurutkan ascending (`sort()`) sebelum `FOR UPDATE` untuk mencegah *deadlock*.
- `$newNotifications` = daftar notifikasi baru hasil evaluasi otomatis `NotificationService::evaluateBudget()` bila transaksi tercatat di bulan berjalan.

#### 5. Contoh Alur Perhitungan Mutasi Saldo Update & Pindah Buku
- Transaksi ID #55 tercatat di **Buku A** (`saldo_saat_ini = Rp 1.000.000`) sebesar `Rp 100.000`.
- **Skenario 1 (Buku sama, ubah nominal jadi `Rp 250.000`):** $\Delta = 100.000 - 250.000 = -150.000$ → `saldo_saat_ini` Buku A menjadi `1.000.000 - 150.000` = **Rp 850.000**.
- **Skenario 2 (Pindah ke Buku B yang bersaldo `Rp 500.000`, nominal `Rp 200.000`):** kedua baris buku dikunci `FOR UPDATE` (`id IN (A, B)`), Buku A dipulihkan `+100.000` = **Rp 1.100.000**, Buku B dipotong `-200.000` = **Rp 300.000**. Jika saldo Buku B kurang, seluruh perubahan di-rollback.

---

### B.4.2 Fitur Kalender Pengeluaran, Pencarian Lintas Bulan, & Snapshot Skor Lampau

#### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/transactions?month=YYYY-MM` | `User\TransactionController@index` | `auth` | `transactions.index` |
| `GET` | `/transactions/search?q=...` | `User\TransactionController@search` | `auth` | `transactions.search` |

#### 2. Query SQL & Rumus (`DailyExpenseService` & `KalenderFormat`)
```sql
-- Kalender bulanan per bulan YYYY-MM (termasuk transaksi anggota buku bersama)
SELECT t.id, t.tanggal_transaksi AS tanggal, t.keterangan, t.nominal,
       t.prioritas, t.buku_tabungan_id, t.anggaran_id, t.kategori_id,
       u.name AS creator_name, k.nama_kategori AS kategori,
       COALESCE(a.nama_anggaran, 'Bebas') AS anggaran,
       CASE WHEN a.id IS NULL THEN 'Tersier' ELSE COALESCE(ta.nama_tingkat, 'Tersier') END AS tingkat,
       b.nama_buku AS buku,
       CASE WHEN t.bukti_pengeluaran IS NOT NULL AND t.bukti_pengeluaran <> '' THEN 1 ELSE 0 END AS ada_struk
FROM tb_transaksi t ...
WHERE (<bookCond>) AND t.tanggal_transaksi >= ? AND t.tanggal_transaksi < ?
ORDER BY t.tanggal_transaksi ASC, t.id DESC;

-- Pencarian lintas bulan (minimal 2 karakter, limit 1..20, escape wildcard SQL)
SELECT t.id, t.tanggal_transaksi AS tanggal, t.keterangan, t.nominal
FROM tb_transaksi t JOIN tb_buku_tabungan b ON t.buku_tabungan_id = b.id
WHERE (<bookCond>) AND t.keterangan LIKE ? ESCAPE '\\'
ORDER BY t.tanggal_transaksi DESC, t.id DESC LIMIT ?;
```
- **Formula Label Ringkas (`KalenderFormat::labelK`):**
  - Jika $\text{nominal} \le 0$: string kosong `''`; jika $1 \le \text{nominal} < 1000$: `'<1k'`.
  - Jika $\ge 1000$: `number_format((int) round($nominal / 1000, 0, PHP_ROUND_HALF_UP), 0, ',', '.') . 'k'` (contoh `Rp 1.250.000` → `1.250k`, `Rp 32.400` → `32k`).
- **Formula Level Heatmap (`KalenderFormat::level`):** $0$ jika $\text{total} \le 0$; jika $> 0$, $\text{level} = \max\left(1,\ \min\left(4,\ \left\lceil \dfrac{\text{total}}{\text{maxHarian}} \times 4 \right\rceil\right)\right)$.
- **Rata-Rata Harian:** bulan berjalan membagi dengan hari berjalan ($\max(1, \text{day})$); bulan lampau membagi dengan jumlah hari kalender bulan tersebut (`28..31`).

#### 3. Daftar Variabel & Fungsinya (`DailyExpenseService`, `KalenderFormat`, & `SkorBulananService`)
- `$periode` / `$currentKey` = bulan kalender yang diminta (`YYYY-MM`) dan bulan kalender berjalan saat ini.
- `$bulanLampau` = boolean `true` jika `$periode < $currentKey` (mengambil snapshot beku dari `tb_skor_bulanan`).
- `$hariDalamBulan` / `$elapsedDays` = total hari pada bulan `$periode` (`28..31`), serta pembagi rata-rata harian (`$hariDalamBulan` untuk bulan lampau atau hari ke-$today untuk bulan berjalan).
- `$dailyAgg` / `$hari` = agregasi total nominal dan jumlah transaksi per tanggal, beserta format ringkas `label_k` dan intensitas `level` (`0..4`).
- `$maxHarian` / `$hariTerboros` = nominal pengeluaran harian tertinggi pada bulan tersebut dan tanggal/total hari paling boros.
- `$totalBulan` / `$rataRataHarian` = total pengeluaran sebulan penuh dan rata-rata pengeluaran per hari (`round($totalBulan / $elapsedDays)`).
- `$skorBulan` / `$snap` = snapshot skor finansial bulan lampau (`skor`, `status`, `keyakinan`, `rincian`) dari `tb_skor_bulanan`.
- `$q` / `$escaped` / `$pattern` / `$limit` = kata kunci pencarian lintas bulan (min. 2 karakter), string yang sudah di-escape wildcard SQL (`\%`, `\_`), pola `LIKE`, dan batas jumlah hasil (`1..20`).

---

### B.4.3 Fitur CRUD Kategori Kustom

#### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `POST` | `/categories` | `User\CustomCategoryController@store` | `auth` | `categories.store` |
| `DELETE` | `/categories/{kategori}` | `User\CustomCategoryController@destroy` | `auth` | `categories.destroy` |

#### 2. Kode & Query (`CustomCategoryController.php`)
- `store()`: cek duplikat terhadap kategori global (`user_id IS NULL`) dan kategori kustom milik user (`user_id = $uid`), lalu `Kategori::create(['user_id' => $uid, 'nama_kategori' => $nama, 'jenis_kategori' => 'kustom'])`.
- `destroy()`: wajib `jenis_kategori === 'kustom'` dan `user_id === $uid` (`403` jika kategori master atau milik user lain).

#### 3. Daftar Variabel & Fungsinya (`CustomCategoryController`)
- `$uid` = ID integer pengguna aktif pemilik kategori kustom.
- `$nama` = nama kategori kustom yang diinput user (`trim`).
- `$exists` = hasil pengecekan duplikat apakah `$nama` sudah ada pada kategori global (`user_id IS NULL`) atau milik user sendiri (`user_id = $uid`).
- `$kategori` = instance model `Kategori` yang akan dihapus (wajib `jenis_kategori === 'kustom'` dan `user_id === $uid`).

---

### B.4.4 Fitur Neraca Buku Besar, Ekspor Excel (`.xlsx`) / CSV, & *Your Money Trail*

#### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/transactions/ledger-preview` | `User\TransactionController@ledgerPreview` | `auth` | `transactions.ledger_preview` |
| `GET` | `/transactions/export-excel` | `User\TransactionController@exportExcel` | `auth` | `transactions.export_excel` |
| `GET` | `/transactions/export-csv` | `User\TransactionController@exportCsv` | `auth` | `transactions.export_csv` |
| `GET` | `/transactions/score-recap` | `User\TransactionController@scoreRecap` | `auth` | `transactions.score_recap` |

#### 2. Kode Controller (`TransactionController.php`)
```php
public function ledgerPreview(Request $request): JsonResponse
{
    [$start, $end, $bukuId] = $this->resolveExportFilters($request);
    return response()->json([
        'status' => 'success',
        'data' => ExcelExportService::buildReportData($this->pdo(), (int) $request->user()->id, $start, $end, $bukuId),
    ]);
}

public function exportExcel(Request $request): BinaryFileResponse
{
    [$start, $end, $bukuId] = $this->resolveExportFilters($request);
    $user = $request->user();
    $path = ExcelExportService::generateXlsxFile($this->pdo(), (int) $user->id, $start, $end, $bukuId, (string) $user->name);
    return response()->download($path, "SisaJejakUang_Laporan_{$start}_sd_{$end}.xlsx", [
        'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ])->deleteFileAfterSend(true);
}

public function exportCsv(Request $request): SymfonyResponse
{
    [$start, $end, $bukuId] = $this->resolveExportFilters($request);
    $csv = ExcelExportService::generateCsvContent($this->pdo(), (int) $request->user()->id, $start, $end, $bukuId);
    return response($csv, 200, [
        'Content-Type' => 'text/csv; charset=UTF-8',
        'Content-Disposition' => "attachment; filename=\"SisaJejakUang_Laporan_{$start}_sd_{$end}.csv\"",
    ]);
}

public function scoreRecap(Request $request): JsonResponse
{
    $rawYear = $request->query('year');
    $year = is_numeric($rawYear) ? (int) $rawYear : (int) date('Y');
    if ($year < 2000 || $year > 2100) {
        $year = (int) date('Y');
    }
    return response()->json([
        'status' => 'success',
        'data' => SkorBulananService::yearlyRecap($this->pdo(), (int) $request->user()->id, $year),
    ]);
}
```

#### 3. Persamaan Akuntansi Neraca & Struktur Ekspor (`ExcelExportService`)
Untuk setiap buku tabungan pada rentang `[startDate, endDate]`:
$$\text{SaldoAwalPeriode} = \text{saldo\_awal} + \sum \text{Pemasukan}(< \text{startDate}) - \sum \text{Pengeluaran}(< \text{startDate})$$
$$\text{SaldoAkhirPeriode} = \text{SaldoAwalPeriode} + \sum \text{Pemasukan}(\text{periode}) - \sum \text{Pengeluaran}(\text{periode})$$
- **Format `.xlsx` (`openspout/openspout`):**
  - Worksheet 1 (`Ringkasan Semua Buku`): rekap saldo per buku tabungan, total keseluruhan, rekap per bulan, dan rekap per tahun.
  - Worksheet per Buku Tabungan (maks. 31 karakter unik): daftar baris kronologis memuat `Tanggal Pemasukan`, `Nominal Pemasukan (Rp)`, `Tanggal Pengeluaran`, `Keterangan`, `Kategori`, `Prioritas`, `Anggaran`, `Nominal Pengeluaran (Rp)`, `Dicatat Oleh`, plus **Subtotal Buku**, **Subtotal Per Bulan**, dan **Subtotal Per Tahun**. Setiap nilai nominal kosong otomatis disubstitusi numerik **`0.0`**.
- **Contoh Alur Perhitungan Neraca:**
  - Buku *Kas Harian* dibuat dengan `saldo_awal = Rp 1.000.000`. Sebelum periode (`< 2026-12-01`) ada pemasukan `Rp 500.000` dan pengeluaran `Rp 200.000` → $\text{SaldoAwalPeriode} = 1.000.000 + 500.000 - 200.000 = \mathbf{Rp\ 1.300.000}$.
  - Selama `2026-12-01..2026-12-23` ada pemasukan `Rp 750.000` dan pengeluaran `Rp 125.000` → $\text{SaldoAkhirPeriode} = 1.300.000 + 750.000 - 125.000 = \mathbf{Rp\ 1.925.000}$.

#### 4. Daftar Variabel & Fungsinya (`TransactionController`, `ExcelExportService`, & `SkorBulananService`)
- `$start` / `$end` (`$startStr` / `$endStr`) = rentang tanggal laporan (`YYYY-MM-DD`, default awal bulan berjalan s.d. hari ini).
- `$rawBuku` / `$bukuId` = filter opsional ID buku tabungan (`null` berarti seluruh buku pribadi + kolaborasi diekspor).
- `$incBefore` / `$expBefore` = akumulasi pemasukan dan pengeluaran sebelum `$startStr` untuk menghitung saldo pembuka periode laporan.
- `$saldoAwal` / `$saldoAkhir` = saldo awal dan saldo akhir setiap buku pada periode laporan (`$saldoAwal = saldo_awal + $incBefore - $expBefore`).
- `$bookTotalPemasukan` / `$bookTotalPengeluaran` = subtotal pemasukan dan pengeluaran satu buku pada rentang filter.
- `$monthly` / `$yearly` / `$globalMonthly` / `$globalYearly` = array rekap subtotal pemasukan & pengeluaran per bulan (`YYYY-MM`) dan per tahun (`YYYY`) per buku maupun keseluruhan.
- `$grandSaldoAwal` / `$grandPemasukan` / `$grandPengeluaran` / `$grandSaldoAkhir` = total agregat neraca seluruh buku untuk worksheet `Ringkasan Semua Buku`.
- `$path` / `$filename` / `$csv` = path berkas sementara `.xlsx` hasil `OpenSpout\Writer\XLSX\Writer`, nama file unduhan, dan string konten CSV ber-UTF-8 BOM.
- `$rawYear` / `$year` / `$years` / `$months` = filter tahun rekapan (`2000..2100`), daftar tahun tersedia, dan array 12 bulan (Januari–Desember) pada kartu *Your Money Trail*.

---

## B.5 Halaman Notifikasi (`/notifications`)

### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/notifications` | `User\NotificationController@index` | `auth` | `notifications.index` |
| `POST` | `/notifications/{id}/read` | `User\NotificationController@markRead` | `auth` | `notifications.read` |
| `POST` | `/notifications/read-all` | `User\NotificationController@markAllRead` | `auth` | `notifications.read_all` |
| `DELETE` | `/notifications/{id}` | `User\NotificationController@destroy` | `auth` | `notifications.destroy` |

### 2. Query SQL & Logika Evaluasi (`NotificationService`)
- Evaluasi hanya berjalan untuk transaksi pada **bulan berjalan**.
- Urutan prioritas jenis peringatan per `(user_id, anggaran_id, periode)` (`UNIQUE KEY uq_notif_user` + `INSERT IGNORE` agar tiap anggota buku bersama menerima notifikasinya tanpa duplikasi):
  1. `BUDGET_100` jika rasio $u = \text{terpakai}/\text{limit} \ge 1.0$
  2. `BUDGET_80` jika $0.8 \le u < 1.0$
  3. `BUDGET_KRITIS` jika `paceStatus === 'Kritis'`
  4. `BUDGET_WASPADA` jika `paceStatus === 'Waspada'`
```sql
SELECT n.*, a.nama_anggaran FROM tb_notifikasi n LEFT JOIN tb_anggaran a ON n.anggaran_id = a.id
WHERE n.user_id = ? ORDER BY n.is_read ASC, n.created_at DESC, n.id DESC;

INSERT IGNORE INTO tb_notifikasi (user_id, anggaran_id, jenis, periode, judul, pesan) VALUES (?, ?, ?, ?, ?, ?);
UPDATE tb_notifikasi SET is_read = 1 WHERE id = ? AND user_id = ?;
DELETE FROM tb_notifikasi WHERE id = ? AND user_id = ?;
```

### 3. Daftar Variabel & Fungsinya (`NotificationController` & `NotificationService`)
- `$id` / `$notifId` / `$anggaranId` = ID integer notifikasi yang ditandai/dihapus dan ID pos anggaran yang sedang dievaluasi.
- `$limit` / `$terpakai` / `$u` = limit efektif anggaran, total realisasi bulan berjalan, dan rasio pemakaian (`$terpakai / $limit`).
- `$pace` = status laju anggaran bulan berjalan dari `BudgetPeriod::paceStatus()` (`'Kritis'` atau `'Waspada'`).
- `$jenis` / `$judul` / `$pesan` = tipe peringatan (`BUDGET_100`, `BUDGET_80`, `BUDGET_KRITIS`, `BUDGET_WASPADA`), judul (maks. 120 karakter), dan isi pesan (maks. 500 karakter).
- `$targetUsers` = daftar seluruh ID pengguna pemilik dan anggota kolaborasi buku tabungan (`BookAccessService::bookUserIds()`) yang menerima notifikasi secara idempoten.
- `$inserted` = daftar notifikasi baru (`rowCount() === 1`) yang dikembalikan ke frontend untuk *toast* pop-up.

---

## B.6 Halaman Pengaturan Akun (`/settings`) & Fitur Chat (`/chat/*`)

### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/settings` | `User\SettingsController@index` | `auth` | `settings.index` |
| `PUT` | `/settings/account` | `AuthController@updateAccount` | `auth` | `settings.account.update` |
| `DELETE` | `/settings/account` | `AuthController@deleteAccount` | `auth` | `settings.account.destroy` |
| `GET` | `/chat/history` | `ChatController@history` | `auth` | `chat.history` |
| `GET` | `/chat/unread` | `ChatController@unread` | `auth` | `chat.unread` |
| `POST` | `/chat/send` | `ChatController@send` | `auth` | `chat.send` |
| `POST` | `/chat/mark-read` | `ChatController@markRead` | `auth` | `chat.mark_read` |

### 2. Query & Aturan Keamanan
- **`deleteAccount` (`AuthService::deleteAccount`):** menolak jika user adalah **super admin terakhir** (`is_super_admin = 1` dan `COUNT(*) <= 1`). Penghapusan dijalankan dalam transaksi berurutan (`tb_buku_tabungan_invitations`, `tb_buku_tabungan_members`, `tb_pemasukan`, `tb_notifikasi`, `tb_transaksi`, `tb_anggaran`, `tb_buku_tabungan`, `tb_tingkat_anggaran`, `tb_kategori`, `tb_skor_bulanan`, `tb_chat_messages`, lalu `tb_user`).
- **Chat User:** `ChatController::resolveAdminTargetUserId()` memaksa `null` bila pengakses ber-role `'user'`, sehingga user tidak dapat mengintip atau mengirim chat ke riwayat user lain. `history()` mengambil maksimal **200 pesan terbaru** urut kronologis ASC.

### 3. Daftar Variabel & Fungsinya (`AuthController`, `AuthService::deleteAccount`, `ChatController`, & `ChatService`)
- `$user` / `$password` = model pengguna aktif saat update akun dan kata sandi baru opsional (di-hash via `Hash::make()` jika tidak kosong).
- `$superCount` = jumlah akun berstatus `is_super_admin = 1`; menolak penghapusan akun bila `$superCount <= 1`.
- `$useNestedSavepoint` = penanda penggunaan SQL `SAVEPOINT sp_del_account` saat penghapusan akun terurut berjalan.
- `$role` / `$targetUserId` / `$conversationUserId` = peran akun aktif (`'user'`/`'admin'`), ID target percakapan (dipaksa `$sessionUserId` bagi `'user'` atau `$targetUserId` bagi `'admin'`).
- `$message` / `$senderRole` / `$readerRole` = isi teks pesan (1..2000 karakter) dan peran pengirim/pembaca (`'user'`/`'admin'`) untuk filter `tb_chat_messages`.
- `$limit` / `$updated` = batas riwayat chat terbaru (`1..200`) dan jumlah pesan yang berubah menjadi `is_read = 1`.

---

# BAGIAN C — HALAMAN ADMINISTRATOR (ADMIN)

Semua route di bawah prefix `/admin` dilindungi middleware **`['auth', 'admin']`** (`EnsureAdmin` memverifikasi kolom `role === 'admin'` langsung ke database).

## C.1 Halaman Dashboard Admin (`/admin/dashboard`)

### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/admin/dashboard` | `Admin\DashboardController@index` | `auth, admin` | `admin.dashboard` |

### 2. Kode Controller & Query (`Admin\DashboardController` + `DashboardService::adminOverview`)
```php
public function index(): Response
{
    return Inertia::render('Admin/Dashboard', [
        'overview' => DashboardService::adminOverview($this->pdo()),
        'recentLogs' => SystemLog::orderByDesc('id')->limit(5)->get()->toArray(),
    ]);
}
```
```sql
SELECT COUNT(id) FROM tb_transaksi WHERE tanggal_transaksi >= ? AND tanggal_transaksi < ?;
SELECT id FROM tb_user WHERE role = 'user';
SELECT COALESCE(SUM(saldo_saat_ini), 0) FROM tb_buku_tabungan; -- Dihitung 1x per buku (anti double-counting kolaborasi)
SELECT a.id, a.batas_limit, p.limit_efektif, COALESCE((SELECT SUM(t.nominal) ...), 0) AS terpakai
FROM tb_anggaran a JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id JOIN tb_user u ON b.user_id = u.id ... WHERE u.role = 'user';
```
- **Formula Agregasi:**
  - `average_health_score`: rata-rata pembulatan skor seluruh user yang memiliki skor $\neq \text{null}$.
  - `compliance_rate`: $\text{round}\left(\dfrac{\text{jumlah anggaran dengan terpakai} \le \text{limitEfektif}}{\text{total anggaran user}} \times 100\right)$ (`100%` jika 0 anggaran).

### 3. Daftar Variabel & Fungsinya (`Admin\DashboardController` & `DashboardService::adminOverview`)
- `$todayTrxCount` / `$totalTrx` = jumlah transaksi tercatat pada hari ini dan total keseluruhan transaksi sepanjang waktu.
- `$userIds` / `$totalUsers` = daftar ID dan jumlah seluruh pengguna biasa (`role = 'user'`).
- `$totalEcoBalance` = total saldo seluruh buku tabungan di ekosistem (dihitung 1 kali per buku agar tidak ganda akibat buku kolaborasi).
- `$scores` / `$averageHealthScore` = kumpulan skor kesehatan user yang tidak `null` dan rata-rata pembulatannya.
- `$budgets` / `$compliantCount` / `$complianceRate` = seluruh anggaran milik user biasa, jumlah anggaran dengan `terpakai <= limit_efektif`, dan persentase kepatuhan (`%`).
- `$importanceComparison` = peta komparasi global `'Needs'` (`Kebutuhan`) vs `'Wants'` (`Keinginan`).
- `$trendData` = array total pengeluaran ekosistem per tanggal selama 7 hari terakhir.
- `$recentLogs` = 5 baris log audit terbaru dari `tb_system_logs`.

---

## C.2 Halaman Chat Admin (`/admin/chats`)

| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/admin/chats` | `ChatController@adminIndex` | `auth, admin` | `admin.chats` |
| `GET` | `/chat/conversations` | `ChatController@conversations` | `auth, admin` | `chat.conversations` |

- Memuat daftar seluruh user dengan jumlah pesan masuk yang belum dibaca (`sender_role = 'user' AND is_read = 0`) serta mendukung balasan langsung dan `markRead` per `user_id` target.

### Daftar Variabel & Fungsinya (`ChatController` & `ChatService::conversations`)
- `$conversations` = daftar seluruh user (`role = 'user'`) dilengkapi pesan terakhir (`last_message`), waktu pesan terakhir (`last_message_at`), dan jumlah pesan belum dibaca (`unread_count`).
- `$targetUserId` / `$rawUserId` = ID integer user tujuan yang divalidasi (`FILTER_VALIDATE_INT`, `>= 1`) oleh `resolveAdminTargetUserId()` saat admin membuka riwayat, mengirim balasan, atau menandai pesan sudah dibaca.
- `$saved` / `$rows` = baris pesan baru yang tersimpan (`HTTP 201`) dan daftar maksimal 200 pesan riwayat percakapan.

---

## C.3 Halaman Audit Pengguna (`/admin/users`)

### 1. Daftar Route
| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/admin/users` | `Admin\UserAuditController@index` | `auth, admin` | `admin.users.index` |
| `GET` | `/admin/users/{user}/summary` | `Admin\UserAuditController@summary` | `auth, admin` | `admin.users.summary` |
| `POST` | `/admin/users/{user}/promote` | `Admin\UserAuditController@promote` | `auth, admin, super_admin` | `admin.users.promote` |

### 2. Kode Controller & Query (`UserAuditController`, `DashboardService`, `AdminRoleService`)
- `index()` memanggil `DashboardService::adminUsers()`: mengembalikan tiap user beserta total saldo buku milik sendiri dan skor kesehatan (`FinancialHealthService::forUser(..., false)` sehingga identik dengan yang dilihat user).
- `summary()` memanggil `DashboardService::adminUserSummary()` (menghitung total pengeluaran bulan berjalan, Kebutuhan vs Keinginan, kategori terbesar `LIMIT 1`, skor kesehatan, dan tingkat kepatuhan anggaran user) lalu mencatat log audit.
- `promote()` hanya dapat diakses **Super Admin** (`is_super_admin = 1`), menolak mempromosikan diri sendiri atau sesama admin:
```sql
UPDATE tb_user SET role = 'admin' WHERE id = ? AND role = 'user';
```

### 3. Daftar Variabel & Fungsinya (`UserAuditController`, `DashboardService`, & `AdminRoleService`)
- `$users` / `$result` = daftar seluruh user audit (`id`, `name`, `email`, `role`, `is_super_admin`, `balance`, `health_score`, `health_status`).
- `$targetId` / `$targetUser` = ID dan data pengguna yang sedang diaudit ringkasannya atau akan dipromosikan menjadi admin.
- `$summary` / `$totalBulanIni` / `$topCat` = ringkasan finansial user pada modal audit: total pengeluaran bulan berjalan, komparasi Kebutuhan (`$needs`) vs Keinginan (`$wants`), dan 1 kategori pengeluaran terbesar.
- `$budgetRows` / `$totalBudgets` / `$compliantBudgets` / `$complianceRate` = status kepatuhan seluruh pos anggaran milik user yang diaudit.
- `$actorId` / `$actor` / `$promoted` = ID dan data admin aktif yang diverifikasi `role = 'admin'` serta `is_super_admin === 1` sebelum mengangkat `$targetUser` menjadi admin.

---

## C.4 Halaman Kategori Master (`/admin/categories`)

| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/admin/categories` | `Admin\MasterCategoryController@index` | `auth, admin` | `admin.categories.index` |
| `POST` | `/admin/categories` | `Admin\MasterCategoryController@store` | `auth, admin` | `admin.categories.store` |
| `DELETE` | `/admin/categories/{kategori}` | `Admin\MasterCategoryController@destroy` | `auth, admin` | `admin.categories.destroy` |

- `store()`: membuat kategori global (`user_id = NULL`, `jenis_kategori = 'master'`) setelah memvalidasi tidak duplikat pada kategori master.
- `destroy()`: admin dapat menghapus kategori pada daftar sistem dan menulis audit log ke `tb_system_logs`.

### Daftar Variabel & Fungsinya (`MasterCategoryController`)
- `$categories` = daftar seluruh kategori (`master` maupun `kustom`) yang ditampilkan di halaman Admin.
- `$nama` = nama kategori master yang diinput admin (`trim`).
- `$exists` = hasil cek apakah `$nama` sudah ada pada kategori master (`user_id IS NULL`).
- `$kategori` = instance model `Kategori` yang dihapus oleh admin.

---

## C.5 Halaman Log Sistem (`/admin/logs`) & Ekspor SQL (`/admin/export-sql`)

| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/admin/logs` | `Admin\LogController@index` | `auth, admin` | `admin.logs.index` |
| `GET` | `/admin/export-sql` | `Admin\DatabaseExportController@download` | `auth, admin` | `admin.export_sql` |

- **`LogController@index()`:** menampilkan audit log terurut terbaru dengan pagination `SystemLog::orderByDesc('id')->paginate(10)->withQueryString()`.
- **`DatabaseExportController@download()`:** melakukan streaming dump `.sql` (`SHOW CREATE TABLE` + `INSERT INTO`) untuk seluruh **14 tabel aplikasi** (`tb_user`, `tb_buku_tabungan`, `tb_tingkat_anggaran`, `tb_anggaran`, `tb_periode_anggaran`, `tb_kategori`, `tb_transaksi`, `tb_notifikasi`, `tb_skor_bulanan`, `tb_chat_messages`, `tb_system_logs`, `tb_pemasukan`, `tb_buku_tabungan_members`, `tb_buku_tabungan_invitations`).

### Daftar Variabel & Fungsinya (`LogController` & `DatabaseExportController`)
- `$logs` = hasil paginasi 10 baris per halaman dari model `SystemLog` urut `id` menurun.
- `TABLES` (konstanta kelas) = daftar tetap 14 nama tabel aktif aplikasi yang disertakan dalam berkas dump `.sql`.
- `$filename` = nama berkas ekspor berformat `dump_sisajejakuang_YYYYmmdd_His.sql`.
- `$table` / `$createRow` / `$rows` = nama tabel yang sedang diproses, hasil `SHOW CREATE TABLE`, dan seluruh baris data tabel untuk disusun menjadi pernyataan `INSERT INTO`.
- `$columns` / `$colSql` / `$escaped` / `$valArr` = daftar kolom tabel dan nilai baris yang di-*escape* via `$pdo->quote()` (atau `'NULL'`) sebelum di-stream ke unduhan.

---

## C.6 Halaman Panduan & Pengaturan Admin (`/admin/guide`, `/admin/settings`)

| Method | URI | Controller & Method | Middleware | Nama Route |
|---|---|---|---|---|
| `GET` | `/admin/guide` | `Admin\PageController@guide` | `auth, admin` | `admin.guide` |
| `GET` | `/admin/settings` | `Admin\PageController@settings` | `auth, admin` | `admin.settings` |

- `PageController@guide()` dan `settings()` merender komponen Inertia `Admin/Guide` dan `Admin/Settings` (menggunakan `AccountSettingsForm.vue` untuk update profil dan hapus akun admin dengan proteksi super admin terakhir).

### Daftar Variabel & Fungsinya (`PageController` & `AuthController`)
- `$user` = instance admin aktif (`$request->user()`) saat memperbarui profil (`name`, `email`, `password` opsional) atau menghapus akun pada `Admin/Settings`.
- `$password` = string kata sandi baru (opsional; hanya meng-update `password` bila tidak kosong).
- `$superCount` = hasil hitung `COUNT(*) FROM tb_user WHERE is_super_admin = 1` pada `AuthService::deleteAccount()` yang memblokir penghapusan bila admin aktif adalah super admin terakhir.
