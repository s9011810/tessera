<?php

namespace App\Exceptions;

use App\Console\Commands\ConsumePasswordChangedCommand;
use Exception;

/**
 * 暫時性錯誤基底類別，重試有機會成功（例如網路逾時、下游服務暫時不可用）。
 *
 * 於 {@see ConsumePasswordChangedCommand} 攔截時，
 * 訊息會放回佇列等待重新投遞，最多重試 3 次（x-delivery-limit）。
 */
class TransientException extends Exception
{
    //
}
