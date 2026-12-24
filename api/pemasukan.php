<?php
// api/pemasukan.php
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
        PemasukanService::ensureScheduledIncomes($pdo, $userId);
        $startDate = $_GET['start_date'] ?? null;
        $endDate = $_GET['end_date'] ?? null;
        $bukuTabunganId = isset($_GET['buku_tabungan_id']) && $_GET['buku_tabungan_id'] !== ''
            ? (int) $_GET['buku_tabungan_id']
            : null;

        $rows = PemasukanService::list($pdo, $userId, $startDate, $endDate, $bukuTabunganId);
        echo json_encode(['status' => 'success', 'data' => $rows]);
        exit;
    }

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        CsrfGuard::requireValid($input);

        $action = $_GET['action'] ?? $input['action'] ?? 'batch_add';
        if ($action === 'batch_add') {
            $entries = is_array($input['entries'] ?? null) ? $input['entries'] : [];
            $tanggal = isset($input['tanggal_pemasukan']) && trim((string) $input['tanggal_pemasukan']) !== ''
                ? trim((string) $input['tanggal_pemasukan'])
                : null;
            $modeInput = (string) ($input['mode_input'] ?? 'manual');
            $jadwalOtomatis = (string) ($input['jadwal_otomatis'] ?? 'sekali');
            $keterangan = isset($input['keterangan']) ? (string) $input['keterangan'] : null;

            $res = PemasukanService::batchAdd(
                $pdo,
                $userId,
                $entries,
                $tanggal,
                $modeInput,
                $jadwalOtomatis,
                $keterangan,
                $actor
            );

            if (($res['added_count'] ?? 0) === 0) {
                echo json_encode([
                    'status' => 'success',
                    'message' => 'Tidak ada nominal pemasukan yang diisi (nilai 0 dilewati).',
                    'data' => $res,
                ]);
                exit;
            }

            $totalFmt = number_format((float) $res['total_nominal'], 0, ',', '.');
            echo json_encode([
                'status' => 'success',
                'message' => "Pemasukan Rp {$totalFmt} berhasil ditambahkan ke {$res['added_count']} buku tabungan.",
                'data' => $res,
            ]);
            exit;
        }

        echo json_encode(['status' => 'error', 'message' => 'Action tidak dikenali.']);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan.']);
} catch (Throwable $e) {
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
