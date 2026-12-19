<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_buku_tabungan')) {
            Schema::create('tb_buku_tabungan', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id')->index('user_id');
                $table->string('nama_buku');
                $table->decimal('saldo_awal', 15, 2)->default(0.00);
                $table->decimal('saldo_saat_ini', 15, 2)->default(0.00);
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->foreign('user_id', 'fk_buku_tabungan_user')
                    ->references('id')->on('tb_user')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_buku_tabungan');
    }
};
