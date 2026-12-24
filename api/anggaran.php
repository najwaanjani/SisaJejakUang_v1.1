<?php
// api/anggaran.php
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
    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        CsrfGuard::requireValid($input);
        $action = $_GET['action'] ?? $input['action'] ?? 'create';

        if ($action === 'create') {
            $bukuTabunganId = (int) ($input['buku_tabungan_id'] ?? 0);
            $namaAnggaran = (string) ($input['nama_anggaran'] ?? '');
            $batasLimit = (float) ($input['batas_limit'] ?? 0);
            $tingkatId = isset($input['tingkat_id']) && $input['tingkat_id'] !== '' ? (int) $input['tingkat_id'] : null;

            $data = AnggaranService::create($pdo, $userId, $bukuTabunganId, $namaAnggaran, $batasLimit, $tingkatId, $actor);
            echo json_encode([
                'status' => 'success',
                'message' => 'Anggaran berhasil ditambahkan.',
                'data' => $data,
            ]);
            exit;
        }

        if ($action === 'update') {
            $id = (int) ($input['id'] ?? 0);
            $namaAnggaran = (string) ($input['nama_anggaran'] ?? '');
            $batasLimit = (float) ($input['batas_limit'] ?? 0);
            $tingkatId = isset($input['tingkat_id']) && $input['tingkat_id'] !== '' ? (int) $input['tingkat_id'] : null;

            $data = AnggaranService::update($pdo, $userId, $id, $namaAnggaran, $batasLimit, $tingkatId, $actor);
            echo json_encode([
                'status' => 'success',
                'message' => 'Anggaran berhasil diperbarui.',
                'data' => $data,
            ]);
            exit;
        }

        if ($action === 'delete') {
            $id = (int) ($input['id'] ?? 0);
            AnggaranService::delete($pdo, $userId, $id, $actor);
            echo json_encode(['status' => 'success', 'message' => 'Anggaran berhasil dihapus.']);
            exit;
        }

        echo json_encode(['status' => 'error', 'message' => 'Action tidak dikenali.']);
        exit;
    }

    if ($method === 'DELETE') {
        CsrfGuard::requireValid();
        $id = (int) ($_GET['id'] ?? 0);
        AnggaranService::delete($pdo, $userId, $id, $actor);
        echo json_encode(['status' => 'success', 'message' => 'Anggaran berhasil dihapus.']);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan.']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
