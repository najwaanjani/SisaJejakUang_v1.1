-- Migrasi 003: Perbaikan v2 (SisaJejakUang)
-- Idempoten: aman dijalankan ulang di MySQL 8+/9+ maupun MariaDB.
-- Catatan: jangan mengedit 002_pengembangan_v2.sql.

SET time_zone = '+07:00';

-- 1) Izinkan tb_anggaran.tingkat_id bernilai NULL (NULL dibaca sebagai tingkat fallback Tersier)
SET @fk_exists := (
    SELECT COUNT(*)
    FROM information_schema.TABLE_CONSTRAINTS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tb_anggaran'
      AND CONSTRAINT_NAME = 'fk_anggaran_tingkat'
      AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql_drop_fk := IF(
    @fk_exists > 0,
    'ALTER TABLE `tb_anggaran` DROP FOREIGN KEY `fk_anggaran_tingkat`',
    'SELECT 1'
);
PREPARE stmt_drop_fk FROM @sql_drop_fk;
EXECUTE stmt_drop_fk;
DEALLOCATE PREPARE stmt_drop_fk;

SET @is_nullable := (
    SELECT IS_NULLABLE
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tb_anggaran'
      AND COLUMN_NAME = 'tingkat_id'
);
SET @sql_mod_col := IF(
    @is_nullable = 'NO',
    'ALTER TABLE `tb_anggaran` MODIFY COLUMN `tingkat_id` INT NULL',
    'SELECT 1'
);
PREPARE stmt_mod_col FROM @sql_mod_col;
EXECUTE stmt_mod_col;
DEALLOCATE PREPARE stmt_mod_col;

SET @sql_add_fk := 'ALTER TABLE `tb_anggaran` ADD CONSTRAINT `fk_anggaran_tingkat` FOREIGN KEY (`tingkat_id`) REFERENCES `tb_tingkat_anggaran`(`id`) ON DELETE RESTRICT';
PREPARE stmt_add_fk FROM @sql_add_fk;
EXECUTE stmt_add_fk;
DEALLOCATE PREPARE stmt_add_fk;

-- 2) Tabel snapshot skor bulanan (beku: hanya INSERT IGNORE, tidak pernah UPDATE)
CREATE TABLE IF NOT EXISTS `tb_skor_bulanan` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `user_id` INT NOT NULL,
    `periode` CHAR(7) COLLATE utf8mb4_unicode_ci NOT NULL,
    `skor` TINYINT UNSIGNED NULL,
    `status` VARCHAR(20) COLLATE utf8mb4_unicode_ci NOT NULL,
    `keyakinan` VARCHAR(10) COLLATE utf8mb4_unicode_ci NULL,
    `rincian` TEXT COLLATE utf8mb4_unicode_ci NULL,
    `dibuat_pada` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_user_periode` (`user_id`, `periode`),
    CONSTRAINT `fk_skor_user` FOREIGN KEY (`user_id`) REFERENCES `tb_user`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3) Kolom is_super_admin pada tb_user
SET @col_super_exists := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tb_user'
      AND COLUMN_NAME = 'is_super_admin'
);
SET @sql_add_super := IF(
    @col_super_exists = 0,
    'ALTER TABLE `tb_user` ADD COLUMN `is_super_admin` TINYINT(1) NOT NULL DEFAULT 0 AFTER `role`',
    'SELECT 1'
);
PREPARE stmt_add_super FROM @sql_add_super;
EXECUTE stmt_add_super;
DEALLOCATE PREPARE stmt_add_super;

-- Catatan eksekusi manual sesuai keputusan Q1 & A1 pemilik proyek:
-- Q1 (Opsi A): reset anggaran bertingkat Sekunder bawaan menjadi NULL
--   UPDATE `tb_anggaran` a
--   JOIN `tb_tingkat_anggaran` t ON t.`id` = a.`tingkat_id`
--   SET a.`tingkat_id` = NULL
--   WHERE t.`is_default` = 1 AND t.`nama_tingkat` = 'Sekunder';
--
-- A1: tetapkan Super Admin
--   UPDATE `tb_user` SET `role` = 'admin', `is_super_admin` = 1 WHERE `email` = 'admin@email.com';
