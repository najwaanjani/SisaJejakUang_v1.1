<?php
// config/db.php
date_default_timezone_set('Asia/Jakarta');

$host = 'localhost';
$db   = 'sisajejakuang';
$user = 'root';
$pass = '';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";$user;$pass;

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";$user;$pass;
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);

    // Auto-migration: pastikan kolom prioritas ada pada tb_anggaran
    try {
        $checkCol = $pdo->query("SHOW COLUMNS FROM tb_anggaran LIKE 'prioritas'")->fetch();
        if (!$checkCol) {
            $pdo->exec("ALTER TABLE tb_anggaran ADD COLUMN prioritas ENUM('Primer','Sekunder','Tersier') NOT NULL DEFAULT 'Primer' AFTER batas_limit");
        }
    } catch (\Throwable $th) {
        // Abaikan jika tabel tb_anggaran belum tersedia
    }

    /**
     * Normalisasi nilai tingkat prioritas anggaran agar selalu valid.
     */
    function normalizeBudgetPriority($priority) {
        $p = trim((string) $priority);
        return in_array($p, ['Primer', 'Sekunder', 'Tersier'], true) ? $p : 'Primer';
    }

    /**
     * Rekapitulasi batas limit, terpakai, dan jumlah pos per tingkat prioritas anggaran.
     */
    function summarizeBudgetPriorities(array $rows) {
        $summary = [
            'Primer' => ['limit' => 0.0, 'spent' => 0.0, 'count' => 0],
            'Sekunder' => ['limit' => 0.0, 'spent' => 0.0, 'count' => 0],
            'Tersier' => ['limit' => 0.0, 'spent' => 0.0, 'count' => 0],
        ];
        foreach ($rows as $row) {
            $p = normalizeBudgetPriority($row['prioritas'] ?? 'Primer');
            $summary[$p]['limit'] += (float) ($row['batas_limit'] ?? 0);
            $summary[$p]['spent'] += (float) ($row['spent'] ?? 0);
            $summary[$p]['count'] += 1;
        }
        return $summary;
    }
} catch (\PDOException $e) {
    // Kembalikan respons error JSON jika diakses dari API
    header('Content-Type: application/json');
    echo json_encode([
        'status' => 'error',
        'message' => 'Koneksi database gagal: ' . $e->getMessage()
    ]);
    exit;
}
