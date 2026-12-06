<?php
// api/anggaran.php
session_start();
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
    exit;
}

$userId = $_SESSION['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

// Helper untuk log audit
function writeLog($pdo, $actor, $action, $status = 'success') {
    try {
        $stmt = $pdo->prepare("INSERT INTO tb_system_logs (actor, action, status) VALUES (?, ?, ?)");
        $stmt->execute([$actor, $action, $status]);
    } catch (Exception $e) {}
}

try {
    if ($method === 'GET') {
        // Ambil daftar seluruh pos anggaran milik pengguna login beserta kalkulasi terpakai
        $stmt = $pdo->prepare("
            SELECT a.*, b.nama_buku, COALESCE(SUM(t.nominal), 0) as spent
            FROM tb_anggaran a
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id
            LEFT JOIN tb_transaksi t ON t.anggaran_id = a.id
            WHERE b.user_id = ?
            GROUP BY a.id, a.buku_tabungan_id, a.nama_anggaran, a.batas_limit, a.prioritas, a.created_at, a.updated_at, b.nama_buku
            ORDER BY FIELD(a.prioritas, 'Primer', 'Sekunder', 'Tersier'), a.nama_anggaran ASC
        ");
        $stmt->execute([$userId]);
        $budgets = $stmt->fetchAll();

        // Rekapitulasi per tingkat prioritas
        $prioritySummary = [
            'Primer' => ['limit' => 0, 'spent' => 0, 'count' => 0],
            'Sekunder' => ['limit' => 0, 'spent' => 0, 'count' => 0],
            'Tersier' => ['limit' => 0, 'spent' => 0, 'count' => 0]
        ];

        foreach ($budgets as $b) {
            $p = in_array($b['prioritas'] ?? '', ['Primer', 'Sekunder', 'Tersier']) ? $b['prioritas'] : 'Primer';
            $prioritySummary[$p]['limit'] += (float) $b['batas_limit'];
            $prioritySummary[$p]['spent'] += (float) $b['spent'];
            $prioritySummary[$p]['count'] += 1;
        }

        echo json_encode([
            'status' => 'success',
            'data' => $budgets,
            'summary' => $prioritySummary
        ]);
        exit;
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
        $action = $_GET['action'] ?? $input['action'] ?? 'create';

        if ($action === 'create') {
            // Buat Anggaran Baru
            $buku_tabungan_id = (int) ($input['buku_tabungan_id'] ?? 0);
            $nama_anggaran = trim($input['nama_anggaran'] ?? '');
            $batas_limit = (float) ($input['batas_limit'] ?? 0);
            $prioritas = trim($input['prioritas'] ?? 'Primer');
            $validPrioritas = ['Primer', 'Sekunder', 'Tersier'];
            if (!in_array($prioritas, $validPrioritas)) {
                $prioritas = 'Primer';
            }

            if ($buku_tabungan_id <= 0 || empty($nama_anggaran) || $batas_limit <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'Semua kolom anggaran wajib diisi dengan valid.']);
                exit;
            }

            // Validasi kepemilikan buku tabungan dan saldo
            $stmt = $pdo->prepare("SELECT nama_buku, saldo_saat_ini FROM tb_buku_tabungan WHERE id = ? AND user_id = ?");
            $stmt->execute([$buku_tabungan_id, $userId]);
            $book = $stmt->fetch();

            if (!$book) {
                echo json_encode(['status' => 'error', 'message' => 'Buku tabungan tidak ditemukan.']);
                exit;
            }

            if ($batas_limit > (float) $book['saldo_saat_ini']) {
                echo json_encode([
                    'status' => 'error', 
                    'message' => 'Gagal: Batas anggaran (Rp ' . number_format($batas_limit, 0, ',', '.') . ') tidak boleh melebihi saldo buku tabungan saat ini (Rp ' . number_format($book['saldo_saat_ini'], 0, ',', '.') . ').'
                ]);
                exit;
            }

            $stmt = $pdo->prepare("INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, prioritas) VALUES (?, ?, ?, ?)");
            $stmt->execute([$buku_tabungan_id, $nama_anggaran, $batas_limit, $prioritas]);
            $newBudgetId = $pdo->lastInsertId();

            writeLog($pdo, $_SESSION['email'], "Membuat Anggaran [$prioritas]: $nama_anggaran di buku " . $book['nama_buku']);

            echo json_encode([
                'status' => 'success',
                'message' => 'Anggaran berhasil ditambahkan.',
                'data' => [
                    'id' => $newBudgetId,
                    'buku_tabungan_id' => $buku_tabungan_id,
                    'nama_anggaran' => $nama_anggaran,
                    'batas_limit' => $batas_limit,
                    'prioritas' => $prioritas
                ]
            ]);
            exit;
        }

        elseif ($action === 'update') {
            // Edit Anggaran
            $id = (int) ($input['id'] ?? 0);
            $nama_anggaran = trim($input['nama_anggaran'] ?? '');
            $batas_limit = (float) ($input['batas_limit'] ?? 0);
            $prioritas = trim($input['prioritas'] ?? 'Primer');
            $validPrioritas = ['Primer', 'Sekunder', 'Tersier'];
            if (!in_array($prioritas, $validPrioritas)) {
                $prioritas = 'Primer';
            }

            if ($id <= 0 || empty($nama_anggaran) || $batas_limit <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'Semua kolom anggaran wajib diisi dengan valid.']);
                exit;
            }

            // Validasi kepemilikan anggaran via buku tabungan
            $stmt = $pdo->prepare("
                SELECT a.id, a.buku_tabungan_id, b.nama_buku, b.saldo_saat_ini 
                FROM tb_anggaran a 
                JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id 
                WHERE a.id = ? AND b.user_id = ?
            ");
            $stmt->execute([$id, $userId]);
            $budget = $stmt->fetch();

            if (!$budget) {
                echo json_encode(['status' => 'error', 'message' => 'Anggaran tidak ditemukan atau bukan milik Anda.']);
                exit;
            }

            // Validasi batas limit tidak melebihi saldo tabungan
            if ($batas_limit > (float) $budget['saldo_saat_ini']) {
                echo json_encode([
                    'status' => 'error', 
                    'message' => 'Gagal: Batas anggaran (Rp ' . number_format($batas_limit, 0, ',', '.') . ') tidak boleh melebihi saldo buku tabungan saat ini (Rp ' . number_format($budget['saldo_saat_ini'], 0, ',', '.') . ').'
                ]);
                exit;
            }

            $stmt = $pdo->prepare("UPDATE tb_anggaran SET nama_anggaran = ?, batas_limit = ?, prioritas = ? WHERE id = ?");
            $stmt->execute([$nama_anggaran, $batas_limit, $prioritas, $id]);

            writeLog($pdo, $_SESSION['email'], "Mengubah Anggaran ID $id: $nama_anggaran [$prioritas] menjadi limit Rp " . number_format($batas_limit, 0, ',', '.'));

            echo json_encode([
                'status' => 'success',
                'message' => 'Anggaran berhasil diperbarui.',
                'data' => [
                    'id' => $id,
                    'buku_tabungan_id' => $budget['buku_tabungan_id'],
                    'nama_anggaran' => $nama_anggaran,
                    'batas_limit' => $batas_limit,
                    'prioritas' => $prioritas
                ]
            ]);
            exit;
        }

        elseif ($action === 'delete') {
            // Hapus Anggaran
            $id = (int) ($input['id'] ?? 0);

            if ($id <= 0) {
                echo json_encode(['status' => 'error', 'message' => 'ID anggaran tidak valid.']);
                exit;
            }

            // Validasi kepemilikan anggaran via buku tabungan
            $stmt = $pdo->prepare("
                SELECT a.nama_anggaran, b.nama_buku 
                FROM tb_anggaran a 
                JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id 
                WHERE a.id = ? AND b.user_id = ?
            ");
            $stmt->execute([$id, $userId]);
            $budget = $stmt->fetch();

            if (!$budget) {
                echo json_encode(['status' => 'error', 'message' => 'Anggaran tidak ditemukan atau bukan milik Anda.']);
                exit;
            }

            $stmt = $pdo->prepare("DELETE FROM tb_anggaran WHERE id = ?");
            $stmt->execute([$id]);

            writeLog($pdo, $_SESSION['email'], "Menghapus Anggaran: " . $budget['nama_anggaran'] . " dari " . $budget['nama_buku']);

            echo json_encode(['status' => 'success', 'message' => 'Anggaran berhasil dihapus.']);
            exit;
        }
    }

    elseif ($method === 'DELETE') {
        // Alternatif jika client mengirim request DELETE langsung
        $id = (int) ($_GET['id'] ?? 0);

        if ($id <= 0) {
            echo json_encode(['status' => 'error', 'message' => 'ID anggaran tidak valid.']);
            exit;
        }

        $stmt = $pdo->prepare("
            SELECT a.nama_anggaran, b.nama_buku 
            FROM tb_anggaran a 
            JOIN tb_buku_tabungan b ON a.buku_tabungan_id = b.id 
            WHERE a.id = ? AND b.user_id = ?
        ");
        $stmt->execute([$id, $userId]);
        $budget = $stmt->fetch();

        if (!$budget) {
            echo json_encode(['status' => 'error', 'message' => 'Anggaran tidak ditemukan atau bukan milik Anda.']);
            exit;
        }

        $stmt = $pdo->prepare("DELETE FROM tb_anggaran WHERE id = ?");
        $stmt->execute([$id]);

        writeLog($pdo, $_SESSION['email'], "Menghapus Anggaran: " . $budget['nama_anggaran'] . " dari " . $budget['nama_buku']);

        echo json_encode(['status' => 'success', 'message' => 'Anggaran berhasil dihapus.']);
        exit;
    }

    else {
        echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan.']);
        exit;
    }
} catch (Exception $e) {
    echo json_encode(['status' => 'error', 'message' => 'Gagal memproses anggaran: ' . $e->getMessage()]);
    exit;
}
