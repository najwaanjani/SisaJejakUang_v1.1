<?php
// api/auth.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/autoload.php';

header('Content-Type: application/json');

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}
$action = $_GET['action'] ?? $input['action'] ?? 'check';

try {
    if ($action === 'login') {
        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        if ($email === '' || $password === '') {
            echo json_encode(['status' => 'error', 'message' => 'Email dan Password wajib diisi.']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT * FROM tb_user WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, (string) $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['name'] = (string) $user['name'];
            $_SESSION['email'] = (string) $user['email'];
            $_SESSION['role'] = (string) $user['role'];
            $_SESSION['is_super_admin'] = (int) ($user['is_super_admin'] ?? 0);

            if ($user['role'] === 'user') {
                $uid = (int) $user['id'];
                TingkatService::ensureDefaults($pdo, $uid);
                PemasukanService::ensureScheduledIncomes($pdo, $uid);
                BudgetPeriodService::ensureForUser($pdo, $uid);
                NotificationService::evaluateAll($pdo, $uid);
            }

            $csrfToken = CsrfGuard::token();
            SystemLogger::write($pdo, $email, 'Login berhasil', 'success');

            echo json_encode([
                'status' => 'success',
                'message' => 'Login berhasil',
                'csrf_token' => $csrfToken,
                'user' => [
                    'id' => (int) $user['id'],
                    'name' => (string) $user['name'],
                    'email' => (string) $user['email'],
                    'role' => (string) $user['role'],
                    'is_super_admin' => (int) ($user['is_super_admin'] ?? 0),
                ],
            ]);
        } else {
            SystemLogger::write($pdo, $email !== '' ? $email : 'Guest', 'Percobaan login gagal', 'failed');
            echo json_encode(['status' => 'error', 'message' => 'Email atau Password salah.']);
        }
        exit;
    }

    if ($action === 'register') {
        AuthService::register($pdo, $input);
        echo json_encode(['status' => 'success', 'message' => 'Pendaftaran berhasil. Silakan login.']);
        exit;
    }

    if ($action === 'logout') {
        CsrfGuard::requireValid($input);
        $actor = (string) ($_SESSION['email'] ?? 'Guest');
        SystemLogger::write($pdo, $actor, 'Logout berhasil', 'success');
        session_destroy();
        echo json_encode(['status' => 'success', 'message' => 'Logout berhasil.']);
        exit;
    }

    if ($action === 'delete_account') {
        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized.']);
            exit;
        }
        CsrfGuard::requireValid($input);
        $userId = (int) $_SESSION['user_id'];
        $email = (string) ($_SESSION['email'] ?? '');

        AuthService::deleteAccount($pdo, $userId, $email);
        session_destroy();

        echo json_encode(['status' => 'success', 'message' => 'Akun berhasil dihapus.']);
        exit;
    }

    if ($action === 'update_account') {
        if (!isset($_SESSION['user_id'])) {
            echo json_encode(['status' => 'error', 'message' => 'Unauthorized.']);
            exit;
        }
        CsrfGuard::requireValid($input);
        $userId = (int) $_SESSION['user_id'];
        $name = trim((string) ($input['name'] ?? ''));
        $email = trim((string) ($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        if ($name === '' || $email === '') {
            echo json_encode(['status' => 'error', 'message' => 'Nama dan Email tidak boleh kosong.']);
            exit;
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            echo json_encode(['status' => 'error', 'message' => 'Format email tidak valid.']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT id FROM tb_user WHERE email = ? AND id != ?");
        $stmt->execute([$email, $userId]);
        if ($stmt->fetch()) {
            echo json_encode(['status' => 'error', 'message' => 'Email sudah terdaftar oleh pengguna lain.']);
            exit;
        }

        if ($password !== '') {
            $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
            $stmtUpd = $pdo->prepare("UPDATE tb_user SET name = ?, email = ?, password = ? WHERE id = ?");
            $stmtUpd->execute([$name, $email, $hashedPassword, $userId]);
        } else {
            $stmtUpd = $pdo->prepare("UPDATE tb_user SET name = ?, email = ? WHERE id = ?");
            $stmtUpd->execute([$name, $email, $userId]);
        }

        $_SESSION['name'] = $name;
        $_SESSION['email'] = $email;
        SystemLogger::write($pdo, $email, 'Memperbarui profil akun', 'success');

        echo json_encode(['status' => 'success', 'message' => 'Pengaturan akun berhasil disimpan.']);
        exit;
    }

    if ($action === 'check') {
        if (isset($_SESSION['user_id'])) {
            echo json_encode([
                'status' => 'success',
                'logged_in' => true,
                'user' => [
                    'id' => (int) $_SESSION['user_id'],
                    'name' => (string) $_SESSION['name'],
                    'email' => (string) $_SESSION['email'],
                    'role' => (string) $_SESSION['role'],
                    'is_super_admin' => (int) ($_SESSION['is_super_admin'] ?? 0),
                ],
            ]);
        } else {
            echo json_encode([
                'status' => 'success',
                'logged_in' => false,
            ]);
        }
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Action tidak dikenali.']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
