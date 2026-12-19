<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_periode_anggaran')) {
            Schema::create('tb_periode_anggaran', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('anggaran_id');
                $table->char('periode', 7);
                $table->decimal('limit_dasar', 15, 2);
                $table->decimal('bawa_sisa', 15, 2)->default(0.00);
                $table->decimal('limit_efektif', 15, 2);
                $table->dateTime('created_at')->useCurrent();

                $table->unique(['anggaran_id', 'periode'], 'uq_anggaran_periode');
                $table->foreign('anggaran_id', 'fk_periode_anggaran')
                    ->references('id')->on('tb_anggaran')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_periode_anggaran');
    }
};
