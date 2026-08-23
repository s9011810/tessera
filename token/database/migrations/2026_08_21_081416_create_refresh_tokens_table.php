<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')
                ->comment('user_id');
            $table->string('token_hash', 64)
                ->charset('ascii')
                ->collation('ascii_bin')
                ->unique()
                ->comment('SHA-256');
            $table->string('family_id', 36)
                ->charset('ascii')
                ->collation('ascii_bin')
                ->comment('rotation 鏈的識別碼，登入時產生，同一條鏈共用');
            $table->boolean('revoked')->default(false);
            $table->timestamp('revoked_at')->nullable()
                ->comment('撤銷時間');
            $table->timestamp('expires_at')
                ->comment('refresh token 過期時間');
            $table->timestamps();

            $table->index('user_id');
            $table->index('family_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('refresh_tokens');
    }
};
