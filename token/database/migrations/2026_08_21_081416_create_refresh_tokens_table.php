<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('refresh_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')
                ->comment('對應 account 服務的 users.id，跨庫不設 FK');

            $tokenHash = $table->string('token_hash', 64)->unique()
                ->comment('SHA-256 雜湊值，十六進位編碼，不存明碼');

            $familyId = $table->string('family_id', 36)
                ->comment('rotation 鏈的識別碼，登入時產生，同一條鏈共用');

            if (DB::connection()->getDriverName() === 'mysql') {
                $tokenHash->charset('ascii')->collation('ascii_bin');
                $familyId->charset('ascii')->collation('ascii_bin');
            }

            $table->boolean('revoked')->default(false);
            $table->timestamp('revoked_at')->nullable()
                ->comment('撤銷時間，用於寬限期判斷');
            $table->timestamp('expires_at')
                ->comment('refresh token 本身的過期時間');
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
