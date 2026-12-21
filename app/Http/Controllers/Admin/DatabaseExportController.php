<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\SystemLogger;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DatabaseExportController extends Controller
{
    /**
     * Daftar 11 tabel aktif sistem yang diekspor ke berkas SQL.
     *
     * @var array<int, string>
     */
    private const TABLES = [
        'tb_user',
        'tb_buku_tabungan',
        'tb_tingkat_anggaran',
        'tb_anggaran',
        'tb_periode_anggaran',
        'tb_kategori',
        'tb_transaksi',
        'tb_notifikasi',
        'tb_skor_bulanan',
        'tb_chat_messages',
        'tb_system_logs',
        'tb_pemasukan',
        'tb_buku_tabungan_members',
        'tb_buku_tabungan_invitations',
    ];

    public function download(Request $request): StreamedResponse
    {
        $pdo = $this->pdo();
        SystemLogger::write($pdo, $this->actor($request), 'Mengekspor dump SQL database');

        $filename = 'dump_sisajejakuang_' . date('Ymd_His') . '.sql';

        return response()->streamDownload(function () use ($pdo) {
            echo "-- SisaJejakUang Database Dump\n";
            echo '-- Generated: ' . date('Y-m-d H:i:s') . "\n\n";
            echo "SET FOREIGN_KEY_CHECKS=0;\n\n";

            foreach (self::TABLES as $table) {
                $stmtCreate = $pdo->query("SHOW CREATE TABLE `{$table}`");
                $createRow = $stmtCreate ? $stmtCreate->fetch() : false;
                if (!$createRow || !isset($createRow['Create Table'])) {
                    continue;
                }

                echo "DROP TABLE IF EXISTS `{$table}`;\n";
                echo $createRow['Create Table'] . ";\n\n";

                $stmtRows = $pdo->query("SELECT * FROM `{$table}`");
                $rows = $stmtRows ? $stmtRows->fetchAll() : [];
                if (count($rows) === 0) {
                    continue;
                }

                $columns = array_keys($rows[0]);
                $colSql = implode(', ', array_map(static fn ($c) => "`{$c}`", $columns));
                echo "INSERT INTO `{$table}` ({$colSql}) VALUES\n";

                $valArr = [];
                foreach ($rows as $row) {
                    $escaped = [];
                    foreach ($columns as $col) {
                        $val = $row[$col];
                        $escaped[] = $val === null ? 'NULL' : $pdo->quote((string) $val);
                    }
                    $valArr[] = '(' . implode(', ', $escaped) . ')';
                }
                echo implode(",\n", $valArr) . ";\n\n";
            }

            echo "SET FOREIGN_KEY_CHECKS=1;\n";
        }, $filename, [
            'Content-Type' => 'application/sql; charset=utf-8',
        ]);
    }
}
