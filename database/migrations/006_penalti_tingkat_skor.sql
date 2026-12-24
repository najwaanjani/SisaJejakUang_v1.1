-- Migrasi 006: Mengganti batas_porsi menjadi skor_penalti harian dan mengunci 3 tingkat tetap
-- (Primer = 1, Sekunder = 3, Tersier = 5).
-- Idempoten: aman dijalankan ulang di MySQL 8+/9+ maupun MariaDB.

SET time_zone = '+07:00';

-- 1) Tambahkan kolom skor_penalti (nullable sementara agar inisialisasi bawaan tidak menimpa nilai kustom jika dijalankan ulang)
SET @col_penalti_exists := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tb_tingkat_anggaran'
      AND COLUMN_NAME = 'skor_penalti'
);
SET @sql_add_penalti := IF(
    @col_penalti_exists = 0,
    'ALTER TABLE `tb_tingkat_anggaran` ADD COLUMN `skor_penalti` DECIMAL(5,2) NULL DEFAULT NULL AFTER `urutan`',
    'SELECT 1'
);
PREPARE stmt_add_penalti FROM @sql_add_penalti;
EXECUTE stmt_add_penalti;
DEALLOCATE PREPARE stmt_add_penalti;

-- 2) Set nilai penalti bawaan (1, 3, 5) untuk baris yang belum memiliki skor_penalti
UPDATE `tb_tingkat_anggaran`
SET `skor_penalti` = CASE
    WHEN LOWER(`nama_tingkat`) = 'primer' THEN 1.00
    WHEN LOWER(`nama_tingkat`) = 'sekunder' THEN 3.00
    ELSE 5.00
END
WHERE `skor_penalti` IS NULL;

ALTER TABLE `tb_tingkat_anggaran`
    MODIFY COLUMN `skor_penalti` DECIMAL(5,2) NOT NULL DEFAULT '5.00';

-- 3) Hapus kolom lama batas_porsi jika masih ada
SET @col_batas_exists := (
    SELECT COUNT(*)
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'tb_tingkat_anggaran'
      AND COLUMN_NAME = 'batas_porsi'
);
SET @sql_drop_batas := IF(
    @col_batas_exists > 0,
    'ALTER TABLE `tb_tingkat_anggaran` DROP COLUMN `batas_porsi`',
    'SELECT 1'
);
PREPARE stmt_drop_batas FROM @sql_drop_batas;
EXECUTE stmt_drop_batas;
DEALLOCATE PREPARE stmt_drop_batas;

-- 4) Lepaskan anggaran yang memakai tingkat kustom (is_default = 0) menjadi NULL (otomatis Tersier), lalu hapus tingkat kustom
UPDATE `tb_anggaran` a
JOIN `tb_tingkat_anggaran` t ON a.`tingkat_id` = t.`id`
SET a.`tingkat_id` = NULL
WHERE t.`is_default` = 0;

DELETE FROM `tb_tingkat_anggaran`
WHERE `is_default` = 0;

-- 5) Pastikan seluruh user memiliki tepat 3 tingkat baku (Primer, Sekunder, Tersier)
INSERT IGNORE INTO `tb_tingkat_anggaran` (`user_id`, `nama_tingkat`, `urutan`, `skor_penalti`, `is_default`)
SELECT u.`id`, d.`nama`, d.`urutan`, d.`penalti`, 1
FROM `tb_user` u
CROSS JOIN (
    SELECT 'Primer' AS `nama`, 1 AS `urutan`, 1.00 AS `penalti`
    UNION ALL SELECT 'Sekunder', 2, 3.00
    UNION ALL SELECT 'Tersier', 3, 5.00
) d;
