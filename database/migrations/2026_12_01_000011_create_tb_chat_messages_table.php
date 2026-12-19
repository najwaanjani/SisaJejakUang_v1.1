<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_chat_messages')) {
            Schema::create('tb_chat_messages', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->enum('sender_role', ['user', 'admin']);
                $table->text('message');
                $table->boolean('is_read')->default(false);
                $table->dateTime('created_at')->useCurrent();

                $table->index(['user_id', 'id'], 'idx_chat_user_message');
                $table->index(['user_id', 'sender_role', 'is_read'], 'idx_chat_user_unread');
                $table->foreign('user_id', 'fk_chat_messages_user')->references('id')->on('tb_user')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_chat_messages');
    }
};
