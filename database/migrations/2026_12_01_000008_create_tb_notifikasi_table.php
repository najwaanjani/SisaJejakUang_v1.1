<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_notifikasi')) {
            Schema::create('tb_notifikasi', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->unsignedInteger('anggaran_id');
                $table->enum('jenis', ['BUDGET_80', 'BUDGET_100', 'BUDGET_WASPADA', 'BUDGET_KRITIS']);
                $table->char('periode', 7);
                $table->string('judul', 120);
                $table->string('pesan', 500);
                $table->boolean('is_read')->default(false);
                $table->dateTime('created_at')->useCurrent();

                $table->unique(['anggaran_id', 'jenis', 'periode'], 'uq_notif');
                $table->index(['user_id', 'is_read', 'created_at'], 'idx_user_read');
                $table->foreign('user_id', 'fk_notif_user')->references('id')->on('tb_user')->cascadeOnDelete();
                $table->foreign('anggaran_id', 'fk_notif_anggaran')->references('id')->on('tb_anggaran')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_notifikasi');
    }
};
