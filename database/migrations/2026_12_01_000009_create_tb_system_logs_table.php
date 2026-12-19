<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('tb_system_logs')) {
            Schema::create('tb_system_logs', function (Blueprint $table) {
                $table->increments('id');
                $table->string('actor');
                $table->string('action');
                $table->string('status', 50)->default('success');
                $table->dateTime('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tb_system_logs');
    }
};
