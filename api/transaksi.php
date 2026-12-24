<?php
// api/transaksi.php
session_start();
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../lib/autoload.php';

if (!isset($_SESSION['user_id'])) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => 'Unauthorized. Silakan login terlebih dahulu.']);
    exit;
}

$userId = (int) $_SESSION['user_id'];
$actor = (string) ($_SESSION['email'] ?? "user:{$userId}");
$userName = (string) ($_SESSION['name'] ?? "User #{$userId}");
$method = $_SERVER['REQUEST_METHOD'];

/**
 * Mengembalikan pasangan [start_date, end_date, buku_tabungan_id] tervalidasi untuk filter neraca/ekspor.
 *
 * @return array{0: string, 1: string, 2: int|null}
 */
function resolveExportFilters(): array
{
    $tz = new DateTimeZone('Asia/Jakarta');
    $today = new DateTimeImmutable('today', $tz);
    $start = trim((string) ($_GET['start_date'] ?? $today->format('Y-m-01')));
    $end = trim((string) ($_GET['end_date'] ?? $today->format('Y-m-d')));
    $rawBuku = $_GET['buku_tabungan_id'] ?? null;
    $bukuId = ($rawBuku !== null && $rawBuku !== '') ? (int) $rawBuku : null;

    return [$start, $end, $bukuId];
}

