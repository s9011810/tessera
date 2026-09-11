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
        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->timestamp('family_created_at')->nullable()->after('family_id');
        });

        DB::table('refresh_tokens')->update([
            'family_created_at' => '2026-09-10 00:00:00', // 機制上線日期
        ]);
    }

    public function down(): void
    {
        Schema::table('refresh_tokens', function (Blueprint $table) {
            $table->dropColumn('family_created_at');
        });
    }
};
