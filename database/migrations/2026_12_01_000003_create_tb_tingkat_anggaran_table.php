<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_tingkat_anggaran')) {
            Schema::create('tb_tingkat_anggaran', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->string('nama_tingkat', 50);
                $table->unsignedTinyInteger('urutan');
                $table->decimal('batas_porsi', 5, 2)->nullable();
                $table->boolean('is_default')->default(false);
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->unique(['user_id', 'nama_tingkat'], 'uq_user_nama');
                $table->foreign('user_id', 'fk_tingkat_user')
                    ->references('id')->on('tb_user')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_tingkat_anggaran');
    }
};
