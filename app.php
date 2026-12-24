<?php
session_start();
require_once __DIR__ . '/lib/autoload.php';
$csrfToken = CsrfGuard::token();
$is_logged_in = isset($_SESSION['user_id']);
$current_user = $is_logged_in ? [
    'id' => $_SESSION['user_id'],
    'name' => $_SESSION['name'],
    'email' => $_SESSION['email'],
    'role' => $_SESSION['role']
] : null;

if (!$is_logged_in):
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title>SisaJejakUang</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .glass-card {
            background: rgba(255, 255, 255, 0.85);
            backdrop-filter: blur(15px);
            border: 1px solid rgba(226, 232, 240, 0.8);
        }
    </style>
</head>
<body class="bg-gradient-to-tr from-indigo-100 via-slate-50 to-rose-100 text-slate-900 min-h-screen flex items-center justify-center p-4">
    <!-- Login Card -->
    <div class="glass-card w-full max-w-md p-8 rounded-3xl shadow-xl border border-slate-200">
        <div class="flex flex-col items-center mb-8">
            <div class="bg-indigo-600 p-3 rounded-2xl shadow-lg shadow-indigo-200 mb-3 text-white">
                <i data-lucide="wallet" class="w-8 h-8"></i>
            </div>
            <h1 class="font-extrabold text-2xl tracking-tight text-indigo-900 leading-none">SisaJejakUang</h1>
            <p class="text-[11px] text-slate-400 font-bold uppercase tracking-widest mt-2">Sistem Manajemen Keuangan</p>
        </div>

        <!-- Tabs -->
        <div class="flex bg-slate-100 p-1 rounded-xl mb-6 shadow-inner">
            <button onclick="switchTab('login')" id="tab-login" class="flex-1 py-2.5 rounded-lg text-xs font-bold transition-all bg-white text-indigo-900 shadow-sm min-h-[44px]">Masuk</button>
            <button onclick="switchTab('register')" id="tab-register" class="flex-1 py-2.5 rounded-lg text-xs font-bold transition-all text-slate-500 min-h-[44px]">Daftar</button>
        </div>

        <!-- Form Login -->
        <form id="form-login" onsubmit="handleAuthSubmit(event, 'login')" class="space-y-4">
            <div>
                <label class="block text-xs font-bold text-slate-400 uppercase mb-1.5 px-1">Email</label>
                <input type="email" id="login-email" placeholder="contoh@mail.com" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold outline-none focus:border-indigo-500 transition-colors">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-400 uppercase mb-1.5 px-1">Password</label>
                <input type="password" id="login-password" placeholder="••••••••" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold outline-none focus:border-indigo-500 transition-colors">
            </div>
            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold py-3.5 rounded-xl uppercase text-xs tracking-wider shadow-lg shadow-indigo-100 transition-all min-h-[44px]">Masuk Aplikasi</button>
        </form>

        <!-- Form Register -->
        <form id="form-register" onsubmit="handleAuthSubmit(event, 'register')" class="space-y-4 hidden">
            <div>
                <label class="block text-xs font-bold text-slate-400 uppercase mb-1.5 px-1">Nama Lengkap</label>
                <input type="text" id="reg-name" placeholder="Nama Lengkap Anda" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold outline-none focus:border-indigo-500 transition-colors">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-400 uppercase mb-1.5 px-1">Email</label>
                <input type="email" id="reg-email" placeholder="contoh@mail.com" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold outline-none focus:border-indigo-500 transition-colors">
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-400 uppercase mb-1.5 px-1">Password</label>
                <input type="password" id="reg-password" placeholder="••••••••" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold outline-none focus:border-indigo-500 transition-colors">
            </div>
            <button type="submit" class="w-full bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold py-3.5 rounded-xl uppercase text-xs tracking-wider shadow-lg shadow-indigo-100 transition-all min-h-[44px]">Daftar Sekarang</button>
        </form>

        <div class="mt-8 pt-4 border-t border-slate-100 text-center">
            <p class="text-[11px] text-slate-400 font-bold uppercase tracking-widest">Sistem Manajemen Keuangan</p>
        </div>
    </div>

    <!-- Toast Container -->
    <div id="toast-container" class="fixed bottom-4 right-4 z-50 space-y-2"></div>

    <script>
        function switchTab(tab) {
            const tabLogin = document.getElementById('tab-login');
            const tabRegister = document.getElementById('tab-register');
            const formLogin = document.getElementById('form-login');
            const formRegister = document.getElementById('form-register');

            if (tab === 'login') {
                tabLogin.className = 'flex-1 py-2.5 rounded-lg text-xs font-bold transition-all bg-white text-indigo-900 shadow-sm min-h-[44px]';
                tabRegister.className = 'flex-1 py-2.5 rounded-lg text-xs font-bold transition-all text-slate-500 min-h-[44px]';
                formLogin.classList.remove('hidden');
                formRegister.classList.add('hidden');
            } else {
                tabRegister.className = 'flex-1 py-2.5 rounded-lg text-xs font-bold transition-all bg-white text-indigo-900 shadow-sm min-h-[44px]';
                tabLogin.className = 'flex-1 py-2.5 rounded-lg text-xs font-bold transition-all text-slate-500 min-h-[44px]';
                formRegister.classList.remove('hidden');
                formLogin.classList.add('hidden');
            }
        }

        async function handleAuthSubmit(e, type) {
            e.preventDefault();
            const url = `api/auth.php?action=${type}`;
            let payload = {};

            if (type === 'login') {
                payload = {
                    email: document.getElementById('login-email').value,
                    password: document.getElementById('login-password').value
                };
            } else {
                payload = {
                    name: document.getElementById('reg-name').value,
                    email: document.getElementById('reg-email').value,
                    password: document.getElementById('reg-password').value
                };
            }

            try {
                const csrfMeta = document.querySelector('meta[name="csrf-token"]');
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': csrfMeta ? csrfMeta.content : ''
                    },
                    body: JSON.stringify(payload)
                });
                
                const text = await res.text();
                let data;
                try {
                    data = JSON.parse(text);
                } catch(parseErr) {
                    console.error("Non-JSON Response:", text);
                    showToast('Respons server tidak valid: ' + text.substring(0, 100), 'error');
                    return;
                }

                if (data.status === 'success') {
                    if (data.csrf_token && csrfMeta) {
                        csrfMeta.content = data.csrf_token;
                    }
                    showToast(data.message, 'success');
                    setTimeout(() => {
                        window.location.reload();
                    }, 800);
                } else {
                    showToast(data.message || 'Operasi gagal.', 'error');
                }
            } catch (err) {
                console.error(err);
                showToast('Koneksi server gagal: ' + err.message, 'error');
            }
        }

        function showToast(msg, type) {
            const container = document.getElementById('toast-container');
            const toast = document.createElement('div');
            toast.className = `p-4 rounded-xl shadow-lg text-xs font-bold text-white transition-all transform translate-y-2 opacity-0 flex items-center gap-2 ${
                type === 'success' ? 'bg-emerald-600' : type === 'error' ? 'bg-rose-500' : 'bg-indigo-600'
            }`;
            
            let icon = 'info';
            if (type === 'success') icon = 'check-circle';
            if (type === 'error') icon = 'alert-triangle';

            const iconEl = document.createElement('i');
            iconEl.setAttribute('data-lucide', icon);
            iconEl.className = 'w-4 h-4 flex-shrink-0';
            const textEl = document.createElement('span');
            textEl.textContent = msg;
            toast.appendChild(iconEl);
            toast.appendChild(textEl);

            container.appendChild(toast);
            lucide.createIcons();

            setTimeout(() => {
                toast.classList.remove('translate-y-2', 'opacity-0');
            }, 10);

            setTimeout(() => {
                toast.classList.add('translate-y-2', 'opacity-0');
                setTimeout(() => toast.remove(), 300);
            }, 3000);
        }

        lucide.createIcons();
    </script>
