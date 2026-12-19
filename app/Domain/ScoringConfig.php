<?php
declare(strict_types=1);

namespace App\Domain;

/**
 * Parameter terpusat untuk seluruh rumus skor kesehatan finansial, rollover, dan laju anggaran.
 */
final class ScoringConfig
{
    /**
     * Mengembalikan nilai default seluruh parameter perhitungan skor.
     *
     * @return array<string,int|float|string> Peta kunci parameter => nilai awal
     */
    public static function defaults(): array
    {
        return [
            'w_saldo'               => 0.35,
            'w_anggaran'            => 0.40,
            'w_komposisi'           => 0.25,
            's1_w_r'                => 0.35,
            's1_w_q'                => 0.35,
            's1_w_k'                => 0.30,
            'runway_penuh_hari'     => 60,
            'aman_hingga'           => 0.8,
            'nilai_di_limit'        => 0.7,
            'nol_di'                => 1.5,
            'laju_bobot_maks'       => 0.5,
            'hari_min_proyeksi'     => 5,
            'toleransi_komposisi'   => 0.5,
            'batas_sehat'           => 70,
            'batas_waspada'         => 40,
            'hari_pelicinan'        => 10,
            'skor_maks_saldo_habis' => 39,
            'yakin_rendah_hari'     => 3,
            'yakin_rendah_trx'      => 5,
            'yakin_tinggi_hari'     => 10,
            'yakin_tinggi_trx'      => 20,
            'cap_rollover'          => 0.5,
            'batas_kritis_laju'     => 1.2,
            'tingkat_fallback'      => 'Tersier',
        ];
    }
}
