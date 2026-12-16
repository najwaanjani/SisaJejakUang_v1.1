<?php
// api/tingkat_anggaran.php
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
$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    $input = $_POST;
}
$action = $_GET['action'] ?? $input['action'] ?? ($_SERVER['REQUEST_METHOD'] === 'GET' ? 'list' : 'create');

try {
    if ($action === 'list') {
        $data = TingkatService::list($pdo, $userId);
        echo json_encode(['status' => 'success', 'data' => $data]);
        exit;
    }

    if ($action === 'create') {
        $nama = trim((string) ($input['nama_tingkat'] ?? ''));
        $urutan = (int) ($input['urutan'] ?? 0);
        $rawBatas = $input['batas_porsi'] ?? null;
        $batasPorsi = ($rawBatas === null || $rawBatas === '') ? null : (float) $rawBatas;

        $data = TingkatService::create($pdo, $userId, $nama, $urutan, $batasPorsi);
        SystemLogger::write($pdo, $actor, "Membuat Tingkat Anggaran: {$nama}");
        echo json_encode(['status' => 'success', 'message' => 'Tingkat anggaran berhasil ditambahkan.', 'data' => $data]);
        exit;
    }

    if ($action === 'update') {
        $id = (int) ($input['id'] ?? 0);
        $nama = trim((string) ($input['nama_tingkat'] ?? ''));
        $urutan = (int) ($input['urutan'] ?? 0);
        $rawBatas = $input['batas_porsi'] ?? null;
        $batasPorsi = ($rawBatas === null || $rawBatas === '') ? null : (float) $rawBatas;

        $data = TingkatService::update($pdo, $userId, $id, $nama, $urutan, $batasPorsi);
        SystemLogger::write($pdo, $actor, "Memperbarui Tingkat Anggaran ID {$id}");
        echo json_encode(['status' => 'success', 'message' => 'Tingkat anggaran berhasil diperbarui.', 'data' => $data]);
        exit;
    }

    if ($action === 'delete') {
        $id = (int) ($input['id'] ?? $_GET['id'] ?? 0);
        $nama = TingkatService::delete($pdo, $userId, $id);
        SystemLogger::write($pdo, $actor, "Menghapus Tingkat Anggaran: {$nama}");
        echo json_encode(['status' => 'success', 'message' => 'Tingkat anggaran berhasil dihapus.']);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Action tidak dikenali.']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
