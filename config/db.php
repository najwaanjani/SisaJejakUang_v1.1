<?php
// config/db.php

$host = '127.0.0.1:3307';
$db   = 'db_sisajejakuang';
$user = 'root';
$pass = 'Najwa_mysql';
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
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
        // Abaikan jika tabel tb_anggaran belum dibuat / belum ada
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
