<?php

namespace App\Exceptions;

use App\Console\Commands\ConsumePasswordChangedCommand;
use Exception;

/**
 * 永久性錯誤基底類別，重試無法解決（例如訊息格式錯誤、缺少必要欄位）。
 *
 * 於 {@see ConsumePasswordChangedCommand} 攔截時，
 * 訊息不會放回佇列重試，而是直接轉入 DLQ。
 */
class PermanentException extends Exception
{
    //
}
