<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_buku_tabungan_invitations')) {
            Schema::create('tb_buku_tabungan_invitations', function (Blueprint $table) {
                $table->integer('id', true);
                $table->integer('buku_tabungan_id');
                $table->integer('inviter_id');
                $table->string('invitee_email', 150);
                $table->enum('role', ['editor', 'viewer'])->default('editor');
                $table->string('token', 64)->unique('uq_invitation_token');
                $table->enum('status', ['pending', 'accepted', 'declined', 'revoked'])->default('pending');
                $table->dateTime('expires_at');
                $table->dateTime('created_at')->useCurrent();
                $table->dateTime('updated_at')->useCurrent()->useCurrentOnUpdate();

                $table->index(['buku_tabungan_id', 'invitee_email'], 'idx_inv_buku_email');
                $table->foreign('buku_tabungan_id', 'fk_inv_buku')->references('id')->on('tb_buku_tabungan')->cascadeOnDelete();
                $table->foreign('inviter_id', 'fk_inv_user')->references('id')->on('tb_user')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_buku_tabungan_invitations');
    }
};
