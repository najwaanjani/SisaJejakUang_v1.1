<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Requests\Auth\UpdateProfileRequest;
use App\Services\AuthService;
use App\Services\BudgetPeriodService;
use App\Services\NotificationService;
use App\Services\PemasukanService;
use App\Services\SystemLogger;
use App\Services\TingkatService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class AuthController extends Controller
{
    /**
     * Menampilkan halaman Auth (Login / Register) berbasis Inertia.
     */
    public function showApp(Request $request): Response
    {
        $tab = $request->query('tab') === 'register' ? 'register' : 'login';

        return Inertia::render('Auth/LoginRegister', [
            'initialTab' => $tab,
        ]);
    }

    /**
     * Memproses login Laravel + menjalankan inisialisasi domain pengguna saat role = 'user'.
     */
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

    /**
     * Registrasi publik (selalu memaksa role = 'user' melalui AuthService).
     */
    public function register(RegisterRequest $request): RedirectResponse
    {
        $payload = [
            'name' => $request->validated('name'),
            'email' => $request->validated('email'),
            'password' => $request->validated('password'),
            'role' => 'user',
        ];

        return $this->runMutation(function () use ($payload) {
            AuthService::register($this->pdo(), $payload);
            return redirect()->route('login', ['tab' => 'login'])
                ->with('success', 'Pendaftaran berhasil. Silakan login.');
        }, 'Pendaftaran berhasil. Silakan login.');
    }

    /**
     * Memperbarui profil akun pengguna (nama, email, password opsional).
     */
    public function updateAccount(UpdateProfileRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->name = trim((string) $request->validated('name'));
        $user->email = trim((string) $request->validated('email'));

        $password = (string) ($request->validated('password') ?? '');
        if ($password !== '') {
            $user->password = Hash::make($password);
        }

        $user->save();
        SystemLogger::write($this->pdo(), $user->email, 'Memperbarui profil akun', 'success');

        return back()->with('success', 'Pengaturan akun berhasil disimpan.');
    }

    /**
     * Menghapus akun beserta seluruh data terkait (menolak super admin terakhir).
     */
    public function deleteAccount(Request $request): SymfonyResponse
    {
        $user = $request->user();

        return $this->runMutation(function () use ($request, $user) {
            AuthService::deleteAccount($this->pdo(), (int) $user->id, (string) $user->email);

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $request->session()->flash('info', 'Akun berhasil dihapus.');
            return Inertia::location('/');
        }, 'Akun berhasil dihapus.', 'info');
    }

    /**
     * Logout pengguna aktif dan bersihkan sesi.
     */
    public function logout(Request $request): SymfonyResponse
    {
        SystemLogger::write($this->pdo(), $this->actor($request), 'Logout berhasil', 'success');

        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $request->session()->flash('info', 'Logout berhasil.');
        return Inertia::location('/');
    }
}
