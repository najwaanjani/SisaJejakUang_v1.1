<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_transaksi')) {
            Schema::create('tb_transaksi', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id')->index('user_id');
                $table->unsignedInteger('buku_tabungan_id')->index('buku_tabungan_id');
                $table->unsignedInteger('anggaran_id')->nullable()->index('anggaran_id');
                $table->unsignedInteger('kategori_id')->index('kategori_id');
                $table->date('tanggal_transaksi');
                $table->string('keterangan');
                $table->decimal('nominal', 15, 2)->default(0.00);
                $table->enum('prioritas', ['Kebutuhan', 'Keinginan'])->default('Kebutuhan');
                $table->string('bukti_pengeluaran')->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->foreign('anggaran_id', 'fk_transaksi_anggaran')->references('id')->on('tb_anggaran')->nullOnDelete();
                $table->foreign('buku_tabungan_id', 'fk_transaksi_buku')->references('id')->on('tb_buku_tabungan')->cascadeOnDelete();
                $table->foreign('kategori_id', 'fk_transaksi_kategori')->references('id')->on('tb_kategori')->cascadeOnDelete();
                $table->foreign('user_id', 'fk_transaksi_user')->references('id')->on('tb_user')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_transaksi');
    }
};
