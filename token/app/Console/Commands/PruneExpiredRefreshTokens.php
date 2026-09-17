<?php

namespace App\Console\Commands;

use App\Models\RefreshToken;
use Illuminate\Console\Command;

class PruneExpiredRefreshTokens extends Command
{
    protected $signature = 'tokens:prune-expired';

    protected $description = '清理已撤銷超過保留天數，或已過期但從未被撤銷的 refresh token 舊紀錄';

    public function handle(): int
    {
        $cutoff = now()->subDays(config('refresh_token.cleanup_retention_days'));
        $totalDeleted = 0;

        do {
            $deleted = RefreshToken::eligibleForPruning($cutoff)->limit(1000)->delete();
            $totalDeleted += $deleted;

            if ($deleted > 0) {
                usleep(100_000);
            }
        } while ($deleted >= 1000);

        $this->info("Pruned {$totalDeleted} refresh token records.");

        return self::SUCCESS;
    }
}
