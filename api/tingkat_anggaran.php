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
$action = $_GET['action'] ?? $input['action'] ?? ($_SERVER['REQUEST_METHOD'] === 'GET' ? 'list' : 'update');
if ($action !== 'list') {
    CsrfGuard::requireValid($input);
}

try {
    if ($action === 'list') {
        $data = TingkatService::list($pdo, $userId);
        echo json_encode(['status' => 'success', 'data' => $data]);
        exit;
    }

    if ($action === 'create') {
        TingkatService::create($pdo, $userId, '', 0, 0.0);
    }

    if ($action === 'update') {
        $id = (int) ($input['id'] ?? 0);
        $rawPenalti = $input['skor_penalti'] ?? null;
        if ($rawPenalti === null || $rawPenalti === '' || !is_numeric($rawPenalti)) {
            throw new InvalidArgumentException('Skor penalti wajib diisi dengan angka yang valid.');
        }

        $data = TingkatService::update($pdo, $userId, $id, (float) $rawPenalti);
        SystemLogger::write(
            $pdo,
            $actor,
            "Memperbarui skor penalti {$data['nama_tingkat']} menjadi -{$data['skor_penalti']}/hari"
        );
        echo json_encode(['status' => 'success', 'message' => 'Skor penalti tingkat berhasil diperbarui.', 'data' => $data]);
        exit;
    }

    if ($action === 'delete') {
        $id = (int) ($input['id'] ?? $_GET['id'] ?? 0);
        TingkatService::delete($pdo, $userId, $id);
    }

    echo json_encode(['status' => 'error', 'message' => 'Action tidak dikenali.']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
