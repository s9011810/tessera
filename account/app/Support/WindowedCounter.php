<?php

namespace App\Support;

use Illuminate\Support\Facades\Redis;

class WindowedCounter
{
    /**
     * 遞增指定 key 的計數，並重新設定時間窗口
     *
     * @param string $key Redis key
     * @param int $windowSeconds 時間窗口（秒），計數在窗口到期後自動歸零
     * @return int 遞增後的目前計數
     */
    public function increment(string $key, int $windowSeconds): int
    {
        $count = Redis::incr($key);
        Redis::expire($key, $windowSeconds);
        return $count;
    }

    /**
     * 讀取指定 key 目前的計數
     *
     * @param string $key Redis key
     * @return int 目前計數，key 不存在時為 0
     */
    public function count(string $key): int
    {
        return (int) Redis::get($key);
    }

    /**
     * 立即清除指定 key 的計數（歸零），不等待時間窗口自然到期
     *
     * @param string $key Redis key
     * @return void
     */
    public function reset(string $key): void
    {
        Redis::del($key);
    }
}
