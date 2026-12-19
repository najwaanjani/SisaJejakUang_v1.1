<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_anggaran')) {
            Schema::create('tb_anggaran', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('buku_tabungan_id')->index('buku_tabungan_id');
                $table->string('nama_anggaran');
                $table->decimal('batas_limit', 15, 2)->default(0.00);
                $table->unsignedInteger('tingkat_id')->nullable()->index('fk_anggaran_tingkat');
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->foreign('buku_tabungan_id', 'fk_anggaran_buku')
                    ->references('id')->on('tb_buku_tabungan')
                    ->cascadeOnDelete();
                $table->foreign('tingkat_id', 'fk_anggaran_tingkat')
                    ->references('id')->on('tb_tingkat_anggaran')
                    ->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_anggaran');
    }
};
