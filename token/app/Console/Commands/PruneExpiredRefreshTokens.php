<?php

namespace App\Console\Commands;

use App\Models\RefreshToken;
use Illuminate\Console\Command;

class PruneExpiredRefreshTokens extends Command
{
    protected $signature = 'tokens:prune-expired';

    protected $description = '清理已撤銷超過保留天數，或已過期但從未被撤銷的 refresh token 舊紀錄';

    private const PRUNE_BATCH_SIZE = 1000;

    private const SLEEP_INTERVAL_MICROSECONDS = 100_000;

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
