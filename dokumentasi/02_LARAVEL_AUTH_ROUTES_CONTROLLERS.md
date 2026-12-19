# Tahap 2 — Autentikasi Laravel, Middleware, Routes, FormRequest & Controllers

**Prasyarat:** Tahap 1 (`01_LARAVEL_FONDASI_DB_SERVICES.md`) selesai dan seluruh 59 test domain/service hijau.  
**Tingkat Kesulitan:** **Sedang** *(mengubah paradigma API JSON ke Server-Driven Inertia + partial reloads + endpoint JSON ringan).*  
**Acuan Kode Asal:** [api/*.php](file:///c:/xampp/htdocs/sisajejakuang_v2/api).

---

## 1. Autentikasi, Login Hooks, & Dual-Mode Admin/User

### A. Login, Register, Update Profil, & Hapus Akun (`AuthController`)
Gantikan [api/auth.php](file:///c:/xampp/htdocs/sisajejakuang_v2/api/auth.php):
1. **Login (`POST /login`):**
   - Validasi email & password via `Auth::attempt()`. Password bcrypt (`password_hash()`) dari database lama langsung kompatibel tanpa migrasi password.
   - Regenerasi sesi (`$request->session()->regenerate()`).
   - Bila `$user->role === 'user'`, jalankan secara berurutan (sama persis seperti v2):
     1. `TingkatService::ensureDefaults($pdo, $user->id)`
     2. `BudgetPeriodService::ensureForUser($pdo, $user->id)` *(sekaligus memanggil `SkorBulananService::ensureSnapshots()` untuk bulan lampau)*
     3. `NotificationService::evaluateAll($pdo, $user->id)`
   - Catat log ke `SystemLogger::write($pdo, $user->email, 'Login berhasil', 'success')` (dan `'Percobaan login gagal'` saat gagal).
   - Redirect Admin ke `route('admin.dashboard')` dan User ke `route('user.dashboard')`.
2. **Register (`POST /register`):**
   - Gunakan `RegisterRequest` (tolak / abaikan field `role`, selalu paksa `'user'`).
   - Panggil `AuthService::register($pdo, ...)` untuk pembuatan user + seed kategori default (`Kopi & Nongkrong`, `Skincare`) + `TingkatService::seedDefaults()`.
3. **Update Akun (`PUT /settings/account`):**
   - Validasi `name`, `email` (`Rule::unique('tb_user', 'email')->ignore($user->id)`), `password` opsional (`nullable|min:6`).
   - Simpan pembaruan dan tulis `SystemLogger`, lalu `return back()->with('success', 'Pengaturan akun berhasil disimpan.')`.
4. **Hapus Akun (`DELETE /settings/account`):**
   - Panggil `AuthService::deleteAccount($pdo, $user->id, $user->email)`. Pertahankan aturan **A6**: tolak dengan error validasi bila user adalah **`is_super_admin = 1` terakhir**!
   - Jika berhasil: `Auth::logout()`, invalidate session, regenerate CSRF token, redirect ke `/`.

### B. Middleware Keamanan & Dual-Mode Switch
Gantikan pengecekan manual peran di [lib/AdminRoleService.php](file:///c:/xampp/htdocs/sisajejakuang_v2/lib/AdminRoleService.php):
1. **`EnsureAdmin` middleware (`role:admin`):**
   - Mengecek langsung status kolom `role` pada user dari database (Laravel `Auth::user()` memuat fresh dari DB setiap request!), bukan nilai sesi statis. Jika bukan `'admin'`, kembalikan `403 Forbidden`.
2. **`EnsureSuperAdmin` middleware:**
   - Mengecek `$user->role === 'admin' && (bool) $user->is_super_admin === true`. Dipakai khusus pada `POST /admin/users/{user}/promote`.
3. **Dual-Mode Admin ↔ User:**
   - Pada v2 native, admin bisa beralih tampilan melalui JS `switchRole('user'|'admin')`.
   - Di Laravel + Inertia, izinkan user dengan `role === 'admin'` mengakses route Mode User (`/dashboard`, `/accounts`, `/transactions`, `/notifications`, `/settings`) maupun Mode Admin (`/admin/dashboard`, `/admin/chats`, `/admin/categories`, `/admin/users`, `/admin/logs`, `/admin/guide`, `/admin/settings`).
   - Saat berpindah mode di tombol sidebar, cukup pakai `<Link href="/dashboard">` atau `<Link href="/admin/dashboard">` (tanpa state JS `currentRole` manual). Middleware `auth` melindungi route Mode User, sedangkan `['auth', 'admin']` melindungi prefix `/admin`.

---

## 2. Shared Props Inertia (`HandleInertiaRequests`)

Pada `app/Http/Middleware/HandleInertiaRequests.php`, bagikan data global ringan ke seluruh halaman Vue 3:
```php
public function share(Request $request): array
{
    $user = $request->user();
    $pdo = DB::connection()->getPdo();

    return [
        ...parent::share($request),
        'auth' => [
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role,
                'is_super_admin' => (bool) $user->is_super_admin,
            ] : null,
        ],
        'flash' => [
            'success' => fn () => $request->session()->get('success'),
            'error' => fn () => $request->session()->get('error'),
            'info' => fn () => $request->session()->get('info'),
            'warning' => fn () => $request->session()->get('warning'),
        ],
        'badges' => fn () => $user ? [
            'unread_notifications' => NotificationService::unreadCount($pdo, $user->id),
            'unread_chat_user' => $user->role === 'user' ? ChatService::unreadForUser($pdo, $user->id) : 0,
            'unread_chat_admin' => $user->role === 'admin'
                ? collect(ChatService::conversations($pdo))->sum('unread_count')
                : 0,
        ] : null,
    ];
}
```
> **Keuntungan:** Badge notifikasi lonceng & chat otomatis ter-update setiap navigasi Inertia atau mutasi `redirect()->back()` tanpa fetch terpisah. Token CSRF manual `chat_csrf_token` juga tidak diperlukan lagi karena Inertia & Axios otomatis membaca cookie `XSRF-TOKEN`.

---

## 3. Peta Konversi Routes, FormRequest, & Controllers

### A. Route Mode User (`middleware(['auth'])`)

| Fitur Asal (`api/*.php`) | Method & Route Laravel | Controller & Tanggung Jawab | Respon |
|---|---|---|---|
| `api/dashboard.php?mode=user` + `kesehatan_finansial.php` | `GET /dashboard` | `User\DashboardController@index`: ambil `FinancialHealthService::forUser($pdo, $uid)`, total saldo, pengeluaran bulan ini, total limit, kebutuhan/keinginan, dan 5 transaksi terbaru. | `Inertia::render('User/Dashboard')` |
| `api/buku_tabungan.php` + `tingkat_anggaran.php` | `GET /accounts` | `User\AccountController@index`: pastikan `ensureDefaults` + `ensureForUser`, kembalikan `accounts` (lengkap dengan `budgets` format `AnggaranService::listByBook`) & `tiers` (`TingkatService::list`). | `Inertia::render('User/Accounts')` |
| `POST buku_tabungan` | `POST /accounts` | `User\AccountController@store` (`StoreAccountRequest`): `BukuTabunganService::create`. | `back()->with('success', ...)` |
| `POST buku_tabungan?action=update` | `PUT /accounts/{buku}` | `User\AccountController@update` (`UpdateAccountRequest`): `BukuTabunganService::update`; jika `$res['peringatan']`, kirim ke `flash.warning` atau session info. | `back()->with(...)` |
| `DELETE buku_tabungan` | `DELETE /accounts/{buku}` | `User\AccountController@destroy`: cek kepemilikan `user_id`, hapus buku + `SystemLogger`. | `back()->with('info', ...)` |
| `api/anggaran.php` | `POST /budgets`, `PUT /budgets/{anggaran}`, `DELETE /budgets/{anggaran}` | `User\BudgetController`: validasi kepemilikan buku & saldo, `tingkat_id` dikirim sebagai **`null`** jika kosong (`Otomatis Tersier`). | `back()->with('success', ...)` |
| `api/tingkat_anggaran.php` | `POST /tiers`, `PUT /tiers/{tingkat}`, `DELETE /tiers/{tingkat}` | `User\TierController`: delegasikan ke `TingkatService::create/update/delete` (tolak hapus default/terpakai). | `back()->with(...)` |
| `api/transaksi.php` (`calendar` + `list`) + `kategori.php` | `GET /transactions` | `User\TransactionController@index`: terima `?month=YYYY-MM` (lazy via `Inertia::lazy()` atau prop `calendar` dari `DailyExpenseService::month`), `accounts` (berisi `budgets` + `periode_pertama` untuk form), `categories`, & `transactions` (untuk Buku Besar). | `Inertia::render('User/Transactions')` |
| `POST/PUT/DELETE transaksi` | `POST /transactions`, `PUT /transactions/{transaksi}`, `DELETE /transactions/{transaksi}` | `User\TransactionController`: validasi 3 aturan tanggal (`<= today`, `>= DATE(buku.created_at)`, `periode >= periode_pertama`), simpan ke `TransaksiService`, kembalikan pesan notifikasi baru (`new_notifications`) di flash toast. | `back()->with(...)` |
| `api/transaksi.php?action=search` | `GET /transactions/search` | `User\TransactionController@search`: panggil `DailyExpenseService::search($pdo, $uid, $q)`. | **JSON** (`200`) |
| `api/transaksi.php?action=receipt` | `GET /transactions/{transaksi}/receipt` | `User\TransactionController@receipt`: cek kepemilikan `user_id` lalu stream file dari `Storage::disk('local')` (atau fallback base64/path lama). | **Image/Binary** atau **JSON** |
| `POST/DELETE kategori` (kustom) | `POST /categories`, `DELETE /categories/{kategori}` | `User\CustomCategoryController`: buat/hapus kategori kustom `user_id = Auth::id()`. | `back()->with(...)` |
| `api/notifikasi.php` | `GET /notifications`, `POST /notifications/{id}/read`, `POST /notifications/read-all`, `DELETE /notifications/{id}` | `User\NotificationController`: `NotificationService`. | Inertia Page / `back()` |
| *Settings* | `GET /settings` | `User\SettingsController@index` | `Inertia::render('User/Settings')` |

### B. Route Mode Admin (`prefix('admin')->middleware(['auth', 'admin'])`)

| Fitur Asal | Method & Route Laravel | Controller & Tanggung Jawab | Respon |
|---|---|---|---|
| `api/dashboard.php?mode=admin` + `logs` | `GET /admin/dashboard` | `Admin\DashboardController@index`: `DashboardService::adminOverview($pdo)` + 5 log terbaru. | `Inertia::render('Admin/Dashboard')` |
| `api/admin.php?action=users` | `GET /admin/users` | `Admin\UserAuditController@index`: `DashboardService::adminUsers($pdo)` (termasuk `role` & `is_super_admin`). | `Inertia::render('Admin/Users')` |
| `api/admin.php?action=user_summary` | `GET /admin/users/{user}/summary` | `Admin\UserAuditController@summary`: `DashboardService::adminUserSummary($pdo, $user->id)` + `SystemLogger`. | **JSON** (untuk modal Detail) |
| `api/admin.php?action=promote` | `POST /admin/users/{user}/promote` *(middleware `super_admin`)* | `Admin\UserAuditController@promote`: `AdminRoleService::promote($pdo, Auth::id(), $user->id)`. | `back()->with('success', ...)` |
| `api/kategori.php` (master) | `GET /admin/categories`, `POST /admin/categories`, `DELETE /admin/categories/{kategori}` | `Admin\MasterCategoryController` | Inertia Page / `back()` |
| `api/admin.php?action=logs` | `GET /admin/logs` | `Admin\LogController@index` (paginasi `tb_system_logs` via Eloquent `paginate(10)`). | `Inertia::render('Admin/Logs')` |
| `api/admin.php?action=dump_sql` | `GET /admin/export-sql` | `Admin\DatabaseExportController@download`: `response()->streamDownload()` ekspor **11 tabel** termasuk `tb_skor_bulanan` & `tb_chat_messages`. | File `.sql` stream |
| Panduan & Pengaturan Admin | `GET /admin/guide`, `GET /admin/settings` | Render halaman panduan & pengaturan admin. | Inertia Page |

### C. Route Chat Pengguna ↔ Admin (`middleware(['auth'])`)

| Aksi Chat (`api/chat.php`) | Method & Route Laravel | Perilaku |
|---|---|---|
| Halaman Chat Admin | `GET /admin/chats` *(middleware `admin`)* | `Inertia::render('Admin/Chats', ['conversations' => ChatService::conversations($pdo)])` |
| Ambil Percakapan / Polling | `GET /chat/conversations` *(admin)*, `GET /chat/history`, `GET /chat/unread` *(user)* | Mengembalikan JSON (`ChatService`) untuk polling interval 5 detik di Vue 3 tanpa reload halaman penuh. |
| Kirim & Tandai Dibaca | `POST /chat/send`, `POST /chat/mark-read` | Validasi `ChatSendRequest` (`message` required\|string\|max:2000), kembalikan JSON `201` / `200` (CSRF diverifikasi otomatis oleh middleware web Laravel). |

---

## 4. Penanganan Error & Validasi Konsisten dengan Inertia

1. **Exception Domain → ValidationError / Flash:**
   - Pada service eksisting, aturan bisnis melempar `InvalidArgumentException` (misal saldo tidak cukup, nominal `<= 0`, tanggal sebelum pembuatan buku) atau `RuntimeException` (`403`/`404`).
   - Pada Controller Inertia, tangkap `InvalidArgumentException` dan kembalikan `back()->withErrors(['form' => $e->getMessage()])->with('error', $e->getMessage())` sehingga `form.errors` di Vue (`useForm`) langsung menampilkannya, serta Toast global muncul otomatis.
2. **Keamanan File Struk (`uploads/receipts/`):**
   - Simpan unggahan baru di `storage/app/private/receipts/`.
   - Route `GET /transactions/{transaksi}/receipt` wajib memakai Policy/gate (`abort_if($transaksi->user_id !== Auth::id(), 403)`) sebelum mengembalikan `response()->file(...)`.

---

## 5. Checklist Kelulusan Tahap 2
- [ ] Login User mengeksekusi `ensureDefaults`, `ensureForUser` (snapshot), & `evaluateAll`; Login Admin langsung menuju `/admin/dashboard`.
- [ ] Route `/admin/*` menolak user biasa (`403`), dan `/admin/users/{user}/promote` menolak admin non-super (`403`).
- [ ] Menghapus akun Super Admin terakhir ditolak oleh server.
- [ ] Endpoint `/chat/*` terlindungi CSRF Laravel dan `user` hanya dapat membaca riwayat miliknya sendiri.
- [ ] Feature Test Laravel dasar untuk Auth, Buku Tabungan, Anggaran `tingkat_id = null`, dan Admin Promote lulus seluruhnya.
