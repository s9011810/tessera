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
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'account')) {
                $account = $table->string('account', 64)
                    ->unique()
                    ->comment('使用者帳號')
                    ->after('id');

                // ascii/ascii_bin 是 MySQL 專屬語法，SQLite（測試環境）不支援，
                // 只在 MySQL 連線下套用，避免測試 migrate 時因不支援的 collation 失敗
                if (Schema::getConnection()->getDriverName() === 'mysql') {
                    $account->charset('ascii')->collation('ascii_bin');
                }
            }
            if (! Schema::hasColumn('users', 'password_hash')) {
                $table->string('password_hash', 255)
                    ->comment('密碼')
                    ->after('account');
            }
            if (! Schema::hasColumn('users', 'status')) {
                $table->string('status', 20)
                    ->default('active')
                    ->comment('帳號狀態 active:正常 locked:後台手動鎖定 disabled:後台停用')
                    ->after('password_hash');
            }
            if (! Schema::hasColumn('users', 'password_changed_at')) {
                $table->timestamp('password_changed_at')
                    ->nullable()
                    ->comment('密碼最後變更時間')
                    ->after('status');
            }
            if (! Schema::hasColumn('users', 'locked_until')) {
                $table->timestamp('locked_until')
                    ->nullable()
                    ->comment('系統自動鎖定到期時間')
                    ->after('password_changed_at');
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {

            if (Schema::hasColumn('users', 'account')) {
                $table->dropColumn('account');
            }

            if (Schema::hasColumn('users', 'password_hash')) {
                $table->dropColumn('password_hash');
            }
            if (Schema::hasColumn('users', 'status')) {
                $table->dropColumn('status');
            }
            if (Schema::hasColumn('users', 'password_changed_at')) {
                $table->dropColumn('password_changed_at');
            }
            if (Schema::hasColumn('users', 'locked_until')) {
                $table->dropColumn('locked_until');
            }
        });

    }
};
