<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_pemasukan')) {
            Schema::create('tb_pemasukan', function (Blueprint $table) {
                $table->integer('id', true);
                $table->integer('user_id')->index('idx_pemasukan_user');
                $table->integer('buku_tabungan_id')->index('idx_pemasukan_buku');
                $table->decimal('nominal', 15, 2)->default(0.00);
                $table->date('tanggal_pemasukan');
                $table->string('keterangan', 255)->nullable();
                $table->enum('mode_input', ['manual', 'otomatis'])->default('manual');
                $table->enum('jadwal_otomatis', ['sekali', 'bulanan'])->default('sekali');
                $table->integer('parent_schedule_id')->nullable();
                $table->char('periode_auto', 7)->nullable();
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->index(['buku_tabungan_id', 'tanggal_pemasukan'], 'idx_pemasukan_buku_tanggal');
                $table->unique(['parent_schedule_id', 'periode_auto'], 'uq_pemasukan_auto_month');

                $table->foreign('user_id', 'fk_pemasukan_user')->references('id')->on('tb_user')->cascadeOnDelete();
                $table->foreign('buku_tabungan_id', 'fk_pemasukan_buku')->references('id')->on('tb_buku_tabungan')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_pemasukan');
    }
};
