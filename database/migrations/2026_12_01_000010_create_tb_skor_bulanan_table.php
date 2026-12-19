<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_skor_bulanan')) {
            Schema::create('tb_skor_bulanan', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->char('periode', 7);
                $table->unsignedTinyInteger('skor')->nullable();
                $table->string('status', 20);
                $table->string('keyakinan', 10)->nullable();
                $table->text('rincian')->nullable();
                $table->timestamp('dibuat_pada')->useCurrent();

                $table->unique(['user_id', 'periode'], 'uq_user_periode');
                $table->foreign('user_id', 'fk_skor_user')->references('id')->on('tb_user')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_skor_bulanan');
    }
};
