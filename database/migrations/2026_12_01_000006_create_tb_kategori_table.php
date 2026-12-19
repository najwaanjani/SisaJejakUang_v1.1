<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_kategori')) {
            Schema::create('tb_kategori', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id')->nullable()->index('user_id');
                $table->string('nama_kategori');
                $table->enum('jenis_kategori', ['master', 'kustom'])->default('kustom');
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->foreign('user_id', 'fk_kategori_user')
                    ->references('id')->on('tb_user')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_kategori');
    }
};
