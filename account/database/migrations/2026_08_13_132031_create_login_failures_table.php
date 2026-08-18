<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('login_failures', function (Blueprint $table) {
            $table->id();
            $table->string('account', 64)
                ->comment('使用者帳號');
            $table->string('ip_address', 45)
                ->comment('IP位址');
            $table->unsignedTinyInteger('failure_reason')
                ->nullable()
                ->comment('錯誤原因 1=帳號不存在 2=密碼錯誤 3=帳號被鎖定 4=帳號停用 5=帳號維度超限 6=IP維度超限');
            $table->timestamp('attempted_at')
                ->comment('嘗試登入時間');

            $table->index(['account', 'attempted_at']);
            $table->index(['ip_address', 'attempted_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('login_failures');
    }
};