</body>
</html>
<?php
exit;
endif;
if (!isset($_SESSION['chat_csrf_token'])) {
    $_SESSION['chat_csrf_token'] = bin2hex(random_bytes(32));
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
    <title>SisaJejakUang - Sistem Manajemen Keuangan</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <!-- Library untuk Ekspor PDF dari DOM HTML -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2pdf.js/0.10.1/html2pdf.bundle.min.js"></script>
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap');
        body { font-family: 'Plus Jakarta Sans', sans-serif; }
        .glass-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(10px);
            border: 1px solid rgba(226, 232, 240, 1);
        }
        .page-content { transition: all 0.3s ease; }
        .category-tag {
            font-size: 0.65rem;
            padding: 2px 8px;
            border-radius: 9999px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .chat-scroll { scrollbar-width: thin; scrollbar-color: #cbd5e1 transparent; }
    </style>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen">

    <!-- STRUKTUR SIDEBAR GANDA (DOUBLE-PANE SIDEBAR) -->
    <div class="min-h-screen bg-slate-50 text-slate-900 font-sans w-full">

        <!-- Double-Pane Sidebar Desktop & Tablet (md+) -->
        <aside class="hidden md:flex fixed inset-y-0 left-0 z-40">
            <!-- Pane 1: Dock Ikon Utama -->
            <div class="w-16 lg:w-20 bg-indigo-600 text-white flex flex-col items-center py-5 justify-between shadow-lg">
                <div class="flex flex-col items-center gap-3 w-full">
                    <button
                        type="button"
                        onclick="currentRole === 'admin' ? showAdminPage('dashboard') : showUserPage('dashboard')"
                        class="w-11 h-11 rounded-2xl bg-white/15 hover:bg-white/25 flex items-center justify-center transition-colors mb-2"
                        title="SisaJejakUang"
                    >
                        <i data-lucide="wallet" class="w-6 h-6"></i>
                    </button>

                    <!-- Ikon Menu Navigasi (Render Dinamis lewat JS) -->
                    <div class="flex flex-col gap-3 w-full items-center" id="dock-menu-items">
                        <!-- Diisi dinamis lewat JS -->
                    </div>
                </div>

                <!-- Bagian Bawah: Peralihan Mode & Logout -->
                <div class="flex flex-col items-center gap-2.5 w-full">
                    <?php if ($current_user['role'] === 'admin'): ?>
                    <button
                        type="button"
                        onclick="switchRole(currentRole === 'admin' ? 'user' : 'admin')"
                        id="btn-mode-toggle"
                        class="w-11 h-11 rounded-2xl bg-indigo-500/60 hover:bg-indigo-500 text-white flex items-center justify-center transition-colors"
                        title="Beralih Mode Tampilan"
                    >
                        <i data-lucide="arrow-left-right" class="w-5 h-5"></i>
                    </button>
                    <?php endif; ?>

                    <button
                        type="button"
                        onclick="handleLogout()"
                        class="w-11 h-11 rounded-2xl text-indigo-100 hover:bg-rose-500 hover:text-white flex items-center justify-center transition-colors"
                        title="Keluar"
                    >
                        <i data-lucide="log-out" class="w-5 h-5"></i>
                    </button>
                </div>
            </div>

            <!-- Pane 2: Detail Menu Navigasi & Tombol Aksi -->
            <div class="w-60 bg-white border-r border-slate-200 flex flex-col justify-between p-5">
                <div>
                    <div class="mb-6">
                        <p class="text-[11px] font-black uppercase tracking-widest text-indigo-600">
                            SisaJejakUang
                        </p>
                        <h2 class="text-lg font-black text-slate-800 mt-0.5" id="nav-pane-title">Menu Pengguna</h2>
                        <p class="text-xs text-slate-400 font-semibold truncate mt-0.5"><?= htmlspecialchars($current_user['name']) ?></p>
                    </div>

                    <!-- Tautan Menu Navigasi (Render Dinamis lewat JS) -->
                    <nav class="space-y-1.5" id="nav-pane-links">
                        <!-- Diisi dinamis lewat JS -->
                    </nav>
                </div>

                <!-- Bagian Bawah Pane 2: Switch Mode & Tombol Aksi Cepat (Render Dinamis lewat JS) -->
                <div class="space-y-2.5 pt-4 border-t border-slate-100" id="nav-pane-action-container">
                    <!-- Diisi dinamis lewat JS -->
                </div>
            </div>
        </aside>

        <!-- HEADER MOBILE (< 768px) -->
        <header id="mobile-top-header" class="md:hidden sticky top-0 z-30 bg-white/95 backdrop-blur border-b border-slate-200 px-4 py-3 flex items-center justify-between gap-2">
            <div>
                <h1 class="text-base font-black text-slate-800 leading-tight">SisaJejakUang</h1>
                <p id="mobile-header-subtitle" class="text-[11px] font-bold text-indigo-600">Mode Pengguna</p>
            </div>
            <div class="flex items-center gap-1.5 flex-shrink-0">
                <button id="mobile-admin-chat-btn" onclick="showAdminPage('chats')" class="hidden relative min-h-[40px] px-2.5 rounded-xl bg-indigo-50 text-indigo-700 text-xs font-bold inline-flex items-center gap-1" title="Chat Pengguna" aria-label="Chat Pengguna">
                    <i data-lucide="message-square" class="w-4 h-4"></i>
                    <span>Chat</span>
                    <span id="mobile-admin-chat-badge" class="hidden px-1.5 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-black leading-none"></span>
                </button>
                <button id="mobile-export-sql-btn" onclick="downloadSQLScript()" class="hidden min-h-[40px] px-2.5 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold inline-flex items-center gap-1" title="Ekspor SQL">
                    <i data-lucide="download" class="w-4 h-4"></i>
                    <span>SQL</span>
                </button>
                <?php if ($current_user['role'] === 'admin'): ?>
                <button onclick="switchRole(currentRole === 'admin' ? 'user' : 'admin')" id="mobile-btn-mode-toggle" class="min-h-[40px] px-3 rounded-xl bg-indigo-600 text-white text-xs font-bold inline-flex items-center gap-1.5" title="Ubah Mode Tampilan">
                    <i data-lucide="arrow-left-right" class="w-3.5 h-3.5"></i>
                    <span id="mobile-mode-label">Ke Admin</span>
                </button>
                <?php endif; ?>
            </div>
        </header>

        <!-- AREA KONTEN UTAMA (Kanan Penuh) -->
        <main id="main-content" class="md:pl-[19rem] lg:pl-[20rem] pb-24 md:pb-10">
            <div class="max-w-7xl mx-auto p-4 sm:p-6 lg:p-8">
            
            <!-- VIEW MODE PENGGUNA (USER) -->
            <div id="view-user" class="space-y-8">

                <!-- Halaman User: Dashboard -->
                <div id="u-page-dashboard" class="u-page space-y-6">

                <!-- HERO / WELCOME CARD -->
                <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-indigo-600 to-blue-400 p-6 md:p-8 mb-6 text-white">
                    <!-- Dekorasi bulatan blur -->
                    <div class="absolute -top-10 -right-10 w-56 h-56 bg-white/10 rounded-full"></div>
                    <div class="absolute -bottom-10 -left-10 w-56 h-56 bg-white/10 rounded-full"></div>

                    <div class="relative z-10 flex flex-col sm:flex-row sm:items-end justify-between gap-2 mb-6">
                        <div>
                            <p class="font-semibold text-lg md:text-xl tracking-tight text-white leading-none">Selamat datang kembali,</p>
                            <h1 class="text-2xl md:text-3xl font-bold mt-1"><?= htmlspecialchars($current_user['name']) ?> 👋</h1>
                        </div>
                        <span id="u-health-period-meta" class="text-xs font-bold bg-white/20 px-3 py-1.5 rounded-full backdrop-blur-sm self-start sm:self-auto">Memuat periode...</span>
                    </div>

                    <div class="relative z-10 grid grid-cols-1 lg:grid-cols-3 gap-6 mb-6">
                        <!-- Indikator Skor Kesehatan Finansial Baru (v2 D1) -->
                        <div class="lg:col-span-2 glass-card p-6 rounded-3xl shadow-sm relative overflow-hidden text-slate-900">
                            <div class="flex flex-wrap items-start justify-between gap-3 mb-3">
                                <div>
                                    <p class="text-xs font-black text-slate-400 uppercase tracking-widest">Skor Kesehatan Finansial</p>
                                    <div class="flex flex-wrap items-end gap-2.5 mt-2">
                                        <h3 id="u-health-score" class="text-5xl font-black text-indigo-600 leading-none">—</h3>
                                        <span class="text-slate-400 font-bold mb-1">/ 100</span>
                                        <span id="u-health-status-badge" class="px-3 py-1 rounded-full text-xs font-black uppercase bg-slate-100 text-slate-600">Memuat</span>
                                        <span id="u-health-confidence-badge" class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600 hidden">Keyakinan: —</span>
                                    </div>
                                    <p id="u-health-prev-line" class="text-xs text-slate-500 font-semibold mt-2 hidden"></p>
                                    <div id="u-health-notes" class="flex flex-wrap gap-2 mt-2 hidden"></div>
                                </div>
                                <div class="text-indigo-500/20 hidden sm:block">
                                    <i data-lucide="activity" class="w-12 h-12"></i>
                                </div>
                            </div>

                            <!-- 3 Indikator Berbobot + Kontribusi Poin -->
                            <div id="u-health-indicators" class="space-y-3 mt-4 pt-4 border-t border-slate-100"></div>

                            <!-- Penyebab Penurunan & Rekomendasi (maks 3, collapsible) -->
                            <div class="mt-4 pt-4 border-t border-slate-100">
                                <button type="button" id="btn-toggle-dash-insights" onclick="toggleDashSection('insights')" class="w-full flex items-center justify-between text-left py-1 group">
                                    <span class="text-[11px] font-black text-slate-500 uppercase tracking-wider group-hover:text-indigo-600 transition-colors">Analisis Penurunan Skor &amp; Rekomendasi</span>
                                    <span class="text-xs font-bold text-indigo-600 flex items-center gap-1">
                                        <span id="lbl-toggle-dash-insights">Tampilkan</span>
                                        <i data-lucide="chevron-down" id="ico-toggle-dash-insights" class="w-4 h-4 transition-transform"></i>
                                    </span>
                                </button>
                                <div id="u-dash-insights-body" class="hidden grid grid-cols-1 md:grid-cols-2 gap-4 mt-3">
                                    <div>
                                        <p class="text-[11px] font-black text-slate-400 uppercase tracking-wider mb-2">Penyebab Penurunan Terbesar</p>
                                        <ul id="u-health-penalties" class="space-y-1.5 text-xs text-slate-600 font-medium"></ul>
                                    </div>
                                    <div>
                                        <p class="text-[11px] font-black text-slate-400 uppercase tracking-wider mb-2">Rekomendasi</p>
                                        <ul id="u-health-recommendations" class="space-y-1.5 text-xs text-slate-600 font-medium"></ul>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Distribusi Needs vs Wants -->
                        <div class="lg:col-span-1 glass-card p-6 rounded-3xl shadow-sm flex flex-col justify-between gap-4 text-slate-900">
                            <div>
                                <p class="text-xs font-black text-slate-400 uppercase tracking-widest mb-3">Label Prioritas Pengeluaran</p>
                                <div class="space-y-3">
                                    <div class="bg-indigo-50 p-4 rounded-2xl">
                                        <p class="text-[11px] font-bold text-indigo-500 uppercase mb-1">Total Kebutuhan (Needs)</p>
                                        <h4 id="u-stat-needs" class="text-xl font-black text-indigo-700">Rp 0</h4>
                                    </div>
                                    <div class="bg-rose-50 p-4 rounded-2xl">
                                        <p class="text-[11px] font-bold text-rose-500 uppercase mb-1">Total Keinginan (Wants)</p>
                                        <h4 id="u-stat-wants" class="text-xl font-black text-rose-700">Rp 0</h4>
                                    </div>
                                </div>
                            </div>
                            <p class="text-[11px] text-slate-400 font-medium">Label tampilan transaksi; skor dihitung dari tingkat anggaran.</p>
                        </div>
                    </div>

                    <div class="relative z-10 grid grid-cols-1 md:grid-cols-3 gap-6">
                        <div class="glass-card p-6 rounded-3xl border-b-4 border-yellow-500 shadow-sm">
                            <p class="text-xs font-bold text-slate-400 uppercase mb-1">Total Saldo Tersedia</p>
                            <h3 id="u-stat-balance" class="text-2xl font-black text-slate-800 tracking-tight">Rp 0</h3>
                        </div>
                        <div class="glass-card p-6 rounded-3xl border-b-4 border-rose-500 shadow-sm">
                            <p class="text-xs font-bold text-slate-400 uppercase mb-1">Pengeluaran Bulan Ini</p>
                            <h3 id="u-stat-expense" class="text-2xl font-black text-rose-600 tracking-tight">Rp 0</h3>
                        </div>
                        <div class="glass-card p-6 rounded-3xl border-b-4 border-emerald-600 shadow-sm">
                            <p class="text-xs font-bold text-slate-400 uppercase mb-1">Limit Efektif Bulan Ini</p>
                            <h3 id="u-stat-budget-used" class="text-2xl font-black text-emerald-600 tracking-tight">Rp 0</h3>
                        </div>
                    </div>
                </div>

                <!-- GRAFIK PENGELUARAN BULANAN USER -->
                <div class="glass-card p-6 rounded-3xl shadow-sm space-y-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div>
                            <h4 class="font-bold text-slate-800 text-sm flex items-center gap-2">
                                <i data-lucide="trending-up" class="w-4 h-4 text-indigo-600"></i>
                                Grafik Pengeluaran Bulanan
                            </h4>
                            <p id="user-monthly-chart-meta" class="text-xs text-slate-400 font-medium">Tren pengeluaran harian pada bulan berjalan.</p>
                        </div>
                        <div class="flex items-center gap-3 text-xs">
                            <span class="bg-rose-50 text-rose-700 border border-rose-100 px-3 py-1 rounded-full font-black">
                                Total: <span id="user-monthly-total">Rp 0</span>
                            </span>
                        </div>
                    </div>
                    <div id="user-monthly-chart" class="w-full flex items-center justify-center min-h-[160px]">
                        <p class="text-xs text-slate-400 italic">Memuat grafik pengeluaran bulanan...</p>
                    </div>
                </div>

                <!-- KOMPOSISI 30 HARI (Collapsible) -->
                <div class="glass-card p-6 rounded-3xl shadow-sm space-y-4">
                    <button type="button" id="btn-toggle-dash-comp" onclick="toggleDashSection('comp')" class="w-full flex justify-between items-center text-left gap-3 group">
                        <div>
                            <h4 class="font-bold text-slate-800 text-sm group-hover:text-indigo-600 transition-colors">Komposisi Pengeluaran 30 Hari</h4>
                            <p class="text-xs text-slate-400 font-medium">Proporsi pengeluaran 30 hari per tingkat prioritas dan skor penalti harian masing-masing tingkat (Bebas &amp; tanpa tingkat dihitung Tersier).</p>
                        </div>
                        <span class="text-xs font-bold text-indigo-600 flex items-center gap-1 flex-shrink-0">
                            <span id="lbl-toggle-dash-comp">Tampilkan</span>
                            <i data-lucide="chevron-down" id="ico-toggle-dash-comp" class="w-4 h-4 transition-transform"></i>
                        </span>
                    </button>
                    <div id="u-composition-card" class="hidden space-y-3 pt-2 border-t border-slate-100"></div>
                </div>
                    <div class="glass-card overflow-hidden p-6 shadow-sm">
                        <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-2 mb-4">
                            <h4 class="font-bold text-slate-800 flex items-center gap-2">
                                <i data-lucide="list" class="w-4 h-4 text-indigo-500"></i> Aktivitas Terakhir
                            </h4>
                            <span class="text-[11px] text-slate-400 font-bold uppercase tracking-wider">
                                Klik Kolom Waktu / Nominal Untuk Urutkan
                            </span>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm">
                                <thead class="bg-slate-50 text-slate-400 font-bold uppercase text-[11px] tracking-wider select-none">
                                    <tr>
                                        <th class="px-6 py-3 cursor-pointer hover:bg-slate-100 transition-colors" onclick="handleTrxSort('date')">
                                            Keterangan <span id="sort-recent-date" class="text-indigo-600">▼</span>
                                        </th>
                                        <th class="px-6 py-3 text-right cursor-pointer hover:bg-slate-100 transition-colors" onclick="handleTrxSort('amount')">
                                            Nominal <span id="sort-recent-amount" class="text-indigo-600"></span>
                                        </th>
                                    </tr>
                                </thead>
                                <tbody id="u-recent-list" class="divide-y divide-slate-100"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Halaman User: Accounts & Budgets -->
                <div id="u-page-accounts" class="u-page hidden space-y-6">
                    <div class="flex flex-wrap justify-between items-center gap-3">
                        <div>
                            <h2 class="text-2xl font-black text-slate-800">Buku Tabungan & Anggaran Spesifik</h2>
                            <p class="text-xs text-slate-400 font-medium">Buat dompet tabungan, atur tingkat anggaran, dan tambahkan target pengeluaran bulanan.</p>
                        </div>
                        <div class="flex flex-wrap gap-2">
                            <button onclick="openManageTiersModal()" class="bg-white border border-slate-200 hover:bg-slate-50 text-slate-700 px-4 py-2.5 rounded-xl font-bold text-sm shadow-sm flex items-center gap-1.5 min-h-[44px]">
                                <i data-lucide="layers" class="w-4 h-4 text-indigo-600"></i> Kelola Tingkat
                            </button>
                            <button onclick="openIncomeBatchModal()" class="bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2.5 rounded-xl font-bold text-sm shadow-lg shadow-emerald-100 flex items-center gap-1.5 min-h-[44px]">
                                <i data-lucide="plus-circle" class="w-4 h-4"></i> Tambah Pemasukan
                            </button>
                            <button onclick="openCreateAccountModal()" class="bg-indigo-600 hover:bg-indigo-700 text-white px-5 py-2.5 rounded-xl font-bold text-sm shadow-lg shadow-indigo-100 min-h-[44px]">Buat Buku Tabungan</button>
                        </div>
                    </div>
                    <div id="u-accounts-grid" class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start"></div>

                    <!-- Riwayat Pemasukan Terbaru -->
                    <div class="glass-card p-6 rounded-3xl shadow-sm space-y-4">
                        <div class="flex flex-wrap justify-between items-center gap-2 border-b border-slate-100 pb-3">
                            <div>
                                <h3 class="font-bold text-slate-800 text-sm flex items-center gap-2">
                                    <i data-lucide="arrow-down-circle" class="w-4 h-4 text-emerald-600"></i> Riwayat Pemasukan Terbaru
                                </h3>
                                <p class="text-[11px] text-slate-400 font-medium">Menampilkan pemasukan manual maupun otomatis bulanan dari seluruh buku tabungan Anda.</p>
                            </div>
                        </div>
                        <div class="overflow-x-auto max-h-72 overflow-y-auto">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-slate-50 text-slate-400 font-bold uppercase text-[11px] sticky top-0">
                                    <tr>
                                        <th class="px-4 py-2.5">Tanggal</th>
                                        <th class="px-4 py-2.5">Buku Tabungan</th>
                                        <th class="px-4 py-2.5">Keterangan</th>
                                        <th class="px-4 py-2.5">Mode</th>
                                        <th class="px-4 py-2.5 text-right">Nominal</th>
                                    </tr>
                                </thead>
                                <tbody id="u-incomes-tbody" class="divide-y divide-slate-100"></tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Halaman User: Transactions & Custom Categories -->
                <div id="u-page-transactions" class="u-page hidden space-y-8">
                    
                    <!-- GRID ATAS: Kategori Custom (Kiri) & Neraca Buku Besar (Kanan) - Height Sama -->
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-stretch">
                        
                        <!-- Card Kategori Pengguna Mandiri -->
                        <div class="glass-card p-6 rounded-3xl flex flex-col justify-between h-full space-y-4">
                            <div>
                                <div class="flex justify-between items-center mb-2">
                                    <h3 class="font-bold text-slate-800 text-sm uppercase tracking-wider">Kategori Kustom Saya</h3>
                                    <span class="text-xs text-indigo-600 font-bold">tb_kategori</span>
                                </div>
                                <p class="text-xs text-slate-400 font-medium mb-3">Buat klasifikasi pengeluaran pribadi Anda sendiri secara dinamis.</p>
                                <form id="form-user-category" class="flex gap-2">
                                    <input type="text" id="user-cat-name" placeholder="Nama Kategori..." required class="flex-1 min-h-[44px] bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold outline-none focus:border-indigo-500">
                                    <button type="submit" class="min-h-[44px] min-w-[44px] bg-indigo-600 text-white px-4 py-2 rounded-xl text-sm font-bold hover:bg-indigo-700 transition-all">+</button>
                                </form>
                            </div>
                            <div id="user-categories-list" class="flex flex-wrap gap-2 pt-2 overflow-y-auto max-h-[140px]"></div>
                        </div>

                        <!-- NERACA BUKU BESAR (Sisi Kanan Kategori Custom) -->
                        <div class="glass-card p-6 rounded-3xl shadow-sm flex flex-col justify-between h-full space-y-4">
                            <div>
                                <div class="border-b border-slate-100 pb-3 flex flex-wrap justify-between items-start gap-2">
                                    <div>
                                        <h3 class="font-extrabold text-indigo-950 text-sm flex items-center gap-1.5">
                                            <i data-lucide="book-marked" class="text-indigo-600 w-4.5 h-4.5"></i> Buku Besar
                                        </h3>
                                        <p class="text-[11px] text-slate-400 font-medium mt-1 leading-normal">
                                            Memantau debit, kredit, dan saldo.
                                        </p>
                                    </div>
                                    <div class="flex flex-wrap gap-1.5 flex-shrink-0">
                                        <button type="button" onclick="openLedgerExportModal()" class="min-h-[44px] bg-emerald-600 hover:bg-emerald-700 text-white px-3 py-2 rounded-lg text-[11px] font-bold transition-all flex items-center justify-center gap-1 shadow-md shadow-emerald-100">
                                            <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i> Ekspor Excel / CSV
                                        </button>
                                        <button type="button" onclick="openMoneyTrailModal()" class="min-h-[44px] bg-gradient-to-r from-indigo-600 to-blue-500 hover:from-indigo-700 hover:to-blue-600 text-white px-3 py-2 rounded-lg text-[11px] font-bold transition-all flex items-center justify-center gap-1 shadow-md shadow-indigo-100">
                                            <i data-lucide="sparkles" class="w-3.5 h-3.5"></i> Your Money Trail
                                        </button>
                                    </div>
                                </div>

                                <!-- Pengendali Filter & Rentang Waktu -->
                                <div class="grid grid-cols-2 gap-2 bg-slate-50 p-2 rounded-xl border border-slate-200 mt-3">
                                    <div class="flex flex-col">
                                        <span class="text-[11px] font-black text-slate-400 uppercase px-1">Dari</span>
                                        <input type="date" id="ledger-start" class="bg-transparent border-0 text-xs font-bold text-slate-700 outline-none p-0.5 min-h-[44px]">
                                    </div>
                                    <div class="flex flex-col border-l border-slate-200 pl-2">
                                        <span class="text-[11px] font-black text-slate-400 uppercase px-1">Sampai</span>
                                        <input type="date" id="ledger-end" class="bg-transparent border-0 text-xs font-bold text-slate-700 outline-none p-0.5 min-h-[44px]">
                                    </div>
                                </div>
                                
                                <div class="flex gap-2 mt-2">
                                    <button onclick="setLedgerRange('month')" class="flex-1 min-h-[44px] bg-indigo-50 hover:bg-indigo-100 text-indigo-700 py-2 rounded-lg text-[11px] font-bold transition-all text-center">Bulan Ini</button>
                                    <button onclick="setLedgerRange('all')" class="flex-1 min-h-[44px] bg-slate-100 hover:bg-slate-200 text-slate-600 py-2 rounded-lg text-[11px] font-bold transition-all text-center">Semua</button>
                                </div>
                            </div>

                            <!-- Tabel Neraca Saku -->
                            <div class="overflow-x-auto overflow-y-auto max-h-[200px]">
                                <table class="w-full text-left text-xs">
                                    <thead class="bg-slate-50 text-slate-400 font-bold uppercase text-[11px] tracking-wider select-none sticky top-0">
                                        <tr>
                                            <th class="py-2 px-1">Buku</th>
                                            <th class="py-2 text-right">Debit</th>
                                            <th class="py-2 text-right text-rose-500">Kredit</th>
                                            <th class="py-2 text-right text-indigo-600">Saldo</th>
                                            <th class="py-2 text-center">Jurnal</th>
                                        </tr>
                                    </thead>
                                    <tbody id="u-ledger-tbody" class="divide-y divide-slate-100 font-medium">
                                        <!-- Dinamis dari javascript -->
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- BAGIAN BAWAH: Daftar Pengeluaran Tercatat & Jurnal Penjelas -->
                    <div class="space-y-6">
                        
                        <!-- Kalender Pengeluaran (menggantikan tabel Pengeluaran Tercatat, v2 §9) -->
                        <div id="u-calendar-card" class="space-y-4">
                            <div class="flex flex-col md:flex-row justify-between md:items-center gap-3">
                                <div class="flex flex-col">
                                    <h2 class="text-xl font-black text-slate-800">Kalender Pengeluaran</h2>
                                    <span class="text-[11px] text-slate-400 font-bold uppercase tracking-wider mt-1">Klik tanggal untuk melihat rincian, mengubah, menghapus, atau menambah pengeluaran.</span>
                                </div>
                                <div class="relative w-full md:w-80">
                                    <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                                    <input type="text" id="u-cal-search" oninput="handleCalendarSearchInput(this.value)" placeholder="Cari pengeluaran lintas bulan (min. 2 huruf)..." class="w-full min-h-[44px] bg-white border border-slate-200 rounded-xl pl-9 pr-3 py-2.5 text-xs font-semibold outline-none focus:border-indigo-500 transition-colors">
                                    <div id="u-cal-search-results" class="hidden absolute left-0 right-0 top-full mt-1.5 bg-white border border-slate-200 rounded-2xl shadow-xl z-30 max-h-72 overflow-y-auto divide-y divide-slate-100"></div>
                                </div>
                            </div>

                            <div class="glass-card rounded-3xl p-4 md:p-6 shadow-sm space-y-4">
                                <!-- Header Kalender: Navigasi Bulan & Lencana Skor Bulan Lampau -->
                                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="button" id="u-cal-prev" onclick="shiftCalendarMonth(-1)" class="min-h-[44px] min-w-[44px] bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl flex items-center justify-center transition-colors" title="Bulan Sebelumnya" aria-label="Bulan Sebelumnya">
                                            <i data-lucide="chevron-left" class="w-5 h-5"></i>
                                        </button>
                                        <input type="month" id="u-cal-month-picker" onchange="jumpCalendarMonth(this.value)" class="min-h-[44px] bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-sm font-black text-slate-800 outline-none focus:border-indigo-500">
                                        <button type="button" id="u-cal-next" onclick="shiftCalendarMonth(1)" class="min-h-[44px] min-w-[44px] bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-xl flex items-center justify-center transition-colors disabled:opacity-40 disabled:cursor-not-allowed" title="Bulan Berikutnya" aria-label="Bulan Berikutnya">
                                            <i data-lucide="chevron-right" class="w-5 h-5"></i>
                                        </button>
                                        <button type="button" id="u-cal-today-btn" onclick="resetCalendarToCurrentMonth()" class="min-h-[44px] px-3.5 py-2 rounded-xl text-xs font-bold bg-indigo-50 hover:bg-indigo-100 text-indigo-700 transition-colors">Bulan Ini</button>
                                    </div>
                                    <div id="u-cal-score-badge"></div>
                                </div>

                                <!-- Grid Hari (Senin - Minggu) -->
                                <div class="grid grid-cols-7 gap-1 sm:gap-2 text-center text-[11px] font-black text-slate-400 uppercase tracking-wider">
                                    <div class="py-1">Sen</div>
                                    <div class="py-1">Sel</div>
                                    <div class="py-1">Rab</div>
                                    <div class="py-1">Kam</div>
                                    <div class="py-1">Jum</div>
                                    <div class="py-1">Sab</div>
                                    <div class="py-1 text-rose-600">Min</div>
                                </div>
                                <div id="u-cal-grid" class="grid grid-cols-7 gap-1 sm:gap-2"></div>

                                <!-- Ringkasan Bawah Kalender -->
                                <div id="u-cal-summary" class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3 pt-4 border-t border-slate-100 text-xs"></div>
                            </div>
                        </div>

                        <!-- Jurnal Penjelas Tambahan -->
                        <div id="u-ledger-details-container" class="hidden bg-slate-50 rounded-2xl p-4 md:p-5 border border-slate-200 space-y-3">
                            <div class="flex justify-between items-center border-b border-slate-200 pb-2">
                                <h4 class="text-xs font-black text-slate-700 uppercase tracking-wider flex items-center gap-1.5">
                                    <i data-lucide="scroll-text" class="w-4 h-4 text-indigo-600"></i> Jurnal Umum Penjelas: <span id="ledger-detail-title" class="text-indigo-600"></span>
                                </h4>
                                <button onclick="closeLedgerDetails()" class="min-h-[44px] min-w-[44px] flex items-center justify-center text-slate-400 hover:text-rose-500 transition-colors"><i data-lucide="x" class="w-4 h-4"></i></button>
                            </div>
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-xs font-medium min-w-[480px]">
                                    <thead class="text-slate-400 uppercase text-[11px] font-extrabold border-b border-slate-100">
                                        <tr>
                                            <th class="py-2">Waktu Jurnal</th>
                                            <th class="py-2">Keterangan / Transaksi</th>
                                            <th class="py-2">Kategori</th>
                                            <th class="py-2">Sifat Prioritas</th>
                                            <th class="py-2 text-right">Nominal Kredit</th>
                                        </tr>
                                    </thead>
                                    <tbody id="u-ledger-details-tbody" class="divide-y divide-slate-100 text-slate-600">
                                        <!-- Dinamis rincian transaksi -->
                                    </tbody>
                                </table>
                            </div>
                        </div>

                    </div>
                </div>

                <!-- Halaman User: Notifikasi -->
                <div id="u-page-notifications" class="u-page hidden space-y-6">
                    <div class="flex flex-wrap justify-between items-center gap-3">
                        <div>
                            <h2 class="text-2xl font-black text-slate-800">Notifikasi Anggaran</h2>
                            <p class="text-xs text-slate-400 font-medium">Peringatan pemakaian batas dan laju pengeluaran anggaran bulan berjalan.</p>
                        </div>
                        <button onclick="markAllNotificationsRead()" class="bg-indigo-50 hover:bg-indigo-100 text-indigo-700 px-4 py-2.5 rounded-xl font-bold text-xs uppercase tracking-wider transition-all flex items-center gap-1.5 min-h-[44px]">
                            <i data-lucide="check-check" class="w-4 h-4"></i> Tandai semua dibaca
                        </button>
                    </div>
                    <div id="u-notifications-list" class="space-y-3"></div>
                </div>

                <!-- Halaman User: Settings -->
                <div class="justify-center items-center">
                    <div id="u-page-settings" class="u-page hidden space-y-6">
                        <div class="max-w-md glass-card p-8 rounded-3xl shadow-sm border border-slate-200 mx-auto">
                            <div class="flex items-center gap-3 mb-4">
                                <div class="bg-indigo-50 p-2.5 rounded-2xl text-indigo-600">
                                    <i data-lucide="settings" class="w-6 h-6"></i>
                                </div>
                                <div>
                                    <h3 class="text-xl font-black text-slate-800 leading-none">Pengaturan Akun</h3>
                                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-1">Kelola Sesi & Keamanan</p>
                                </div>
                            </div>
                            <p class="text-xs text-slate-500 font-medium mb-6">Informasi akun pengguna.</p>
                            
                            <form id="form-edit-user-account" class="space-y-4">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Nama Pengguna</label>
                                    <input type="text" id="edit-user-name" value="<?= htmlspecialchars($current_user['name']) ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3 font-semibold outline-none focus:border-indigo-500">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Alamat Email</label>
                                    <input type="email" id="edit-user-email" value="<?= htmlspecialchars($current_user['email']) ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3 font-semibold outline-none focus:border-indigo-500">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Password Baru (Opsional)</label>
                                    <input type="password" id="edit-user-password" placeholder="Kosongkan jika tidak ingin diubah" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3 font-semibold outline-none focus:border-indigo-500">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Peran (Role)</label>
                                    <p class="text-sm font-bold text-indigo-600 uppercase font-extrabold px-5 py-3 bg-slate-50 border border-slate-200 rounded-2xl"><?= htmlspecialchars($current_user['role']) ?></p>
                                </div>
                                <button type="submit" class="w-full bg-indigo-600 text-white font-black py-4 rounded-2xl uppercase tracking-widest shadow-xl mt-4">Simpan Perubahan</button>
                            </form>

                            <div class="mt-8 pt-6 border-t border-slate-100 space-y-3">
                                <button onclick="handleLogout()" class="w-full bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-3.5 px-4 rounded-2xl text-xs uppercase tracking-wider transition-all flex items-center justify-center gap-2">
                                    <i data-lucide="log-out" class="w-4 h-4"></i> Keluar (Logout)
                                </button>
                                <button onclick="handleDeleteAccount()" class="w-full bg-rose-50 hover:bg-rose-100 hover:text-rose-700 text-rose-600 font-bold py-3.5 px-4 rounded-2xl text-xs uppercase tracking-wider transition-all flex items-center justify-center gap-2 border border-rose-200">
                                    <i data-lucide="user-x" class="w-4 h-4"></i> Hapus Akun Permanen
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- VIEW MODE ADMINISTRATOR (ADMIN) -->
            <div id="view-admin" class="hidden space-y-8">
                
                <!-- Admin Dashboard Overview -->
                <div id="a-page-dashboard" class="a-page space-y-6">
                    <h2 class="text-3xl font-black text-slate-800">Admin Dashboard Overview</h2>
                    
                    <!-- HERO / WELCOME CARD -->
                    <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-indigo-600 to-blue-400 p-8 mb-8 text-white">
                        <!-- Dekorasi bulatan blur, mirip efek di gambar 1 -->
                        <div class="absolute -top-10 -right-10 w-56 h-56 bg-white/10 rounded-full"></div>
                        <div class="absolute -bottom-10 -left-10 w-56 h-56 bg-white/10 rounded-full"></div>

                        <div class="relative z-10">
                            <p class="font-semibold text-xl tracking-tight text-white leading-none">Selamat datang kembali,</p>
                            <h1 class="text-3xl font-bold mt-1"><?= htmlspecialchars($current_user['name']) ?> 👋</h1>
                        </div>
                            <br> 
                        <div class="grid grid-cols-1 md:grid-cols-4 gap-6 pt-2">
                            <div class="glass-card p-6 rounded-3xl border-l-4 border-blue-400 shadow-sm">
                                <p class="text-xs font-bold text-slate-400 uppercase mb-1">Total Transaksi Hari Ini</p>
                                <h3 id="a-stat-today-trx" class="text-3xl font-black text-slate-800">0</h3>
                            </div>
                            <div class="glass-card p-6 rounded-3xl border-l-4 border-emerald-500 shadow-sm">
                                <p class="text-xs font-bold text-slate-400 uppercase mb-1">Pengguna Terpantau</p>
                                <h3 id="a-stat-users" class="text-3xl font-black text-slate-800">0</h3>
                            </div>
                            <div class="glass-card p-6 rounded-3xl border-l-4 border-amber-500 shadow-sm">
                                <p class="text-xs font-bold text-slate-400 uppercase mb-1">Volume Uang Sistem</p>
                                <h3 id="a-stat-balance" class="text-2xl font-black text-slate-800">Rp 0</h3>
                            </div>
                            <div class="glass-card p-6 rounded-3xl border-l-4 border-rose-500 shadow-sm">
                                <p class="text-xs font-bold text-slate-400 uppercase mb-1">Rerata Kesehatan Finansial</p>
                                <h3 id="a-stat-health-avg" class="text-3xl font-black text-rose-600">0%</h3>
                            </div>
                        </div>
                    </div>

                    <!-- BARIS GRAFIK & VISUALISASI KESEHATAN FINANSIAL & COMPLIANCE -->
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                        <!-- Rerata Kesehatan Gauge -->
                        <div class="glass-card p-6 rounded-3xl flex flex-col items-center justify-center text-center">
                            <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4">Rata-rata Kesehatan Finansial</h4>
                            <div class="relative w-40 h-40 flex items-center justify-center">
                                <svg class="w-full h-full transform -rotate-90">
                                    <circle cx="80" cy="80" r="70" class="text-slate-100" stroke-width="12" stroke="currentColor" fill="transparent" />
                                    <circle id="admin-health-circle" cx="80" cy="80" r="70" class="text-indigo-600 transition-all duration-500" stroke-width="12" stroke-linecap="round" stroke="currentColor" fill="transparent" stroke-dasharray="439.8" stroke-dashoffset="439.8" />
                                </svg>
                                <div class="absolute flex flex-col items-center justify-center">
                                    <span id="admin-health-percentage" class="text-3xl font-black text-indigo-900">0%</span>
                                    <span class="text-[11px] text-slate-400 font-bold uppercase tracking-wider">Skor Ekosistem</span>
                                </div>
                            </div>
                            <p class="text-xs text-slate-500 font-semibold mt-4">Kombinasi kumulatif kepatuhan anggaran seluruh pengguna aktif.</p>
                        </div>

                        <!-- Kepatuhan Anggaran -->
                        <div class="lg:col-span-2 grid grid-cols-1 md:grid-cols-2 gap-4">
                            <!-- Card Kepatuhan Anggaran -->
                            <div class="glass-card p-6 rounded-3xl flex flex-col justify-between">
                                <div>
                                    <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-2">Rasio Kepatuhan Anggaran</h4>
                                    <p class="text-[10px] text-slate-400 leading-normal mb-4">Persentase pos anggaran yang sukses dikelola di bawah batas limit.</p>
                                    <div class="flex items-baseline gap-2 mb-2">
                                        <span id="admin-compliance-rate" class="text-4xl font-black text-emerald-600">0%</span>
                                        <span class="text-[10px] font-bold text-slate-400">Compliance Rate</span>
                                    </div>
                                    <div class="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                                        <div id="admin-compliance-bar" class="bg-emerald-500 h-full w-0 transition-all duration-500"></div>
                                    </div>
                                </div>
                                <div class="flex items-center justify-between gap-2 mt-2 pt-2 border-t border-slate-100">
                                    <span id="admin-compliance-target-label" class="text-[11px] font-semibold text-slate-400">Target admin: &gt; 80%</span>
                                    <div class="flex items-center gap-1">
                                        <input id="admin-compliance-target-input" type="number" min="1" max="100" value="80" class="w-16 min-h-[44px] text-xs font-bold border border-slate-200 rounded-lg px-2 py-1 text-center" />
                                        <button onclick="setComplianceTarget()" class="min-h-[44px] min-w-[44px] text-[11px] font-black uppercase text-indigo-600 hover:text-indigo-800 px-3 py-1">Atur</button>
                                    </div>
                                </div>
                            </div>
                            <div class="lg:col-span-1 glass-card p-6 rounded-3xl flex flex-col justify-between">
                            <div>
                                <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest mb-4">Komparasi Pengeluaran Kebutuhan & Keinginan</h4>
                                <div class="space-y-4" id="admin-needs-wants-bars"></div>
                            </div>
                            <div class="pt-4 border-t border-slate-100 flex justify-between text-[10px] text-slate-400 font-bold">
                                <span>STATUS: REKOMENDASI TERPANTAU</span>
                                <span>TOTAL: 2 KATEGORI PRIORITAS</span>
                            </div>
                        </div>
                        </div>
                    </div>

                    <!-- BARIS GRAFIK TREN & COMPARISON -->
                    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
                        <div class="lg:col-span-2 glass-card p-6 rounded-3xl shadow-sm">
                            <div class="flex flex-col sm:flex-row justify-between sm:items-center gap-2 mb-4">
                                <div>
                                    <h4 class="text-xs font-black text-slate-400 uppercase tracking-widest">Tren Pengeluaran 7 Hari Terakhir</h4>
                                    <p class="text-xs text-slate-500 font-medium">Grafik mingguan akumulasi nominal pengeluaran ekosistem.</p>
                                </div>
                                <span class="text-[10px] bg-indigo-50 text-indigo-700 px-3 py-1 rounded-full font-bold uppercase tracking-wider">Transaksi Perminggu</span>
                            </div>
                            <div class="w-full">
                                <div id="admin-weekly-chart" class="w-full flex items-center justify-center">
                                    <!-- Dynamic SVG Line Chart goes here -->
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- USER ACTIVITY LOGS (10 TERBARU, lihat halaman "Log Sistem" untuk daftar lengkap + paginasi) -->
                    <div class="glass-card p-6 rounded-3xl shadow-sm space-y-4">
                        <div class="flex justify-between items-center border-b border-slate-200 pb-3">
                            <div>
                                <h3 class="font-extrabold text-slate-800 text-sm flex items-center gap-1.5">
                                    <i data-lucide="shield-alert" class="text-rose-500 w-4.5 h-4.5"></i> Log Audit Aktivitas Sistem
                                </h3>
                                <p class="text-[10px] text-slate-400 font-medium mt-1">
                                    10 aktivitas terbaru di dalam ekosistem SisaJejakUang.
                                </p>
                            </div>
                            <button onclick="showAdminPage('logs')" class="min-h-[44px] text-[11px] bg-indigo-50 hover:bg-indigo-100 text-indigo-700 px-3 py-1.5 rounded-full font-bold uppercase tracking-wider transition-all">Lihat Semua Log</button>
                        </div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs min-w-[520px]">
                                <thead class="bg-slate-50 text-slate-400 font-bold uppercase text-[11px] tracking-wider select-none">
                                    <tr>
                                        <th class="px-4 py-2.5">Waktu Operasional</th>
                                        <th class="px-4 py-2.5">Aktor / ID</th>
                                        <th class="px-4 py-2.5">Deskripsi Aktivitas</th>
                                        <th class="px-4 py-2.5 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody id="admin-activity-tbody" class="divide-y divide-slate-100 font-semibold text-slate-600">
                                    <!-- Dinamis dari javascript -->
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Admin Master Categories Page -->
                <div id="a-page-categories" class="a-page hidden space-y-6">
                    <h2 class="text-2xl font-black text-slate-800">Kelola Kategori Master</h2>
                    <div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
                        <div class="lg:col-span-1 glass-card p-6 rounded-3xl h-fit">
                            <h4 class="font-bold text-slate-800 mb-4">Tambah Kategori Master</h4>
                            <form id="form-admin-category" class="space-y-4">
                                <input type="text" id="admin-cat-name" placeholder="Nama Kategori Master" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 font-bold outline-none text-sm">
                                <button type="submit" class="w-full bg-indigo-600 text-white font-bold py-3 rounded-xl uppercase text-xs tracking-widest shadow-lg">Simpan</button>
                            </form>
                        </div>
                        <div class="lg:col-span-2 glass-card rounded-3xl overflow-hidden shadow-sm">
                            <div class="overflow-x-auto">
                                <table class="w-full text-left text-sm min-w-[460px]">
                                    <thead class="bg-slate-50 text-slate-500 font-bold uppercase text-xs md:text-[14px]">
                                        <tr>
                                            <th class="px-6 py-4">Nama Kategori Master</th>
                                            <th class="px-6 py-4">Waktu Dibuat</th>
                                            <th class="px-6 py-4 text-right">Aksi</th>
                                        </tr>
                                    </thead>
                                    <tbody id="a-categories-list" class="divide-y divide-slate-100"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Admin Users Audit Page (TERINTEGRASI STATUS FINANCIAL KRITIS/SEHAT) -->
                <div id="a-page-users" class="a-page hidden space-y-6">
                    <div class="flex flex-col sm:flex-row justify-between sm:items-end gap-4 mb-4">
                        <div class="flex flex-col">
                            <h2 class="text-2xl font-black text-slate-800">Audit Pengguna</h2>
                            <span class="text-[10px] text-slate-400 font-bold uppercase tracking-wider mt-1">Klik kolom Nama atau Saldo untuk mengurutkan daftar pengguna</span>
                        </div>
                        <div class="relative w-full sm:w-64">
                            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                            <input type="text" id="admin-users-search" oninput="handleAdminUsersSearch(this.value)" placeholder="Cari email pengguna..." class="w-full bg-slate-50 border border-slate-200 rounded-xl pl-9 pr-3 py-2.5 text-xs font-semibold outline-none focus:border-indigo-500 transition-colors">
                        </div>
                    </div>
                    <div class="glass-card rounded-3xl overflow-hidden shadow-sm">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-sm min-w-[640px]">
                                <thead class="bg-slate-50 text-slate-500 font-bold uppercase text-xs md:text-[14px] select-none">
                                    <tr>
                                        <th class="px-6 py-4 cursor-pointer hover:bg-slate-100 transition-colors" onclick="handleUserSort('name')">
                                            Nama &amp; Email Pengguna <span id="sort-user-name" class="text-indigo-600"></span>
                                        </th>
                                        <th class="px-6 py-4 text-center">Peran</th>
                                        <th class="px-6 py-4 text-center">Status Kesehatan Finansial</th>
                                        <th class="px-6 py-4 text-center">Skor</th>
                                        <th class="px-6 py-4 text-right cursor-pointer hover:bg-slate-100 transition-colors" onclick="handleUserSort('balance')">
                                            Total Saldo (DB) <span id="sort-user-balance" class="text-indigo-600">▼</span>
                                        </th>
                                        <th class="px-6 py-4 text-right">
                                            Aksi
                                        </th>
                                    </tr>
                                </thead>
                                <tbody id="a-users-list" class="divide-y divide-slate-100"></tbody>
                            </table>
                        </div>
                        <div class="flex flex-col sm:flex-row justify-between items-center gap-3 px-6 py-4 border-t border-slate-100">
                            <span id="admin-users-page-info" class="text-[11px] font-bold text-slate-400"></span>
                            <div class="flex gap-2">
                                <button id="admin-users-prev" onclick="changeAdminUsersPage(-1)" class="min-h-[44px] px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 transition-all disabled:opacity-40 disabled:cursor-not-allowed">« Sebelumnya</button>
                                <button id="admin-users-next" onclick="changeAdminUsersPage(1)" class="min-h-[44px] px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 transition-all disabled:opacity-40 disabled:cursor-not-allowed">Selanjutnya »</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Admin Log Sistem Page (FULL, dengan paginasi, tanpa search) -->
                <div id="a-page-logs" class="a-page hidden space-y-6">
                    <div class="flex flex-col mb-4">
                        <h2 class="text-2xl font-black text-slate-800">Log Sistem</h2>
                        <span class="text-[11px] text-slate-400 font-bold uppercase tracking-wider mt-1">Rekam aktivitas operasional lengkap pengguna di dalam ekosistem SisaJejakUang.</span>
                    </div>
                    <div class="glass-card rounded-3xl overflow-hidden shadow-sm">
                        <div class="overflow-x-auto">
                            <table class="w-full text-left text-xs min-w-[520px]">
                                <thead class="bg-slate-50 text-slate-400 font-bold uppercase text-[11px] tracking-wider select-none">
                                    <tr>
                                        <th class="px-4 py-2.5">Waktu Operasional</th>
                                        <th class="px-4 py-2.5">Aktor / ID</th>
                                        <th class="px-4 py-2.5">Deskripsi Aktivitas</th>
                                        <th class="px-4 py-2.5 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody id="admin-logs-full-tbody" class="divide-y divide-slate-100 font-semibold text-slate-600">
                                    <!-- Dinamis dari javascript -->
                                </tbody>
                            </table>
                        </div>
                        <div class="flex flex-col sm:flex-row justify-between items-center gap-3 px-6 py-4 border-t border-slate-100">
                            <span id="admin-logs-page-info" class="text-[11px] font-bold text-slate-400"></span>
                            <div class="flex gap-2">
                                <button id="admin-logs-prev" onclick="changeAdminLogsPage(-1)" class="min-h-[44px] px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 transition-all disabled:opacity-40 disabled:cursor-not-allowed">« Sebelumnya</button>
                                <button id="admin-logs-next" onclick="changeAdminLogsPage(1)" class="min-h-[44px] px-3 py-1.5 rounded-lg text-xs font-bold bg-slate-100 hover:bg-slate-200 text-slate-700 transition-all disabled:opacity-40 disabled:cursor-not-allowed">Selanjutnya »</button>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Admin Chat Pengguna Page -->
                <div id="a-page-chats" class="a-page hidden space-y-6">
                    <header>
                        <h2 class="text-2xl md:text-3xl font-black text-slate-800">Chat Pengguna</h2>
                        <p class="text-xs md:text-sm text-slate-500">Balas pesan pengguna secara langsung. Pesan tersimpan di database.</p>
                    </header>
                    <div class="glass-card rounded-3xl overflow-hidden shadow-sm grid grid-cols-1 lg:grid-cols-[minmax(16rem,0.8fr)_minmax(0,1.7fr)] min-h-[28rem] lg:min-h-[32rem]">
                        <aside class="border-b lg:border-b-0 lg:border-r border-slate-200">
                            <div class="p-5 border-b border-slate-100">
                                <h3 class="font-black text-slate-800">Pengguna</h3>
                            </div>
                            <div id="admin-chat-conversations" class="max-h-[16rem] lg:max-h-[32rem] overflow-y-auto chat-scroll divide-y divide-slate-100">
                                <p class="p-5 text-sm text-slate-400">Memuat daftar pengguna...</p>
                            </div>
                        </aside>
                        <section class="min-w-0 flex flex-col">
                            <div id="admin-chat-heading" class="px-5 py-4 border-b border-slate-100 font-black text-slate-700 text-sm md:text-base">Pilih pengguna untuk membuka percakapan</div>
                            <div id="admin-chat-messages" class="flex-1 min-h-0 h-[20rem] md:h-[24rem] overflow-y-auto chat-scroll p-4 md:p-5 space-y-3 bg-slate-50/70" aria-live="polite">
                                <p class="text-sm text-slate-400 text-center mt-20">Percakapan akan tampil di sini.</p>
                            </div>
                            <form id="admin-chat-form" class="p-4 border-t border-slate-100 flex gap-3">
                                <textarea id="admin-chat-input" rows="2" maxlength="2000" placeholder="Tulis balasan..." disabled required class="flex-1 min-w-0 resize-none rounded-2xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-indigo-500 disabled:bg-slate-100"></textarea>
                                <button type="submit" disabled class="admin-chat-send self-end min-h-[44px] bg-indigo-600 hover:bg-indigo-700 disabled:opacity-40 text-white font-bold rounded-xl px-5 py-3">Kirim</button>
                            </form>
                        </section>
                    </div>
                </div>


                <!-- Admin Guide Page (PANDUAN ADMIN DIUPDATE) -->
                <div id="a-page-guide" class="a-page hidden space-y-8">
                    <header>
                        <h2 class="text-3xl font-black text-slate-800">Panduan Penggunaan Administrator</h2>
                        <p class="text-slate-500 font-medium italic">Instruksi operasional manajemen ekosistem dan kepatuhan finansial SisaJejakUang.</p>
                    </header>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                        <div class="glass-card p-6 rounded-3xl border-l-4 border-indigo-600 space-y-3">
                            <h4 class="font-bold flex items-center gap-2"><i data-lucide="pie-chart" class="w-5 h-5 text-indigo-600"></i> Kesehatan Finansial &amp; Kepatuhan Anggaran</h4>
                            <p class="text-xs text-slate-500 leading-relaxed">
                                <b>Skor Kesehatan Finansial</b> (0–100) direset menjadi 100 tiap awal bulan tanpa pelicinan dan dihitung dari tiga indikator berbobot: <b>Ketahanan Saldo &amp; Dana Sisa</b> (35%: kepatuhan jatah harian dana bebas di luar anggaran, otomatis tingkat <b>Tersier</b>), <b>Kepatuhan Jatah Harian Anggaran</b> (40%: pembulatan ke atas jatah hari terpakai dan hari pinjam masa depan dengan penalti seragam <code>-5</code>/hari; anggaran tanpa tingkat otomatis memakai <b>Tersier</b>), serta <b>Komposisi Prioritas Pengeluaran</b> (25%: penalti kustom 3 tingkat tetap <b>Primer</b> bawaan <code>-1</code>, <b>Sekunder</b> <code>-3</code>, <b>Tersier</b> <code>-5</code> poin/hari). Tersedia guardrail saldo habis (&le; 39), label keyakinan data (Rendah/Sedang/Tinggi), dan snapshot beku bulanan di <code>tb_skor_bulanan</code>. <b>Rasio Kepatuhan Anggaran</b> mengukur persentase pos anggaran bulan berjalan dengan pemakaian &le; limit efektif (termasuk rollover maks. 50% limit dasar).
                            </p>
                        </div>
                        <div class="glass-card p-6 rounded-3xl border-l-4 border-sky-600 space-y-3">
                            <h4 class="font-bold flex items-center gap-2"><i data-lucide="users" class="w-5 h-5 text-sky-600"></i> Audit Pengguna, Chat &amp; Pengangkatan Admin</h4>
                            <p class="text-xs text-slate-500 leading-relaxed">
                                Tabel <b>Audit Pengguna</b> menampilkan lencana peran (<b>Super Admin</b>, <b>Admin</b>, <b>User</b>) dan status kesehatan finansial berbasis skor. Klik <b>Lihat Detail</b> untuk membuka ringkasan agregat tanpa transaksi individual, dan gunakan menu <b>Chat Pengguna</b> untuk membalas pesan pengguna secara langsung (diperbarui tiap 5 detik). Khusus <b>Super Admin</b>, tombol <b>Jadikan Admin</b> tersedia pada baris pengguna biasa (<code>user</code>) untuk mengangkat menjadi admin dan tercatat otomatis di log sistem.
                            </p>
                        </div>
                        <div class="glass-card p-6 rounded-3xl border-l-4 border-amber-600 space-y-3">
                            <h4 class="font-bold flex items-center gap-2"><i data-lucide="scroll-text" class="w-5 h-5 text-amber-600"></i> Log Aktivitas Sistem (Activity Log)</h4>
                            <p class="text-xs text-slate-500 leading-relaxed">
                                Tabel <b>Log Audit Aktivitas</b> mencatat langsung dari tabel <code>tb_system_logs</code> di database — mencakup login/registrasi, edit buku tabungan, perubahan transaksi/anggaran/kategori/tingkat, pengangkatan admin, hingga akses ringkasan finansial pengguna.
                            </p>
                        </div>
                        <div class="glass-card p-6 rounded-3xl border-l-4 border-rose-600 space-y-3">
                            <h4 class="font-bold flex items-center gap-2"><i data-lucide="database" class="w-5 h-5 text-rose-600"></i> Ekspor Database Asli (Live Dump)</h4>
                            <p class="text-xs text-slate-500 leading-relaxed">
                                Tombol <b>Ekspor SQL</b> menghasilkan file <code>.sql</code> langsung dari seluruh tabel aktif saat ini (termasuk <code>tb_tingkat_anggaran</code>, <code>tb_periode_anggaran</code>, <code>tb_notifikasi</code>, <code>tb_skor_bulanan</code>, <code>tb_chat_messages</code>, dan kolom <code>is_super_admin</code>), siap diimpor ke MySQL/MariaDB.
                            </p>
                        </div>
                    </div>
                </div>

                <!-- Halaman Admin: Settings -->
                <div class="justify-center items-center">
                    <div id="a-page-settings" class="a-page hidden space-y-6">
                        <div class="max-w-md glass-card p-8 rounded-3xl shadow-sm border border-slate-200 mx-auto">
                            <div class="flex items-center gap-3 mb-4">
                                <div class="bg-indigo-50 p-2.5 rounded-2xl text-indigo-600">
                                    <i data-lucide="settings" class="w-6 h-6"></i>
                                </div>
                                <div>
                                    <h3 class="text-xl font-black text-slate-800 leading-none">Pengaturan Admin</h3>
                                    <p class="text-[10px] text-slate-400 font-bold uppercase tracking-widest mt-1">Kelola Sesi & Keamanan</p>
                                </div>
                            </div>
                            <p class="text-xs text-slate-500 font-medium mb-6">Informasi akun administrator saat ini dan opsi penghapusan akun permanen.</p>
                            
                            <form id="form-edit-admin-account" class="space-y-4">
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Nama Administrator</label>
                                    <input type="text" id="edit-admin-name" value="<?= htmlspecialchars($current_user['name']) ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3 font-semibold outline-none focus:border-indigo-500">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Alamat Email</label>
                                    <input type="email" id="edit-admin-email" value="<?= htmlspecialchars($current_user['email']) ?>" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3 font-semibold outline-none focus:border-indigo-500">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Password Baru (Opsional)</label>
                                    <input type="password" id="edit-admin-password" placeholder="Kosongkan jika tidak ingin diubah" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3 font-semibold outline-none focus:border-indigo-500">
                                </div>
                                <div>
                                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-widest mb-1">Peran (Role)</label>
                                    <p class="text-sm font-bold text-indigo-600 uppercase font-extrabold px-5 py-3 bg-slate-50 border border-slate-200 rounded-2xl"><?= htmlspecialchars($current_user['role']) ?></p>
                                </div>
                                <button type="submit" class="w-full bg-indigo-600 text-white font-black py-4 rounded-2xl uppercase tracking-widest shadow-xl mt-4">Simpan Perubahan</button>
                            </form>

                            <div class="mt-8 pt-6 border-t border-slate-100 space-y-3">
                                <button onclick="showAdminPage('guide')" class="md:hidden w-full min-h-[44px] bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold py-3.5 px-4 rounded-2xl text-xs uppercase tracking-wider transition-all flex items-center justify-center gap-2 border border-indigo-100">
                                    <i data-lucide="book-open" class="w-4 h-4"></i> Buka Panduan Admin
                                </button>
                                <button onclick="handleLogout()" class="w-full min-h-[44px] bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold py-3.5 px-4 rounded-2xl text-xs uppercase tracking-wider transition-all flex items-center justify-center gap-2">
                                    <i data-lucide="log-out" class="w-4 h-4"></i> Keluar (Logout)
                                </button>
                                <button onclick="handleDeleteAccount()" class="w-full min-h-[44px] bg-rose-50 hover:bg-rose-100 hover:text-rose-700 text-rose-600 font-bold py-3.5 px-4 rounded-2xl text-xs uppercase tracking-wider transition-all flex items-center justify-center gap-2 border border-rose-200">
                                    <i data-lucide="user-x" class="w-4 h-4"></i> Hapus Akun Permanen
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            </div>
        </main>
    </div>

    <!-- BOTTOM NAVIGATION MOBILE (< 768px) -->
    <nav id="mobile-bottom-nav" class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-white border-t border-slate-200 grid grid-cols-5">
        <!-- Diisi dinamis lewat JS -->
    </nav>

    <!-- FAB CATAT PENGELUARAN MOBILE (< 768px, hanya mode User) -->
    <button id="mobile-fab-trx" onclick="openNewTransactionModal()" class="md:hidden fixed bottom-20 right-4 z-40 w-14 h-14 min-h-[44px] rounded-full bg-indigo-600 hover:bg-indigo-700 text-white shadow-xl flex items-center justify-center active:scale-95 transition-transform" title="Catat Pengeluaran Cepat" aria-label="Catat Pengeluaran Cepat">
        <i data-lucide="plus" class="w-6 h-6"></i>
    </button>

    <?php if ($current_user['role'] === 'user'): ?>
    <!-- WIDGET CHAT PENGGUNA DENGAN ADMIN (Kanan Bawah Desktop & Mobile di atas FAB) -->
    <div id="user-chat-widget" class="fixed bottom-36 right-4 md:bottom-6 md:right-6 z-[45] flex flex-col items-end">
        <section id="user-chat-panel" class="hidden mb-3 w-[min(24rem,calc(100vw-2rem))] max-h-[min(30rem,calc(100vh-15rem))] md:h-[min(34rem,calc(100vh-7rem))] md:max-h-none bg-white rounded-3xl shadow-2xl border border-slate-200 overflow-hidden flex-col">
            <header class="bg-blue-600 text-white px-5 py-4 flex items-center justify-between flex-shrink-0">
                <div>
                    <h2 class="font-black">Chat dengan Admin</h2>
                    <p class="text-xs text-blue-100">Kami siap membantu Anda</p>
                </div>
                <button type="button" onclick="toggleUserChat(false)" aria-label="Tutup chat" class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-full hover:bg-blue-700 text-xl leading-none">&times;</button>
            </header>
            <div id="user-chat-messages" class="flex-1 min-h-0 overflow-y-auto chat-scroll p-4 space-y-3 bg-slate-50" aria-live="polite">
                <p class="text-sm text-slate-400 text-center mt-20">Memuat percakapan...</p>
            </div>
            <form id="user-chat-form" class="p-3 border-t border-slate-100 flex items-end gap-2 flex-shrink-0">
                <textarea id="user-chat-input" rows="2" maxlength="2000" placeholder="Tulis pesan..." required class="flex-1 min-w-0 resize-none rounded-2xl border border-slate-200 px-4 py-3 text-sm outline-none focus:border-blue-500"></textarea>
                <button type="submit" class="min-h-[44px] bg-blue-600 hover:bg-blue-700 text-white font-bold rounded-xl px-4 py-3">Kirim</button>
            </form>
        </section>
        <button type="button" id="user-chat-toggle-btn" onclick="toggleUserChat()" aria-label="Buka chat dengan Admin" class="relative w-14 h-14 min-w-[56px] min-h-[56px] rounded-full bg-blue-600 hover:bg-blue-700 text-white shadow-xl flex items-center justify-center transition-transform hover:scale-105">
            <i data-lucide="message-circle" class="w-6 h-6"></i>
            <span id="user-chat-badge" class="hidden absolute -top-1 -right-1 min-w-[20px] h-5 px-1 rounded-full bg-rose-500 text-white text-[10px] font-black items-center justify-center"></span>
        </button>
    </div>
    <?php endif; ?>

    <!-- MODAL USER: BUAT / EDIT BUKU TABUNGAN (v2 B1) -->
    <div id="modal-account" class="fixed inset-0 z-[60] hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div class="bg-white rounded-[2rem] w-full max-w-lg max-h-[90vh] overflow-y-auto shadow-2xl p-4 md:p-8 space-y-6">
            <div class="flex justify-between items-center">
                <h3 id="modal-account-title" class="text-xl md:text-2xl font-black text-slate-800">Buku Tabungan Baru</h3>
                <button onclick="closeModal('modal-account')" class="p-2 text-slate-400 hover:text-slate-600 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>
            <form id="form-account" class="space-y-4">
                <input type="hidden" id="acc-edit-id">
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase mb-1">Nama Buku Tabungan</label>
                    <input type="text" id="acc-name" placeholder="Contoh: Dompet Utama, Gopay, Bank BNI" required class="w-full min-h-[44px] bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3 font-semibold outline-none focus:border-indigo-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase mb-1">Saldo Awal (Rp)</label>
                    <input type="text" inputmode="numeric" id="acc-balance" placeholder="Masukkan nominal saldo awal" oninput="updateAccountBalancePreview()" required class="w-full min-h-[44px] bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3 font-bold outline-none focus:border-indigo-500">
                    <p id="acc-balance-preview" class="hidden text-xs font-bold text-indigo-600 mt-1.5"></p>
                </div>
                <button type="submit" id="acc-submit-btn" class="w-full min-h-[44px] bg-indigo-600 text-white font-black py-4 rounded-2xl uppercase tracking-widest shadow-xl">Simpan Akun</button>
            </form>
        </div>
    </div>

    <!-- MODAL USER: TAMBAH ANGGARAN SPESIFIK -->
    <div id="modal-add-budget" class="fixed inset-0 z-[60] hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div class="bg-white rounded-[2rem] w-full max-w-lg max-h-[90vh] overflow-y-auto shadow-2xl p-6 md:p-8 space-y-6">
            <div class="flex justify-between items-center">
                <h3 class="text-2xl font-black text-slate-800">Tambah Anggaran Baru</h3>
                <button onclick="closeModal('modal-add-budget')" class="p-2 text-slate-400 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>
            <form id="form-add-budget" class="space-y-4">
                <input type="hidden" id="add-budget-account-id">
                <input type="hidden" id="add-budget-id">
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase mb-1">Nama Anggaran</label>
                    <input type="text" id="add-budget-name" placeholder="Contoh: Anggaran Makan, Anggaran Main" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3 font-semibold outline-none focus:border-indigo-500">
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase mb-1">Tingkat Anggaran</label>
                    <select id="add-budget-tingkat" class="w-full min-h-[44px] bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3 font-bold outline-none focus:border-indigo-500"></select>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-400 uppercase mb-1">Batas Limit Dasar Bulanan (Rp)</label>
                    <input type="text" inputmode="numeric" id="add-budget-limit" placeholder="Masukkan nominal batas anggaran" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3 font-bold outline-none focus:border-indigo-500">
                </div>
                <button type="submit" class="w-full bg-indigo-600 text-white font-black py-4 rounded-2xl uppercase tracking-widest shadow-xl min-h-[44px]">Tambahkan Anggaran</button>
            </form>
        </div>
    </div>

    <!-- MODAL USER: KELOLA TINGKAT ANGGARAN (3 TINGKAT TETAP + PENALTI KUSTOM) -->
    <div id="modal-manage-tiers" class="fixed inset-0 z-[60] hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div class="bg-white rounded-[2rem] w-full max-w-2xl max-h-[90vh] overflow-y-auto shadow-2xl p-6 md:p-8 space-y-6">
            <div class="flex justify-between items-center border-b border-slate-100 pb-4">
                <div>
                    <h3 class="text-xl font-black text-slate-800">Kelola Penalti Tingkat Anggaran</h3>
                    <p class="text-xs text-slate-400 font-medium">Sistem menggunakan 3 tingkat tetap (Primer, Sekunder, Tersier). Anda dapat menyesuaikan skor penalti per hari pinjam (bawaan: -1, -3, -5).</p>
                </div>
                <button onclick="closeModal('modal-manage-tiers')" class="p-2 text-slate-400 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>

            <form id="form-tier" class="hidden grid grid-cols-1 md:grid-cols-3 gap-3 bg-slate-50 p-4 rounded-2xl border border-slate-200 items-end">
                <input type="hidden" id="tier-edit-id">
                <div class="md:col-span-2">
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Tingkat Prioritas</label>
                    <input type="text" id="tier-name" disabled class="w-full bg-slate-100 border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-bold text-slate-700 outline-none">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-500 uppercase mb-1">Besaran Penalti / Hari</label>
                    <input type="number" id="tier-penalti" min="0" max="100" step="0.5" placeholder="5" required class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-bold outline-none focus:border-indigo-500">
                </div>
                <div class="md:col-span-3 flex flex-wrap items-center justify-between gap-2 pt-1">
                    <p class="text-[11px] text-slate-400 font-medium">Isi angka positif (mis. 5 berarti -5 poin per hari pinjam).</p>
                    <div class="flex gap-2">
                        <button type="button" id="tier-cancel-btn" onclick="resetTierForm()" class="px-4 py-2 rounded-xl text-xs font-bold bg-slate-200 text-slate-700 min-h-[44px]">Batal</button>
                        <button type="submit" id="tier-submit-btn" class="px-5 py-2 rounded-xl text-xs font-black bg-indigo-600 hover:bg-indigo-700 text-white uppercase tracking-wider min-h-[44px]">Simpan Penalti</button>
                    </div>
                </div>
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 text-slate-400 font-bold uppercase text-[11px]">
                        <tr>
                            <th class="px-4 py-3">Urutan</th>
                            <th class="px-4 py-3">Nama Tingkat</th>
                            <th class="px-4 py-3">Penalti / Hari Pinjam</th>
                            <th class="px-4 py-3 text-center">Dipakai</th>
                            <th class="px-4 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody id="u-tiers-tbody" class="divide-y divide-slate-100"></tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL USER: CATAT TRANSAKSI (Cepat untuk layar sentuh) -->
    <div id="modal-transaction" class="fixed inset-0 z-[60] hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div class="bg-white rounded-[2rem] w-full max-w-lg max-h-[90vh] overflow-y-auto shadow-2xl p-6 md:p-8 space-y-5">
            <div class="flex justify-between items-center">
                <h3 class="text-2xl font-black text-slate-800">Catat Pengeluaran</h3>
                <button onclick="closeModal('modal-transaction')" class="p-2 text-slate-400 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>
            <form id="form-transaction" class="space-y-4">
                <div>
                    <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Nominal (Rp)</label>
                    <input type="text" inputmode="numeric" id="trx-amount" placeholder="0" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-4 text-lg font-black outline-none focus:border-rose-500">
                </div>

                <div>
                    <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Keterangan Pengeluaran</label>
                    <input type="text" id="trx-note" placeholder="Keterangan Pengeluaran" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-5 py-3.5 font-bold outline-none focus:border-rose-500">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Buku Tabungan</label>
                        <select id="trx-account" onchange="handleTrxDateOrAccountChange()" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3.5 font-bold outline-none"></select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Target Anggaran</label>
                        <select id="trx-budget" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3.5 font-bold outline-none"></select>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Kategori</label>
                        <select id="trx-category" class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3.5 font-bold outline-none"></select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Tanggal Transaksi</label>
                        <input type="date" id="trx-date" onchange="handleTrxDateOrAccountChange()" required class="w-full bg-slate-50 border border-slate-200 rounded-2xl px-4 py-3.5 font-bold outline-none focus:border-rose-500">
                    </div>
                </div>

                <p id="trx-past-month-note" class="hidden text-xs font-semibold text-amber-700 bg-amber-50 border border-amber-200 rounded-2xl px-4 py-2.5">Perubahan pada bulan yang sudah lewat tidak mengubah skor dan limit bulan tersebut.</p>

                <div>
                    <label class="block text-[11px] font-black text-slate-400 uppercase mb-1.5">Prioritas Pengeluaran</label>
                    <input type="hidden" id="trx-importance" value="Kebutuhan">
                    <div class="grid grid-cols-2 gap-2.5">
                        <button type="button" id="btn-imp-kebutuhan" onclick="setTrxImportance('Kebutuhan')" class="min-h-[44px] py-3 rounded-2xl border text-xs font-black transition-colors bg-emerald-600 text-white border-emerald-600 shadow-sm">
                            Kebutuhan
                        </button>
                        <button type="button" id="btn-imp-keinginan" onclick="setTrxImportance('Keinginan')" class="min-h-[44px] py-3 rounded-2xl border text-xs font-black transition-colors bg-white text-slate-600 border-slate-200 hover:bg-slate-50">
                            Keinginan
                        </button>
                    </div>
                </div>

                <details id="trx-extra-details" class="bg-slate-50 border border-slate-200 rounded-2xl p-4">
                    <summary class="cursor-pointer text-xs font-black text-slate-600 uppercase tracking-wider select-none">Bukti Struk Belanja (Opsional)</summary>
                    <div class="space-y-4 mt-4">
                        <div>
                            <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Unggah Foto Struk</label>
                            <input type="file" id="trx-receipt" accept="image/*" class="w-full bg-white border border-slate-200 rounded-2xl px-4 py-3 font-semibold text-xs outline-none focus:border-rose-500">
                            <p id="trx-receipt-size-info" class="hidden mt-1.5 text-[11px] font-bold text-indigo-600"></p>
                            <div id="trx-receipt-preview-container" class="hidden mt-2 p-2 bg-white border border-slate-200 rounded-2xl flex items-center justify-between gap-3">
                                <div class="flex items-center gap-3 min-w-0">
                                    <img id="trx-receipt-preview-img" src="" alt="Preview Struk" class="w-16 h-16 object-contain rounded-lg border flex-shrink-0">
                                    <span class="text-[11px] text-slate-500 font-semibold truncate">Pratinjau bukti struk tersimpan</span>
                                </div>
                                <button type="button" onclick="removeSelectedReceipt()" class="text-xs text-rose-500 font-bold hover:underline min-h-[44px] px-2 flex-shrink-0">Hapus Foto</button>
                            </div>
                        </div>
                    </div>
                </details>

                <button type="submit" class="w-full bg-rose-500 hover:bg-rose-600 text-white font-black py-4 rounded-2xl uppercase shadow-xl min-h-[44px]">Simpan</button>
            </form>
        </div>
    </div>

    <!-- MODAL / BOTTOM SHEET: POPUP HARIAN KALENDER (v2 §9 & S1) -->
    <div id="modal-calendar-day" class="fixed inset-0 z-[60] hidden flex items-end md:items-center justify-center p-0 md:p-4 bg-slate-900/60 backdrop-blur-sm">
        <div class="bg-white rounded-t-[2rem] md:rounded-[2rem] w-full max-w-lg max-h-[70vh] md:max-h-[85vh] overflow-y-auto shadow-2xl p-5 md:p-7 space-y-4">
            <div class="flex justify-between items-start gap-2 border-b border-slate-100 pb-3">
                <div>
                    <p class="text-[11px] font-black text-indigo-600 uppercase tracking-wider">Rincian Harian</p>
                    <h3 id="cal-day-title" class="text-lg md:text-xl font-black text-slate-800">-</h3>
                    <p id="cal-day-total" class="text-xs font-bold text-rose-600 mt-0.5">Total: Rp 0</p>
                </div>
                <button onclick="closeModal('modal-calendar-day')" class="p-2 text-slate-400 hover:text-slate-600 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>
            <p id="cal-day-past-note" class="hidden text-xs font-semibold text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2">Perubahan pada bulan yang sudah lewat tidak mengubah skor dan limit bulan tersebut.</p>
            <div id="cal-day-list" class="space-y-3"></div>
            <button type="button" id="cal-day-add-btn" class="w-full min-h-[44px] bg-indigo-600 hover:bg-indigo-700 text-white font-black py-3 rounded-2xl uppercase text-xs tracking-wider shadow-lg flex items-center justify-center gap-2">
                <i data-lucide="plus" class="w-4 h-4"></i> Tambah Pengeluaran Tanggal Ini
            </button>
        </div>
    </div>

    <!-- MODAL USER: SNAPSHOT SKOR BULAN LAMPAU (v2 §9.2) -->
    <div id="modal-snapshot-summary" class="fixed inset-0 z-[60] hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm">
        <div class="bg-white rounded-[2rem] w-full max-w-lg max-h-[90vh] overflow-y-auto shadow-2xl p-5 md:p-7 space-y-4">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <div>
                    <p class="text-[11px] font-black text-indigo-600 uppercase tracking-wider">Snapshot Skor Bulanan</p>
                    <h3 id="snap-modal-title" class="text-lg font-black text-slate-800">-</h3>
                </div>
                <button onclick="closeModal('modal-snapshot-summary')" class="p-2 text-slate-400 hover:text-slate-600 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>
            <div id="snap-modal-body" class="space-y-3 text-xs"></div>
        </div>
    </div>

    <!-- MODAL USER: LIHAT BUKU STRUK -->
    <div id="modal-view-receipt" class="fixed inset-0 z-[60] hidden flex items-center justify-center p-4 bg-slate-900/70 backdrop-blur-sm">
        <div class="bg-white rounded-[2rem] w-full max-w-md max-h-[90vh] overflow-y-auto shadow-2xl p-4 md:p-6 space-y-4">
            <div class="flex justify-between items-center border-b border-slate-100 pb-3">
                <h3 class="text-xl font-black text-slate-800 flex items-center gap-2">
                    <i data-lucide="receipt" class="text-indigo-600"></i> Bukti Struk Belanja
                </h3>
                <button onclick="closeModal('modal-view-receipt')" class="p-2 text-slate-400 hover:text-slate-600 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>
            <div class="flex justify-center bg-slate-50 p-4 rounded-2xl border border-slate-200 overflow-hidden min-h-[300px] items-center">
                <img id="receipt-viewer-img" src="" alt="Bukti Struk" class="max-w-full max-h-[450px] object-contain rounded-lg shadow-sm">
            </div>
            <button onclick="closeModal('modal-view-receipt')" class="w-full bg-slate-800 text-white font-black py-3 rounded-xl uppercase text-xs tracking-wider hover:bg-slate-950 transition-colors min-h-[44px]">Tutup Jendela</button>
        </div>
    </div>

    <!-- MODAL USER: TAMBAH PEMASUKAN BATCH 2 KOLOM -->
    <div id="modal-income-batch" class="fixed inset-0 z-[60] hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm overflow-y-auto">
        <div class="bg-white rounded-[2rem] w-full max-w-2xl max-h-[90vh] overflow-y-auto shadow-2xl p-6 md:p-8 space-y-5">
            <div class="flex justify-between items-center border-b border-slate-100 pb-4">
                <div>
                    <h3 class="text-xl font-black text-slate-800">Tambah Pemasukan Buku Tabungan</h3>
                    <p class="text-xs text-slate-400 font-medium">Isi nominal pemasukan per buku tabungan sekaligus (kosong / 0 otomatis dilewati).</p>
                </div>
                <button type="button" onclick="closeModal('modal-income-batch')" class="p-2 text-slate-400 hover:text-slate-600 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>
            <form id="form-income-batch" class="space-y-4">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Mode Pemasukan</label>
                        <select id="inc-mode" onchange="handleIncomeModeChange()" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-3 text-xs font-bold outline-none focus:border-emerald-500">
                            <option value="manual">Manual</option>
                            <option value="otomatis">Otomatis</option>
                        </select>
                    </div>
                    <div id="inc-schedule-wrap" class="hidden">
                        <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Jadwal Otomatis</label>
                        <select id="inc-schedule" class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-3 text-xs font-bold outline-none focus:border-emerald-500">
                            <option value="sekali">Sekali Saja</option>
                            <option value="bulanan">Berulang Setiap Bulan</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Tanggal Pemasukan</label>
                        <input type="date" id="inc-date" required class="w-full bg-slate-50 border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-bold outline-none focus:border-emerald-500">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Keterangan (Opsional)</label>
                    <input type="text" id="inc-note" placeholder="Contoh: Gaji bulanan, Bonus proyek, Setoran awal..." class="w-full bg-slate-50 border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold outline-none focus:border-emerald-500">
                </div>
                <div class="border border-slate-200 rounded-2xl overflow-hidden">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 text-slate-400 font-bold uppercase text-[11px]">
                            <tr>
                                <th class="px-4 py-3">Buku Tabungan</th>
                                <th class="px-4 py-3 text-right">Nominal Pemasukan (Rp)</th>
                            </tr>
                        </thead>
                        <tbody id="inc-books-tbody" class="divide-y divide-slate-100"></tbody>
                    </table>
                </div>
                <div class="flex flex-col sm:flex-row gap-3 pt-2">
                    <button type="button" onclick="closeModal('modal-income-batch')" class="flex-1 min-h-[44px] bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-3 rounded-2xl uppercase text-xs tracking-wider">Batal</button>
                    <button type="submit" id="inc-submit-btn" class="flex-1 min-h-[44px] bg-emerald-600 hover:bg-emerald-700 text-white font-black py-3 rounded-2xl uppercase text-xs tracking-wider shadow-lg shadow-emerald-100">Simpan Pemasukan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL USER: PRATINJAU & EKSPOR EXCEL / CSV BUKU BESAR -->
    <div id="modal-ledger-export" class="fixed inset-0 z-[60] hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm overflow-y-auto">
        <div class="bg-white rounded-[2rem] w-full max-w-4xl max-h-[90vh] overflow-y-auto shadow-2xl p-5 md:p-8 space-y-5">
            <div class="flex flex-wrap justify-between items-center gap-3 border-b border-slate-100 pb-4">
                <div>
                    <h3 class="text-xl font-black text-slate-800">Ekspor Laporan Buku Besar (Excel &amp; CSV)</h3>
                    <p id="exp-period-label" class="text-xs text-slate-400 font-medium">Memuat rentang periode...</p>
                </div>
                <button type="button" onclick="closeModal('modal-ledger-export')" class="p-2 text-slate-400 hover:text-slate-600 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>
            <div class="flex flex-wrap items-end gap-3 bg-slate-50 p-3.5 rounded-2xl border border-slate-200">
                <div class="flex-1 min-w-[200px]">
                    <label class="block text-[11px] font-black text-slate-400 uppercase mb-1">Filter Buku Tabungan</label>
                    <select id="exp-book-select" onchange="refreshLedgerExportPreview()" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-bold outline-none focus:border-emerald-500">
                        <option value="">Semua Buku Tabungan (Terpecah per Buku)</option>
                    </select>
                </div>
                <button type="button" onclick="downloadLedgerExport('xlsx')" class="min-h-[44px] bg-emerald-600 hover:bg-emerald-700 text-white px-4 py-2.5 rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-2 shadow-md shadow-emerald-100">
                    <i data-lucide="file-spreadsheet" class="w-4 h-4"></i> Unduh Excel (.xlsx)
                </button>
                <button type="button" onclick="downloadLedgerExport('csv')" class="min-h-[44px] bg-slate-800 hover:bg-slate-950 text-white px-4 py-2.5 rounded-xl text-xs font-black uppercase tracking-wider flex items-center gap-2">
                    <i data-lucide="file-text" class="w-4 h-4"></i> Unduh CSV (.csv)
                </button>
            </div>
            <div id="exp-preview-body" class="space-y-4 text-xs">
                <p class="text-slate-400 italic py-6 text-center">Memuat pratinjau laporan...</p>
            </div>
        </div>
    </div>

    <!-- MODAL USER: YOUR MONEY TRAIL (REKAPAN SKOR BULANAN TAHUNAN) -->
    <div id="modal-money-trail" class="fixed inset-0 z-[60] hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm overflow-y-auto">
        <div class="bg-white rounded-[2rem] w-full max-w-3xl max-h-[90vh] overflow-y-auto shadow-2xl p-5 md:p-8 space-y-5">
            <div class="flex flex-wrap justify-between items-center gap-3 border-b border-slate-100 pb-4">
                <div class="flex items-center gap-3">
                    <h3 class="text-xl font-black text-slate-800">Your Money Trail</h3>
                    <select id="mt-year-select" onchange="loadMoneyTrailYear(this.value)" class="bg-indigo-50 text-indigo-700 border border-indigo-200 rounded-xl px-3 py-1.5 text-xs font-black outline-none"></select>
                </div>
                <button type="button" onclick="closeModal('modal-money-trail')" class="p-2 text-slate-400 hover:text-slate-600 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>

            <div id="mt-capture-area" class="rounded-3xl bg-gradient-to-br from-indigo-600 via-blue-600 to-cyan-500 p-6 text-white space-y-5 shadow-xl relative overflow-hidden">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <p class="text-[11px] font-black uppercase tracking-widest text-indigo-100">SisaJejakUang · Kilas Tahunan</p>
                        <h4 class="text-2xl font-black tracking-tight mt-0.5">Your Money Trail <span id="mt-banner-year"></span></h4>
                        <p class="text-xs text-indigo-100 font-semibold mt-0.5"><?= htmlspecialchars($current_user['name']) ?></p>
                    </div>
                    <div class="bg-white/15 backdrop-blur-sm rounded-2xl px-4 py-2.5 text-right border border-white/20">
                        <span class="block text-[10px] font-black uppercase tracking-wider text-indigo-100">Rata-rata Skor</span>
                        <span id="mt-avg-score" class="text-2xl font-black">—</span>
                        <span id="mt-recorded-meta" class="block text-[10px] font-bold text-indigo-100">0/12 bulan tercatat</span>
                    </div>
                </div>
                <div id="mt-months-grid" class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-3"></div>
            </div>

            <div class="flex flex-col sm:flex-row gap-3">
                <button type="button" onclick="closeModal('modal-money-trail')" class="flex-1 min-h-[44px] bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-3 rounded-2xl uppercase text-xs tracking-wider">Tutup</button>
                <button type="button" onclick="downloadMoneyTrailPDF()" class="flex-1 min-h-[44px] bg-indigo-600 hover:bg-indigo-700 text-white font-black py-3 rounded-2xl uppercase text-xs tracking-wider shadow-lg shadow-indigo-100 flex items-center justify-center gap-2">
                    <i data-lucide="file-down" class="w-4 h-4"></i> Unduh PDF Your Money Trail
                </button>
            </div>
        </div>
    </div>

    <!-- MODAL USER: PRATINJAU / PREVIEW PDF SEBELUM DI-DOWNLOAD -->
    <div id="modal-pdf-preview" class="fixed inset-0 z-[60] hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm overflow-y-auto">
        <div class="bg-white rounded-[2rem] w-full max-w-2xl max-h-[90vh] overflow-y-auto shadow-2xl p-4 md:p-8 space-y-6">
            <div class="flex justify-between items-center border-b border-slate-100 pb-4">
                <div>
                    <h3 class="text-xl font-black text-slate-800">Pratinjau Laporan PDF</h3>
                    <p class="text-xs text-slate-400">Silakan periksa lembar pelaporan resmi Anda sebelum disimpan.</p>
                </div>
                <button onclick="closeModal('modal-pdf-preview')" class="p-2 text-slate-400 hover:text-slate-600 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>
            
            <!-- AREA CETAK FISIK (A4/Letter Layout Simulator) -->
            <div id="pdf-print-area" class="bg-white p-4 md:p-8 border border-slate-200 rounded-2xl shadow-inner text-slate-800 space-y-6 text-sm overflow-x-auto">
                <!-- Header Laporan Finansial Resmi -->
                <div class="flex justify-between items-start border-b-2 border-slate-300 pb-4">
                    <div>
                        <h2 class="text-xl font-extrabold text-indigo-950 uppercase tracking-tight">SisaJejakUang</h2>
                        <p class="text-[11px] text-indigo-600 font-bold uppercase tracking-widest">Sistem Manajemen Keuangan Digital</p>
                    </div>
                    <div class="text-right">
                        <p class="text-[11px] text-slate-400 font-bold mt-2">Dicetak: <span id="pdf-report-print-date"></span></p>
                    </div>
                </div>

                <!-- Judul Dokumen -->
                <div class="text-center space-y-1 py-2">
                    <h3 class="text-base font-black uppercase text-slate-800 tracking-wide">LAPORAN BUKU BESAR</h3>
                    <p class="text-xs text-slate-500 font-bold">Periode Filter: <span id="pdf-report-range-date" class="text-indigo-600"></span></p>
                </div>

                <!-- Metadata Profil Pengguna -->
                <div class="grid grid-cols-2 gap-4 bg-slate-50 p-4 rounded-xl border border-slate-100 text-xs">
                    <div>
                        <p class="text-[11px] text-slate-400 font-black uppercase">Nama Pengguna</p>
                        <p class="font-extrabold text-slate-800 text-sm"><?= htmlspecialchars($current_user['name']) ?></p>
                    </div>
                </div>

                <!-- Tabel Neraca Lajur Buku Besar per Buku Tabungan -->
                <div id="pdf-report-container" class="space-y-6">
                    <!-- Diisi dinamis -->
                </div>
            </div>

            <!-- Panel Tombol Final -->
            <div class="flex flex-col sm:flex-row gap-3 sm:gap-4">
                <button onclick="closeModal('modal-pdf-preview')" class="flex-1 min-h-[44px] bg-slate-100 hover:bg-slate-200 text-slate-600 font-bold py-3.5 rounded-2xl uppercase text-xs tracking-wider transition-all">Batal</button>
                <button onclick="downloadLedgerPDF()" class="flex-1 min-h-[44px] bg-indigo-600 hover:bg-indigo-700 text-white font-black py-3.5 rounded-2xl uppercase text-xs tracking-wider shadow-lg shadow-indigo-100 transition-all flex items-center justify-center gap-2">
                    <i data-lucide="file-down" class="w-4 h-4"></i> Unduh PDF Sekarang
                </button>
            </div>
        </div>
    </div>

    <div id="modal-user-summary" class="fixed inset-0 z-[60] hidden flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-sm overflow-y-auto">
        <div class="bg-white rounded-[2rem] w-full max-w-lg max-h-[90vh] overflow-y-auto shadow-2xl p-4 md:p-8 space-y-5">
            <div class="flex justify-between items-center border-b border-slate-100 pb-4">
                <div>
                    <h3 id="us-modal-name" class="text-lg font-black text-slate-800">-</h3>
                    <p id="us-modal-email" class="text-xs text-slate-400">-</p>
                </div>
                <button onclick="closeModal('modal-user-summary')" class="p-2 text-slate-400 hover:text-slate-600 min-h-[44px] min-w-[44px] flex items-center justify-center"><i data-lucide="x"></i></button>
            </div>

            <div id="us-modal-body" class="space-y-4 text-sm">
                <!-- Diisi dinamis oleh JS -->
            </div>

            <p class="text-[10px] text-slate-400 italic pt-2 border-t border-slate-100">
                Ringkasan ini hanya menampilkan data agregat (total & persentase), bukan daftar transaksi individual, demi menjaga privasi pengguna. Akses ini tercatat di Log Audit Aktivitas.
            </p>
        </div>
    </div>

    <!-- TOAST NOTIFICATION -->
    <div id="toast" class="fixed bottom-10 right-1/2 translate-x-1/2 md:translate-x-0 md:right-10 z-[100] transition-all duration-500 translate-y-32">
        <div class="bg-slate-800 text-white px-8 py-4 rounded-full shadow-2xl flex items-center gap-4">
            <span id="toast-icon"></span>
            <span id="toast-message" class="font-bold text-sm"></span>
        </div>
    </div>

    <script>
        // --- DATA STATE (V2) ---
        let accounts = [];
        let transactions = [];
        let incomes = [];
        let categories = [];
        let tiers = [];
        let notifications = [];
        let unreadCount = 0;
        let healthData = null;
        let userOverviewData = null;

        const CURRENT_USER_ID = <?= (int) $_SESSION['user_id'] ?>;
        const CURRENT_USER_IS_SUPER_ADMIN = <?= (int) ($_SESSION['is_super_admin'] ?? 0) ?>;
        const INITIAL_ROLE = <?= json_encode($_SESSION['role']) ?>;
        const SESSION_ROLE = INITIAL_ROLE === 'admin' ? 'admin' : 'user';
        const CHAT_CSRF_TOKEN = <?= json_encode($_SESSION['chat_csrf_token']) ?>;
        let CSRF_TOKEN = <?= json_encode($csrfToken) ?>;
        (function setupGlobalCsrfFetch() {
            const origFetch = window.fetch.bind(window);
            window.fetch = function(input, init = {}) {
                const url = typeof input === 'string' ? input : (input && input.url ? input.url : '');
                const method = String((init && init.method) || (typeof input !== 'string' && input && input.method) || 'GET').toUpperCase();
                if (method !== 'GET' && method !== 'HEAD' && url.includes('api/')) {
                    const headers = new Headers((init && init.headers) || {});
                    if (!headers.has('X-CSRF-TOKEN') && CSRF_TOKEN) {
                        headers.set('X-CSRF-TOKEN', CSRF_TOKEN);
                    }
                    init = Object.assign({}, init, { headers });
                }
                return origFetch(input, init);
            };
        })();
        let currentRole = INITIAL_ROLE === 'admin' ? 'admin' : 'user';

        // --- CHAT STATE ---
        let currentAdminChatUserId = null;
        let adminChatUsers = [];
        let userChatOpen = false;
        let chatPollInProgress = false;

        // --- KALENDER PENGELUARAN STATE ---
        let calendarMonth = null;
        let calendarData = null;
        let activeCalendarDay = null;
        let _calSearchTimer = null;

        // --- GENERAL LEDGER ACTIVE ACCOUNT ---
        let activeLedgerAccountId = null;

        // --- EDIT STATE ---
        let editingTrxId = null;
        let editingBudgetId = null;
        let editingTierId = null;

        // --- ESCAPE HTML (H2) ---
        function esc(str) {
            if (str === null || str === undefined) return '';
            return String(str)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function renderWeeklyLineChartSvg(container, dailyItems, gradId) {
            if (!container || !dailyItems || dailyItems.length === 0) return;
            const maxVal = Math.max(...dailyItems.map(day => day.amount), 50000);
            const isCompact = (container.clientWidth > 0 && container.clientWidth < 400) || (typeof window !== 'undefined' && window.innerWidth < 520);
            const svgW = isCompact ? 420 : 600;
            const svgH = isCompact ? 170 : 175;
            const padL = isCompact ? 82 : 76;
            const padR = isCompact ? 18 : 24;
            const padT = 22;
            const padB = isCompact ? 34 : 30;
            const axisFont = isCompact ? 13 : 11;
            const chartW = svgW - padL - padR;
            const chartH = svgH - padT - padB;

            let points = [];
            let pointsStr = '';
            let dotsHtml = '';
            let labelsHtml = '';

            dailyItems.forEach((day, index) => {
                const denom = Math.max(1, dailyItems.length - 1);
                const x = padL + (index * (chartW / denom));
                const y = padT + chartH - ((day.amount / maxVal) * chartH);
                points.push({ x, y, label: day.label, amount: day.amount });
                pointsStr += `${x},${y} `;

                dotsHtml += `
                    <g class="group/dot cursor-pointer">
                        <circle cx="${x}" cy="${y}" r="5" fill="#4f46e5" stroke="#ffffff" stroke-width="2" />
                        <circle cx="${x}" cy="${y}" r="14" fill="transparent" />
                        <rect x="${Math.min(Math.max(x - 50, 4), svgW - 104)}" y="${Math.max(y - 32, 2)}" width="100" height="22" rx="6" fill="#1e293b" class="opacity-0 group-hover/dot:opacity-100 transition-opacity duration-200 pointer-events-none" />
                        <text x="${Math.min(Math.max(x, 54), svgW - 54)}" y="${Math.max(y - 17, 17)}" fill="#ffffff" font-size="11" font-weight="bold" text-anchor="middle" class="opacity-0 group-hover/dot:opacity-100 transition-opacity duration-200 pointer-events-none">${esc(formatIDR(day.amount))}</text>
                    </g>
                `;
                if (!isCompact || index % 2 === 0 || index === dailyItems.length - 1) {
                    labelsHtml += `<text x="${x}" y="${svgH - 8}" fill="#64748b" font-size="${axisFont}" font-weight="bold" text-anchor="middle">${esc(day.label)}</text>`;
                }
            });

            container.innerHTML = `
                <svg viewBox="0 0 ${svgW} ${svgH}" class="w-full h-auto font-sans">
                    <line x1="${padL}" y1="${padT}" x2="${svgW - padR}" y2="${padT}" stroke="#f1f5f9" stroke-width="1" />
                    <line x1="${padL}" y1="${padT + chartH / 2}" x2="${svgW - padR}" y2="${padT + chartH / 2}" stroke="#f1f5f9" stroke-width="1" stroke-dasharray="4" />
                    <line x1="${padL}" y1="${padT + chartH}" x2="${svgW - padR}" y2="${padT + chartH}" stroke="#e2e8f0" stroke-width="1" />
                    <text x="${padL - 8}" y="${padT + 4}" fill="#64748b" font-size="${axisFont}" font-weight="bold" text-anchor="end">${esc(formatIDR(maxVal))}</text>
                    <text x="${padL - 8}" y="${padT + chartH / 2 + 4}" fill="#64748b" font-size="${axisFont}" font-weight="bold" text-anchor="end">${esc(formatIDR(maxVal / 2))}</text>
                    <text x="${padL - 8}" y="${padT + chartH + 4}" fill="#64748b" font-size="${axisFont}" font-weight="bold" text-anchor="end">Rp 0</text>
                    <defs>
                        <linearGradient id="${esc(gradId)}" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#4f46e5" stop-opacity="0.25"/>
                            <stop offset="100%" stop-color="#4f46e5" stop-opacity="0.0"/>
                        </linearGradient>
                    </defs>
                    <path d="M ${points[0].x} ${padT + chartH} ${points.map(p => `L ${p.x} ${p.y}`).join(' ')} L ${points[points.length - 1].x} ${padT + chartH} Z" fill="url(#${esc(gradId)})" />
                    <polyline points="${pointsStr.trim()}" fill="none" stroke="#4f46e5" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" />
                    ${dotsHtml}
                    ${labelsHtml}
                </svg>
            `;
        }

        let _weeklyChartResizeTimer = null;
        window.addEventListener('resize', () => {
            clearTimeout(_weeklyChartResizeTimer);
            _weeklyChartResizeTimer = setTimeout(() => {
                if (typeof currentRole !== 'undefined' && currentRole === 'admin' && typeof adminEcosystemData !== 'undefined' && adminEcosystemData && adminEcosystemData.weekly_trend) {
                    const chartEl = document.getElementById('admin-weekly-chart');
                    if (chartEl) {
                        const last7DaysData = Object.entries(adminEcosystemData.weekly_trend).map(([dateStr, amount]) => {
                            const dObj = new Date(dateStr + 'T00:00:00');
                            const label = `${dObj.getDate()} ${dObj.toLocaleDateString('id-ID', { month: 'short' })}`;
                            return { dateStr, label, amount };
                        });
                        renderWeeklyLineChartSvg(chartEl, last7DaysData, 'weeklyChartGrad');
                    }
                } else if (typeof renderUserMonthlyChart === 'function') {
                    renderUserMonthlyChart();
                }
            }, 150);
        });

        // --- SORTING STATE ---
        let trxSortKey = 'date'; // 'date' atau 'amount'
        let trxSortOrder = 'desc'; // 'asc' atau 'desc'

        let userSortKey = 'balance'; // 'name' atau 'balance'
        let userSortOrder = 'desc'; // 'asc' atau 'desc'

        // --- PAGINATION & SEARCH STATE: Tabel Audit Pengguna (Admin) ---
        let adminUsersSearch = '';
        let adminUsersPage = 1;
        const ADMIN_USERS_PAGE_SIZE = 10;

        // --- PAGINATION STATE: Tabel Log Sistem Full (Admin, tanpa search) ---
        let adminLogsPage = 1;
        const ADMIN_LOGS_PAGE_SIZE = 10;

        // --- STRUK STATE ---
        let selectedReceiptBase64 = '';
        let receiptRemoved = false;

        // --- ACCORDION STATE (BUKU TABUNGAN) ---
        let openBudgetsDropdowns = [];

        let adminUsersData = [];
        let adminLogsData = [];

        async function loadAdminUsers() {
            try {
                const res = await fetch('api/admin.php?action=users');
                const data = await res.json();
                if (data.status === 'success') {
                    adminUsersData = data.data;
                } else {
                    adminUsersData = [];
                    console.error('Gagal memuat data pengguna admin:', data.message);
                }
            } catch (e) {
                adminUsersData = [];
                console.error('Gagal memuat data pengguna admin:', e);
            }
            renderAdminUsersTable();
        }

        function getComplianceTarget() {
            const saved = localStorage.getItem('ssju_v6_compliance_target');
            return saved ? parseInt(saved, 10) : 80;
        }

        function setComplianceTarget() {
            const input = document.getElementById('admin-compliance-target-input');
            if (!input) return;
            const val = parseInt(input.value, 10);
            if (isNaN(val) || val < 1 || val > 100) {
                showToast('Target harus berupa angka 1-100.', 'error');
                return;
            }
            localStorage.setItem('ssju_v6_compliance_target', val);
            showToast('Target kepatuhan berhasil disimpan.', 'success');
            renderAdminEcosystemStats();
        }

        async function handleEditAccountSubmit(e, prefix) {
            e.preventDefault();
            const name = document.getElementById(`edit-${prefix}-name`).value.trim();
            const email = document.getElementById(`edit-${prefix}-email`).value.trim();
            const password = document.getElementById(`edit-${prefix}-password`).value;

            try {
                const res = await fetch('api/auth.php?action=update_account', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ name, email, password })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    setTimeout(() => {
                        window.location.reload();
                    }, 1000);
                } else {
                    showToast(data.message, 'error');
                }
            } catch (err) {
                showToast('Gagal terhubung ke server.', 'error');
            }
        }

        // --- INIT APP ---
        document.addEventListener('DOMContentLoaded', async () => {
            setupReceiptUploadListener();
            setupLedgerListeners();
            setupCurrencyInputListeners();
            setupDelegatedListeners();
            setupChatForms();
            setupIncomeBatchForm();
            initDashCollapsibles();

            await loadData(currentRole);
            switchRole(currentRole);
            startChatUpdates();

            const formEditUser = document.getElementById('form-edit-user-account');
            if (formEditUser) {
                formEditUser.addEventListener('submit', (e) => handleEditAccountSubmit(e, 'user'));
            }
            const formEditAdmin = document.getElementById('form-edit-admin-account');
            if (formEditAdmin) {
                formEditAdmin.addEventListener('submit', (e) => handleEditAccountSubmit(e, 'admin'));
            }

            updateAllUI();
            lucide.createIcons();
        });

        function setupDelegatedListeners() {
            const accGrid = document.getElementById('u-accounts-grid');
            if (accGrid) {
                accGrid.addEventListener('click', (e) => {
                    const btn = e.target.closest('button[data-action]');
                    if (!btn) return;
                    const action = btn.dataset.action;
                    const accId = parseInt(btn.dataset.accId, 10);
                    const budgetId = parseInt(btn.dataset.budgetId, 10);
                    if (action === 'add-budget') openAddBudgetModal(accId);
                    else if (action === 'edit-book') openEditAccountModal(accId);
                    else if (action === 'toggle-budgets') toggleBudgetsDropdown(accId);
                    else if (action === 'edit-budget') openEditBudgetModal(accId, budgetId);
                    else if (action === 'delete-budget') deleteBudget(accId, budgetId);
                });
            }

            const notifList = document.getElementById('u-notifications-list');
            if (notifList) {
                notifList.addEventListener('click', (e) => {
                    const delBtn = e.target.closest('button[data-notif-delete]');
                    if (delBtn) {
                        e.stopPropagation();
                        deleteNotification(parseInt(delBtn.dataset.notifDelete, 10));
                        return;
                    }
                    const item = e.target.closest('[data-notif-read]');
                    if (item) {
                        markNotificationRead(parseInt(item.dataset.notifRead, 10));
                    }
                });
            }

            const tiersTbody = document.getElementById('u-tiers-tbody');
            if (tiersTbody) {
                tiersTbody.addEventListener('click', (e) => {
                    const btn = e.target.closest('button[data-tier-action]');
                    if (!btn) return;
                    const id = parseInt(btn.dataset.tierId, 10);
                    if (btn.dataset.tierAction === 'edit') editTier(id);
                });
            }

            const usersList = document.getElementById('a-users-list');
            if (usersList) {
                usersList.addEventListener('click', (e) => {
                    const promoBtn = e.target.closest('button[data-promote-user]');
                    if (promoBtn) {
                        promoteUserToAdmin(parseInt(promoBtn.dataset.promoteUser, 10), promoBtn.dataset.promoteName || '');
                        return;
                    }
                    const btn = e.target.closest('button[data-user-summary]');
                    if (btn) openUserSummary(parseInt(btn.dataset.userSummary, 10));
                });
            }

            const calGrid = document.getElementById('u-cal-grid');
            if (calGrid) {
                calGrid.addEventListener('click', (e) => {
                    const cellBtn = e.target.closest('button[data-cal-date]');
                    if (cellBtn && cellBtn.dataset.calDate) {
                        openCalendarDayModal(cellBtn.dataset.calDate);
                    }
                });
            }

            const calSearchResults = document.getElementById('u-cal-search-results');
            if (calSearchResults) {
                calSearchResults.addEventListener('click', async (e) => {
                    const btn = e.target.closest('button[data-cal-jump-date]');
                    if (!btn || !btn.dataset.calJumpDate) return;
                    const dateStr = btn.dataset.calJumpDate;
                    const ym = dateStr.slice(0, 7);
                    const srch = document.getElementById('u-cal-search');
                    if (srch) srch.value = '';
                    calSearchResults.classList.add('hidden');
                    calSearchResults.innerHTML = '';
                    if (ym !== calendarMonth || !calendarData) {
                        await loadExpenseCalendar(ym);
                    }
                    openCalendarDayModal(dateStr);
                });
            }

            const calDayList = document.getElementById('cal-day-list');
            if (calDayList) {
                calDayList.addEventListener('click', (e) => {
                    const btn = e.target.closest('button[data-cal-action]');
                    if (!btn) return;
                    const act = btn.dataset.calAction;
                    const trxId = parseInt(btn.dataset.trxId, 10);
                    if (act === 'edit') {
                        closeModal('modal-calendar-day');
                        editTransaction(trxId);
                    } else if (act === 'delete') {
                        deleteTransaction(trxId);
                    } else if (act === 'receipt') {
                        viewReceipt(trxId);
                    }
                });
            }

            const calScoreBadge = document.getElementById('u-cal-score-badge');
            if (calScoreBadge) {
                calScoreBadge.addEventListener('click', (e) => {
                    const btn = e.target.closest('button[data-open-snapshot]');
                    if (btn) openSnapshotSummaryModal();
                });
            }

            const calSummary = document.getElementById('u-cal-summary');
            if (calSummary) {
                calSummary.addEventListener('click', (e) => {
                    const btn = e.target.closest('button[data-open-snapshot]');
                    if (btn) openSnapshotSummaryModal();
                });
            }

            const recentList = document.getElementById('u-recent-list');
            if (recentList) {
                recentList.addEventListener('click', (e) => {
                    const btn = e.target.closest('button[data-receipt-id]');
                    if (btn) viewReceipt(parseInt(btn.dataset.receiptId, 10));
                });
            }

            const calDayAddBtn = document.getElementById('cal-day-add-btn');
            if (calDayAddBtn) {
                calDayAddBtn.addEventListener('click', () => {
                    const targetDate = activeCalendarDay;
                    closeModal('modal-calendar-day');
                    openNewTransactionModal(targetDate);
                });
            }
        }

        // --- INPUT CURRENCY FORMATTER (Ribuan dengan Titik) ---
        function setupCurrencyInputListeners() {
            const inputsToFormat = ['trx-amount', 'acc-balance', 'add-budget-limit'];
            inputsToFormat.forEach(id => {
                const el = document.getElementById(id);
                if (el) {
                    el.addEventListener('input', function() {
                        formatNumberInput(this);
                        if (id === 'acc-balance') updateAccountBalancePreview();
                    });
                }
            });
        }

        function formatNumberInput(input) {
            let value = input.value.replace(/\D/g, "");
            if (value) {
                input.value = Number(value).toLocaleString('id-ID');
            } else {
                input.value = "";
            }
        }

        function getRawNumberValue(id) {
            const el = document.getElementById(id);
            if (!el) return 0;
            return parseFloat(el.value.replace(/\./g, '')) || 0;
        }

        // --- RENDERING SIDEBAR GANDA DINAMIS & NAVIGASI MOBILE ---
        function renderSidebars() {
            const dockMenu = document.getElementById('dock-menu-items');
            const paneTitle = document.getElementById('nav-pane-title');
            const paneLinks = document.getElementById('nav-pane-links');
            const actionContainer = document.getElementById('nav-pane-action-container');
            const mobileNav = document.getElementById('mobile-bottom-nav');
            const mobileFab = document.getElementById('mobile-fab-trx');
            const mobileSubtitle = document.getElementById('mobile-header-subtitle');
            const mobileExportBtn = document.getElementById('mobile-export-sql-btn');
            const mobileAdminChatBtn = document.getElementById('mobile-admin-chat-btn');
            const mobileModeLabel = document.getElementById('mobile-mode-label');
            const btnModeToggle = document.getElementById('btn-mode-toggle');

            if (!dockMenu || !paneLinks) return;

            let dockHtml = '';
            let linksHtml = '';
            let actionHtml = '';
            let mobileNavHtml = '';

            if (SESSION_ROLE === 'admin' && btnModeToggle) {
                btnModeToggle.title = currentRole === 'admin' ? 'Beralih ke Mode Pengguna' : 'Beralih ke Mode Admin';
            }

            if (currentRole === 'user') {
                paneTitle.innerText = 'Menu Pengguna';
                if (mobileSubtitle) mobileSubtitle.innerText = 'Mode Pengguna';
                if (mobileExportBtn) {
                    mobileExportBtn.classList.add('hidden');
                    mobileExportBtn.classList.remove('inline-flex');
                }
                if (mobileAdminChatBtn) {
                    mobileAdminChatBtn.classList.add('hidden');
                    mobileAdminChatBtn.classList.remove('inline-flex');
                }
                if (mobileModeLabel) mobileModeLabel.innerText = 'Ke Admin';
                if (mobileFab) mobileFab.classList.remove('hidden');

                const userPages = [
                    { id: 'dashboard', name: 'Beranda', shortName: 'Beranda', icon: 'layout-dashboard', action: "showUserPage('dashboard')" },
                    { id: 'accounts', name: 'Buku Tabungan', shortName: 'Anggaran', icon: 'wallet', action: "showUserPage('accounts')" },
                    { id: 'transactions', name: 'Transaksi & Kalender', shortName: 'Transaksi', icon: 'calendar-range', action: "showUserPage('transactions')" },
                    { id: 'notifications', name: 'Notifikasi', shortName: 'Notifikasi', icon: 'bell', action: "showUserPage('notifications')", badge: unreadCount },
                    { id: 'settings', name: 'Pengaturan Akun', shortName: 'Akun', icon: 'settings', action: "showUserPage('settings')" }
                ];

                let activePage = 'dashboard';
                userPages.forEach(p => {
                    const el = document.getElementById(`u-page-${p.id}`);
                    if (el && !el.classList.contains('hidden')) {
                        activePage = p.id;
                    }
                });

                userPages.forEach(p => {
                    const isActive = p.id === activePage;
                    const dockClass = isActive ? 'bg-white text-indigo-600 shadow-md' : 'text-indigo-100 hover:bg-white/15';
                    const linkClass = isActive ? 'bg-indigo-50 text-indigo-700 font-black' : 'text-slate-600 hover:bg-slate-50 font-semibold';
                    const mobClass = isActive ? 'text-indigo-600 font-black' : 'text-slate-500 font-semibold';
                    const badgeCount = Number(p.badge || 0);

                    dockHtml += `
                        <button type="button" onclick="${p.action}" class="relative w-11 h-11 rounded-2xl flex items-center justify-center transition-all ${dockClass}" title="${esc(p.name)}">
                            <i data-lucide="${p.icon}" class="w-5 h-5"></i>
                            ${badgeCount > 0 ? `<span class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center border-2 border-indigo-600">${badgeCount > 99 ? '99+' : badgeCount}</span>` : ''}
                        </button>
                    `;

                    linksHtml += `
                        <button type="button" onclick="${p.action}" class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-2xl text-sm transition-colors text-left ${linkClass}">
                            <span class="flex items-center gap-3">
                                <i data-lucide="${p.icon}" class="w-4 h-4 shrink-0"></i>
                                <span>${esc(p.name)}</span>
                            </span>
                            ${badgeCount > 0 ? `<span class="px-2 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-black">${badgeCount > 99 ? '99+' : badgeCount}</span>` : ''}
                        </button>
                    `;

                    mobileNavHtml += `
                        <button type="button" onclick="${p.action}" class="relative min-h-[56px] min-w-[44px] flex flex-col items-center justify-center gap-0.5 text-[10px] py-1.5 ${mobClass}" title="${esc(p.name)}">
                            <div class="relative">
                                <i data-lucide="${p.icon}" class="w-5 h-5"></i>
                                ${badgeCount > 0 ? `<span class="absolute -top-1.5 -right-2 min-w-[16px] h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-black flex items-center justify-center">${badgeCount > 9 ? '9+' : badgeCount}</span>` : ''}
                            </div>
                            <span class="truncate max-w-[60px]">${esc(p.shortName)}</span>
                        </button>
                    `;
                });

                if (SESSION_ROLE === 'admin') {
                    actionHtml += `
                        <button type="button" onclick="switchRole('admin')" class="w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-2xl border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold transition-colors">
                            <i data-lucide="arrow-left-right" class="w-4 h-4 text-indigo-600"></i>
                            <span>Ke Mode Admin</span>
                        </button>
                    `;
                }

                actionHtml += `
                    <button type="button" onclick="openNewTransactionModal()" class="w-full flex items-center justify-center gap-2 px-4 py-3 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black shadow-md shadow-indigo-100 transition-colors">
                        <i data-lucide="plus" class="w-4 h-4"></i>
                        <span>Catat Pengeluaran</span>
                    </button>
                `;
            } else {
                paneTitle.innerText = 'Menu Admin';
                if (mobileSubtitle) mobileSubtitle.innerText = 'Mode Admin';
                if (mobileExportBtn) {
                    mobileExportBtn.classList.remove('hidden');
                    mobileExportBtn.classList.add('inline-flex');
                }
                if (mobileAdminChatBtn) {
                    mobileAdminChatBtn.classList.remove('hidden');
                    mobileAdminChatBtn.classList.add('inline-flex');
                }
                if (mobileModeLabel) mobileModeLabel.innerText = 'Ke User';
                if (mobileFab) mobileFab.classList.add('hidden');

                const adminUnreadTotal = Array.isArray(adminChatUsers)
                    ? adminChatUsers.reduce((total, u) => total + Number(u.unread_count || 0), 0)
                    : 0;

                const adminPages = [
                    { id: 'dashboard', name: 'Dashboard Admin', shortName: 'Dashboard', icon: 'layout-dashboard', action: "showAdminPage('dashboard')", showOnMobile: true },
                    { id: 'chats', name: 'Chat Pengguna', shortName: 'Chat', icon: 'message-square', action: "showAdminPage('chats')", showOnMobile: false, badge: adminUnreadTotal },
                    { id: 'categories', name: 'Kategori Master', shortName: 'Kategori', icon: 'folder-kanban', action: "showAdminPage('categories')", showOnMobile: true },
                    { id: 'users', name: 'Audit Pengguna', shortName: 'Pengguna', icon: 'users', action: "showAdminPage('users')", showOnMobile: true },
                    { id: 'logs', name: 'Log Sistem', shortName: 'Log', icon: 'scroll-text', action: "showAdminPage('logs')", showOnMobile: true },
                    { id: 'guide', name: 'Panduan Admin', shortName: 'Panduan', icon: 'book-open', action: "showAdminPage('guide')", showOnMobile: false },
                    { id: 'settings', name: 'Pengaturan Admin', shortName: 'Akun', icon: 'settings', action: "showAdminPage('settings')", showOnMobile: true }
                ];

                let activePage = 'dashboard';
                adminPages.forEach(p => {
                    const el = document.getElementById(`a-page-${p.id}`);
                    if (el && !el.classList.contains('hidden')) {
                        activePage = p.id;
                    }
                });

                adminPages.forEach(p => {
                    const isActive = p.id === activePage;
                    const navActive = isActive || (p.id === 'settings' && activePage === 'guide');
                    const dockClass = isActive ? 'bg-white text-indigo-600 shadow-md' : 'text-indigo-100 hover:bg-white/15';
                    const linkClass = isActive ? 'bg-indigo-50 text-indigo-700 font-black' : 'text-slate-600 hover:bg-slate-50 font-semibold';
                    const mobClass = navActive ? 'text-indigo-600 font-black' : 'text-slate-500 font-semibold';
                    const badgeVal = Number(p.badge || 0);
                    const chatBadgeHtml = p.id === 'chats'
                        ? `<span id="admin-chat-nav-badge" class="${badgeVal > 0 ? 'flex' : 'hidden'} px-2 py-0.5 rounded-full bg-rose-500 text-white text-[10px] font-black">${badgeVal > 99 ? '99+' : badgeVal}</span>`
                        : '';

                    dockHtml += `
                        <button type="button" onclick="${p.action}" class="relative w-11 h-11 rounded-2xl flex items-center justify-center transition-all ${dockClass}" title="${esc(p.name)}">
                            <i data-lucide="${p.icon}" class="w-5 h-5"></i>
                            ${p.id === 'chats' && badgeVal > 0 ? `<span class="absolute -top-1 -right-1 min-w-[18px] h-[18px] px-1 rounded-full bg-rose-500 text-white text-[10px] font-black flex items-center justify-center border-2 border-indigo-600">${badgeVal > 99 ? '99+' : badgeVal}</span>` : ''}
                        </button>
                    `;

                    linksHtml += `
                        <button type="button" onclick="${p.action}" class="w-full flex items-center justify-between px-3.5 py-2.5 rounded-2xl text-sm transition-colors text-left ${linkClass}">
                            <span class="flex items-center gap-3">
                                <i data-lucide="${p.icon}" class="w-4 h-4 shrink-0"></i>
                                <span>${esc(p.name)}</span>
                            </span>
                            ${chatBadgeHtml}
                        </button>
                    `;

                    if (p.showOnMobile) {
                        mobileNavHtml += `
                            <button type="button" onclick="${p.action}" class="relative min-h-[56px] min-w-[44px] flex flex-col items-center justify-center gap-0.5 text-[10px] py-1.5 ${mobClass}" title="${esc(p.name)}">
                                <i data-lucide="${p.icon}" class="w-5 h-5"></i>
                                <span class="truncate max-w-[60px]">${esc(p.shortName)}</span>
                            </button>
                        `;
                    }
                });

                if (SESSION_ROLE === 'admin') {
                    actionHtml += `
                        <button type="button" onclick="switchRole('user')" class="w-full flex items-center justify-center gap-2 px-4 py-2.5 rounded-2xl border border-slate-200 hover:bg-slate-50 text-slate-700 text-xs font-bold transition-colors">
                            <i data-lucide="arrow-left-right" class="w-4 h-4 text-indigo-600"></i>
                            <span>Ke Mode Pengguna</span>
                        </button>
                    `;
                }

                actionHtml += `
                    <button type="button" onclick="downloadSQLScript()" class="w-full flex items-center justify-center gap-2 px-4 py-3 rounded-2xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-black shadow-md shadow-indigo-100 transition-colors">
                        <i data-lucide="download" class="w-4 h-4"></i>
                        <span>Ekspor SQL</span>
                    </button>
                `;
            }

            dockMenu.innerHTML = dockHtml;
            paneLinks.innerHTML = linksHtml;
            actionContainer.innerHTML = actionHtml;
            if (mobileNav) mobileNav.innerHTML = mobileNavHtml;
            lucide.createIcons();
        }

        // --- NAVIGATION ---
        async function switchRole(role) {
            currentRole = role;

            const viewUser = document.getElementById('view-user');
            const viewAdmin = document.getElementById('view-admin');
            if (viewUser) viewUser.classList.toggle('hidden', role !== 'user');
            if (viewAdmin) viewAdmin.classList.toggle('hidden', role !== 'admin');

            if (role === 'admin') {
                showAdminPage('dashboard');
                if (SESSION_ROLE === 'admin') {
                    loadAdminChatConversations().catch(() => {});
                }
            } else {
                if (healthData === null) {
                    await loadData('user');
                    updateAllUI();
                }
                showUserPage('dashboard');
            }

            renderSidebars();
            lucide.createIcons();
        }

        function showUserPage(pid) {
            document.querySelectorAll('.u-page').forEach(p => p.classList.add('hidden'));
            const el = document.getElementById(`u-page-${pid}`);
            if (el) el.classList.remove('hidden');
            if (pid === 'transactions') {
                renderUserCategoriesList();
                initLedgerDates();
                renderUserLedger();
                if (!calendarMonth) calendarMonth = toLocalDateStr(new Date()).slice(0, 7);
                loadExpenseCalendar(calendarMonth);
            } else if (pid === 'notifications') {
                renderUserNotifications();
            }
            renderSidebars();
        }

        function showAdminPage(pid) {
            document.querySelectorAll('.a-page').forEach(p => p.classList.add('hidden'));
            const activePage = document.getElementById(`a-page-${pid}`);
            if (activePage) activePage.classList.remove('hidden');

            if (pid === 'categories') renderAdminMasterCategories();
            if (pid === 'chats') {
                loadAdminChatConversations().catch(error => showToast(error.message || 'Daftar chat gagal dimuat.', 'error'));
            }
            updateAdminData();
            renderSidebars();
        }

        // --- FITUR CHAT PENGGUNA <-> ADMIN ---
        async function chatApi(action, options = {}) {
            const method = options.method || 'GET';
            const fetchOptions = { method, headers: {} };
            if (method === 'POST') {
                fetchOptions.headers['Content-Type'] = 'application/json';
                fetchOptions.headers['X-CSRF-Token'] = CHAT_CSRF_TOKEN;
                fetchOptions.body = JSON.stringify(options.body || {});
            }
            const query = options.query ? `&${options.query}` : '';
            const response = await fetch(`api/chat.php?action=${encodeURIComponent(action)}${query}`, fetchOptions);
            const result = await response.json();
            if (!response.ok || result.status !== 'success') {
                throw new Error(result.message || 'Permintaan chat gagal.');
            }
            return result.data;
        }

        function formatChatTimestamp(value) {
            if (!value) return '';
            const date = new Date(String(value).replace(' ', 'T'));
            return Number.isNaN(date.getTime()) ? String(value) : date.toLocaleString('id-ID', {
                day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit'
            });
        }

        function renderChatMessages(containerId, messages) {
            const container = document.getElementById(containerId);
            if (!container) return;
            container.replaceChildren();
            if (!messages.length) {
                const empty = document.createElement('p');
                empty.className = 'text-sm text-slate-400 text-center mt-20';
                empty.textContent = 'Belum ada pesan. Mulai percakapan Anda.';
                container.appendChild(empty);
                return;
            }

            messages.forEach(message => {
                const ownMessage = message.sender_role === SESSION_ROLE;
                const row = document.createElement('div');
                row.className = `flex ${ownMessage ? 'justify-end' : 'justify-start'}`;
                const bubble = document.createElement('div');
                bubble.className = `max-w-[85%] rounded-2xl px-4 py-2.5 shadow-sm ${ownMessage ? 'bg-blue-600 text-white rounded-br-md' : 'bg-white text-slate-800 border border-slate-100 rounded-bl-md'}`;
                const body = document.createElement('p');
                body.className = 'text-sm whitespace-pre-wrap break-words';
                body.textContent = message.message;
                const timestamp = document.createElement('p');
                timestamp.className = `mt-1 text-[10px] ${ownMessage ? 'text-blue-100' : 'text-slate-400'}`;
                timestamp.textContent = formatChatTimestamp(message.created_at);
                bubble.append(body, timestamp);
                row.appendChild(bubble);
                container.appendChild(row);
            });
            container.scrollTop = container.scrollHeight;
        }

        function setChatBadge(elementId, count) {
            const badge = document.getElementById(elementId);
            if (!badge) return;
            const unread = Number(count) || 0;
            badge.textContent = unread > 99 ? '99+' : String(unread);
            badge.classList.toggle('hidden', unread < 1);
            if (unread > 0) badge.classList.add('flex');
            else badge.classList.remove('flex');
        }

        async function refreshUserChat() {
            const unread = await chatApi('unread');
            setChatBadge('user-chat-badge', unread.unread_count);
            if (!userChatOpen) return;
            const messages = await chatApi('history');
            renderChatMessages('user-chat-messages', messages);
            await chatApi('mark_read', { method: 'POST' });
            setChatBadge('user-chat-badge', 0);
        }

        async function loadAdminChatConversations() {
            if (SESSION_ROLE !== 'admin') return;
            const users = await chatApi('conversations');
            adminChatUsers = users;
            const totalUnread = users.reduce((total, user) => total + Number(user.unread_count || 0), 0);
            setChatBadge('admin-chat-nav-badge', totalUnread);
            setChatBadge('mobile-admin-chat-badge', totalUnread);

            const list = document.getElementById('admin-chat-conversations');
            if (!list) return;
            list.replaceChildren();
            if (!users.length) {
                const empty = document.createElement('p');
                empty.className = 'p-5 text-sm text-slate-400';
                empty.textContent = 'Belum ada pengguna terdaftar.';
                list.appendChild(empty);
                return;
            }

            users.forEach(user => {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = `w-full text-left p-4 min-h-[44px] hover:bg-slate-50 transition-colors ${Number(user.user_id) === Number(currentAdminChatUserId) ? 'bg-indigo-50' : ''}`;
                button.addEventListener('click', () => {
                    openAdminChat(Number(user.user_id)).catch(error => showToast(error.message || 'Percakapan gagal dimuat.', 'error'));
                });
                const top = document.createElement('span');
                top.className = 'flex items-center justify-between gap-2';
                const name = document.createElement('span');
                name.className = 'font-bold text-sm text-slate-800 truncate';
                name.textContent = user.name;
                top.appendChild(name);
                if (Number(user.unread_count) > 0) {
                    const unread = document.createElement('span');
                    unread.className = 'rounded-full bg-rose-500 text-white text-[10px] font-black px-2 py-0.5';
                    unread.textContent = String(user.unread_count);
                    top.appendChild(unread);
                }
                const preview = document.createElement('span');
                preview.className = 'block mt-1 text-xs text-slate-500 truncate';
                preview.textContent = user.last_message || 'Belum ada pesan';
                const date = document.createElement('span');
                date.className = 'block mt-1 text-[10px] text-slate-400';
                date.textContent = formatChatTimestamp(user.last_message_at);
                button.append(top, preview, date);
                list.appendChild(button);
            });
        }

        async function openAdminChat(userId) {
            currentAdminChatUserId = userId;
            const user = adminChatUsers.find(item => Number(item.user_id) === userId);
            const heading = document.getElementById('admin-chat-heading');
            const input = document.getElementById('admin-chat-input');
            const submit = document.querySelector('.admin-chat-send');
            if (heading) heading.textContent = user ? `Percakapan dengan ${user.name}` : 'Percakapan pengguna';
            if (input) input.disabled = false;
            if (submit) submit.disabled = false;
            await refreshAdminChat();
        }

        async function refreshAdminChat() {
            if (currentAdminChatUserId === null) {
                await loadAdminChatConversations();
                return;
            }
            const userId = currentAdminChatUserId;
            const messages = await chatApi('history', {
                query: new URLSearchParams({ user_id: String(userId) }).toString()
            });
            renderChatMessages('admin-chat-messages', messages);
            await chatApi('mark_read', { method: 'POST', body: { user_id: userId } });
            await loadAdminChatConversations();
        }

        async function submitChatMessage(event, role) {
            event.preventDefault();
            const input = document.getElementById(role === 'user' ? 'user-chat-input' : 'admin-chat-input');
            if (!input) return;
            const message = input.value.trim();
            if (!message) return;
            const body = { message };
            if (role === 'admin') {
                if (currentAdminChatUserId === null) return;
                body.user_id = currentAdminChatUserId;
            }
            const submit = event.currentTarget.querySelector('button[type="submit"]');
            if (submit) submit.disabled = true;
            try {
                await chatApi('send', { method: 'POST', body });
                input.value = '';
                if (role === 'user') await refreshUserChat();
                else await refreshAdminChat();
            } catch (error) {
                showToast(error.message || 'Pesan gagal dikirim.', 'error');
            } finally {
                if (submit) submit.disabled = false;
            }
        }

        function setupChatForms() {
            const userForm = document.getElementById('user-chat-form');
            if (userForm) userForm.addEventListener('submit', event => submitChatMessage(event, 'user'));
            const adminForm = document.getElementById('admin-chat-form');
            if (adminForm) adminForm.addEventListener('submit', event => submitChatMessage(event, 'admin'));
        }

        async function toggleUserChat(open = !userChatOpen) {
            userChatOpen = open;
            const panel = document.getElementById('user-chat-panel');
            if (!panel) return;
            panel.classList.toggle('hidden', !open);
            panel.classList.toggle('flex', open);
            if (open) {
                try {
                    await refreshUserChat();
                } catch (error) {
                    showToast(error.message || 'Riwayat chat gagal dimuat.', 'error');
                }
            }
        }

        function startChatUpdates() {
            if (SESSION_ROLE === 'user') {
                refreshUserChat().catch(error => {
                    console.error('Gagal memuat notifikasi chat:', error);
                });
            }
            window.setInterval(async () => {
                if (chatPollInProgress) return;
                chatPollInProgress = true;
                try {
                    if (SESSION_ROLE === 'user') {
                        await refreshUserChat();
                    } else if (SESSION_ROLE === 'admin' && currentRole === 'admin') {
                        const chatPage = document.getElementById('a-page-chats');
                        if (chatPage && !chatPage.classList.contains('hidden')) {
                            await refreshAdminChat();
                        } else {
                            await loadAdminChatConversations();
                        }
                    }
                } catch (error) {
                    console.error('Gagal memperbarui chat:', error);
                } finally {
                    chatPollInProgress = false;
                }
            }, 5000);
        }


        function downloadSQLScript() {
            window.open('api/admin.php?action=dump_sql', '_blank');
            showToast('Mengunduh dump database asli dari server...', 'success');
        }

        // --- MODAL UTILITIES ---
        function openModal(id) {
            const modal = document.getElementById(id);
            if (modal) modal.classList.remove('hidden');
        }

        function closeModal(id) {
            const modal = document.getElementById(id);
            if (modal) modal.classList.add('hidden');
            if (id === 'modal-transaction') {
                resetTransactionFormUpload();
                editingTrxId = null;
                const noteEl = document.getElementById('trx-past-month-note');
                if (noteEl) noteEl.classList.add('hidden');
            } else if (id === 'modal-account') {
                const editInput = document.getElementById('acc-edit-id');
                if (editInput) editInput.value = '';
                const prevEl = document.getElementById('acc-balance-preview');
                if (prevEl) prevEl.classList.add('hidden');
            }
        }

        function applyTrxDateBounds() {
            const dateInput = document.getElementById('trx-date');
            if (!dateInput) return null;
            const now = new Date();
            const todayStr = toLocalDateStr(now);
            dateInput.max = todayStr;
            dateInput.removeAttribute('min');
            return todayStr;
        }

        function handleTrxDateOrAccountChange() {
            const budgetEl = document.getElementById('trx-budget');
            const prevBudget = budgetEl ? budgetEl.value : 'free';
            applyTrxDateBounds();
            updateBudgetDropdown();
            if (budgetEl && prevBudget && [...budgetEl.options].some(o => o.value === prevBudget)) {
                budgetEl.value = prevBudget;
            }

            const dateVal = document.getElementById('trx-date')?.value || '';
            const currentYm = toLocalDateStr(new Date()).slice(0, 7);
            const pastNote = document.getElementById('trx-past-month-note');
            if (pastNote) {
                if (dateVal && dateVal.slice(0, 7) < currentYm) {
                    pastNote.classList.remove('hidden');
                } else {
                    pastNote.classList.add('hidden');
                }
            }
        }

        function setTrxImportance(val) {
            const normalized = val === 'Keinginan' ? 'Keinginan' : 'Kebutuhan';
            const inp = document.getElementById('trx-importance');
            const btnNeed = document.getElementById('btn-imp-kebutuhan');
            const btnWant = document.getElementById('btn-imp-keinginan');
            if (inp) inp.value = normalized;
            if (btnNeed) {
                btnNeed.className = 'min-h-[44px] py-3 rounded-2xl border text-xs font-black transition-colors ' + (
                    normalized === 'Kebutuhan'
                        ? 'bg-emerald-600 text-white border-emerald-600 shadow-sm'
                        : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                );
            }
            if (btnWant) {
                btnWant.className = 'min-h-[44px] py-3 rounded-2xl border text-xs font-black transition-colors ' + (
                    normalized === 'Keinginan'
                        ? 'bg-amber-500 text-white border-amber-500 shadow-sm'
                        : 'bg-white text-slate-600 border-slate-200 hover:bg-slate-50'
                );
            }
        }

        function openNewTransactionModal(prefillDate = null) {
            editingTrxId = null;
            document.querySelector('#modal-transaction h3').innerText = 'Catat Pengeluaran';
            document.querySelector('#form-transaction button[type="submit"]').innerText = 'Simpan';

            document.getElementById('form-transaction').reset();
            setTrxImportance('Kebutuhan');
            resetTransactionFormUpload();
            const details = document.getElementById('trx-extra-details');
            if (details) details.open = false;

            const todayStr = applyTrxDateBounds();
            const dateInput = document.getElementById('trx-date');
            if (dateInput && todayStr) {
                dateInput.value = prefillDate || todayStr;
            }

            // Ingat pilihan terakhir buku, anggaran, dan kategori
            try {
                const lastAcc = localStorage.getItem('ssju_last_acc');
                const lastBudget = localStorage.getItem('ssju_last_budget');
                const lastCat = localStorage.getItem('ssju_last_cat');
                const accEl = document.getElementById('trx-account');
                const budgetEl = document.getElementById('trx-budget');
                const catEl = document.getElementById('trx-category');

                if (accEl && lastAcc && [...accEl.options].some(o => o.value === lastAcc)) {
                    accEl.value = lastAcc;
                }
                handleTrxDateOrAccountChange();
                if (budgetEl && lastBudget && [...budgetEl.options].some(o => o.value === lastBudget)) {
                    budgetEl.value = lastBudget;
                }
                if (catEl && lastCat && [...catEl.options].some(o => o.value === lastCat)) {
                    catEl.value = lastCat;
                }
            } catch (e) {
                handleTrxDateOrAccountChange();
            }

            openModal('modal-transaction');
        }

        function populateBudgetTierSelect(selectedId = null) {
            const sel = document.getElementById('add-budget-tingkat');
            if (!sel) return;
            const autoOpt = `<option value="">Otomatis (Tersier)</option>`;
            const tierOpts = tiers.map(t => {
                const penTxt = ` (-${t.skor_penalti ?? 5} poin/hari)`;
                return `<option value="${t.id}">${esc(t.nama_tingkat)}${esc(penTxt)}</option>`;
            }).join('');
            sel.innerHTML = autoOpt + tierOpts;

            if (selectedId && tiers.some(t => t.id === selectedId)) {
                sel.value = String(selectedId);
            } else {
                sel.value = '';
            }
        }

        function openAddBudgetModal(accountId) {
            editingBudgetId = null;
            document.getElementById('add-budget-account-id').value = accountId;
            document.getElementById('add-budget-id').value = '';
            document.getElementById('add-budget-name').value = '';
            document.getElementById('add-budget-limit').value = '';
            populateBudgetTierSelect(null);
            document.querySelector('#modal-add-budget h3').innerText = 'Tambah Anggaran Baru';
            document.querySelector('#form-add-budget button[type="submit"]').innerText = 'Tambahkan Anggaran';
            openModal('modal-add-budget');
        }

        function openEditBudgetModal(accountId, budgetId) {
            const acc = accounts.find(a => a.id === accountId);
            const b = acc && acc.budgets ? acc.budgets.find(x => x.id === budgetId) : null;
            if (!b) return;
            editingBudgetId = budgetId;
            document.getElementById('add-budget-account-id').value = accountId;
            document.getElementById('add-budget-id').value = budgetId;
            document.getElementById('add-budget-name').value = b.name;
            document.getElementById('add-budget-limit').value = Number(b.limitBase).toLocaleString('id-ID');
            populateBudgetTierSelect(b.tingkatOtomatis ? null : b.tingkatId);
            document.querySelector('#modal-add-budget h3').innerText = 'Edit Anggaran';
            document.querySelector('#form-add-budget button[type="submit"]').innerText = 'Update Anggaran';
            openModal('modal-add-budget');
        }

        // --- KELOLA TINGKAT ANGGARAN (3 TINGKAT TETAP + PENALTI KUSTOM) ---
        function openManageTiersModal() {
            resetTierForm();
            renderTiersTable();
            openModal('modal-manage-tiers');
        }

        function resetTierForm() {
            editingTierId = null;
            document.getElementById('tier-edit-id').value = '';
            const form = document.getElementById('form-tier');
            if (form) form.classList.add('hidden');
            const nameInput = document.getElementById('tier-name');
            const penaltiInput = document.getElementById('tier-penalti');
            if (nameInput) nameInput.value = '';
            if (penaltiInput) penaltiInput.value = '';
        }

        function editTier(id) {
            const t = tiers.find(x => x.id === id);
            if (!t) return;
            editingTierId = id;
            document.getElementById('tier-edit-id').value = String(id);
            const form = document.getElementById('form-tier');
            if (form) form.classList.remove('hidden');
            const nameInput = document.getElementById('tier-name');
            const penaltiInput = document.getElementById('tier-penalti');
            if (nameInput) nameInput.value = t.nama_tingkat;
            if (penaltiInput) {
                penaltiInput.value = String(t.skor_penalti ?? 5);
                penaltiInput.focus();
            }
        }

        function renderTiersTable() {
            const tbody = document.getElementById('u-tiers-tbody');
            if (!tbody) return;
            if (tiers.length === 0) {
                tbody.innerHTML = `<tr><td colspan="5" class="px-4 py-4 text-center text-slate-400 italic">Belum ada tingkat anggaran.</td></tr>`;
                return;
            }
            tbody.innerHTML = tiers.map(t => {
                const pen = Number(t.skor_penalti ?? 5);
                return `
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3 font-black text-slate-600">${t.urutan}</td>
                        <td class="px-4 py-3 font-bold text-slate-800">
                            ${esc(t.nama_tingkat)}
                            <span class="ml-1.5 text-[10px] bg-indigo-50 text-indigo-700 px-2 py-0.5 rounded-full font-bold">Tetap</span>
                        </td>
                        <td class="px-4 py-3 font-bold text-rose-600">-${esc(String(pen))} poin / hari</td>
                        <td class="px-4 py-3 text-center font-bold text-slate-500">${t.usage_count || 0}</td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <button type="button" data-tier-action="edit" data-tier-id="${t.id}" class="min-h-[44px] text-indigo-600 hover:text-indigo-800 font-bold text-xs px-3 py-2">Ubah Penalti</button>
                        </td>
                    </tr>
                `;
            }).join('');
        }

        document.getElementById('form-tier').onsubmit = async (e) => {
            e.preventDefault();
            if (editingTierId === null) return;
            const rawPenalti = document.getElementById('tier-penalti').value.trim();
            const skor_penalti = parseFloat(rawPenalti);
            if (!Number.isFinite(skor_penalti) || skor_penalti < 0 || skor_penalti > 100) {
                showToast('Skor penalti harus antara 0 sampai 100 poin per hari.', 'error');
                return;
            }

            try {
                const res = await fetch('api/tingkat_anggaran.php?action=update', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id: editingTierId, skor_penalti })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast(data.message, 'success');
                    resetTierForm();
                    await saveAndRefresh();
                    renderTiersTable();
                } else {
                    showToast(data.message, 'error');
                }
            } catch (err) {
                showToast('Gagal menyimpan penalti tingkat anggaran.', 'error');
            }
        };

        // --- ACCORDION BUKU TABUNGAN ---
        function toggleBudgetsDropdown(accId) {
            if (openBudgetsDropdowns.includes(accId)) {
                openBudgetsDropdowns = [];
            } else {
                openBudgetsDropdowns = [accId];
            }
            renderUserAccounts();
        }

        // --- SORTING MECHANISMS ---
        function handleTrxSort(key) {
            if (trxSortKey === key) {
                trxSortOrder = trxSortOrder === 'asc' ? 'desc' : 'asc';
            } else {
                trxSortKey = key;
                trxSortOrder = 'desc';
            }
            renderUserDashboard();
            updateSortIndicators();
            showToast(`Transaksi diurutkan berdasarkan ${key === 'date' ? 'Waktu' : 'Nominal'} (${trxSortOrder === 'asc' ? 'Naik' : 'Turun'})`, 'info');
        }

        function handleUserSort(key) {
            if (userSortKey === key) {
                userSortOrder = userSortOrder === 'asc' ? 'desc' : 'asc';
            } else {
                userSortKey = key;
                userSortOrder = 'desc';
            }
            adminUsersPage = 1;
            saveAndRefresh();
            showToast(`Pengguna diurutkan berdasarkan ${key === 'name' ? 'Nama' : 'Saldo'} (${userSortOrder === 'asc' ? 'Naik' : 'Turun'})`, 'info');
        }

        function getSortedTransactions() {
            return [...transactions].sort((a, b) => {
                let valA, valB;
                if (trxSortKey === 'date') {
                    valA = new Date(a.date).getTime();
                    valB = new Date(b.date).getTime();
                } else if (trxSortKey === 'amount') {
                    valA = a.amount;
                    valB = b.amount;
                }
                return trxSortOrder === 'asc' ? valA - valB : valB - valA;
            });
        }

        function updateSortIndicators() {
            const arrow = trxSortOrder === 'asc' ? ' ▲' : ' ▼';
            safeSetText('sort-recent-date', trxSortKey === 'date' ? arrow : '');
            safeSetText('sort-recent-amount', trxSortKey === 'amount' ? arrow : '');

            const userArrow = userSortOrder === 'asc' ? ' ▲' : ' ▼';
            safeSetText('sort-user-name', userSortKey === 'name' ? userArrow : '');
            safeSetText('sort-user-balance', userSortKey === 'balance' ? userArrow : '');
        }

        // --- FITUR UPLOAD STRUK (Dengan Kompresi Canvas & Cleanup) ---
        function formatFileKb(bytes) {
            return `${Math.max(1, Math.round(bytes / 1024))} KB`;
        }

        function compressReceiptImage(file) {
            return new Promise((resolve, reject) => {
                if (file.type === 'image/svg+xml' || file.size <= 150 * 1024) {
                    const reader = new FileReader();
                    reader.onload = (evt) => resolve({ dataUrl: evt.target.result, approxBytes: file.size, compressed: false });
                    reader.onerror = () => reject(new Error('Gagal membaca file gambar.'));
                    reader.readAsDataURL(file);
                    return;
                }
                const objUrl = URL.createObjectURL(file);
                const img = new Image();
                img.onload = () => {
                    try {
                        const maxDim = 1280;
                        let w = img.naturalWidth || img.width;
                        let h = img.naturalHeight || img.height;
                        if (w > maxDim || h > maxDim) {
                            const scale = Math.min(maxDim / w, maxDim / h);
                            w = Math.max(1, Math.round(w * scale));
                            h = Math.max(1, Math.round(h * scale));
                        }
                        const canvas = document.createElement('canvas');
                        canvas.width = w;
                        canvas.height = h;
                        const ctx = canvas.getContext('2d');
                        ctx.drawImage(img, 0, 0, w, h);
                        let out = canvas.toDataURL('image/webp', 0.78);
                        if (!out.startsWith('data:image/webp')) {
                            out = canvas.toDataURL('image/jpeg', 0.78);
                        }
                        const commaIdx = out.indexOf(',');
                        const approxBytes = commaIdx > -1 ? Math.floor((out.length - commaIdx - 1) * 0.75) : file.size;
                        resolve({ dataUrl: out, approxBytes, compressed: true });
                    } catch (err) {
                        reject(err);
                    } finally {
                        URL.revokeObjectURL(objUrl);
                    }
                };
                img.onerror = () => {
                    URL.revokeObjectURL(objUrl);
                    reject(new Error('File bukan gambar yang valid.'));
                };
                img.src = objUrl;
            });
        }

        function setupReceiptUploadListener() {
            selectedReceiptBase64 = '';
            receiptRemoved = false;
            const receiptInput = document.getElementById('trx-receipt');
            if (receiptInput) {
                receiptInput.addEventListener('change', async function(e) {
                    const file = e.target.files[0];
                    if (!file) return;
                    if (file.size > 10 * 1024 * 1024) {
                        showToast('Ukuran file asli maksimal adalah 10MB.', 'error');
                        this.value = '';
                        return;
                    }
                    try {
                        const result = await compressReceiptImage(file);
                        if (result.approxBytes > 2 * 1024 * 1024) {
                            showToast('Hasil kompresi gambar masih melebihi 2MB. Gunakan foto lain.', 'error');
                            this.value = '';
                            return;
                        }
                        selectedReceiptBase64 = result.dataUrl;
                        receiptRemoved = false;
                        const previewContainer = document.getElementById('trx-receipt-preview-container');
                        const previewImg = document.getElementById('trx-receipt-preview-img');
                        const sizeInfo = document.getElementById('trx-receipt-size-info');
                        if (previewContainer && previewImg) {
                            previewImg.src = selectedReceiptBase64;
                            previewContainer.classList.remove('hidden');
                        }
                        if (sizeInfo) {
                            sizeInfo.innerText = result.compressed
                                ? `Dikompresi otomatis: ${formatFileKb(file.size)} -> ${formatFileKb(result.approxBytes)}`
                                : `Ukuran file: ${formatFileKb(file.size)}`;
                            sizeInfo.classList.remove('hidden');
                        }
                    } catch (err) {
                        showToast(err.message || 'Gagal memproses foto struk.', 'error');
                        this.value = '';
                    }
                });
            }
        }

        function removeSelectedReceipt(markRemoved = true) {
            const receiptInput = document.getElementById('trx-receipt');
            if (receiptInput) receiptInput.value = '';
            selectedReceiptBase64 = '';
            if (markRemoved && editingTrxId !== null) {
                receiptRemoved = true;
            } else if (!markRemoved) {
                receiptRemoved = false;
            }
            const previewContainer = document.getElementById('trx-receipt-preview-container');
            const previewImg = document.getElementById('trx-receipt-preview-img');
            const sizeInfo = document.getElementById('trx-receipt-size-info');
            if (previewContainer) previewContainer.classList.add('hidden');
            if (previewImg) previewImg.src = '';
            if (sizeInfo) {
                sizeInfo.innerText = '';
                sizeInfo.classList.add('hidden');
            }
        }

        function resetTransactionFormUpload() {
            removeSelectedReceipt(false);
        }

        async function viewReceipt(trxId) {
            const idNum = parseInt(trxId, 10);
            const trx = transactions.find(t => t.id === idNum);
            const viewerImg = document.getElementById('receipt-viewer-img');
            if (!viewerImg) return;

            if (trx && trx.receipt) {
                viewerImg.src = String(trx.receipt).startsWith('data:')
                    ? trx.receipt
                    : `api/transaksi.php?action=receipt&id=${idNum}&stream=1`;
                openModal('modal-view-receipt');
                return;
            }

            try {
                const res = await fetch(`api/transaksi.php?action=receipt&id=${idNum}`);
                const data = await res.json();
                if (data.status === 'success' && data.data && data.data.bukti_pengeluaran) {
                    viewerImg.src = data.data.bukti_pengeluaran;
                    openModal('modal-view-receipt');
                } else {
                    showToast('Transaksi ini tidak memiliki bukti struk.', 'error');
                }
            } catch (err) {
                showToast('Gagal memuat bukti struk.', 'error');
            }
        }

        // --- USER KATEGORI (KUSTOM) ---
        function renderUserCategoriesList() {
            const container = document.getElementById('user-categories-list');
            if (!container) return;

            const userCustomCats = categories.filter(c => c.type === 'kustom' && c.id_user === CURRENT_USER_ID);
            container.innerHTML = userCustomCats.map(cat => `
                <span class="inline-flex items-center gap-1 bg-indigo-50 text-indigo-700 text-xs font-bold pl-3 pr-1 py-1 rounded-xl">
                    <span>${esc(cat.name)}</span>
                    <button onclick="deleteUserCategory(${cat.id})" class="min-h-[44px] min-w-[36px] text-indigo-400 hover:text-rose-600 font-bold text-xs flex items-center justify-center" aria-label="Hapus kategori">✕</button>
                </span>
            `).join('');
        }

        document.getElementById('form-user-category').onsubmit = async (e) => {
            e.preventDefault();
            const input = document.getElementById('user-cat-name');
            const name = input.value.trim();

            if (!name) return;

            try {
                const res = await fetch('api/kategori.php?action=create', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ nama_kategori: name })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast(`Kategori kustom "${name}" berhasil ditambahkan!`, 'success');
                    input.value = '';
                    await saveAndRefresh();
                    renderUserCategoriesList();
                } else {
                    showToast(data.message, 'error');
                }
            } catch (err) {
                showToast('Gagal terhubung ke server.', 'error');
            }
        };

        async function deleteUserCategory(id) {
            if (confirm('Hapus kategori kustom ini?')) {
                try {
                    const res = await fetch('api/kategori.php?action=delete', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ id })
                    });
                    const data = await res.json();
                    if (data.status === 'success') {
                        showToast('Kategori berhasil dihapus.', 'info');
                        await saveAndRefresh();
                        renderUserCategoriesList();
                    } else {
                        showToast(data.message, 'error');
                    }
                } catch (err) {
                    showToast('Gagal terhubung ke server.', 'error');
                }
            }
        }

        // --- ADMIN MASTER KATEGORI ---
        function renderAdminMasterCategories() {
            const list = document.getElementById('a-categories-list');
            if (!list) return;

            const masterCats = categories.filter(c => c.type === 'master');
            list.innerHTML = masterCats.map(cat => `
                <tr class="hover:bg-slate-50">
                    <td class="px-6 py-4 font-bold text-slate-800">
                        <span class="flex items-center gap-2">
                            <span class="w-2 h-2 bg-indigo-600 rounded-full"></span>
                            ${esc(cat.name)}
                        </span>
                    </td>
                    <td class="px-6 py-4 text-xs font-semibold text-slate-400">
                        Dibuat: ${esc(formatDate(cat.createdAt))}
                    </td>
                    <td class="px-6 py-4 text-right">
                        <button onclick="deleteAdminCategory(${cat.id})" class="text-slate-300 hover:text-rose-500 p-2"><i data-lucide="trash-2" class="w-4 h-4"></i></button>
                    </td>
                </tr>
            `).join('');
            lucide.createIcons();
        }

        document.getElementById('form-admin-category').onsubmit = async (e) => {
            e.preventDefault();
            const input = document.getElementById('admin-cat-name');
            const name = input.value.trim();

            if (!name) return;

            try {
                const res = await fetch('api/kategori.php?action=create_master', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ nama_kategori: name })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast('Kategori Master Global berhasil ditambahkan!', 'success');
                    input.value = '';
                    await saveAndRefresh();
                    renderAdminMasterCategories();
                } else {
                    showToast(data.message, 'error');
                }
            } catch (err) {
                showToast('Gagal terhubung ke server.', 'error');
            }
        };

        async function deleteAdminCategory(id) {
            if (confirm('Hapus kategori master global ini?')) {
                try {
                    const res = await fetch('api/kategori.php?action=delete', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ id })
                    });
                    const data = await res.json();
                    if (data.status === 'success') {
                        showToast('Kategori Master berhasil dihapus.', 'info');
                        await saveAndRefresh();
                        renderAdminMasterCategories();
                    } else {
                        showToast(data.message, 'error');
                    }
                } catch (err) {
                    showToast('Gagal terhubung ke server.', 'error');
                }
            }
        }

        // --- MANAGE ANGGARAN ---
        document.getElementById('form-add-budget').onsubmit = async (e) => {
            e.preventDefault();
            const accountId = parseInt(document.getElementById('add-budget-account-id').value, 10);
            const name = document.getElementById('add-budget-name').value.trim();
            const limit = getRawNumberValue('add-budget-limit');
            const tingkatId = parseInt(document.getElementById('add-budget-tingkat').value, 10) || null;

            if (!name || limit <= 0) return;

            // Validasi client-side memakai limit dasar terhadap saldo saat ini
            const targetAcc = accounts.find(a => a.id === accountId);
            if (targetAcc && limit > targetAcc.current) {
                showToast(`Gagal: Batas anggaran (${formatIDR(limit)}) melebihi saldo saat ini (${formatIDR(targetAcc.current)}) dari buku tabungan.`, 'error');
                return;
            }

            try {
                let url = 'api/anggaran.php?action=create';
                let payload = {
                    buku_tabungan_id: accountId,
                    nama_anggaran: name,
                    batas_limit: limit,
                    tingkat_id: tingkatId
                };

                if (editingBudgetId !== null) {
                    url = 'api/anggaran.php?action=update';
                    payload.id = editingBudgetId;
                }

                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast(editingBudgetId !== null ? `Anggaran "${name}" berhasil diperbarui!` : `Anggaran "${name}" berhasil ditambahkan!`, 'success');
                    closeModal('modal-add-budget');
                    e.target.reset();
                    editingBudgetId = null;
                    await saveAndRefresh();
                } else {
                    showToast(data.message, 'error');
                }
            } catch (err) {
                showToast('Gagal terhubung ke server.', 'error');
            }
        };

        async function deleteBudget(accountId, budgetId) {
            if (confirm('Hapus anggaran ini? Transaksi yang sudah dialokasikan akan dipindahkan ke kategori Bebas.')) {
                try {
                    const res = await fetch('api/anggaran.php?action=delete', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ id: budgetId })
                    });
                    const data = await res.json();
                    if (data.status === 'success') {
                        showToast('Anggaran telah dihapus.', 'info');
                        await saveAndRefresh();
                    } else {
                        showToast(data.message, 'error');
                    }
                } catch (err) {
                    showToast('Gagal terhubung ke server.', 'error');
                }
            }
        }

        // --- ACCOUNT & TRANSAKSI (v2 B1) ---
        function openCreateAccountModal() {
            const form = document.getElementById('form-account');
            if (form) form.reset();
            const editEl = document.getElementById('acc-edit-id');
            if (editEl) editEl.value = '';
            safeSetText('modal-account-title', 'Buku Tabungan Baru');
            safeSetText('acc-submit-btn', 'Simpan Akun');
            const prevEl = document.getElementById('acc-balance-preview');
            if (prevEl) prevEl.classList.add('hidden');
            openModal('modal-account');
        }

        function openEditAccountModal(accId) {
            const acc = accounts.find(a => a.id === accId);
            if (!acc) return;
            const editEl = document.getElementById('acc-edit-id');
            if (editEl) editEl.value = String(acc.id);
            document.getElementById('acc-name').value = acc.name;
            document.getElementById('acc-balance').value = Number(acc.initial).toLocaleString('id-ID');
            safeSetText('modal-account-title', 'Edit Buku Tabungan');
            safeSetText('acc-submit-btn', 'Simpan Perubahan');
            updateAccountBalancePreview();
            openModal('modal-account');
        }

        function updateAccountBalancePreview() {
            const prevEl = document.getElementById('acc-balance-preview');
            const editId = parseInt(document.getElementById('acc-edit-id')?.value || '0', 10);
            if (!prevEl || !editId) {
                if (prevEl) prevEl.classList.add('hidden');
                return;
            }
            const acc = accounts.find(a => a.id === editId);
            if (!acc) {
                prevEl.classList.add('hidden');
                return;
            }
            const totalSpent = Math.max(0, acc.initial - acc.current);
            const newInitial = getRawNumberValue('acc-balance');
            const projected = newInitial - totalSpent;
            prevEl.classList.remove('hidden');
            if (projected < 0) {
                prevEl.className = 'text-xs font-bold px-4 py-2.5 rounded-xl bg-rose-50 text-rose-700 border border-rose-200';
                prevEl.innerText = `Proyeksi saldo saat ini menjadi ${formatIDR(projected)} (terpakai ${formatIDR(totalSpent)}) — saldo awal terlalu kecil.`;
            } else {
                prevEl.className = 'text-xs font-bold px-4 py-2.5 rounded-xl bg-indigo-50 text-indigo-700 border border-indigo-100';
                prevEl.innerText = `Proyeksi saldo saat ini: ${formatIDR(projected)} (terpakai ${formatIDR(totalSpent)})`;
            }
        }

        document.getElementById('form-account').onsubmit = async (e) => {
            e.preventDefault();
            const editId = parseInt(document.getElementById('acc-edit-id')?.value || '0', 10);
            const name = document.getElementById('acc-name').value.trim();
            const balance = getRawNumberValue('acc-balance');

            if (!name || balance < 0) return;

            const isEdit = editId > 0;
            const url = isEdit ? 'api/buku_tabungan.php?action=update' : 'api/buku_tabungan.php';
            const payload = isEdit
                ? { id: editId, nama_buku: name, saldo_awal: balance }
                : { nama_buku: name, saldo_awal: balance };

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast(data.message || 'Buku tabungan berhasil disimpan!', 'success');
                    closeModal('modal-account');
                    e.target.reset();
                    await saveAndRefresh();
                } else {
                    showToast(data.message, 'error');
                }
            } catch (err) {
                showToast('Gagal terhubung ke server.', 'error');
            }
        };

        async function deleteTransaction(id) {
            if (confirm('Apakah Anda yakin ingin menghapus transaksi ini? Saldo tabungan akan dikembalikan.')) {
                try {
                    const res = await fetch('api/transaksi.php?action=delete', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({ id })
                    });
                    const data = await res.json();
                    if (data.status === 'success') {
                        showToast(data.message, 'info');
                        transactions = transactions.filter(t => t.id !== id);
                        renderUserDashboard();
                        await saveAndRefresh();
                        if (activeCalendarDay && !document.getElementById('modal-calendar-day')?.classList.contains('hidden')) {
                            openCalendarDayModal(activeCalendarDay);
                        }
                    } else {
                        showToast(data.message, 'error');
                    }
                } catch (err) {
                    showToast('Gagal menghapus transaksi dari server.', 'error');
                }
            }
        }

        // --- FITUR EDIT TRANSAKSI (ATOMIK) ---
        async function editTransaction(id) {
            let trx = transactions.find(t => t.id === id);
            if (!trx && calendarData && Array.isArray(calendarData.transaksi)) {
                const ct = calendarData.transaksi.find(x => x.id === id);
                if (ct) {
                    trx = {
                        id: ct.id,
                        accountId: ct.buku_tabungan_id,
                        budgetId: ct.anggaran_id ?? 'free',
                        categoryId: ct.kategori_id,
                        category: ct.kategori,
                        date: ct.tanggal,
                        note: ct.keterangan,
                        amount: ct.nominal,
                        importance: ct.prioritas,
                        receipt: null,
                        adaStruk: Boolean(ct.ada_struk)
                    };
                }
            }
            if (!trx) return;

            editingTrxId = id;
            document.getElementById('trx-note').value = trx.note;

            const amountInput = document.getElementById('trx-amount');
            amountInput.value = Number(trx.amount).toLocaleString('id-ID');

            document.getElementById('trx-category').value = trx.category || categories.find(c => c.id === trx.categoryId)?.name || '';
            setTrxImportance(trx.importance || 'Kebutuhan');
            document.getElementById('trx-account').value = trx.accountId;

            applyTrxDateBounds();
            document.getElementById('trx-date').value = trx.date || toLocalDateStr(new Date());
            handleTrxDateOrAccountChange();
            document.getElementById('trx-budget').value = trx.budgetId ?? 'free';

            let receiptSrc = trx.receipt || '';
            if (receiptSrc && !String(receiptSrc).startsWith('data:')) {
                receiptSrc = `api/transaksi.php?action=receipt&id=${id}&stream=1`;
            }
            if (!receiptSrc && trx.adaStruk) {
                try {
                    const rRes = await fetch(`api/transaksi.php?action=receipt&id=${id}`);
                    const rJson = await rRes.json();
                    if (rJson.status === 'success' && rJson.data && rJson.data.bukti_pengeluaran) {
                        receiptSrc = rJson.data.bukti_pengeluaran;
                    }
                } catch (e) {}
            }

            const previewContainer = document.getElementById('trx-receipt-preview-container');
            const previewImg = document.getElementById('trx-receipt-preview-img');
            const sizeInfo = document.getElementById('trx-receipt-size-info');
            document.getElementById('trx-receipt').value = '';
            selectedReceiptBase64 = '';
            receiptRemoved = false;
            if (sizeInfo) {
                sizeInfo.innerText = '';
                sizeInfo.classList.add('hidden');
            }
            if (receiptSrc) {
                if (previewContainer && previewImg) {
                    previewImg.src = receiptSrc;
                    previewContainer.classList.remove('hidden');
                }
            } else {
                if (previewContainer) previewContainer.classList.add('hidden');
                if (previewImg) previewImg.src = '';
            }

            const details = document.getElementById('trx-extra-details');
            if (details) details.open = Boolean(receiptSrc);

            document.querySelector('#modal-transaction h3').innerText = 'Edit Pengeluaran';
            document.querySelector('#form-transaction button[type="submit"]').innerText = 'Update Pengeluaran';

            openModal('modal-transaction');
        }

        document.getElementById('form-transaction').onsubmit = async (e) => {
            e.preventDefault();
            const note = document.getElementById('trx-note').value;
            const amount = getRawNumberValue('trx-amount');
            const categoryName = document.getElementById('trx-category').value;
            const importance = document.getElementById('trx-importance').value;
            const accountId = parseInt(document.getElementById('trx-account').value, 10);
            const budgetIdVal = document.getElementById('trx-budget').value;
            const trxDate = document.getElementById('trx-date').value || toLocalDateStr(new Date());

            const selectedCat = categories.find(c => c.name === categoryName) || categories[0];
            if (!selectedCat) {
                showToast('Kategori tidak ditemukan.', 'error');
                return;
            }
            const targetBudgetId = budgetIdVal === 'free' ? null : parseInt(budgetIdVal, 10);

            const payload = {
                buku_tabungan_id: accountId,
                anggaran_id: targetBudgetId,
                kategori_id: selectedCat.id,
                tanggal_transaksi: trxDate,
                keterangan: note,
                nominal: amount,
                prioritas: importance
            };

            let url = 'api/transaksi.php?action=create';
            if (editingTrxId !== null) {
                url = 'api/transaksi.php?action=update';
                payload.id = editingTrxId;
                if (receiptRemoved) {
                    payload.hapus_bukti = true;
                } else if (selectedReceiptBase64) {
                    payload.bukti_pengeluaran = selectedReceiptBase64;
                }
            } else {
                payload.bukti_pengeluaran = selectedReceiptBase64;
            }

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify(payload)
                });
                const data = await res.json();

                if (data.status === 'success') {
                    try {
                        localStorage.setItem('ssju_last_acc', String(accountId));
                        localStorage.setItem('ssju_last_budget', String(budgetIdVal));
                        localStorage.setItem('ssju_last_cat', categoryName);
                    } catch (errStore) {}

                    if (Array.isArray(data.new_notifications) && data.new_notifications.length > 0) {
                        showToast(`${data.message} (${data.new_notifications[0].judul})`, 'info');
                    } else {
                        showToast(data.message, 'success');
                    }

                    selectedReceiptBase64 = '';
                    receiptRemoved = false;
                    editingTrxId = null;
                    calendarMonth = trxDate.slice(0, 7);
                    closeModal('modal-transaction');
                    e.target.reset();
                    setTrxImportance('Kebutuhan');
                    await saveAndRefresh();
                } else {
                    showToast(data.message, 'error');
                }
            } catch (err) {
                showToast('Gagal mencatat transaksi ke server.', 'error');
            }
        };

        // --- SAFE DOM MANIPULATION HELPERS ---
        function safeSetText(id, val) {
            const el = document.getElementById(id);
            if (el) el.innerText = val;
        }

        function safeSetHTML(id, val) {
            const el = document.getElementById(id);
            if (el) el.innerHTML = val;
        }

        // --- COLLAPSIBLE DASHBOARD SECTIONS & MONTHLY CHART ---
        function setDashCollapseVisual(key, expanded) {
            const bodyId = key === 'insights' ? 'u-dash-insights-body' : 'u-composition-card';
            const lblId = key === 'insights' ? 'lbl-toggle-dash-insights' : 'lbl-toggle-dash-comp';
            const icoId = key === 'insights' ? 'ico-toggle-dash-insights' : 'ico-toggle-dash-comp';
            const body = document.getElementById(bodyId);
            const lbl = document.getElementById(lblId);
            const ico = document.getElementById(icoId);
            if (body) body.classList.toggle('hidden', !expanded);
            if (lbl) lbl.innerText = expanded ? 'Sembunyikan' : 'Tampilkan';
            if (ico) ico.style.transform = expanded ? 'rotate(180deg)' : 'rotate(0deg)';
        }

        function toggleDashSection(key) {
            const storageKey = key === 'insights' ? 'ssju_dash_show_insights' : 'ssju_dash_show_comp';
            const bodyId = key === 'insights' ? 'u-dash-insights-body' : 'u-composition-card';
            const body = document.getElementById(bodyId);
            const nextExpanded = body ? body.classList.contains('hidden') : false;
            try {
                localStorage.setItem(storageKey, nextExpanded ? '1' : '0');
            } catch (e) {}
            setDashCollapseVisual(key, nextExpanded);
        }

        function initDashCollapsibles() {
            try {
                setDashCollapseVisual('insights', localStorage.getItem('ssju_dash_show_insights') === '1');
                setDashCollapseVisual('comp', localStorage.getItem('ssju_dash_show_comp') === '1');
            } catch (e) {
                setDashCollapseVisual('insights', false);
                setDashCollapseVisual('comp', false);
            }
        }

        function renderUserMonthlyChart() {
            const chartEl = document.getElementById('user-monthly-chart');
            if (!chartEl) return;

            const trendObj = userOverviewData && userOverviewData.monthly_daily_trend ? userOverviewData.monthly_daily_trend : null;
            const days = (trendObj && Array.isArray(trendObj.items)) ? trendObj.items : [];
            const metaEl = document.getElementById('user-monthly-chart-meta');
            const totalEl = document.getElementById('user-monthly-total');

            if (days.length === 0) {
                chartEl.innerHTML = `<p class="text-xs text-slate-400 italic py-6">Belum ada data grafik bulanan.</p>`;
                if (totalEl) totalEl.innerText = formatIDR(0);
                return;
            }

            const totalMonth = days.reduce((s, d) => s + Number(d.amount || 0), 0);
            if (totalEl) totalEl.innerText = formatIDR(totalMonth);
            if (metaEl && trendObj && trendObj.periode) {
                metaEl.innerText = `Tren pengeluaran harian sepanjang ${getMonthNameID(trendObj.periode)}.`;
            }

            const maxVal = Math.max(...days.map(d => Number(d.amount || 0)), 50000);
            const isCompact = (chartEl.clientWidth > 0 && chartEl.clientWidth < 460) || (typeof window !== 'undefined' && window.innerWidth < 520);
            const svgW = isCompact ? 460 : 760;
            const svgH = 195;
            const padL = isCompact ? 78 : 76;
            const padR = 16;
            const padT = 20;
            const padB = 30;
            const chartW = svgW - padL - padR;
            const chartH = svgH - padT - padB;
            const axisFont = isCompact ? 11 : 10.5;
            const n = days.length;
            const slotW = chartW / Math.max(1, n);
            const barW = Math.max(4, Math.min(18, slotW * 0.65));

            let barsHtml = '';
            let xLabelsHtml = '';
            days.forEach((d, idx) => {
                const amt = Number(d.amount || 0);
                const xCenter = padL + slotW * idx + slotW / 2;
                const barH = amt > 0 ? Math.max(3, (amt / maxVal) * chartH) : 2;
                const x = xCenter - barW / 2;
                const y = padT + chartH - barH;
                const fill = amt > 0 ? '#4f46e5' : '#e2e8f0';
                const dayNum = Number(d.day || idx + 1);

                barsHtml += `
                    <g class="group/bar cursor-pointer">
                        <rect x="${x}" y="${y}" width="${barW}" height="${barH}" rx="3" fill="${fill}" class="transition-opacity group-hover/bar:opacity-80" />
                        <title>${esc(d.date || '')}: ${esc(formatIDR(amt))}</title>
                    </g>
                `;

                if (dayNum === 1 || dayNum % 5 === 0 || dayNum === n) {
                    xLabelsHtml += `<text x="${xCenter}" y="${svgH - 8}" fill="#64748b" font-size="${axisFont}" font-weight="bold" text-anchor="middle">${dayNum}</text>`;
                }
            });

            chartEl.innerHTML = `
                <svg viewBox="0 0 ${svgW} ${svgH}" class="w-full h-auto font-sans">
                    <line x1="${padL}" y1="${padT}" x2="${svgW - padR}" y2="${padT}" stroke="#f1f5f9" stroke-width="1" />
                    <line x1="${padL}" y1="${padT + chartH / 2}" x2="${svgW - padR}" y2="${padT + chartH / 2}" stroke="#f1f5f9" stroke-width="1" stroke-dasharray="4" />
                    <line x1="${padL}" y1="${padT + chartH}" x2="${svgW - padR}" y2="${padT + chartH}" stroke="#e2e8f0" stroke-width="1" />
                    <text x="${padL - 8}" y="${padT + 4}" fill="#64748b" font-size="${axisFont}" font-weight="bold" text-anchor="end">${esc(formatIDR(maxVal))}</text>
                    <text x="${padL - 8}" y="${padT + chartH / 2 + 4}" fill="#64748b" font-size="${axisFont}" font-weight="bold" text-anchor="end">${esc(formatIDR(maxVal / 2))}</text>
                    <text x="${padL - 8}" y="${padT + chartH + 4}" fill="#64748b" font-size="${axisFont}" font-weight="bold" text-anchor="end">Rp 0</text>
                    ${barsHtml}
                    ${xLabelsHtml}
                </svg>
            `;
        }

        // --- REFRESH DISPLAY ---
        function updateAllUI() {
            renderUserDashboard();
            renderUserMonthlyChart();
            renderUserAccounts();
            renderUserIncomes();
            renderExpenseCalendar();
            renderUserNotifications();
            renderUserLedger();
            populateSelectOptions();
            updateSortIndicators();
            renderSidebars();
        }

        function getMonthNameID(periodeStr) {
            if (!periodeStr) return '';
            const [y, m] = periodeStr.split('-').map(Number);
            if (!y || !m) return periodeStr;
            return new Date(y, m - 1, 1).toLocaleDateString('id-ID', { month: 'long', year: 'numeric' });
        }

        function renderUserDashboard() {
            const currentTotalBal = accounts.reduce((s, a) => s + a.current, 0);
            const now = new Date();
            const monthStartStr = toLocalDateStr(new Date(now.getFullYear(), now.getMonth(), 1));
            const monthlyExpense = transactions
                .filter(t => (t.date || '') >= monthStartStr)
                .reduce((s, t) => s + t.amount, 0);
            const totalBudgetLimits = accounts.reduce(
                (sum, a) => sum + (a.budgets ? a.budgets.reduce((s, b) => s + b.limit, 0) : 0),
                0
            );

            // 1. Kartu Skor Kesehatan Finansial v2 (D1)
            const hScore = document.getElementById('u-health-score');
            const hBadge = document.getElementById('u-health-status-badge');
            const hConf = document.getElementById('u-health-confidence-badge');
            const hPeriod = document.getElementById('u-health-period-meta');
            const hPrev = document.getElementById('u-health-prev-line');
            const hNotes = document.getElementById('u-health-notes');
            const hInd = document.getElementById('u-health-indicators');
            const hPenalties = document.getElementById('u-health-penalties');
            const hRec = document.getElementById('u-health-recommendations');

            if (healthData) {
                const score = healthData.score;
                const st = healthData.status || 'Belum ada data';
                if (hScore) {
                    hScore.innerText = score === null ? '—' : String(score);
                    hScore.className = 'text-5xl font-black leading-none ' + (
                        st === 'Sehat' ? 'text-emerald-600' :
                        st === 'Waspada' ? 'text-amber-500' :
                        st === 'Kritis' ? 'text-rose-600' : 'text-slate-400'
                    );
                }
                if (hBadge) {
                    hBadge.innerText = st;
                    hBadge.className = 'px-3 py-1 rounded-full text-xs font-black uppercase ' + (
                        st === 'Sehat' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' :
                        st === 'Waspada' ? 'bg-amber-50 text-amber-700 border border-amber-200' :
                        st === 'Kritis' ? 'bg-rose-50 text-rose-700 border border-rose-200' :
                        'bg-slate-100 text-slate-500'
                    );
                }
                if (hConf) {
                    const conf = healthData.keyakinan || '';
                    if (conf && score !== null) {
                        hConf.classList.remove('hidden');
                        hConf.innerText = `Keyakinan ${conf}`;
                        hConf.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-bold border ' + (
                            conf === 'Tinggi' ? 'bg-indigo-50 text-indigo-700 border-indigo-200' :
                            conf === 'Sedang' ? 'bg-slate-100 text-slate-700 border-slate-200' :
                            'bg-amber-50 text-amber-700 border-amber-200'
                        );
                    } else {
                        hConf.classList.add('hidden');
                    }
                }
                if (hPeriod) {
                    hPeriod.innerText = `Hari ke-${healthData.hari_ke} dari ${healthData.hari_total}, ${getMonthNameID(healthData.periode)}`;
                }
                if (hPrev) {
                    if (healthData.skor_bulan_lalu && healthData.skor_bulan_lalu.score !== null) {
                        hPrev.classList.remove('hidden');
                        hPrev.innerText = `Bulan lalu (${healthData.skor_bulan_lalu.periode}): ${healthData.skor_bulan_lalu.score} (${healthData.skor_bulan_lalu.status})`;
                    } else {
                        hPrev.classList.add('hidden');
                    }
                }
                if (hNotes) {
                    const notes = [];
                    if (healthData.guardrail) {
                        notes.push('Guardrail aktif: skor dibatasi maksimal 39 karena total saldo tabungan habis/minus.');
                    }
                    if (notes.length > 0) {
                        hNotes.classList.remove('hidden');
                        hNotes.innerHTML = notes.map(n => `<span class="inline-block mr-2">• ${esc(n)}</span>`).join('');
                    } else {
                        hNotes.classList.add('hidden');
                        hNotes.innerHTML = '';
                    }
                }
                if (hInd && healthData.indicators) {
                    const s1Det = healthData.saldo_sisa_detail || null;
                    const angDet = Array.isArray(healthData.anggaran_detail) ? healthData.anggaran_detail : [];
                    const pinjamAng = angDet.filter(a => Number(a.hari_pinjam || 0) > 0);
                    const totalPinjamAng = pinjamAng.reduce((s, a) => s + Number(a.hari_pinjam || 0), 0);

                    let saldoSub = '';
                    if (s1Det && healthData.score !== null) {
                        const jatahTxt = formatIDR(s1Det.jatah_harian || 0);
                        saldoSub = s1Det.hari_pinjam > 0
                            ? `Jatah bebas ${jatahTxt}/hari · Pinjam ${s1Det.hari_pinjam} hari (pulih jika menahan belanja bebas ${s1Det.hari_pinjam} hari)`
                            : `Jatah bebas ${jatahTxt}/hari · Terpakai ${s1Det.hari_terpakai || 0} hari jatah`;
                    }
                    let angSub = '';
                    if (angDet.length > 0) {
                        angSub = pinjamAng.length > 0
                            ? `${pinjamAng.length} pos meminjam total ${totalPinjamAng} hari masa depan (-5 poin/hari)`
                            : `Semua ${angDet.length} pos anggaran sesuai jatah harian`;
                    }
                    let kompSub = '';
                    if (Array.isArray(tiers) && tiers.length > 0) {
                        kompSub = 'Penalti aktif: ' + tiers.map(t => `${t.nama_tingkat} -${t.skor_penalti ?? 5}`).join(', ') + ' poin/hari';
                    }

                    const defs = [
                        { key: 'saldo', label: 'Ketahanan Saldo & Dana Sisa (35%)', sub: saldoSub },
                        { key: 'anggaran', label: 'Kepatuhan Jatah Harian Anggaran (40%)', sub: angSub },
                        { key: 'komposisi', label: 'Komposisi Prioritas Pengeluaran (25%)', sub: kompSub },
                    ];
                    hInd.innerHTML = defs.map(d => {
                        const ind = healthData.indicators[d.key] || { score: null, available: false };
                        if (!ind.available || ind.score === null) {
                            return `
                                <div class="space-y-1">
                                    <div class="flex justify-between text-xs font-bold text-slate-500">
                                        <span>${esc(d.label)}</span>
                                        <span class="text-slate-400 italic">Belum ada data</span>
                                    </div>
                                    <div class="w-full bg-slate-100 h-2 rounded-full"></div>
                                </div>
                            `;
                        }
                        const val = Math.round(ind.score);
                        const strength = val >= 70 ? 'Kuat' : (val < 50 ? 'Lemah' : 'Cukup');
                        const barColor = val >= 70 ? 'bg-emerald-500' : (val < 50 ? 'bg-rose-500' : 'bg-amber-500');
                        const txtColor = val >= 70 ? 'text-emerald-700' : (val < 50 ? 'text-rose-600' : 'text-amber-600');
                        const kontribTxt = ind.kontribusi !== null && ind.kontribusi !== undefined ? ` · +${ind.kontribusi} poin` : '';
                        return `
                            <div class="space-y-1">
                                <div class="flex justify-between text-xs font-bold gap-2">
                                    <span class="text-slate-700">${esc(d.label)}</span>
                                    <span class="${txtColor} text-right">${val}/100 · ${strength}${esc(kontribTxt)}</span>
                                </div>
                                <div class="w-full bg-slate-100 h-2 rounded-full overflow-hidden">
                                    <div class="${barColor} h-full transition-all duration-500" style="width: ${Math.min(100, Math.max(0, val))}%"></div>
                                </div>
                                ${d.sub ? `<p class="text-[11px] text-slate-400 font-medium">${esc(d.sub)}</p>` : ''}
                            </div>
                        `;
                    }).join('');
                }
                if (hPenalties) {
                    const pens = Array.isArray(healthData.penyebab_turun) ? healthData.penyebab_turun.slice(0, 3) : [];
                    if (pens.length === 0) {
                        hPenalties.innerHTML = '';
                        hPenalties.classList.add('hidden');
                    } else {
                        hPenalties.classList.remove('hidden');
                        hPenalties.innerHTML = `
                            <p class="text-[11px] font-black text-rose-700 uppercase tracking-wider mb-1">Penyebab Skor Turun</p>
                            <ul class="space-y-1 text-xs text-slate-700">
                                ${pens.map(p => `
                                    <li class="flex justify-between items-center gap-2">
                                        <span>${esc(p.sumber)} <span class="text-[11px] text-slate-400">(${esc(p.jenis)})</span></span>
                                        <span class="font-black text-rose-600">-${esc(p.poin_hilang)} poin</span>
                                    </li>
                                `).join('')}
                            </ul>
                        `;
                    }
                }
                if (hRec) {
                    const recs = Array.isArray(healthData.rekomendasi) ? healthData.rekomendasi : [];
                    hRec.innerHTML = recs.slice(0, 3).map(r => `
                        <li class="flex items-start gap-2">
                            <span class="text-indigo-500 font-black mt-0.5">•</span>
                            <span>${esc(r)}</span>
                        </li>
                    `).join('');
                }
            }

            safeSetText('u-stat-balance', formatIDR(currentTotalBal));
            safeSetText('u-stat-expense', formatIDR(monthlyExpense));
            safeSetText('u-stat-budget-used', formatIDR(totalBudgetLimits));

            const needs = transactions.filter(t => t.importance === 'Kebutuhan').reduce((s, t) => s + t.amount, 0);
            const wants = transactions.filter(t => t.importance === 'Keinginan').reduce((s, t) => s + t.amount, 0);
            safeSetText('u-stat-needs', formatIDR(needs));
            safeSetText('u-stat-wants', formatIDR(wants));

            // 2. Kartu Komposisi Pengeluaran 30 Hari per Tingkat
            const compCard = document.getElementById('u-composition-card');
            if (compCard) {
                const komp = healthData && Array.isArray(healthData.komposisi_tingkat) ? healthData.komposisi_tingkat : [];
                const totalKomp = komp.reduce((s, k) => s + Number(k.spent || 0), 0);
                if (komp.length === 0 || totalKomp <= 0) {
                    compCard.innerHTML = `<p class="text-xs text-slate-400 italic py-4">Belum ada pengeluaran dalam 30 hari terakhir.</p>`;
                } else {
                    const palette = ['bg-indigo-600', 'bg-amber-500', 'bg-rose-500', 'bg-teal-500', 'bg-purple-500'];
                    const stackedHtml = `
                        <div class="w-full h-4 rounded-full overflow-hidden flex bg-slate-100">
                            ${komp.map((k, idx) => k.porsi > 0 ? `<div class="${palette[idx % palette.length]} h-full" style="width:${k.porsi}%" title="${esc(k.nama || k.tingkat || '')}: ${k.porsi}%"></div>` : '').join('')}
                        </div>
                    `;
                    const legendHtml = komp.map((k, idx) => {
                        const tierLabel = k.nama || k.tingkat || '';
                        const pen = k.skor_penalti ?? 5;
                        return `
                            <div class="flex items-center justify-between text-xs py-1">
                                <span class="flex items-center gap-2 font-bold text-slate-700">
                                    <span class="w-2.5 h-2.5 rounded-full ${palette[idx % palette.length]}"></span>
                                    ${esc(tierLabel)}
                                    <span class="text-[11px] text-rose-500 font-semibold">(-${esc(String(pen))}/hari)</span>
                                </span>
                                <span class="font-black text-slate-800">${k.porsi}% <span class="text-slate-400 font-semibold">(${formatIDR(k.spent)})</span></span>
                            </div>
                        `;
                    }).join('');
                    compCard.innerHTML = stackedHtml + `<div class="space-y-1 pt-2">${legendHtml}</div>`;
                }
            }

            const list = document.getElementById('u-recent-list');
            if (list) {
                const sortedTrx = getSortedTransactions();
                list.innerHTML = sortedTrx.slice(0, 5).map(t => `
                    <tr>
                        <td class="px-6 py-4">
                            <div class="flex items-center gap-2">
                                <b>${esc(t.note)}</b>
                                ${t.receipt ? `<button type="button" data-receipt-id="${t.id}" class="text-indigo-600 hover:text-indigo-800 focus:outline-none min-h-[44px] min-w-[36px] inline-flex items-center justify-center" title="Lihat Struk"><i data-lucide="image" class="w-4 h-4 inline"></i></button>` : ''}
                            </div>
                            <small class="text-slate-400 font-semibold">${esc(t.accountName)}</small>
                            <span class="text-[10px] text-indigo-500 font-bold ml-1">${esc(formatDate(t.date))}</span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <span class="bg-indigo-50 text-indigo-700 font-bold px-2 py-1 rounded-lg text-[10px] mr-2">${esc(t.category)}</span>
                            <span class="font-black text-rose-500">-${formatIDR(t.amount)}</span>
                        </td>
                    </tr>
                `).join('');
            }
            lucide.createIcons();
        }

        function renderUserAccounts() {
            const grid = document.getElementById('u-accounts-grid');
            if (!grid) return;
            grid.innerHTML = accounts.map(acc => {
                const isOpen = openBudgetsDropdowns.includes(acc.id);
                let budgetsListHtml = '';

                if (acc.budgets && acc.budgets.length > 0) {
                    budgetsListHtml = acc.budgets.map(b => {
                        const spent = b.spent;
                        const remaining = b.limit - spent;
                        const isCritical = b.paceStatus === 'Terlampaui' || b.paceStatus === 'Kritis' || (b.limit > 0 && remaining < 0.1 * b.limit);
                        const isWarn = !isCritical && b.paceStatus === 'Waspada';
                        const usagePerc = b.limit > 0 ? Math.min(100, Math.round((spent / b.limit) * 100)) : 0;

                        const cardBgClass = isCritical
                            ? 'bg-rose-50/75 border-rose-200 text-rose-800'
                            : (isWarn ? 'bg-amber-50/75 border-amber-200 text-amber-800' : 'bg-slate-50 border-slate-100 text-slate-700');
                        const progressBgClass = isCritical ? 'bg-rose-600' : (isWarn ? 'bg-amber-500' : 'bg-indigo-600');
                        const textBadgeClass = isCritical ? 'text-rose-600' : (isWarn ? 'text-amber-700' : 'text-slate-500');
                        const tierLabel = b.tingkatOtomatis
                            ? `${b.tingkatName || 'Tersier'} (otomatis)`
                            : (b.tingkatName || 'Tersier');
                        const tierCls = b.tingkatOtomatis
                            ? 'bg-slate-100 text-slate-500 border border-slate-200 px-1.5 py-0.5 rounded text-[10px] font-bold'
                            : 'bg-white/80 text-indigo-700 border border-indigo-100 px-1.5 py-0.5 rounded text-[10px] font-black';

                        return `
                            <div class="${cardBgClass} p-3 rounded-2xl border space-y-2 relative group/item">
                                <div class="flex justify-between items-center text-[11px] font-bold gap-2">
                                    <span class="truncate flex items-center gap-1.5">
                                        <span>${esc(b.name)}</span>
                                        <span class="${tierCls}">${esc(tierLabel)}</span>
                                    </span>
                                    <div class="flex gap-1 flex-shrink-0">
                                        <button type="button" data-action="edit-budget" data-acc-id="${acc.id}" data-budget-id="${b.id}" class="min-h-[44px] min-w-[44px] text-slate-500 hover:text-indigo-600 text-xs font-black transition-colors px-2 flex items-center justify-center">Edit</button>
                                        <button type="button" data-action="delete-budget" data-acc-id="${acc.id}" data-budget-id="${b.id}" class="min-h-[44px] min-w-[44px] text-slate-500 hover:text-rose-600 text-xs font-black transition-colors px-2 flex items-center justify-center">Hapus</button>
                                    </div>
                                </div>
                                <div class="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden">
                                    <div class="h-full ${progressBgClass}" style="width: ${usagePerc}%"></div>
                                </div>
                                <div class="flex justify-between text-[11px] font-bold ${textBadgeClass}">
                                    <span>Pakai: ${formatIDR(spent)}</span>
                                    <span>Limit: ${formatIDR(b.limit)}</span>
                                </div>
                                ${b.carry > 0 ? `<div class="text-[10px] text-indigo-600 font-semibold">Limit dasar ${formatIDR(b.limitBase)} + sisa bulan lalu ${formatIDR(b.carry)}</div>` : ''}
                                ${b.paceStatus && b.paceStatus !== 'Normal' ? `<div class="text-[10px] font-extrabold uppercase tracking-wide ${isCritical ? 'text-rose-600' : 'text-amber-700'}">Laju: ${esc(b.paceStatus)}</div>` : ''}
                            </div>
                        `;
                    }).join('');
                } else {
                    budgetsListHtml = `<p class="text-xs text-slate-400 italic py-2">Belum ada anggaran ditambahkan.</p>`;
                }

                return `
                    <div class="${isOpen ? 'bg-white rounded-t-3xl rounded-b-none border border-b-0 border-indigo-300 shadow-lg z-30' : 'glass-card rounded-3xl border-b-4 border-indigo-500 shadow-sm z-10'} p-6 relative">
                        <div class="flex justify-between items-start gap-2">
                            <div class="min-w-0">
                                <h5 class="font-bold text-slate-400 text-[11px] uppercase tracking-wider mb-1 truncate">${esc(acc.name)}</h5>
                                <p class="text-2xl font-black text-slate-800">${formatIDR(acc.current)}</p>
                                <span class="text-[10px] text-slate-400 block font-bold mt-1">
                                    Dibuat: ${esc(formatDate(acc.createdAt))}
                                    ${acc.updatedAt !== acc.createdAt ? `| Diubah: ${esc(formatDate(acc.updatedAt))}` : ''}
                                </span>
                            </div>
                            <div class="flex gap-1.5 flex-shrink-0">
                                <button type="button" data-action="edit-book" data-acc-id="${acc.id}" class="bg-slate-100 hover:bg-slate-200 text-slate-600 p-2 rounded-xl transition-colors min-h-[44px] min-w-[44px] flex items-center justify-center" title="Edit Buku Tabungan" aria-label="Edit Buku Tabungan">
                                    <i data-lucide="pencil" class="w-4 h-4"></i>
                                </button>
                                <button type="button" data-action="add-budget" data-acc-id="${acc.id}" class="bg-indigo-50 text-indigo-700 p-2 rounded-xl hover:bg-indigo-100 transition-colors min-h-[44px] min-w-[44px] flex items-center justify-center" title="Tambah Anggaran Baru">
                                    <i data-lucide="plus" class="w-4 h-4"></i>
                                </button>
                                <button type="button" data-action="toggle-budgets" data-acc-id="${acc.id}" class="bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold px-3 py-2 rounded-xl transition-all flex items-center gap-1 min-h-[44px]">
                                    <span>Anggaran (${acc.budgets ? acc.budgets.length : 0})</span>
                                    <i data-lucide="${isOpen ? 'chevron-up' : 'chevron-down'}" class="w-3.5 h-3.5"></i>
                                </button>
                            </div>
                        </div>

                        <div id="budgets-dropdown-${acc.id}" class="${isOpen ? 'block' : 'hidden'} absolute -left-[1px] -right-[1px] top-full mt-0 bg-white rounded-b-3xl border border-t-0 border-indigo-300 border-b-4 border-b-indigo-500 shadow-[0_18px_30px_-8px_rgba(15,23,42,0.18)] px-6 pb-6 pt-3 space-y-3 z-40">
                            <div class="pt-2 border-t border-slate-100">
                                <h6 class="text-[10px] font-black text-slate-400 uppercase tracking-widest flex justify-between">
                                    <span>Alokasi Anggaran Bulan Ini</span>
                                    <span class="text-indigo-600 lowercase font-normal italic">rollover otomatis</span>
                                </h6>
                            </div>
                            <div class="space-y-2 max-h-72 overflow-y-auto pr-1">
                                ${budgetsListHtml}
                            </div>
                        </div>
                    </div>
                `;
            }).join('');
            lucide.createIcons();
        }

        // --- PEMASUKAN BATCH & RIWAYAT ---
        function handleIncomeModeChange() {
            const modeEl = document.getElementById('inc-mode');
            const wrapEl = document.getElementById('inc-schedule-wrap');
            if (!modeEl || !wrapEl) return;
            wrapEl.classList.toggle('hidden', modeEl.value !== 'otomatis');
        }

        function openIncomeBatchModal() {
            if (!accounts || accounts.length === 0) {
                showToast('Buat minimal 1 buku tabungan terlebih dahulu.', 'error');
                return;
            }
            const dateEl = document.getElementById('inc-date');
            const todayStr = toLocalDateStr(new Date());
            if (dateEl) {
                dateEl.value = todayStr;
                dateEl.max = todayStr;
                dateEl.removeAttribute('min');
            }
            const noteEl = document.getElementById('inc-note');
            if (noteEl) noteEl.value = '';
            const modeEl = document.getElementById('inc-mode');
            if (modeEl) modeEl.value = 'manual';
            const schedEl = document.getElementById('inc-schedule');
            if (schedEl) schedEl.value = 'sekali';
            handleIncomeModeChange();

            const tbody = document.getElementById('inc-books-tbody');
            if (tbody) {
                tbody.innerHTML = accounts.map(acc => `
                    <tr>
                        <td class="px-4 py-3">
                            <p class="font-bold text-slate-800">${esc(acc.name)}</p>
                            <span class="text-[11px] text-slate-400 font-semibold">Saldo saat ini: ${formatIDR(acc.current)}</span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <input type="text" inputmode="numeric" data-inc-book-id="${acc.id}" placeholder="0" class="inc-amount-input w-full sm:w-44 text-right bg-slate-50 border border-slate-200 rounded-xl px-3 py-2 text-xs font-black outline-none focus:border-emerald-500">
                        </td>
                    </tr>
                `).join('');
                tbody.querySelectorAll('.inc-amount-input').forEach(inp => {
                    inp.addEventListener('input', () => {
                        const digits = inp.value.replace(/\D/g, '');
                        inp.value = digits ? Number(digits).toLocaleString('id-ID') : '';
                    });
                });
            }

            openModal('modal-income-batch');
            lucide.createIcons();
        }

        function setupIncomeBatchForm() {
            const form = document.getElementById('form-income-batch');
            if (!form) return;
            form.addEventListener('submit', async (e) => {
                e.preventDefault();
                const btn = document.getElementById('inc-submit-btn');
                const mode = document.getElementById('inc-mode')?.value || 'manual';
                const jadwal = document.getElementById('inc-schedule')?.value || 'sekali';
                const tanggal = document.getElementById('inc-date')?.value || toLocalDateStr(new Date());
                const keterangan = document.getElementById('inc-note')?.value.trim() || '';

                const entries = [];
                document.querySelectorAll('#inc-books-tbody .inc-amount-input').forEach(inp => {
                    const bookId = parseInt(inp.dataset.incBookId || '0', 10);
                    const rawDigits = inp.value.replace(/\D/g, '');
                    const nom = rawDigits ? parseFloat(rawDigits) : 0;
                    if (bookId > 0 && nom > 0) {
                        entries.push({ buku_tabungan_id: bookId, nominal: nom });
                    }
                });

                if (entries.length === 0) {
                    showToast('Isi minimal satu nominal pemasukan (> 0).', 'error');
                    return;
                }

                if (btn) btn.disabled = true;
                try {
                    const res = await fetch('api/pemasukan.php?action=batch_add', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json' },
                        body: JSON.stringify({
                            entries,
                            tanggal_pemasukan: tanggal,
                            mode_input: mode,
                            jadwal_otomatis: jadwal,
                            keterangan
                        })
                    });
                    const data = await res.json();
                    if (data.status === 'success') {
                        showToast(data.message || 'Pemasukan berhasil disimpan.', 'success');
                        closeModal('modal-income-batch');
                        await saveAndRefresh();
                    } else {
                        showToast(data.message || 'Gagal menyimpan pemasukan.', 'error');
                    }
                } catch (err) {
                    showToast('Gagal terhubung ke server saat menyimpan pemasukan.', 'error');
                } finally {
                    if (btn) btn.disabled = false;
                }
            });
        }

        function renderUserIncomes() {
            const tbody = document.getElementById('u-incomes-tbody');
            if (!tbody) return;
            if (!incomes || incomes.length === 0) {
                tbody.innerHTML = `<tr><td colspan="5" class="px-4 py-6 text-center text-slate-400 italic">Belum ada catatan pemasukan.</td></tr>`;
                return;
            }
            tbody.innerHTML = incomes.slice(0, 30).map(inc => {
                const modeLabel = inc.mode_input === 'otomatis'
                    ? (inc.jadwal_otomatis === 'bulanan' ? 'Otomatis Bulanan' : 'Otomatis')
                    : 'Manual';
                const modeBadge = inc.mode_input === 'otomatis'
                    ? 'bg-indigo-50 text-indigo-700 border border-indigo-100'
                    : 'bg-slate-100 text-slate-600';
                return `
                    <tr class="hover:bg-slate-50/70">
                        <td class="px-4 py-3 font-bold text-slate-600 whitespace-nowrap">${esc(inc.tanggal_pemasukan)}</td>
                        <td class="px-4 py-3 font-bold text-slate-800">${esc(inc.nama_buku)}</td>
                        <td class="px-4 py-3 text-slate-600">${esc(inc.keterangan || 'Pemasukan')}</td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-black ${modeBadge}">${esc(modeLabel)}</span></td>
                        <td class="px-4 py-3 text-right font-black text-emerald-600">+${formatIDR(parseFloat(inc.nominal || 0))}</td>
                    </tr>
                `;
            }).join('');
        }

        // --- HALAMAN NOTIFIKASI DALAM APLIKASI ---
        function renderUserNotifications() {
            const container = document.getElementById('u-notifications-list');
            if (!container) return;

            if (!notifications || notifications.length === 0) {
                container.innerHTML = `
                    <div class="glass-card p-8 rounded-3xl text-center text-slate-400 italic text-sm">
                        Belum ada notifikasi anggaran saat ini.
                    </div>
                `;
                return;
            }

            container.innerHTML = notifications.map(n => {
                const isUnread = Number(n.is_read) === 0;
                const isDanger = n.jenis === 'BUDGET_100' || n.jenis === 'BUDGET_KRITIS';
                const badgeCls = isDanger ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-amber-50 text-amber-700 border-amber-200';
                return `
                    <div data-notif-read="${n.id}" class="glass-card p-5 rounded-2xl shadow-sm border ${isUnread ? 'border-indigo-300 bg-indigo-50/40' : 'border-slate-200'} flex items-start justify-between gap-4 cursor-pointer hover:bg-slate-50 transition-colors">
                        <div class="flex items-start gap-3">
                            <span class="w-2.5 h-2.5 rounded-full mt-1.5 flex-shrink-0 ${isUnread ? 'bg-indigo-600' : 'bg-slate-300'}"></span>
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h4 class="font-bold text-slate-800 text-sm">${esc(n.judul)}</h4>
                                    <span class="text-[10px] font-black uppercase px-2 py-0.5 rounded-full border ${badgeCls}">${esc(n.jenis)}</span>
                                </div>
                                <p class="text-xs text-slate-600 font-medium">${esc(n.pesan)}</p>
                                <p class="text-[11px] text-slate-400 font-semibold">${esc(formatDate(n.created_at))} · Periode ${esc(n.periode)}</p>
                            </div>
                        </div>
                        <button type="button" data-notif-delete="${n.id}" class="text-slate-400 hover:text-rose-600 p-2 rounded-xl min-h-[44px] min-w-[44px] flex items-center justify-center flex-shrink-0" title="Hapus Notifikasi">
                            <i data-lucide="trash-2" class="w-4 h-4"></i>
                        </button>
                    </div>
                `;
            }).join('');
            lucide.createIcons();
        }

        async function markNotificationRead(id) {
            const target = notifications.find(n => n.id === id);
            if (!target || Number(target.is_read) === 1) return;
            try {
                const res = await fetch('api/notifikasi.php?action=mark_read', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    target.is_read = 1;
                    unreadCount = data.data ? data.data.unread_count : Math.max(0, unreadCount - 1);
                    renderUserNotifications();
                    renderSidebars();
                }
            } catch (e) {}
        }

        async function markAllNotificationsRead() {
            try {
                const res = await fetch('api/notifikasi.php?action=mark_all_read', { method: 'POST' });
                const data = await res.json();
                if (data.status === 'success') {
                    notifications.forEach(n => { n.is_read = 1; });
                    unreadCount = 0;
                    renderUserNotifications();
                    renderSidebars();
                    showToast('Semua notifikasi ditandai sudah dibaca.', 'success');
                }
            } catch (e) {
                showToast('Gagal menandai notifikasi.', 'error');
            }
        }

        async function deleteNotification(id) {
            try {
                const res = await fetch('api/notifikasi.php?action=delete', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ id })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    notifications = notifications.filter(n => n.id !== id);
                    unreadCount = data.data ? data.data.unread_count : notifications.filter(n => Number(n.is_read) === 0).length;
                    renderUserNotifications();
                    renderSidebars();
                    showToast('Notifikasi dihapus.', 'info');
                }
            } catch (e) {
                showToast('Gagal menghapus notifikasi.', 'error');
            }
        }

        // --- KALENDER PENGELUARAN (v2 §7 & §9) ---
        async function loadExpenseCalendar(ym) {
            const currentYm = toLocalDateStr(new Date()).slice(0, 7);
            const targetYm = (ym && /^\d{4}-\d{2}$/.test(ym) && ym <= currentYm) ? ym : currentYm;
            calendarMonth = targetYm;

            const picker = document.getElementById('u-cal-month-picker');
            if (picker) {
                picker.value = targetYm;
                picker.max = currentYm;
            }
            const nextBtn = document.getElementById('u-cal-next');
            if (nextBtn) nextBtn.disabled = targetYm >= currentYm;

            try {
                const res = await fetch(`api/transaksi.php?action=calendar&month=${encodeURIComponent(targetYm)}`, { cache: 'no-store' });
                const json = await res.json();
                if (json.status === 'success') {
                    calendarData = json.data;
                } else {
                    showToast(json.message || 'Gagal memuat kalender.', 'error');
                }
            } catch (err) {
                showToast('Gagal memuat kalender pengeluaran.', 'error');
            }
            renderExpenseCalendar();
        }

        function shiftCalendarMonth(delta) {
            if (!calendarMonth) calendarMonth = toLocalDateStr(new Date()).slice(0, 7);
            const [y, m] = calendarMonth.split('-').map(Number);
            const d = new Date(y, m - 1 + delta, 1);
            const nextYm = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`;
            const currentYm = toLocalDateStr(new Date()).slice(0, 7);
            if (nextYm > currentYm) return;
            loadExpenseCalendar(nextYm);
        }

        function jumpCalendarMonth(ym) {
            if (ym) loadExpenseCalendar(ym);
        }

        function resetCalendarToCurrentMonth() {
            const currentYm = toLocalDateStr(new Date()).slice(0, 7);
            loadExpenseCalendar(currentYm);
        }

        function renderExpenseCalendar() {
            const grid = document.getElementById('u-cal-grid');
            const summaryEl = document.getElementById('u-cal-summary');
            const badgeEl = document.getElementById('u-cal-score-badge');
            if (!grid) return;

            const currentYm = toLocalDateStr(new Date()).slice(0, 7);
            const todayStr = toLocalDateStr(new Date());
            const activeYm = (calendarData && calendarData.periode) ? calendarData.periode : (calendarMonth || currentYm);
            const picker = document.getElementById('u-cal-month-picker');
            if (picker) {
                picker.value = activeYm;
                picker.max = currentYm;
            }
            const nextBtn = document.getElementById('u-cal-next');
            if (nextBtn) nextBtn.disabled = activeYm >= currentYm;

            if (!calendarData) {
                grid.innerHTML = `<div class="col-span-7 py-10 text-center text-xs text-slate-400 italic">Memuat kalender pengeluaran...</div>`;
                return;
            }

            if (badgeEl) {
                badgeEl.classList.remove('hidden');
                if (calendarData.bulan_lampau && calendarData.skor_bulan) {
                    const sb = calendarData.skor_bulan;
                    if (sb.tersedia) {
                        const cls = sb.status === 'Sehat'
                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200 hover:bg-emerald-100'
                            : (sb.status === 'Waspada'
                                ? 'bg-amber-50 text-amber-700 border-amber-200 hover:bg-amber-100'
                                : 'bg-rose-50 text-rose-700 border-rose-200 hover:bg-rose-100');
                        badgeEl.innerHTML = `<button type="button" data-open-snapshot="1" class="min-h-[36px] px-3 py-1 rounded-full border text-xs font-black transition-colors ${cls}">Skor Bulan Ini: ${esc(sb.skor)} (${esc(sb.status)})</button>`;
                    } else {
                        badgeEl.innerHTML = `<span class="px-3 py-1 rounded-full bg-slate-100 text-slate-500 border border-slate-200 text-[11px] font-bold">Skor: Tanpa data</span>`;
                    }
                } else {
                    badgeEl.innerHTML = `<span class="px-3 py-1 rounded-full bg-indigo-50 text-indigo-700 border border-indigo-100 text-[11px] font-bold">Bulan Berjalan</span>`;
                }
            }

            const [yr, mo] = activeYm.split('-').map(Number);
            const firstWeekday = (new Date(yr, mo - 1, 1).getDay() + 6) % 7; // 0 = Sen .. 6 = Min
            const daysInMonth = calendarData.hari_dalam_bulan || new Date(yr, mo, 0).getDate();
            const hariMap = {};
            (calendarData.hari || []).forEach(h => { hariMap[h.tanggal] = h; });

            const cells = [];
            for (let i = 0; i < firstWeekday; i++) {
                cells.push(`<div class="rounded-xl bg-slate-50/50 border border-slate-100/60 min-h-[58px] md:min-h-[76px]"></div>`);
            }
            for (let d = 1; d <= daysInMonth; d++) {
                const dateStr = `${activeYm}-${String(d).padStart(2, '0')}`;
                const info = hariMap[dateStr] || null;
                const isFuture = dateStr > todayStr;
                const isToday = dateStr === todayStr;
                const isSunday = new Date(dateStr + 'T00:00:00').getDay() === 0;
                const level = info ? Number(info.level || 0) : 0;

                const levelCls = level >= 4 ? 'bg-rose-50 border-rose-200 hover:border-rose-400'
                    : (level === 3 ? 'bg-amber-50 border-amber-200 hover:border-amber-400'
                    : (level === 2 ? 'bg-indigo-100/80 border-indigo-200 hover:border-indigo-400'
                    : (level === 1 ? 'bg-indigo-50/60 border-indigo-100 hover:border-indigo-300'
                    : (isSunday ? 'bg-rose-50/35 border-rose-100 hover:border-rose-300' : 'bg-white border-slate-100 hover:border-indigo-200'))));

                const todayRing = isToday ? 'ring-2 ring-indigo-500 ring-offset-1' : '';
                const disabledCls = isFuture ? 'opacity-40 cursor-not-allowed' : 'cursor-pointer';
                const dateNumCls = isSunday ? 'text-rose-600' : (isToday ? 'text-indigo-700' : 'text-slate-700');

                cells.push(`
                    <button type="button" ${isFuture ? 'disabled' : `data-cal-date="${esc(dateStr)}"`} class="min-w-0 min-h-[58px] md:min-h-[76px] p-1.5 md:p-2 rounded-xl border text-left flex flex-col justify-between transition-all ${levelCls} ${todayRing} ${disabledCls}">
                        <div class="flex items-center justify-between gap-1 w-full">
                            <span class="text-[11px] md:text-xs font-black ${dateNumCls}">${d}</span>
                            ${info ? `<span class="hidden sm:inline text-[10px] font-bold text-slate-400">${info.jumlah}x</span>` : ''}
                        </div>
                        ${info ? `<span class="text-[10px] md:text-[11px] font-black text-rose-600 truncate w-full">${esc(info.label_k)}</span>` : `<span class="text-[10px] text-slate-300 hidden md:inline">—</span>`}
                    </button>
                `);
            }
            grid.innerHTML = cells.join('');

            if (summaryEl && calendarData.ringkasan) {
                const rg = calendarData.ringkasan;
                const terborosTxt = rg.hari_terboros
                    ? `${Number(rg.hari_terboros.tanggal.slice(8, 10))} (${formatIDR(rg.hari_terboros.total)})`
                    : '—';

                let scoreCardHtml = '';
                if (calendarData.bulan_lampau) {
                    const sb = calendarData.skor_bulan;
                    if (sb && sb.tersedia) {
                        const txtColor = sb.status === 'Sehat'
                            ? 'text-emerald-600'
                            : (sb.status === 'Waspada' ? 'text-amber-600' : 'text-rose-600');
                        const badgeCls = sb.status === 'Sehat'
                            ? 'bg-emerald-100 text-emerald-700'
                            : (sb.status === 'Waspada' ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700');
                        scoreCardHtml = `
                            <button type="button" data-open-snapshot="1" class="bg-slate-50 hover:bg-indigo-50/70 rounded-2xl p-3 border border-slate-100 hover:border-indigo-200 text-left transition-colors w-full">
                                <span class="text-[10px] font-black text-slate-400 uppercase block">Nilai Bulan</span>
                                <div class="flex items-center gap-1.5 flex-wrap mt-0.5">
                                    <span class="text-sm font-black ${txtColor}">${esc(sb.skor)}<span class="text-[11px] text-slate-400 font-bold">/100</span></span>
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-black ${badgeCls}">${esc(sb.status)}</span>
                                </div>
                            </button>
                        `;
                    } else {
                        scoreCardHtml = `
                            <div class="bg-slate-50 rounded-2xl p-3 border border-slate-100">
                                <span class="text-[10px] font-black text-slate-400 uppercase block">Nilai Bulan</span>
                                <span class="text-xs font-bold text-slate-400 italic">Belum ada nilai</span>
                            </div>
                        `;
                    }
                } else {
                    const curScore = (healthData && healthData.score !== null && healthData.score !== undefined) ? healthData.score : null;
                    if (curScore !== null) {
                        const st = healthData.status || 'Sehat';
                        const txtColor = st === 'Sehat'
                            ? 'text-emerald-600'
                            : (st === 'Waspada' ? 'text-amber-600' : 'text-rose-600');
                        const badgeCls = st === 'Sehat'
                            ? 'bg-emerald-100 text-emerald-700'
                            : (st === 'Waspada' ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700');
                        scoreCardHtml = `
                            <div class="bg-slate-50 rounded-2xl p-3 border border-slate-100">
                                <span class="text-[10px] font-black text-slate-400 uppercase block">Nilai Bulan</span>
                                <div class="flex items-center gap-1.5 flex-wrap mt-0.5">
                                    <span class="text-sm font-black ${txtColor}">${esc(curScore)}<span class="text-[11px] text-slate-400 font-bold">/100</span></span>
                                    <span class="px-1.5 py-0.5 rounded text-[10px] font-black ${badgeCls}">${esc(st)}</span>
                                </div>
                            </div>
                        `;
                    } else {
                        scoreCardHtml = `
                            <div class="bg-slate-50 rounded-2xl p-3 border border-slate-100">
                                <span class="text-[10px] font-black text-slate-400 uppercase block">Nilai Bulan</span>
                                <span class="text-xs font-bold text-slate-400 italic">Belum ada data</span>
                            </div>
                        `;
                    }
                }

                summaryEl.innerHTML = `
                    ${scoreCardHtml}
                    <div class="bg-slate-50 rounded-2xl p-3 border border-slate-100">
                        <span class="text-[10px] font-black text-slate-400 uppercase block">Total Bulan</span>
                        <span class="text-sm font-black text-slate-800">${formatIDR(rg.total_bulan || 0)}</span>
                    </div>
                    <div class="bg-slate-50 rounded-2xl p-3 border border-slate-100">
                        <span class="text-[10px] font-black text-slate-400 uppercase block">Hari Tercatat</span>
                        <span class="text-sm font-black text-indigo-700">${rg.hari_tercatat || 0} hari</span>
                    </div>
                    <div class="bg-slate-50 rounded-2xl p-3 border border-slate-100">
                        <span class="text-[10px] font-black text-slate-400 uppercase block">Rata-Rata Harian</span>
                        <span class="text-sm font-black text-slate-800">${formatIDR(rg.rata_rata_harian || 0)}</span>
                    </div>
                    <div class="bg-slate-50 rounded-2xl p-3 border border-slate-100">
                        <span class="text-[10px] font-black text-slate-400 uppercase block">Hari Terboros</span>
                        <span class="text-sm font-black text-rose-600">${esc(terborosTxt)}</span>
                    </div>
                `;
            }
        }

        function openCalendarDayModal(dateStr) {
            if (!calendarData || !dateStr) return;
            activeCalendarDay = dateStr;

            const dObj = new Date(dateStr + 'T00:00:00');
            const titleStr = dObj.toLocaleDateString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
            safeSetText('cal-day-title', titleStr);

            const dayTrxs = (calendarData.transaksi || []).filter(t => t.tanggal === dateStr);
            const dayTotal = dayTrxs.reduce((s, t) => s + Number(t.nominal || 0), 0);
            safeSetText('cal-day-total', `Total hari ini: ${formatIDR(dayTotal)} (${dayTrxs.length} transaksi)`);

            const pastNote = document.getElementById('cal-day-past-note');
            if (pastNote) {
                if (calendarData.bulan_lampau) pastNote.classList.remove('hidden');
                else pastNote.classList.add('hidden');
            }

            const listEl = document.getElementById('cal-day-list');
            if (listEl) {
                if (dayTrxs.length === 0) {
                    listEl.innerHTML = `<div class="py-6 text-center text-xs text-slate-400 italic bg-slate-50 rounded-2xl border border-slate-100">Belum ada transaksi tercatat pada tanggal ini.</div>`;
                } else {
                    listEl.innerHTML = dayTrxs.map(t => `
                        <div class="p-3.5 rounded-2xl bg-slate-50 border border-slate-200/80 space-y-2">
                            <div class="flex justify-between items-start gap-2">
                                <div class="min-w-0">
                                    <p class="font-bold text-slate-800 text-sm truncate">${esc(t.keterangan)}</p>
                                    <p class="text-[11px] text-slate-500 font-semibold">${esc(t.buku)} · ${esc(t.anggaran || 'Bebas')} (${esc(t.tingkat)})</p>
                                </div>
                                <span class="font-black text-rose-600 text-sm flex-shrink-0">-${formatIDR(t.nominal)}</span>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 border-t border-slate-200/70">
                                <div class="flex flex-wrap gap-1.5">
                                    <span class="bg-white border border-slate-200 text-slate-700 px-2 py-0.5 rounded-lg text-[10px] font-bold">${esc(t.kategori)}</span>
                                    <span class="bg-indigo-50 text-indigo-700 px-2 py-0.5 rounded-lg text-[10px] font-bold uppercase">${esc(t.prioritas || 'Kebutuhan')}</span>
                                </div>
                                <div class="flex items-center gap-1">
                                    ${t.ada_struk ? `<button type="button" data-cal-action="receipt" data-trx-id="${t.id}" class="min-h-[36px] px-2.5 text-xs font-bold text-indigo-600 hover:bg-indigo-50 rounded-lg">Struk</button>` : ''}
                                    <button type="button" data-cal-action="edit" data-trx-id="${t.id}" class="min-h-[36px] px-2.5 text-xs font-bold text-slate-700 hover:bg-slate-200 rounded-lg">Edit</button>
                                    <button type="button" data-cal-action="delete" data-trx-id="${t.id}" class="min-h-[36px] px-2.5 text-xs font-bold text-rose-600 hover:bg-rose-50 rounded-lg">Hapus</button>
                                </div>
                            </div>
                        </div>
                    `).join('');
                }
            }

            openModal('modal-calendar-day');
            lucide.createIcons();
        }

        function openSnapshotSummaryModal() {
            if (!calendarData || !calendarData.skor_bulan || !calendarData.skor_bulan.tersedia) return;
            const sb = calendarData.skor_bulan;
            const rincian = sb.rincian || {};
            safeSetText('snap-modal-title', `${getMonthNameID(calendarData.periode)} — Skor ${sb.skor} (${sb.status})`);

            const ind = rincian.indicators || {};
            const indRows = [
                { key: 'saldo', label: 'Ketahanan Saldo' },
                { key: 'anggaran', label: 'Kepatuhan Anggaran' },
                { key: 'komposisi', label: 'Komposisi 30 Hari' }
            ].map(item => {
                const d = ind[item.key] || {};
                const sTxt = (d.available && d.score !== null && d.score !== undefined) ? `${Math.round(d.score)}/100` : 'Belum ada data';
                return `<div class="flex justify-between py-1.5 border-b border-slate-100"><span class="font-bold text-slate-600">${esc(item.label)}</span><span class="font-black text-slate-800">${esc(sTxt)}</span></div>`;
            }).join('');

            const pens = Array.isArray(rincian.penyebab_turun) ? rincian.penyebab_turun.slice(0, 3) : [];
            const penHtml = pens.length > 0
                ? `<div class="bg-rose-50 border border-rose-200 rounded-xl p-3 space-y-1"><p class="font-black text-rose-700 uppercase text-[10px]">Penyebab Penurunan</p>${pens.map(p => `<div class="flex justify-between"><span>${esc(p.sumber)}</span><span class="font-black text-rose-600">-${esc(p.poin_hilang)} poin</span></div>`).join('')}</div>`
                : '';

            const recs = Array.isArray(rincian.rekomendasi) ? rincian.rekomendasi.slice(0, 3) : [];
            const recHtml = recs.length > 0
                ? `<div class="bg-slate-50 border border-slate-200 rounded-xl p-3 space-y-1"><p class="font-black text-indigo-700 uppercase text-[10px]">Catatan Periode Ini</p>${recs.map(r => `<p class="text-slate-600">• ${esc(r)}</p>`).join('')}</div>`
                : '';

            const bodyEl = document.getElementById('snap-modal-body');
            if (bodyEl) {
                bodyEl.innerHTML = `
                    <div class="flex items-center justify-between bg-indigo-50/60 border border-indigo-100 rounded-xl px-3 py-2">
                        <span class="font-bold text-indigo-900">Keyakinan Data</span>
                        <span class="font-black text-indigo-700">${esc(sb.keyakinan || 'Rendah')}</span>
                    </div>
                    <div class="space-y-1">${indRows}</div>
                    ${penHtml}
                    ${recHtml}
                `;
            }
            openModal('modal-snapshot-summary');
        }

        function handleCalendarSearchInput(value) {
            clearTimeout(_calSearchTimer);
            const resultsEl = document.getElementById('u-cal-search-results');
            const q = (value || '').trim();
            if (!resultsEl) return;
            if (q.length < 2) {
                resultsEl.classList.add('hidden');
                resultsEl.innerHTML = '';
                return;
            }
            _calSearchTimer = setTimeout(async () => {
                try {
                    const res = await fetch(`api/transaksi.php?action=search&q=${encodeURIComponent(q)}&limit=15`);
                    const json = await res.json();
                    if (json.status !== 'success') return;
                    const rows = Array.isArray(json.data) ? json.data : [];
                    if (rows.length === 0) {
                        resultsEl.innerHTML = `<div class="px-4 py-3 text-xs text-slate-400 italic">Tidak ada pengeluaran cocok dengan "${esc(q)}".</div>`;
                    } else {
                        resultsEl.innerHTML = rows.map(r => `
                            <button type="button" data-cal-jump-date="${esc(r.tanggal)}" class="w-full text-left px-4 py-2.5 hover:bg-indigo-50 border-b border-slate-100 last:border-b-0 flex justify-between items-center gap-3">
                                <div class="min-w-0">
                                    <p class="text-xs font-bold text-slate-800 truncate">${esc(r.keterangan)}</p>
                                    <p class="text-[10px] text-slate-400 font-semibold">${esc(r.tanggal)}</p>
                                </div>
                                <span class="text-xs font-black text-rose-600 flex-shrink-0">-${formatIDR(r.nominal)}</span>
                            </button>
                        `).join('');
                    }
                    resultsEl.classList.remove('hidden');
                } catch (err) {}
            }, 250);
        }

        // --- NERACA BUKU BESAR GENERATOR & RANGE FILTER ---
        function initLedgerDates() {
            const startInput = document.getElementById('ledger-start');
            const endInput = document.getElementById('ledger-end');
            if (startInput && endInput && !startInput.value) {
                const today = new Date();
                const startOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);
                startInput.value = toLocalDateStr(startOfMonth);
                endInput.value = toLocalDateStr(today);
            }
        }

        function setupLedgerListeners() {
            const startInput = document.getElementById('ledger-start');
            const endInput = document.getElementById('ledger-end');
            if (startInput && endInput) {
                startInput.addEventListener('change', () => {
                    renderUserLedger();
                    if (activeLedgerAccountId) {
                        viewLedgerDetails(activeLedgerAccountId, startInput.value, endInput.value);
                    }
                });
                endInput.addEventListener('change', () => {
                    renderUserLedger();
                    if (activeLedgerAccountId) {
                        viewLedgerDetails(activeLedgerAccountId, startInput.value, endInput.value);
                    }
                });
            }
        }

        // --- NERACA BUKU BESAR ENGINE ---
        function renderUserLedger() {
            initLedgerDates();
            const startVal = document.getElementById('ledger-start').value;
            const endVal = document.getElementById('ledger-end').value;
            const tbody = document.getElementById('u-ledger-tbody');
            if (!tbody) return;

            if (!startVal || !endVal) {
                tbody.innerHTML = `<tr><td colspan="5" class="py-4 text-center text-slate-400 italic">Tanggal tidak valid.</td></tr>`;
                return;
            }

            const startTime = new Date(startVal + 'T00:00:00').getTime();
            const endTime = new Date(endVal + 'T23:59:59').getTime();

            if (accounts.length === 0) {
                tbody.innerHTML = `<tr><td colspan="5" class="py-4 text-center text-slate-400 italic">Belum ada Buku Tabungan.</td></tr>`;
                return;
            }

            tbody.innerHTML = accounts.map(acc => {
                const incBefore = (incomes || [])
                    .filter(i => parseInt(i.buku_tabungan_id, 10) === acc.id && String(i.tanggal_pemasukan) < startVal)
                    .reduce((sum, i) => sum + parseFloat(i.nominal || 0), 0);
                const trxsBefore = transactions.filter(t => t.accountId === acc.id && String(t.date || '').slice(0, 10) < startVal);
                const totalBefore = trxsBefore.reduce((sum, t) => sum + t.amount, 0);
                const saldoAwal = acc.initial + incBefore - totalBefore;

                const incDuring = (incomes || [])
                    .filter(i => parseInt(i.buku_tabungan_id, 10) === acc.id && String(i.tanggal_pemasukan) >= startVal && String(i.tanggal_pemasukan) <= endVal)
                    .reduce((sum, i) => sum + parseFloat(i.nominal || 0), 0);
                const totalDebit = saldoAwal + incDuring;

                const trxsDuring = transactions.filter(t => {
                    const tDate = String(t.date || '').slice(0, 10);
                    return t.accountId === acc.id && tDate >= startVal && tDate <= endVal;
                });
                const totalKredit = trxsDuring.reduce((sum, t) => sum + t.amount, 0);
                const saldoAkhir = totalDebit - totalKredit;

                return `
                    <tr class="hover:bg-slate-50 transition-colors">
                        <td class="py-3 font-bold text-slate-800 truncate max-w-[80px]" title="${esc(acc.name)}">${esc(acc.name)}</td>
                        <td class="py-3 text-right font-bold text-slate-600">${formatIDR(totalDebit)}</td>
                        <td class="py-3 text-right font-bold text-rose-500">-${formatIDR(totalKredit)}</td>
                        <td class="py-3 text-right font-bold text-indigo-600">${formatIDR(saldoAkhir)}</td>
                        <td class="py-3 text-center">
                            <button onclick="viewLedgerDetails(${acc.id}, '${esc(startVal)}', '${esc(endVal)}')" class="bg-indigo-50 hover:bg-indigo-100 text-indigo-700 p-1.5 rounded-lg inline-flex items-center justify-center focus:outline-none" title="Lihat Jurnal">
                                <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                            </button>
                        </td>
                    </tr>
                `;
            }).join('');
            lucide.createIcons();
        }

        function viewLedgerDetails(accId, startVal, endVal) {
            const acc = accounts.find(a => a.id === accId);
            if (!acc) return;

            activeLedgerAccountId = accId;
            const startTime = new Date(startVal + 'T00:00:00').getTime();
            const endTime = new Date(endVal + 'T23:59:59').getTime();

            const trxsDuring = transactions.filter(t => {
                const tTime = new Date(t.date).getTime();
                return t.accountId === accId && tTime >= startTime && tTime <= endTime;
            });

            const container = document.getElementById('u-ledger-details-container');
            const titleSpan = document.getElementById('ledger-detail-title');
            const tbody = document.getElementById('u-ledger-details-tbody');

            if (!container || !titleSpan || !tbody) return;

            titleSpan.innerText = `${acc.name} (Rentang: ${formatDate(startVal).split(',')[0]} s.d. ${formatDate(endVal).split(',')[0]})`;

            if (trxsDuring.length === 0) {
                tbody.innerHTML = `
                    <tr>
                        <td colspan="5" class="py-4 text-center text-slate-400 italic">Tidak ada rincian jurnal pengeluaran dalam rentang periode ini.</td>
                    </tr>
                `;
            } else {
                tbody.innerHTML = trxsDuring.map(t => `
                    <tr class="hover:bg-slate-100/80 transition-colors">
                        <td class="py-3 text-slate-500 font-bold">${esc(formatDate(t.date))}</td>
                        <td class="py-3 font-semibold text-slate-800">${esc(t.note)}</td>
                        <td class="py-3"><span class="bg-slate-200 text-slate-700 px-1.5 py-0.5 rounded text-[11px] font-bold">${esc(t.category || 'Lainnya')}</span></td>
                        <td class="py-3"><span class="bg-indigo-50 text-indigo-700 px-1.5 py-0.5 rounded text-[11px] font-bold uppercase">${esc(t.importance)}</span></td>
                        <td class="py-3 text-right font-black text-rose-500">-${formatIDR(t.amount)}</td>
                    </tr>
                `).join('');
            }

            container.classList.remove('hidden');
            container.scrollIntoView({ behavior: 'smooth' });
            lucide.createIcons();
        }

        function closeLedgerDetails() {
            const container = document.getElementById('u-ledger-details-container');
            if (container) container.classList.add('hidden');
            activeLedgerAccountId = null;
        }

        function setLedgerRange(type) {
            const startInput = document.getElementById('ledger-start');
            const endInput = document.getElementById('ledger-end');
            if (!startInput || !endInput) return;

            const today = new Date();
            if (type === 'month') {
                const startOfMonth = new Date(today.getFullYear(), today.getMonth(), 1);
                startInput.value = toLocalDateStr(startOfMonth);
                endInput.value = toLocalDateStr(today);
            } else if (type === 'all') {
                let earliestDate = new Date(today.getFullYear() - 1, today.getMonth(), today.getDate());
                if (transactions.length > 0) {
                    const sortedTrxs = [...transactions].sort((a, b) => new Date(a.date).getTime() - new Date(b.date).getTime());
                    earliestDate = new Date(sortedTrxs[0].date);
                }
                startInput.value = toLocalDateStr(earliestDate);
                endInput.value = toLocalDateStr(today);
            }
            renderUserLedger();
            if (activeLedgerAccountId) {
                viewLedgerDetails(activeLedgerAccountId, startInput.value, endInput.value);
            }
        }

        // --- FITUR PRATINJAU SEBELUM DOWNLOAD PDF ---
        function previewLedgerPDF() {
            initLedgerDates();
            const startVal = document.getElementById('ledger-start').value;
            const endVal = document.getElementById('ledger-end').value;

            if (!startVal || !endVal) {
                showToast('Harap tentukan tanggal rentang laporan.', 'error');
                return;
            }

            const startTime = new Date(startVal + 'T00:00:00').getTime();
            const endTime = new Date(endVal + 'T23:59:59').getTime();

            const container = document.getElementById('pdf-report-container');
            if (!container) return;

            let totalDebitAll = 0;
            let totalKreditAll = 0;
            let totalSaldoAll = 0;

            let containerHtml = '';
            accounts.forEach(acc => {
                const trxsBefore = transactions.filter(t => t.accountId === acc.id && new Date(t.date).getTime() < startTime);
                const totalBefore = trxsBefore.reduce((sum, t) => sum + t.amount, 0);
                const saldoAwal = acc.initial - totalBefore;

                const trxsDuring = transactions.filter(t => {
                    const tTime = new Date(t.date).getTime();
                    return t.accountId === acc.id && tTime >= startTime && tTime <= endTime;
                });
                const totalKredit = trxsDuring.reduce((sum, t) => sum + t.amount, 0);
                const saldoAkhir = saldoAwal - totalKredit;

                totalDebitAll += saldoAwal;
                totalKreditAll += totalKredit;
                totalSaldoAll += saldoAkhir;

                let trxsRows = '';
                if (trxsDuring.length > 0) {
                    trxsDuring.forEach(t => {
                        trxsRows += `
                            <tr>
                                <td style="border: 1px solid #000; padding: 4px 6px;">${esc(formatDate(t.date))}</td>
                                <td style="border: 1px solid #000; padding: 4px 6px;">${esc(t.note)}</td>
                                <td style="border: 1px solid #000; padding: 4px 6px;">${esc(t.category)}</td>
                                <td style="border: 1px solid #000; padding: 4px 6px;">${esc(t.importance)}</td>
                                <td style="border: 1px solid #000; padding: 4px 6px; text-align: right;">-${formatIDR(t.amount)}</td>
                            </tr>
                        `;
                    });
                } else {
                    trxsRows = `
                        <tr>
                            <td colspan="5" style="border: 1px solid #000; padding: 8px; text-align: center; font-style: italic;">Tidak ada transaksi dalam periode ini.</td>
                        </tr>
                    `;
                }

                containerHtml += `
                    <div style="margin-bottom: 24px;">
                        <p style="font-weight: bold; font-size: 11px; text-transform: uppercase; margin-bottom: 4px;">
                            ${esc(acc.name)} <span style="font-weight: normal; text-transform: none;">(Saldo Saat Ini: ${formatIDR(acc.current)})</span>
                        </p>
                        <table style="width: 100%; border-collapse: collapse; font-size: 11px;">
                            <thead>
                                <tr>
                                    <th style="border: 1px solid #000; padding: 4px 6px; text-align: left;">Tanggal</th>
                                    <th style="border: 1px solid #000; padding: 4px 6px; text-align: left;">Keterangan</th>
                                    <th style="border: 1px solid #000; padding: 4px 6px; text-align: left;">Kategori</th>
                                    <th style="border: 1px solid #000; padding: 4px 6px; text-align: left;">Prioritas</th>
                                    <th style="border: 1px solid #000; padding: 4px 6px; text-align: right;">Pengeluaran</th>
                                </tr>
                            </thead>
                            <tbody>
                                ${trxsRows}
                            </tbody>
                            <tfoot>
                                <tr>
                                    <td colspan="4" style="border: 1px solid #000; padding: 4px 6px; font-weight: bold;">Saldo Awal</td>
                                    <td style="border: 1px solid #000; padding: 4px 6px; text-align: right; font-weight: bold;">${formatIDR(saldoAwal)}</td>
                                </tr>
                                <tr>
                                    <td colspan="4" style="border: 1px solid #000; padding: 4px 6px; font-weight: bold;">Total Pengeluaran</td>
                                    <td style="border: 1px solid #000; padding: 4px 6px; text-align: right; font-weight: bold;">-${formatIDR(totalKredit)}</td>
                                </tr>
                                <tr>
                                    <td colspan="4" style="border: 1px solid #000; padding: 4px 6px; font-weight: bold;">Saldo Akhir</td>
                                    <td style="border: 1px solid #000; padding: 4px 6px; text-align: right; font-weight: bold;">${formatIDR(saldoAkhir)}</td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                `;
            });

            containerHtml += `
                <div class="bg-indigo-950 text-white rounded-2xl p-5 space-y-3 shadow-md">
                    <div class="border-b border-indigo-800 pb-2">
                        <h4 class="font-extrabold text-xs uppercase tracking-wider">Ringkasan Neraca Kumulatif (Semua Buku)</h4>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                        <div>
                            <span class="block text-[11px] text-indigo-200 font-bold uppercase">Total Pemasukan (Saldo Awal)</span>
                            <span class="font-black text-sm text-indigo-100">${formatIDR(totalDebitAll)}</span>
                        </div>
                        <div>
                            <span class="block text-[11px] text-indigo-200 font-bold uppercase">Total Pengeluaran</span>
                            <span class="font-black text-sm text-rose-300">-${formatIDR(totalKreditAll)}</span>
                        </div>
                        <div class="sm:text-right">
                            <span class="block text-[11px] text-indigo-200 font-bold uppercase">Total Saldo Akhir</span>
                            <span class="font-black text-base text-white">${formatIDR(totalSaldoAll)}</span>
                        </div>
                    </div>
                </div>
            `;

            container.innerHTML = containerHtml;

            const printDateStr = new Date().toLocaleDateString('id-ID', { day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit' });
            safeSetText('pdf-report-print-date', printDateStr);

            const rangeDateStr = `${new Date(startVal).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })} s.d. ${new Date(endVal).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' })}`;
            safeSetText('pdf-report-range-date', rangeDateStr);

            openModal('modal-pdf-preview');
            lucide.createIcons();
        }

        function downloadLedgerPDF() {
            const printArea = document.getElementById('pdf-print-area');
            if (!printArea) return;

            showToast('Sedang merangkum laporan PDF...', 'info');

            const options = {
                margin:       0.4,
                filename:     `SisaJejakUang_Buku_Besar.pdf`,
                image:        { type: 'jpeg', quality: 0.98 },
                html2canvas:  { scale: 2, useCORS: true },
                jsPDF:        { unit: 'in', format: 'letter', orientation: 'portrait' }
            };

            html2pdf().set(options).from(printArea).save().then(() => {
                showToast('Laporan PDF Neraca Buku Besar berhasil diunduh!', 'success');
                closeModal('modal-pdf-preview');
            }).catch(err => {
                console.error("Gagal cetak PDF:", err);
                showToast('Terjadi kesalahan saat mengunduh laporan.', 'error');
            });
        }

        // --- EKSPOR EXCEL / CSV & YOUR MONEY TRAIL ---
        async function openLedgerExportModal() {
            initLedgerDates();
            const bookSelect = document.getElementById('exp-book-select');
            if (bookSelect) {
                const prev = bookSelect.value;
                bookSelect.innerHTML = `<option value="">Semua Buku Tabungan (Terpecah per Buku)</option>` +
                    accounts.map(a => `<option value="${a.id}">${esc(a.name)}</option>`).join('');
                if (prev && [...bookSelect.options].some(o => o.value === prev)) {
                    bookSelect.value = prev;
                }
            }
            openModal('modal-ledger-export');
            lucide.createIcons();
            await refreshLedgerExportPreview();
        }

        async function refreshLedgerExportPreview() {
            const startVal = document.getElementById('ledger-start')?.value || '';
            const endVal = document.getElementById('ledger-end')?.value || '';
            const bookId = document.getElementById('exp-book-select')?.value || '';
            const body = document.getElementById('exp-preview-body');
            const label = document.getElementById('exp-period-label');
            if (label && startVal && endVal) {
                label.innerText = `Periode: ${startVal} s.d. ${endVal}`;
            }
            if (!body) return;
            if (!startVal || !endVal) {
                body.innerHTML = `<p class="text-rose-500 font-bold text-center py-4">Harap isi rentang tanggal Dari dan Sampai.</p>`;
                return;
            }
            body.innerHTML = `<p class="text-slate-400 italic text-center py-6">Memuat pratinjau laporan dari server...</p>`;

            try {
                const qs = new URLSearchParams({
                    action: 'ledger_preview',
                    start_date: startVal,
                    end_date: endVal,
                });
                if (bookId) qs.set('buku_tabungan_id', bookId);

                const res = await fetch(`api/transaksi.php?${qs.toString()}`);
                const json = await res.json();
                if (json.status !== 'success' || !json.data) {
                    body.innerHTML = `<p class="text-rose-500 font-bold text-center py-4">${esc(json.message || 'Gagal memuat pratinjau.')}</p>`;
                    return;
                }

                const rpt = json.data;
                const gt = rpt.grand_total || { saldo_awal: 0, total_pemasukan: 0, total_pengeluaran: 0, saldo_akhir: 0 };
                let html = `
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 bg-indigo-950 text-white p-4 rounded-2xl">
                        <div><span class="block text-[10px] uppercase text-indigo-200 font-bold">Saldo Awal</span><b class="text-sm">${formatIDR(gt.saldo_awal)}</b></div>
                        <div><span class="block text-[10px] uppercase text-indigo-200 font-bold">Total Pemasukan</span><b class="text-sm text-emerald-300">+${formatIDR(gt.total_pemasukan)}</b></div>
                        <div><span class="block text-[10px] uppercase text-indigo-200 font-bold">Total Pengeluaran</span><b class="text-sm text-rose-300">-${formatIDR(gt.total_pengeluaran)}</b></div>
                        <div><span class="block text-[10px] uppercase text-indigo-200 font-bold">Saldo Akhir</span><b class="text-sm">${formatIDR(gt.saldo_akhir)}</b></div>
                    </div>
                `;

                if (!rpt.books || rpt.books.length === 0) {
                    html += `<p class="text-slate-400 italic text-center py-6">Tidak ada buku tabungan pada filter ini.</p>`;
                } else {
                    html += rpt.books.map(b => `
                        <div class="border border-slate-200 rounded-2xl overflow-hidden">
                            <div class="bg-slate-50 px-4 py-3 flex flex-wrap justify-between items-center gap-2 border-b border-slate-200">
                                <span class="font-black text-slate-800">${esc(b.nama_buku)}</span>
                                <div class="flex flex-wrap gap-3 text-[11px] font-bold">
                                    <span class="text-slate-500">Awal: ${formatIDR(b.saldo_awal)}</span>
                                    <span class="text-emerald-600">+${formatIDR(b.total_pemasukan)}</span>
                                    <span class="text-rose-600">-${formatIDR(b.total_pengeluaran)}</span>
                                    <span class="text-indigo-700">Akhir: ${formatIDR(b.saldo_akhir)}</span>
                                </div>
                            </div>
                            <div class="overflow-x-auto max-h-60 overflow-y-auto">
                                <table class="w-full text-left text-[11px]">
                                    <thead class="bg-slate-50 text-slate-400 font-bold uppercase sticky top-0">
                                        <tr>
                                            <th class="px-3 py-2">Tgl Masuk</th>
                                            <th class="px-3 py-2 text-right">Pemasukan</th>
                                            <th class="px-3 py-2">Tgl Keluar</th>
                                            <th class="px-3 py-2">Keterangan</th>
                                            <th class="px-3 py-2">Kategori</th>
                                            <th class="px-3 py-2">Anggaran</th>
                                            <th class="px-3 py-2 text-right">Pengeluaran</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100">
                                        ${(!b.rows || b.rows.length === 0)
                                            ? `<tr><td colspan="7" class="px-3 py-4 text-center text-slate-400 italic">Tidak ada mutasi pada rentang tanggal ini.</td></tr>`
                                            : b.rows.map(row => `
                                                <tr class="hover:bg-slate-50/70">
                                                    <td class="px-3 py-2 whitespace-nowrap">${esc(row.tanggal_pemasukan)}</td>
                                                    <td class="px-3 py-2 text-right font-bold text-emerald-600">${formatIDR(row.nominal_pemasukan || 0)}</td>
                                                    <td class="px-3 py-2 whitespace-nowrap">${esc(row.tanggal_pengeluaran)}</td>
                                                    <td class="px-3 py-2 font-semibold text-slate-800">${esc(row.keterangan)}</td>
                                                    <td class="px-3 py-2">${esc(row.kategori)}</td>
                                                    <td class="px-3 py-2">${esc(row.anggaran)}</td>
                                                    <td class="px-3 py-2 text-right font-bold text-rose-600">${formatIDR(row.nominal_pengeluaran || 0)}</td>
                                                </tr>
                                            `).join('')}
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    `).join('');
                }
                body.innerHTML = html;
            } catch (err) {
                body.innerHTML = `<p class="text-rose-500 font-bold text-center py-4">Gagal terhubung ke server.</p>`;
            }
        }

        function downloadLedgerExport(format) {
            const startVal = document.getElementById('ledger-start')?.value || '';
            const endVal = document.getElementById('ledger-end')?.value || '';
            const bookId = document.getElementById('exp-book-select')?.value || '';
            if (!startVal || !endVal) {
                showToast('Harap isi rentang tanggal laporan.', 'error');
                return;
            }
            const qs = new URLSearchParams({
                action: format === 'csv' ? 'export_csv' : 'export_excel',
                start_date: startVal,
                end_date: endVal,
            });
            if (bookId) qs.set('buku_tabungan_id', bookId);
            window.location.href = `api/transaksi.php?${qs.toString()}`;
            showToast(format === 'csv' ? 'Mengunduh file CSV...' : 'Mengunduh file Excel (.xlsx)...', 'success');
        }

        async function openMoneyTrailModal() {
            openModal('modal-money-trail');
            lucide.createIcons();
            const currentYear = new Date().getFullYear();
            await loadMoneyTrailYear(currentYear);
        }

        async function loadMoneyTrailYear(yearVal) {
            const year = parseInt(yearVal, 10) || new Date().getFullYear();
            const grid = document.getElementById('mt-months-grid');
            if (grid) {
                grid.innerHTML = `<p class="col-span-full text-center text-indigo-100 text-xs py-8 italic">Memuat jejak skor bulanan...</p>`;
            }
            try {
                const res = await fetch(`api/transaksi.php?action=score_recap&year=${year}`);
                const json = await res.json();
                if (json.status !== 'success' || !json.data) {
                    if (grid) grid.innerHTML = `<p class="col-span-full text-center text-rose-100 text-xs py-8">${esc(json.message || 'Gagal memuat skor.')}</p>`;
                    return;
                }
                const d = json.data;
                safeSetText('mt-banner-year', String(d.year));
                safeSetText('mt-avg-score', d.average_score !== null ? `${d.average_score}/100` : '—');
                safeSetText('mt-recorded-meta', `${d.recorded_count || 0}/12 bulan tercatat`);

                const sel = document.getElementById('mt-year-select');
                if (sel && Array.isArray(d.available_years)) {
                    sel.innerHTML = d.available_years.map(y => `<option value="${y}" ${Number(y) === Number(d.year) ? 'selected' : ''}>${y}</option>`).join('');
                }

                if (grid && Array.isArray(d.months)) {
                    grid.innerHTML = d.months.map(m => {
                        const hasScore = m.score !== null;
                        const pillCls = !hasScore
                            ? 'bg-white/10 border-white/15 text-indigo-100'
                            : (m.status === 'Sehat'
                                ? 'bg-emerald-400/20 border-emerald-200/40 text-white'
                                : (m.status === 'Waspada'
                                    ? 'bg-amber-400/25 border-amber-200/50 text-white'
                                    : 'bg-rose-400/25 border-rose-200/50 text-white'));
                        const badgeCls = !hasScore
                            ? 'bg-white/15 text-indigo-100'
                            : (m.status === 'Sehat'
                                ? 'bg-emerald-500 text-white'
                                : (m.status === 'Waspada' ? 'bg-amber-400 text-slate-900' : 'bg-rose-500 text-white'));
                        return `
                            <div class="rounded-2xl border p-3.5 backdrop-blur-sm flex flex-col justify-between gap-2 ${pillCls}">
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-xs font-black">${esc(m.name)}</span>
                                    ${hasScore ? `<span class="text-[10px] font-black px-2 py-0.5 rounded-full ${badgeCls}">${esc(m.status)}</span>` : ''}
                                </div>
                                <div>
                                    <p class="${hasScore ? 'text-2xl font-black' : 'text-xs font-bold italic text-indigo-100/90'}">${esc(m.label)}</p>
                                </div>
                            </div>
                        `;
                    }).join('');
                }
            } catch (err) {
                if (grid) grid.innerHTML = `<p class="col-span-full text-center text-rose-100 text-xs py-8">Gagal terhubung ke server.</p>`;
            }
        }

        function downloadMoneyTrailPDF() {
            const area = document.getElementById('mt-capture-area');
            if (!area) return;
            const yearTxt = document.getElementById('mt-banner-year')?.innerText || new Date().getFullYear();
            showToast('Menyiapkan PDF Your Money Trail...', 'info');
            html2pdf().set({
                margin: 0.35,
                filename: `Your_Money_Trail_${yearTxt}.pdf`,
                image: { type: 'jpeg', quality: 0.98 },
                html2canvas: { scale: 2, useCORS: true },
                jsPDF: { unit: 'in', format: 'a4', orientation: 'landscape' }
            }).from(area).save().then(() => {
                showToast('PDF Your Money Trail berhasil diunduh!', 'success');
            }).catch(() => {
                showToast('Gagal mengunduh Your Money Trail.', 'error');
            });
        }

        // --- ADMIN VIEW DATA MANAGEMENT ---
        let adminEcosystemData = null;

        async function loadAdminEcosystemStats() {
            try {
                const res = await fetch('api/dashboard.php?mode=admin');
                const data = await res.json();
                adminEcosystemData = data.status === 'success' ? data.data : null;
                if (data.status !== 'success') console.error('Gagal memuat statistik ekosistem:', data.message);
            } catch (e) {
                adminEcosystemData = null;
                console.error('Gagal memuat statistik ekosistem admin:', e);
            }
            renderAdminEcosystemStats();
        }

        function renderAdminEcosystemStats() {
            const d = adminEcosystemData;
            if (!d) return;

            safeSetText('a-stat-today-trx', d.today_trx_count);
            safeSetText('a-stat-users', d.total_users);
            safeSetText('a-stat-balance', formatIDR(d.total_eco_balance));

            const avgScore = d.average_health_score;
            const avgText = avgScore === null || avgScore === undefined ? '—' : `${avgScore}%`;
            safeSetText('a-stat-health-avg', avgText);

            const healthCircle = document.getElementById('admin-health-circle');
            const healthPercentage = document.getElementById('admin-health-percentage');
            if (healthCircle && healthPercentage) {
                const circumference = 439.8;
                const numericScore = avgScore === null || avgScore === undefined ? 0 : avgScore;
                const offset = circumference - (numericScore / 100) * circumference;
                healthCircle.style.strokeDashoffset = offset;
                healthPercentage.innerText = avgText;
            }

            const complianceTarget = getComplianceTarget();
            safeSetText('admin-compliance-rate', d.compliance_rate + '%');
            safeSetText('admin-compliance-target-label', 'Target admin: > ' + complianceTarget + '%');
            const complianceTargetInput = document.getElementById('admin-compliance-target-input');
            if (complianceTargetInput) complianceTargetInput.value = complianceTarget;

            const compBar = document.getElementById('admin-compliance-bar');
            const rateText = document.getElementById('admin-compliance-rate');
            const isBelowTarget = d.compliance_rate < complianceTarget;
            if (compBar) {
                compBar.style.width = d.compliance_rate + '%';
                compBar.className = 'h-full transition-all duration-500 ' + (isBelowTarget ? 'bg-rose-500' : 'bg-emerald-500');
            }
            if (rateText) {
                rateText.className = 'text-4xl font-black ' + (isBelowTarget ? 'text-rose-600' : 'text-emerald-600');
            }

            const compContainer = document.getElementById('admin-needs-wants-bars');
            if (compContainer) {
                const needsTotal = d.importance_comparison.Needs || 0;
                const wantsTotal = d.importance_comparison.Wants || 0;
                const overallSpent = needsTotal + wantsTotal;

                const needsPerc = overallSpent > 0 ? Math.round((needsTotal / overallSpent) * 100) : 0;
                const wantsPerc = overallSpent > 0 ? Math.round((wantsTotal / overallSpent) * 100) : 0;

                compContainer.innerHTML = `
                    <div class="space-y-6 py-2">
                        <div class="space-y-2">
                            <div class="flex justify-between items-end">
                                <div>
                                    <span class="text-xs font-black text-indigo-900 uppercase tracking-wider block">Kebutuhan (Needs)</span>
                                    <span class="text-xs text-slate-400 font-bold">${formatIDR(needsTotal)}</span>
                                </div>
                                <span class="text-lg font-black text-indigo-600">${needsPerc}%</span>
                            </div>
                            <div class="w-full bg-slate-100 h-4 rounded-full overflow-hidden shadow-inner">
                                <div class="bg-indigo-600 h-full rounded-full transition-all duration-500" style="width: ${needsPerc}%"></div>
                            </div>
                        </div>

                        <div class="space-y-2">
                            <div class="flex justify-between items-end">
                                <div>
                                    <span class="text-xs font-black text-rose-900 uppercase tracking-wider block">Keinginan (Wants)</span>
                                    <span class="text-xs text-slate-400 font-bold">${formatIDR(wantsTotal)}</span>
                                </div>
                                <span class="text-lg font-black text-rose-600">${wantsPerc}%</span>
                            </div>
                            <div class="w-full bg-slate-100 h-4 rounded-full overflow-hidden shadow-inner">
                                <div class="bg-rose-500 h-full rounded-full transition-all duration-500" style="width: ${wantsPerc}%"></div>
                            </div>
                        </div>
                    </div>
                `;
            }

            const weeklyChartContainer = document.getElementById('admin-weekly-chart');
            if (weeklyChartContainer) {
                const last7DaysData = Object.entries(d.weekly_trend).map(([dateStr, amount]) => {
                    const dObj = new Date(dateStr + 'T00:00:00');
                    const label = `${dObj.getDate()} ${dObj.toLocaleDateString('id-ID', { month: 'short' })}`;
                    return { dateStr, label, amount };
                });
                renderWeeklyLineChartSvg(weeklyChartContainer, last7DaysData, 'weeklyChartGrad');
            }
        }

        function updateAdminData() {
            loadAdminUsers();
            loadAdminLogs();
            loadAdminEcosystemStats();
        }

        function healthStatusBadgeHtml(status) {
            if (status === 'Sehat') {
                return `<span class="bg-emerald-50 text-emerald-700 border border-emerald-200 text-[10px] font-black px-3 py-1 rounded-full uppercase">Sehat</span>`;
            }
            if (status === 'Waspada') {
                return `<span class="bg-amber-50 text-amber-700 border border-amber-200 text-[10px] font-black px-3 py-1 rounded-full uppercase">Waspada</span>`;
            }
            if (status === 'Kritis') {
                return `<span class="bg-rose-50 text-rose-700 border border-rose-200 text-[10px] font-black px-3 py-1 rounded-full uppercase">Kritis</span>`;
            }
            return `<span class="bg-slate-100 text-slate-500 border border-slate-200 text-[10px] font-black px-3 py-1 rounded-full uppercase">Belum ada data</span>`;
        }

        function roleBadgeHtml(u) {
            if (Number(u.is_super_admin) === 1) {
                return `<span class="bg-purple-50 text-purple-700 border border-purple-200 text-[10px] font-black px-2.5 py-1 rounded-full uppercase whitespace-nowrap">Super Admin</span>`;
            }
            if (u.role === 'admin') {
                return `<span class="bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-black px-2.5 py-1 rounded-full uppercase whitespace-nowrap">Admin</span>`;
            }
            return `<span class="bg-slate-100 text-slate-600 border border-slate-200 text-[10px] font-black px-2.5 py-1 rounded-full uppercase whitespace-nowrap">User</span>`;
        }

        async function promoteUserToAdmin(userId, userName) {
            if (!confirm(`Jadikan "${userName}" sebagai Admin? Pengguna tetap bisa menggunakan fitur user.`)) return;
            try {
                const res = await fetch('api/admin.php?action=promote', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ user_id: userId })
                });
                const data = await res.json();
                if (data.status === 'success') {
                    showToast(data.message || 'Pengguna berhasil dipromosikan menjadi Admin.', 'success');
                    await loadAdminUsers();
                    loadAdminLogs();
                } else {
                    showToast(data.message || 'Gagal mempromosikan pengguna.', 'error');
                }
            } catch (err) {
                showToast('Gagal terhubung ke server.', 'error');
            }
        }

        function renderAdminUsersTable() {
            const uList = document.getElementById('a-users-list');
            if (!uList) return;

            const keyword = adminUsersSearch.trim().toLowerCase();
            const filtered = keyword
                ? adminUsersData.filter(u => (u.email || '').toLowerCase().includes(keyword))
                : adminUsersData;

            const sorted = [...filtered].sort((a, b) => {
                let valA = userSortKey === 'name' ? a.name.toLowerCase() : a.balance;
                let valB = userSortKey === 'name' ? b.name.toLowerCase() : b.balance;
                if (userSortKey === 'name') {
                    return userSortOrder === 'asc' ? valA.localeCompare(valB) : valB.localeCompare(valA);
                } else {
                    return userSortOrder === 'asc' ? valA - valB : valB - valA;
                }
            });

            const totalItems = sorted.length;
            const totalPages = Math.max(1, Math.ceil(totalItems / ADMIN_USERS_PAGE_SIZE));
            if (adminUsersPage > totalPages) adminUsersPage = totalPages;
            if (adminUsersPage < 1) adminUsersPage = 1;
            const start = (adminUsersPage - 1) * ADMIN_USERS_PAGE_SIZE;
            const pageItems = sorted.slice(start, start + ADMIN_USERS_PAGE_SIZE);

            if (pageItems.length === 0) {
                uList.innerHTML = `<tr><td colspan="6" class="px-6 py-4 text-center text-slate-400 italic">${keyword ? 'Tidak ada pengguna dengan email tersebut.' : 'Belum ada data pengguna.'}</td></tr>`;
            } else {
                uList.innerHTML = pageItems.map(u => {
                    const financialStatusBadge = healthStatusBadgeHtml(u.health_status);
                    const scoreText = u.health_score !== null && u.health_score !== undefined ? `${u.health_score}%` : '—';
                    const isYou = u.id === CURRENT_USER_ID;
                    const canPromote = CURRENT_USER_IS_SUPER_ADMIN === 1 && u.role === 'user';

                    return `
                        <tr class="hover:bg-slate-50">
                            <td class="px-6 py-4">
                                <span class="font-bold text-slate-800">${esc(u.name)}</span>
                                ${isYou ? `<span class="ml-1.5 text-[10px] font-black text-indigo-500 uppercase">(Anda)</span>` : ''}
                                <div class="text-[11px] text-slate-400 font-semibold">${esc(u.email)}</div>
                            </td>
                            <td class="px-6 py-4 text-center">${roleBadgeHtml(u)}</td>
                            <td class="px-6 py-4 text-center">${financialStatusBadge}</td>
                            <td class="px-6 py-4 text-center font-black text-slate-700">${esc(scoreText)}</td>
                            <td class="px-6 py-4 text-right font-black text-slate-700">${formatIDR(u.balance)}</td>
                            <td class="px-6 py-4 text-right font-black text-slate-700 whitespace-nowrap space-x-1">
                                ${canPromote ? `<button type="button" data-promote-user="${u.id}" data-promote-name="${esc(u.name)}" class="min-h-[44px] bg-purple-50 hover:bg-purple-100 text-purple-700 rounded-xl px-3 py-2 text-xs font-black">Jadikan Admin</button>` : ''}
                                <button type="button" data-user-summary="${u.id}" class="min-h-[44px] text-indigo-600 hover:text-indigo-800 px-3 py-2">Lihat Detail</button>
                            </td>
                        </tr>
                    `;
                }).join('');
            }

            safeSetText('admin-users-page-info', `Halaman ${adminUsersPage} dari ${totalPages} (${totalItems} pengguna)`);
            const prevBtn = document.getElementById('admin-users-prev');
            const nextBtn = document.getElementById('admin-users-next');
            if (prevBtn) prevBtn.disabled = adminUsersPage <= 1;
            if (nextBtn) nextBtn.disabled = adminUsersPage >= totalPages;
        }

        function changeAdminUsersPage(delta) {
            adminUsersPage += delta;
            renderAdminUsersTable();
        }

        function handleAdminUsersSearch(value) {
            adminUsersSearch = value;
            adminUsersPage = 1;
            renderAdminUsersTable();
        }

        async function loadAdminLogs() {
            try {
                const res = await fetch('api/admin.php?action=logs');
                const data = await res.json();
                adminLogsData = data.status === 'success' ? data.data : [];
                if (data.status !== 'success') console.error('Gagal memuat log admin:', data.message);
            } catch (e) {
                adminLogsData = [];
                console.error('Gagal memuat log admin:', e);
            }
            renderAdminDashboardLogs();
            renderAdminLogsFullTable();
        }

        function adminLogRowHtml(l) {
            return `
                <tr>
                    <td class="px-4 py-3 text-[11px] font-bold text-slate-400">${esc(formatDate(l.created_at))}</td>
                    <td class="px-4 py-3"><span class="bg-slate-100 text-slate-700 px-2 py-0.5 rounded text-[10px] font-black">${esc(l.actor)}</span></td>
                    <td class="px-4 py-3 font-semibold text-slate-800 text-[11px]">${esc(l.action)}</td>
                    <td class="px-4 py-3 text-center">
                        <span class="${l.status === 'failed' ? 'bg-rose-50 text-rose-700' : 'bg-emerald-50 text-emerald-700'} text-[10px] font-extrabold px-2 py-0.5 rounded-full uppercase tracking-wider">${esc(l.status)}</span>
                    </td>
                </tr>
            `;
        }

        function renderAdminDashboardLogs() {
            const activityTbody = document.getElementById('admin-activity-tbody');
            if (!activityTbody) return;
            const logs = adminLogsData.slice(0, 10);
            if (logs.length === 0) {
                activityTbody.innerHTML = `<tr><td colspan="4" class="px-4 py-4 text-center text-slate-400 italic">Belum ada log terekam.</td></tr>`;
            } else {
                activityTbody.innerHTML = logs.map(adminLogRowHtml).join('');
            }
        }

        function renderAdminLogsFullTable() {
            const tbody = document.getElementById('admin-logs-full-tbody');
            if (!tbody) return;

            const totalItems = adminLogsData.length;
            const totalPages = Math.max(1, Math.ceil(totalItems / ADMIN_LOGS_PAGE_SIZE));
            if (adminLogsPage > totalPages) adminLogsPage = totalPages;
            if (adminLogsPage < 1) adminLogsPage = 1;

            const start = (adminLogsPage - 1) * ADMIN_LOGS_PAGE_SIZE;
            const pageItems = adminLogsData.slice(start, start + ADMIN_LOGS_PAGE_SIZE);

            if (pageItems.length === 0) {
                tbody.innerHTML = `<tr><td colspan="4" class="px-4 py-4 text-center text-slate-400 italic">Belum ada log terekam.</td></tr>`;
            } else {
                tbody.innerHTML = pageItems.map(adminLogRowHtml).join('');
            }

            safeSetText('admin-logs-page-info', `Halaman ${adminLogsPage} dari ${totalPages} (${totalItems} log)`);
            const prevBtn = document.getElementById('admin-logs-prev');
            const nextBtn = document.getElementById('admin-logs-next');
            if (prevBtn) prevBtn.disabled = adminLogsPage <= 1;
            if (nextBtn) nextBtn.disabled = adminLogsPage >= totalPages;
        }

        function changeAdminLogsPage(delta) {
            adminLogsPage += delta;
            renderAdminLogsFullTable();
        }

        async function openUserSummary(userId) {
            openModal('modal-user-summary');
            document.getElementById('us-modal-name').innerText = 'Memuat...';
            document.getElementById('us-modal-email').innerText = '';
            document.getElementById('us-modal-body').innerHTML = `<div class="text-center text-slate-400 italic py-6">Mengambil data...</div>`;

            try {
                const res = await fetch(`api/admin.php?action=user_summary&id=${userId}`);
                const data = await res.json();
                if (data.status !== 'success') {
                    document.getElementById('us-modal-body').innerHTML = `<div class="text-center text-rose-500 italic py-6">${esc(data.message)}</div>`;
                    return;
                }
                renderUserSummary(data.data);
                loadAdminLogs();
            } catch (e) {
                document.getElementById('us-modal-body').innerHTML = `<div class="text-center text-rose-500 italic py-6">Gagal memuat data.</div>`;
                console.error(e);
            }
        }

        function renderUserSummary(d) {
            document.getElementById('us-modal-name').innerText = d.name;
            document.getElementById('us-modal-email').innerText = d.email;

            const overallSpent = d.needs_total + d.wants_total;
            const needsPerc = overallSpent > 0 ? Math.round((d.needs_total / overallSpent) * 100) : 0;
            const wantsPerc = overallSpent > 0 ? Math.round((d.wants_total / overallSpent) * 100) : 0;
            const scoreStr = d.health_score !== null && d.health_score !== undefined ? `${d.health_score}/100` : '—';
            const scoreClr = d.health_status === 'Sehat'
                ? 'text-emerald-600'
                : (d.health_status === 'Waspada' ? 'text-amber-600' : (d.health_status === 'Kritis' ? 'text-rose-600' : 'text-slate-400'));
            const isCompliant = d.compliance_rate >= 80;

            document.getElementById('us-modal-body').innerHTML = `
                <div class="grid grid-cols-2 gap-3">
                    <div class="bg-slate-50 rounded-2xl p-4">
                        <span class="text-[10px] text-slate-400 font-black uppercase">Skor Kesehatan</span>
                        <p class="text-2xl font-black ${scoreClr}">${esc(scoreStr)}</p>
                        <span class="text-[11px] font-bold text-slate-500">${esc(d.health_status || 'Belum ada data')}</span>
                    </div>
                    <div class="bg-slate-50 rounded-2xl p-4">
                        <span class="text-[10px] text-slate-400 font-black uppercase">Kepatuhan Anggaran</span>
                        <p class="text-2xl font-black ${isCompliant ? 'text-emerald-600' : 'text-rose-600'}">${d.compliance_rate}%</p>
                        <span class="text-[10px] text-slate-400">${d.compliant_budgets} dari ${d.total_budgets} pos anggaran</span>
                    </div>
                </div>

                <div class="bg-indigo-50 rounded-2xl p-4">
                    <span class="text-[10px] text-indigo-600 font-black uppercase">Total Pengeluaran Bulan Ini</span>
                    <p class="text-xl font-black text-indigo-950">${formatIDR(d.total_bulan_ini)}</p>
                </div>

                <div class="space-y-2">
                    <div class="flex justify-between text-xs font-bold">
                        <span class="text-indigo-700">Kebutuhan ${needsPerc}%</span>
                        <span class="text-rose-600">Keinginan ${wantsPerc}%</span>
                    </div>
                    <div class="w-full h-3 rounded-full overflow-hidden flex bg-slate-100">
                        <div class="bg-indigo-600 h-full" style="width:${needsPerc}%"></div>
                        <div class="bg-rose-500 h-full" style="width:${wantsPerc}%"></div>
                    </div>
                </div>

                ${d.kategori_terbesar ? `
                <div class="text-xs text-slate-500">
                    Kategori pengeluaran terbesar bulan ini: <span class="font-black text-slate-800">${esc(d.kategori_terbesar)}</span> (${formatIDR(d.kategori_terbesar_total)})
                </div>` : `<div class="text-xs text-slate-400 italic">Belum ada transaksi bulan ini.</div>`}
            `;
        }

        function updateBudgetDropdown() {
            const accountId = parseInt(document.getElementById('trx-account').value, 10);
            const budgetSelect = document.getElementById('trx-budget');
            if (!budgetSelect) return;

            const trxDateVal = document.getElementById('trx-date')?.value || toLocalDateStr(new Date());
            const selectedMonth = trxDateVal.slice(0, 7);

            const targetAcc = accounts.find(a => a.id === accountId);
            const eligibleBudgets = (targetAcc && Array.isArray(targetAcc.budgets))
                ? targetAcc.budgets.filter(b => !b.periodePertama || b.periodePertama <= selectedMonth)
                : [];

            if (eligibleBudgets.length > 0) {
                const optionsHtml = `<option value="free">Bebas (Tanpa Anggaran)</option>` +
                    eligibleBudgets.map(b => `<option value="${b.id}">${esc(b.name)} (Limit: ${formatIDR(b.limit)})</option>`).join('');
                budgetSelect.innerHTML = optionsHtml;
            } else {
                budgetSelect.innerHTML = `<option value="free">Bebas (Tanpa Anggaran)</option>`;
            }
        }

        // --- SYSTEM HELPERS ---
        function populateSelectOptions() {
            const accEl = document.getElementById('trx-account');
            const catEl = document.getElementById('trx-category');
            if (accEl) {
                accEl.innerHTML = accounts.map(a => `<option value="${a.id}">${esc(a.name)} (${esc(formatIDR(a.current))})</option>`).join('');
                updateBudgetDropdown();
            }
            if (catEl) {
                const allowedCats = categories.filter(c => c.type === 'master' || (c.type === 'kustom' && c.id_user === CURRENT_USER_ID));
                catEl.innerHTML = allowedCats.map(c => `<option value="${esc(c.name)}">${esc(c.name)} [${esc(c.type.toUpperCase())}]</option>`).join('');
            }
        }

        async function saveAndRefresh() {
            await loadData(currentRole);
            updateAllUI();
            if (currentRole === 'admin') {
                updateAdminData();
            }
        }

        async function loadData(targetRole = currentRole) {
            try {
                if (targetRole === 'admin') {
                    const resCat = await fetch('api/kategori.php');
                    const jsonCat = await resCat.json();
                    if (jsonCat.status === 'success') {
                        categories = jsonCat.data.map(c => ({
                            id: parseInt(c.id, 10),
                            id_user: c.user_id ? parseInt(c.user_id, 10) : null,
                            name: c.nama_kategori,
                            type: c.jenis_kategori,
                            createdAt: c.created_at,
                            updatedAt: c.updated_at
                        }));
                    }
                    return;
                }

                if (!calendarMonth) {
                    calendarMonth = toLocalDateStr(new Date()).slice(0, 7);
                }

                const fetchJsonNoStore = async (url) => {
                    const res = await fetch(url, { cache: 'no-store' });
                    return await res.json();
                };

                const settled = await Promise.allSettled([
                    fetchJsonNoStore('api/kategori.php'),
                    fetchJsonNoStore('api/buku_tabungan.php'),
                    fetchJsonNoStore('api/transaksi.php'),
                    fetchJsonNoStore('api/tingkat_anggaran.php?action=list'),
                    fetchJsonNoStore('api/notifikasi.php?action=list'),
                    fetchJsonNoStore('api/kesehatan_finansial.php?mode=me'),
                    fetchJsonNoStore(`api/transaksi.php?action=calendar&month=${encodeURIComponent(calendarMonth)}`),
                    fetchJsonNoStore('api/dashboard.php?mode=user'),
                    fetchJsonNoStore('api/pemasukan.php'),
                ]);

                const valOrNull = (r) => (r.status === 'fulfilled' ? r.value : null);
                const [jsonCat, jsonAcc, jsonTrx, jsonTiers, jsonNotif, jsonHealth, jsonCal, jsonUserOv, jsonInc] = settled.map(valOrNull);

                if (jsonCat && jsonCat.status === 'success') {
                    categories = jsonCat.data.map(c => ({
                        id: parseInt(c.id, 10),
                        id_user: c.user_id ? parseInt(c.user_id, 10) : null,
                        name: c.nama_kategori,
                        type: c.jenis_kategori,
                        createdAt: c.created_at,
                        updatedAt: c.updated_at
                    }));
                }

                if (jsonAcc && jsonAcc.status === 'success') {
                    accounts = jsonAcc.data.map(a => ({
                        id: parseInt(a.id, 10),
                        id_user: parseInt(a.user_id, 10),
                        name: a.nama_buku,
                        initial: parseFloat(a.saldo_awal),
                        current: parseFloat(a.saldo_saat_ini),
                        budgets: a.budgets ? a.budgets.map(b => ({
                            id: parseInt(b.id, 10),
                            id_buku: parseInt(b.buku_tabungan_id, 10),
                            name: b.nama_anggaran,
                            limit: parseFloat(b.limit_efektif),
                            limitBase: parseFloat(b.limit_dasar),
                            carry: parseFloat(b.bawa_sisa || 0),
                            spent: parseFloat(b.terpakai_bulan_ini || 0),
                            pct: parseFloat(b.persen_terpakai || 0),
                            tingkatId: (b.tingkat_id !== null && b.tingkat_id !== undefined) ? parseInt(b.tingkat_id, 10) : null,
                            tingkatOtomatis: Number(b.tingkat_otomatis || 0) === 1,
                            tingkatName: b.nama_tingkat,
                            periodePertama: b.periode_pertama || null,
                            paceStatus: b.status_laju,
                            periode: b.periode,
                            createdAt: b.created_at,
                            updatedAt: b.updated_at
                        })) : [],
                        createdAt: a.created_at,
                        updatedAt: a.updated_at
                    }));
                }

                if (jsonTrx && jsonTrx.status === 'success') {
                    transactions = jsonTrx.data.map(t => ({
                        id: parseInt(t.id, 10),
                        accountId: parseInt(t.buku_tabungan_id, 10),
                        accountName: t.nama_buku,
                        budgetId: t.anggaran_id ? parseInt(t.anggaran_id, 10) : 'free',
                        budgetName: t.nama_anggaran || '',
                        categoryId: parseInt(t.kategori_id, 10),
                        category: t.nama_kategori,
                        date: t.tanggal_transaksi,
                        note: t.keterangan,
                        amount: parseFloat(t.nominal),
                        importance: t.prioritas,
                        receipt: t.bukti_pengeluaran,
                        createdAt: t.created_at,
                        updatedAt: t.updated_at
                    }));
                }

                if (jsonTiers && jsonTiers.status === 'success') {
                    tiers = jsonTiers.data;
                }

                if (jsonNotif && jsonNotif.status === 'success') {
                    notifications = jsonNotif.data || [];
                    unreadCount = Number(jsonNotif.unread_count || 0);
                }

                if (jsonHealth && jsonHealth.status === 'success') {
                    healthData = jsonHealth.data;
                }

                if (jsonCal && jsonCal.status === 'success') {
                    calendarData = jsonCal.data;
                }

                if (jsonUserOv && jsonUserOv.status === 'success') {
                    userOverviewData = jsonUserOv.data;
                }

                if (jsonInc && jsonInc.status === 'success') {
                    incomes = Array.isArray(jsonInc.data) ? jsonInc.data : [];
                }
            } catch (err) {
                console.error('Gagal mengambil data dari server:', err);
                showToast('Koneksi server terganggu.', 'error');
            }
        }

        function formatIDR(n) { return new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', maximumFractionDigits: 0 }).format(n); }
        function formatDate(iso) { return new Date(iso).toLocaleDateString('id-ID', { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }); }

        function toLocalDateStr(date) {
            const year = date.getFullYear();
            const month = String(date.getMonth() + 1).padStart(2, '0');
            const day = String(date.getDate()).padStart(2, '0');
            return `${year}-${month}-${day}`;
        }

        async function handleLogout() {
            if (confirm('Apakah Anda yakin ingin logout dari sistem?')) {
                try {
                    let res = await fetch('api/auth.php?action=logout');
                    let json = await res.json();
                    if (json.status === 'success') {
                        window.location.replace('./');
                    } else {
                        showToast(json.message, 'error');
                    }
                } catch (err) {
                    showToast('Gagal logout.', 'error');
                }
            }
        }

        async function handleDeleteAccount() {
            if (confirm('Apakah Anda yakin ingin MENGHAPUS AKUN secara permanen?\nTindakan ini TIDAK DAPAT DIBATALKAN dan seluruh data buku tabungan, anggaran, serta riwayat transaksi Anda akan dihapus selamanya.')) {
                if (confirm('Konfirmasi terakhir: Anda benar-benar yakin ingin menghapus akun ini?')) {
                    try {
                        let res = await fetch('api/auth.php?action=delete_account', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' }
                        });
                        let json = await res.json();
                        if (json.status === 'success') {
                            alert('Akun Anda berhasil dihapus.');
                            window.location.replace('./');
                        } else {
                            showToast(json.message, 'error');
                        }
                    } catch (err) {
                        showToast('Gagal menghapus akun.', 'error');
                    }
                }
            }
        }

        function showToast(msg, type) {
            const t = document.getElementById('toast');
            if (t) {
                const msgEl = document.getElementById('toast-message');
                if (msgEl) msgEl.innerText = msg;
                t.classList.remove('translate-y-32');
                setTimeout(() => t.classList.add('translate-y-32'), 3000);
            }
        }
    </script>
</body>
</html>