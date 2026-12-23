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
            // Ambil anggaran untuk buku tabungan ini (diurutkan Primer -> Sekunder -> Tersier)
            $stmtB = $pdo->prepare("SELECT * FROM tb_anggaran WHERE buku_tabungan_id = ? ORDER BY FIELD(prioritas, 'Primer', 'Sekunder', 'Tersier'), id ASC");
            $stmtB->execute([$book['id']]);
            $budgets = $stmtB->fetchAll();
            
            // Hitung akumulasi terpakai untuk setiap anggaran
            foreach ($budgets as &$b) {
                $b['prioritas'] = normalizeBudgetPriority($b['prioritas'] ?? 'Primer');
                $stmtSpent = $pdo->prepare("SELECT SUM(nominal) as spent FROM tb_transaksi WHERE buku_tabungan_id = ? AND anggaran_id = ?");
                $stmtSpent->execute([$book['id'], $b['id']]);
                $b['spent'] = (float) ($stmtSpent->fetch()['spent'] ?? 0);
            }

            $book['budgets'] = $budgets;
            $result[] = $book;
        }

        echo json_encode(['status' => 'success', 'data' => $result]);
        exit;
    }

    if ($method === 'POST' && ($_GET['action'] ?? '') === 'update') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        $id = (int) ($input['id'] ?? 0);
        $namaBuku = (string) ($input['nama_buku'] ?? '');
        $saldoAwal = (float) ($input['saldo_awal'] ?? 0);

        $data = BukuTabunganService::update($pdo, $userId, $id, $namaBuku, $saldoAwal, $actor);
        echo json_encode([
            'status'     => 'success',
            'message'    => 'Buku Tabungan berhasil diperbarui.',
            'peringatan' => $data['peringatan'],
            'data'       => $data,
        ]);
        exit;
    }

    if ($method === 'POST' && ($_GET['action'] ?? '') !== 'delete') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        $namaBuku = (string) ($input['nama_buku'] ?? '');
        $saldoAwal = (float) ($input['saldo_awal'] ?? 0);

        $data = BukuTabunganService::create($pdo, $userId, $namaBuku, $saldoAwal, $actor);
        echo json_encode([
            'status' => 'success',
            'message' => 'Buku Tabungan berhasil dibuat.',
            'data' => $data,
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
