<?php
declare(strict_types=1);

namespace App\Services;

use PDO;
use Throwable;

/**
 * Helper terpusat untuk mencatat aktivitas penting ke tb_system_logs.
 */
final class SystemLogger
{
    /**
     * Menulis satu entri log ke tb_system_logs tanpa menggagalkan proses utama bila gagal.
     *
     * @param PDO    $pdo    Koneksi PDO
     * @param string $actor  Identitas pelaku aksi (email/nama)
     * @param string $action Deskripsi aktivitas
     * @param string $status Status eksekusi ('success'|'failed')
     * @return void
     */
    public static function write(PDO $pdo, string $actor, string $action, string $status = 'success'): void
    {
        try {
            $stmt = $pdo->prepare("INSERT INTO tb_system_logs (actor, action, status) VALUES (?, ?, ?)");
            $stmt->execute([
                mb_substr($actor, 0, 255),
                mb_substr($action, 0, 255),
                mb_substr($status, 0, 50),
            ]);
        } catch (Throwable $e) {
            // Abaikan error log agar tidak memblokir operasi utama
        }
    }
}
