<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $dbName = DB::getDatabaseName();

        $hasOldIdx = DB::selectOne("
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'tb_notifikasi' AND INDEX_NAME = 'uq_notif'
            LIMIT 1
        ", [$dbName]);

        $hasFkIdx = DB::selectOne("
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'tb_notifikasi' AND INDEX_NAME = 'idx_notif_anggaran'
            LIMIT 1
        ", [$dbName]);

        if (!$hasFkIdx) {
            DB::statement('ALTER TABLE `tb_notifikasi` ADD INDEX `idx_notif_anggaran` (`anggaran_id`)');
        }

        if ($hasOldIdx) {
            DB::statement('ALTER TABLE `tb_notifikasi` DROP INDEX `uq_notif`');
        }

        $hasNewIdx = DB::selectOne("
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'tb_notifikasi' AND INDEX_NAME = 'uq_notif_user'
            LIMIT 1
        ", [$dbName]);

        if (!$hasNewIdx) {
            DB::statement('ALTER TABLE `tb_notifikasi` ADD UNIQUE INDEX `uq_notif_user` (`user_id`, `anggaran_id`, `jenis`, `periode`)');
        }
    }

    public function down(): void
    {
        $dbName = DB::getDatabaseName();
        $hasNewIdx = DB::selectOne("
            SELECT 1 FROM information_schema.STATISTICS
            WHERE TABLE_SCHEMA = ? AND TABLE_NAME = 'tb_notifikasi' AND INDEX_NAME = 'uq_notif_user'
            LIMIT 1
        ", [$dbName]);

        if ($hasNewIdx) {
            DB::statement('ALTER TABLE `tb_notifikasi` DROP INDEX `uq_notif_user`');
        }
    }
};
