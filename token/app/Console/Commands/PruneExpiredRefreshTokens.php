<?php

namespace App\Console\Commands;

use App\Models\RefreshToken;
use Illuminate\Console\Command;

/**
 * `tokens:prune-expired` 指令，於 routes/console.php 排程為每日執行
 * （`->daily()->withoutOverlapping()`）。
 */
class PruneExpiredRefreshTokens extends Command
{
    protected $signature = 'tokens:prune-expired';

    protected $description = '清理已撤銷超過保留天數，或已過期但從未被撤銷的 refresh token 舊紀錄';

    private const PRUNE_BATCH_SIZE = 1000;

    private const SLEEP_INTERVAL_MICROSECONDS = 100_000;

    /**
     * 排程清理已撤銷超過保留天數，或已過期但從未被撤銷的 refresh token 舊紀錄。
     *
     * 涵蓋兩種情境：(1) 已撤銷且撤銷時間超過保留天數；(2) 從未被撤銷，
     * 但自己已過期超過保留天數的孤兒紀錄（例如簽發後從未被用來換發過）。
     * 篩選條件見 RefreshToken::scopeEligibleForPruning()。
     *
     * 採分批刪除（每批 PRUNE_BATCH_SIZE 筆），
     * 避免單一 SQL 語句一次鎖住過多資料列、長時間佔用資料表，
     * 影響同時間執行中的 refresh() 查詢；每批之間短暫休眠（SLEEP_INTERVAL_MICROSECONDS）讓出空檔。
     *
     * @return int 命令執行結果（Command::SUCCESS，代表成功執行完畢）
     */
    public function handle(): int
    {
        $cutoff = now()->subDays(config('refresh_token.cleanup_retention_days'));
        $totalDeleted = 0;

        do {
            $deleted = RefreshToken::eligibleForPruning($cutoff)->limit(self::PRUNE_BATCH_SIZE)->delete();
            $totalDeleted += $deleted;

            if ($deleted > 0) {
                usleep(self::SLEEP_INTERVAL_MICROSECONDS);
            }
        } while ($deleted >= self::PRUNE_BATCH_SIZE);

        $this->info("Pruned {$totalDeleted} refresh token records.");

        return self::SUCCESS;
    }
}
