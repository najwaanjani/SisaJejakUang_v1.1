<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_buku_tabungan_members')) {
            Schema::create('tb_buku_tabungan_members', function (Blueprint $table) {
                $table->integer('id', true);
                $table->integer('buku_tabungan_id');
                $table->integer('user_id')->index('idx_member_user');
                $table->enum('role', ['owner', 'editor', 'viewer'])->default('editor');
                $table->dateTime('joined_at')->useCurrent();

                $table->unique(['buku_tabungan_id', 'user_id'], 'uq_buku_member');
                $table->foreign('buku_tabungan_id', 'fk_member_buku')->references('id')->on('tb_buku_tabungan')->cascadeOnDelete();
                $table->foreign('user_id', 'fk_member_user')->references('id')->on('tb_user')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_buku_tabungan_members');
    }
};
