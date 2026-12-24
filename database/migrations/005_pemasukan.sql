-- Migrasi 005: Tabel pemasukan buku tabungan (manual & otomatis bulanan)
CREATE TABLE IF NOT EXISTS `tb_pemasukan` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` int NOT NULL,
  `buku_tabungan_id` int NOT NULL,
  `nominal` decimal(15,2) NOT NULL DEFAULT '0.00',
  `tanggal_pemasukan` date NOT NULL,
  `keterangan` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `mode_input` enum('manual','otomatis') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'manual',
  `jadwal_otomatis` enum('sekali','bulanan') COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'sekali',
  `parent_schedule_id` int UNSIGNED DEFAULT NULL,
  `periode_auto` char(7) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_pemasukan_auto_month` (`parent_schedule_id`, `periode_auto`),
  KEY `idx_pemasukan_buku_tgl` (`buku_tabungan_id`, `tanggal_pemasukan`),
  KEY `idx_pemasukan_user_tgl` (`user_id`, `tanggal_pemasukan`),
  CONSTRAINT `fk_pemasukan_user` FOREIGN KEY (`user_id`) REFERENCES `tb_user` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_pemasukan_buku` FOREIGN KEY (`buku_tabungan_id`) REFERENCES `tb_buku_tabungan` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
