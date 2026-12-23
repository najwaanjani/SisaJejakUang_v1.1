-- Migrasi 002: Pengembangan SisaJejakUang v2
-- Menambahkan tingkat anggaran, periode anggaran (rollover), dan notifikasi dalam aplikasi.
-- Idempotent untuk MySQL 8.0+ / 9.x (InnoDB wajib).

SET time_zone = '+07:00';

-- 1) Tingkat anggaran (per user; baris bawaan ditandai is_default = 1)
CREATE TABLE IF NOT EXISTS `tb_tingkat_anggaran` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `nama_tingkat` varchar(50) COLLATE utf8mb4_unicode_ci NOT NULL,
  `urutan` tinyint unsigned NOT NULL,
  `batas_porsi` decimal(5,2) DEFAULT NULL,
  `is_default` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_user_nama` (`user_id`, `nama_tingkat`),
  CONSTRAINT `fk_tingkat_user` FOREIGN KEY (`user_id`) REFERENCES `tb_user` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2) Seed tingkat bawaan untuk semua user yang sudah ada
INSERT IGNORE INTO `tb_tingkat_anggaran` (`user_id`, `nama_tingkat`, `urutan`, `batas_porsi`, `is_default`)
SELECT u.id, d.nama, d.urutan, d.batas, 1
FROM `tb_user` u
CROSS JOIN (
  SELECT 'Primer' AS nama, 1 AS urutan, NULL AS batas
  UNION ALL SELECT 'Sekunder', 2, 30.00
  UNION ALL SELECT 'Tersier', 3, 20.00
) d;

-- 3) Kolom tingkat_id pada tb_anggaran (idempotent)
SET @col_exists := (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'tb_anggaran'
    AND COLUMN_NAME = 'tingkat_id'
);
SET @sql_add_col := IF(
  @col_exists = 0,
  'ALTER TABLE `tb_anggaran` ADD COLUMN `tingkat_id` int NULL AFTER `batas_limit`',
  'SELECT 1'
);
PREPARE stmt_add_col FROM @sql_add_col;
EXECUTE stmt_add_col;
DEALLOCATE PREPARE stmt_add_col;

UPDATE `tb_anggaran` a
JOIN `tb_buku_tabungan` b ON b.id = a.buku_tabungan_id
JOIN `tb_tingkat_anggaran` t ON t.user_id = b.user_id AND t.nama_tingkat = 'Sekunder' AND t.is_default = 1
SET a.tingkat_id = t.id
WHERE a.tingkat_id IS NULL;

SET @fk_exists := (
  SELECT COUNT(*)
  FROM information_schema.TABLE_CONSTRAINTS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'tb_anggaran'
    AND CONSTRAINT_NAME = 'fk_anggaran_tingkat'
    AND CONSTRAINT_TYPE = 'FOREIGN KEY'
);
SET @sql_add_fk := IF(
  @fk_exists = 0,
  'ALTER TABLE `tb_anggaran` MODIFY `tingkat_id` int NOT NULL, ADD CONSTRAINT `fk_anggaran_tingkat` FOREIGN KEY (`tingkat_id`) REFERENCES `tb_tingkat_anggaran` (`id`) ON DELETE RESTRICT',
  'SELECT 1'
);
PREPARE stmt_add_fk FROM @sql_add_fk;
EXECUTE stmt_add_fk;
DEALLOCATE PREPARE stmt_add_fk;

-- 4) Periode anggaran (limit per bulan, rollover)
CREATE TABLE IF NOT EXISTS `tb_periode_anggaran` (
  `id` int NOT NULL AUTO_INCREMENT,
  `anggaran_id` int NOT NULL,
  `periode` char(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `limit_dasar` decimal(15,2) NOT NULL,
  `bawa_sisa` decimal(15,2) NOT NULL DEFAULT '0.00',
  `limit_efektif` decimal(15,2) NOT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_anggaran_periode` (`anggaran_id`, `periode`),
  CONSTRAINT `fk_periode_anggaran` FOREIGN KEY (`anggaran_id`) REFERENCES `tb_anggaran` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `tb_periode_anggaran` (`anggaran_id`, `periode`, `limit_dasar`, `bawa_sisa`, `limit_efektif`)
SELECT id, DATE_FORMAT(CURDATE(), '%Y-%m'), batas_limit, 0.00, batas_limit
FROM `tb_anggaran`;

-- 5) Notifikasi dalam aplikasi
CREATE TABLE IF NOT EXISTS `tb_notifikasi` (
  `id` int NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `anggaran_id` int NOT NULL,
  `jenis` enum('BUDGET_80','BUDGET_100','BUDGET_WASPADA','BUDGET_KRITIS') COLLATE utf8mb4_unicode_ci NOT NULL,
  `periode` char(7) COLLATE utf8mb4_unicode_ci NOT NULL,
  `judul` varchar(120) COLLATE utf8mb4_unicode_ci NOT NULL,
  `pesan` varchar(500) COLLATE utf8mb4_unicode_ci NOT NULL,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_notif` (`anggaran_id`, `jenis`, `periode`),
  KEY `idx_user_read` (`user_id`, `is_read`, `created_at`),
  CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `tb_user` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_notif_anggaran` FOREIGN KEY (`anggaran_id`) REFERENCES `tb_anggaran` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
