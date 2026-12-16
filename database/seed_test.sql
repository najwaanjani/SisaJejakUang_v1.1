-- Data seed uji reproduktif untuk Contoh Baku v2 §4.9 (asOf = 2026-09-15 => Skor = 82 Sehat)
-- Dapat dijalankan ulang di basis data uji terpisah (sisajejakuang_test).

SET time_zone = '+07:00';

DELETE FROM tb_user WHERE email = 'baku49@example.com';

INSERT INTO tb_user (name, email, password, role, is_super_admin, created_at)
VALUES ('Contoh Baku 4.9', 'baku49@example.com', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'user', 0, '2026-08-01 08:00:00');

SET @uid := LAST_INSERT_ID();

INSERT INTO tb_tingkat_anggaran (user_id, nama_tingkat, urutan, batas_porsi, is_default) VALUES
(@uid, 'Primer', 1, NULL, 1),
(@uid, 'Sekunder', 2, 30.00, 1),
(@uid, 'Tersier', 3, 20.00, 1);

SET @t_primer   := (SELECT id FROM tb_tingkat_anggaran WHERE user_id = @uid AND nama_tingkat = 'Primer');
SET @t_sekunder := (SELECT id FROM tb_tingkat_anggaran WHERE user_id = @uid AND nama_tingkat = 'Sekunder');
SET @t_tersier  := (SELECT id FROM tb_tingkat_anggaran WHERE user_id = @uid AND nama_tingkat = 'Tersier');

INSERT INTO tb_kategori (user_id, nama_kategori, jenis_kategori)
VALUES (@uid, 'Umum Uji', 'kustom');
SET @kat := LAST_INSERT_ID();

INSERT INTO tb_buku_tabungan (user_id, nama_buku, saldo_awal, saldo_saat_ini, created_at)
VALUES (@uid, 'Dompet Baku', 5600000.00, 3200000.00, '2026-08-01 08:00:00');
SET @buku := LAST_INSERT_ID();

INSERT INTO tb_anggaran (buku_tabungan_id, nama_anggaran, batas_limit, tingkat_id, created_at) VALUES
(@buku, 'Makan',     1000000.00, @t_primer,   '2026-08-01 08:00:00'),
(@buku, 'Transport',  500000.00, @t_primer,   '2026-08-01 08:00:00'),
(@buku, 'Jajan',      400000.00, @t_sekunder, '2026-08-01 08:00:00'),
(@buku, 'Hiburan',    300000.00, @t_tersier,  '2026-08-01 08:00:00');

SET @a_makan   := (SELECT id FROM tb_anggaran WHERE buku_tabungan_id = @buku AND nama_anggaran = 'Makan');
SET @a_trans   := (SELECT id FROM tb_anggaran WHERE buku_tabungan_id = @buku AND nama_anggaran = 'Transport');
SET @a_jajan   := (SELECT id FROM tb_anggaran WHERE buku_tabungan_id = @buku AND nama_anggaran = 'Jajan');
SET @a_hiburan := (SELECT id FROM tb_anggaran WHERE buku_tabungan_id = @buku AND nama_anggaran = 'Hiburan');

INSERT INTO tb_periode_anggaran (anggaran_id, periode, limit_dasar, bawa_sisa, limit_efektif) VALUES
(@a_makan,   '2026-09', 1000000.00, 0.00, 1000000.00),
(@a_trans,   '2026-09',  500000.00, 0.00,  500000.00),
(@a_jajan,   '2026-09',  400000.00, 0.00,  400000.00),
(@a_hiburan, '2026-09',  300000.00, 0.00,  300000.00);

-- Transaksi 1..15 September 2026: total 1.600.000 (1.480.000 anggaran + 120.000 Bebas)
INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal, prioritas) VALUES
(@uid, @buku, @a_makan,   @kat, '2026-09-02', 'Makan 1', 300000.00, 'Kebutuhan'),
(@uid, @buku, @a_makan,   @kat, '2026-09-10', 'Makan 2', 300000.00, 'Kebutuhan'),
(@uid, @buku, @a_trans,   @kat, '2026-09-04', 'Trans 1', 250000.00, 'Kebutuhan'),
(@uid, @buku, @a_jajan,   @kat, '2026-09-06', 'Jajan 1', 300000.00, 'Keinginan'),
(@uid, @buku, @a_hiburan, @kat, '2026-09-08', 'Hiburan', 330000.00, 'Keinginan'),
(@uid, @buku, NULL,       @kat, '2026-09-12', 'Bebas',   120000.00, 'Keinginan');

-- Transaksi akhir Agustus (17..31 Agu, dalam jendela 30h): total 800.000 -> total 30h = 2.400.000
INSERT INTO tb_transaksi (user_id, buku_tabungan_id, anggaran_id, kategori_id, tanggal_transaksi, keterangan, nominal, prioritas) VALUES
(@uid, @buku, @a_makan,   @kat, '2026-08-20', 'Makan Agu',   350000.00, 'Kebutuhan'),
(@uid, @buku, @a_jajan,   @kat, '2026-08-24', 'Jajan Agu',   300000.00, 'Keinginan'),
(@uid, @buku, @a_hiburan, @kat, '2026-08-28', 'Hiburan Agu', 150000.00, 'Keinginan');