try {
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';

        if ($action === 'calendar') {
            header('Content-Type: application/json');
            $month = $_GET['month'] ?? null;
            $data = DailyExpenseService::month($pdo, $userId, $month);
            echo json_encode(['status' => 'success', 'data' => $data]);
            exit;
        }

        if ($action === 'search') {
            header('Content-Type: application/json');
            $q = (string) ($_GET['q'] ?? '');
            $data = DailyExpenseService::search($pdo, $userId, $q);
            echo json_encode(['status' => 'success', 'data' => $data]);
            exit;
        }

        if ($action === 'score_recap') {
            header('Content-Type: application/json');
            $rawYear = $_GET['year'] ?? null;
            $year = is_numeric($rawYear) ? (int) $rawYear : (int) date('Y');
            if ($year < 2000 || $year > 2100) {
                $year = (int) date('Y');
            }
            $data = SkorBulananService::yearlyRecap($pdo, $userId, $year);
            echo json_encode(['status' => 'success', 'data' => $data]);
            exit;
        }

        if ($action === 'ledger_preview') {
            header('Content-Type: application/json');
            PemasukanService::ensureScheduledIncomes($pdo, $userId);
            [$start, $end, $bukuId] = resolveExportFilters();
            $data = ExcelExportService::buildReportData($pdo, $userId, $start, $end, $bukuId);
            echo json_encode(['status' => 'success', 'data' => $data]);
            exit;
        }

        if ($action === 'export_excel') {
            PemasukanService::ensureScheduledIncomes($pdo, $userId);
            [$start, $end, $bukuId] = resolveExportFilters();
            $path = ExcelExportService::generateXlsxFile($pdo, $userId, $start, $end, $bukuId, $userName);
            $filename = "SisaJejakUang_Laporan_{$start}_sd_{$end}.xlsx";
            header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
            header("Content-Disposition: attachment; filename=\"{$filename}\"");
            header('Content-Length: ' . (string) filesize($path));
            readfile($path);
            @unlink($path);
            exit;
        }

        if ($action === 'export_csv') {
            PemasukanService::ensureScheduledIncomes($pdo, $userId);
            [$start, $end, $bukuId] = resolveExportFilters();
            $csv = ExcelExportService::generateCsvContent($pdo, $userId, $start, $end, $bukuId);
            $filename = "SisaJejakUang_Laporan_{$start}_sd_{$end}.csv";
            header('Content-Type: text/csv; charset=UTF-8');
            header("Content-Disposition: attachment; filename=\"{$filename}\"");
            header('Content-Length: ' . (string) strlen($csv));
            echo $csv;
            exit;
        }

        if ($action === 'receipt') {
            $id = (int) ($_GET['id'] ?? 0);
            $receipt = DailyExpenseService::receipt($pdo, $userId, $id);
            $stream = isset($_GET['stream']) && $_GET['stream'] === '1';

            if ($stream) {
                if ($receipt === null || trim($receipt) === '') {
                    http_response_code(404);
                    exit;
                }
                if (preg_match('/^data:([^;]+);base64,(.*)$/', $receipt, $matches)) {
                    $decoded = base64_decode($matches[2], true);
                    if ($decoded === false) {
                        http_response_code(404);
                        exit;
                    }
                    header('Content-Type: ' . $matches[1]);
                    echo $decoded;
                    exit;
                }
                $resolved = TransaksiService::resolveReceiptFilePath($receipt);
                if ($resolved === null) {
                    http_response_code(404);
                    exit;
                }
                $ext = strtolower(pathinfo($resolved, PATHINFO_EXTENSION));
                $mimeMap = [
                    'webp' => 'image/webp',
                    'jpg'  => 'image/jpeg',
                    'jpeg' => 'image/jpeg',
                    'png'  => 'image/png',
                    'svg'  => 'image/svg+xml',
                    'gif'  => 'image/gif',
                ];
                header('Content-Type: ' . ($mimeMap[$ext] ?? 'application/octet-stream'));
                header('Cache-Control: private, max-age=86400');
                readfile($resolved);
                exit;
            }

            header('Content-Type: application/json');
            $viewVal = ($receipt !== null && trim($receipt) !== '')
                ? (preg_match('/^data:/', $receipt) ? $receipt : "api/transaksi.php?action=receipt&id={$id}&stream=1")
                : null;
            echo json_encode([
                'status' => 'success',
                'data'   => ['id' => $id, 'bukti_pengeluaran' => $viewVal],
            ]);
            exit;
        }

        header('Content-Type: application/json');
        $startDate = $_GET['start_date'] ?? null;
        $endDate = $_GET['end_date'] ?? null;
        $bukuTabunganId = isset($_GET['buku_tabungan_id']) && $_GET['buku_tabungan_id'] !== ''
            ? (int) $_GET['buku_tabungan_id']
            : null;

        $transactions = TransaksiService::list($pdo, $userId, $startDate, $endDate, $bukuTabunganId);
        echo json_encode(['status' => 'success', 'data' => $transactions]);
        exit;
    }

    header('Content-Type: application/json');

    if ($method === 'POST') {
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = $_POST;
        }
        CsrfGuard::requireValid($input);
        $action = $_GET['action'] ?? $input['action'] ?? 'create';

        if ($action === 'create') {
            $res = TransaksiService::create($pdo, $userId, $input, $actor);
            echo json_encode([
                'status' => 'success',
                'message' => 'Transaksi berhasil dicatat.',
                'new_notifications' => $res['new_notifications'],
                'data' => [
                    'id' => $res['id'],
                    'buku_tabungan_id' => $res['buku_tabungan_id'],
                    'nominal' => $res['nominal'],
                ],
            ]);
            exit;
        }

        if ($action === 'update') {
            $id = (int) ($input['id'] ?? 0);
            $res = TransaksiService::update($pdo, $userId, $id, $input, $actor);
            echo json_encode([
                'status' => 'success',
                'message' => 'Transaksi berhasil diperbarui.',
                'new_notifications' => $res['new_notifications'],
                'data' => [
                    'id' => $res['id'],
                    'buku_tabungan_id' => $res['buku_tabungan_id'],
                    'nominal' => $res['nominal'],
                ],
            ]);
            exit;
        }

        if ($action === 'delete') {
            $id = (int) ($input['id'] ?? 0);
            TransaksiService::delete($pdo, $userId, $id, $actor);
            echo json_encode([
                'status' => 'success',
                'message' => 'Transaksi berhasil dihapus dan saldo tabungan telah dipulihkan.',
            ]);
            exit;
        }

        echo json_encode(['status' => 'error', 'message' => 'Action tidak dikenali.']);
        exit;
    }

    echo json_encode(['status' => 'error', 'message' => 'Method tidak diizinkan.']);
} catch (Throwable $e) {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => $e->getMessage()]);
}
