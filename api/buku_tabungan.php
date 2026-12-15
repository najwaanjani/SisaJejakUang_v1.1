<?php
// api/buku_tabungan.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/autoload.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$actor = (string) ($_SESSION['email'] ?? "user:{$userId}");
$method = $_SERVER['REQUEST_METHOD'];

try {
    if ($method === 'GET') {
        TingkatService::ensureDefaults($pdo, $userId);
        BudgetPeriodService::ensureForUser($pdo, $userId);

        $stmt = $pdo->prepare("SELECT * FROM tb_buku_tabungan WHERE user_id = ? ORDER BY id DESC");
        $stmt->execute([$userId]);
        $books = $stmt->fetchAll();

        $result = [];
        foreach ($books as $book) {
            $book['budgets'] = AnggaranService::listByBook($pdo, $userId, (int) $book['id']);
            $result[] = $book;
        }

        echo json_encode(['status' => 'success', 'data' => $result]);
        exit;
    }

    if ($method === 'POST' && ($_GET['action'] ?? '') !== 'delete') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        $namaBuku = trim((string) ($input['nama_buku'] ?? ''));
        $saldoAwal = (float) ($input['saldo_awal'] ?? 0);

        if ($namaBuku === '') {
            echo json_encode(['status' => 'error', 'message' => 'Nama buku tabungan tidak boleh kosong.']);
            exit;
        }
        if ($saldoAwal < 0) {
            echo json_encode(['status' => 'error', 'message' => 'Saldo awal tidak boleh negatif.']);
            exit;
        }

        $stmt = $pdo->prepare("INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini) VALUES (?, ?, ?, ?)");
        $stmt->execute([$userId, $namaBuku, $saldoAwal, $saldoAwal]);
        $newBookId = (int) $pdo->lastInsertId();

        SystemLogger::write($pdo, $actor, "Membuat Buku Tabungan: {$namaBuku}");

        echo json_encode([
            'status' => 'success',
            'message' => 'Buku Tabungan berhasil dibuat.',
            'data' => [
                'id' => $newBookId,
                'nama_buku' => $namaBuku,
                'saldo_awal' => $saldoAwal,
                'saldo_saat_ini' => $saldoAwal,
            ],
        ]);
        exit;
    }

    if ($method === 'DELETE' || ($method === 'POST' && ($_GET['action'] ?? '') === 'delete')) {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        $id = (int) ($input['id'] ?? $_GET['id'] ?? 0);

        if ($id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'ID buku tabungan tidak valid.']);
            exit;
        }

        $stmt = $pdo->prepare("SELECT nama_buku FROM tb_buku_tabungan WHERE id = ? AND user_id = ?");
        $stmt->execute([$id, $userId]);
        $book = $stmt->fetch();

        if (!$book) {
            echo json_encode(['status' => 'error', 'message' => 'Buku tabungan tidak ditemukan atau bukan milik Anda.']);
            exit;
        }

        $stmtDel = $pdo->prepare("DELETE FROM tb_buku_tabungan WHERE id = ? AND user_id = ?");
        $stmtDel->execute([$id, $userId]);

        SystemLogger::write($pdo, $actor, "Menghapus Buku Tabungan: " . $book['nama_buku']);

        echo json_encode(['status' => 'success', 'message' => 'Buku Tabungan berhasil dihapus.']);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan.']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal memproses buku tabungan: ' . $e->getMessage()]);
}
