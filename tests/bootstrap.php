<?php
declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set('Asia/Jakarta');

if (!defined('FITUR_SKOR_BULANAN_MULAI')) {
    define('FITUR_SKOR_BULANAN_MULAI', '2026-12');
}

/**
 * Koneksi PDO khusus basis data uji (sisajejakuang_test).
 * Tidak pernah menyentuh basis data aktif db_sisajejakuang.
 */
function test_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('TEST_DB_HOST') ?: '127.0.0.1';
    $port = getenv('TEST_DB_PORT') ?: '3307';
    $db   = getenv('TEST_DB_NAME') ?: 'sisajejakuang_test';
    $user = getenv('TEST_DB_USER') ?: 'root';
    $pass = getenv('TEST_DB_PASS') !== false ? getenv('TEST_DB_PASS') : 'Najwa_mysql';

    $dsn = "mysql:host={$host};port={$port};dbname={$db};charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
    return $pdo;
}
