<?php

namespace App\Console\Commands;

use App\Exceptions\PermanentException;
use App\Exceptions\TransientException;
use App\Services\RevokeService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Exception\AMQPProtocolChannelException;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;

/**
 * 常駐消費 RabbitMQ 上的 PasswordChanged 事件，撤銷該使用者名下所有 refresh token。
 *
 * 採用 quorum queue + x-delivery-limit + dead-letter-exchange 的容錯機制：
 * 暫時性錯誤（TransientException）重新排入佇列重試，最多 3 次（x-delivery-limit），
 * 超過上限後 RabbitMQ 會自動將訊息轉入死信佇列（DLQ）；永久性錯誤
 * （PermanentException、JSON 格式錯誤）則立即轉入 DLQ，不進行任何重試。
 *
 * 已知限制：本命令的迴圈與 DLQ 轉發邏輯目前僅手動驗證，尚無自動化整合測試
 * （依賴真實 RabbitMQ 連線）。
 */
class ConsumePasswordChangedCommand extends Command
{
    protected $signature = 'consume:password-changed';

    protected $description = 'Consume PasswordChanged events from RabbitMQ and revoke refresh tokens';

    public function __construct(private RevokeService $revokeService)
    {
        parent::__construct();
    }

    /**
     * 建立 RabbitMQ 連線與拓樸，並啟動常駐消費迴圈。
     *
     * 宣告順序不可任意調換，彼此有硬性依賴：
     * 1. 先宣告死信交換器（DLX）與死信佇列（DLQ），並將 DLQ 綁定到 DLX——
     *    因為稍後宣告的主 queue 會透過 x-dead-letter-exchange 參數指向這個 DLX，
     *    DLX 必須先存在。
     * 2. 宣告主 exchange（topic 型別）。
     * 3. 解除舊版 queue（token.password_changed）與主 exchange 的綁定，避免訊息
     *    繼續被路由進一個沒有 consumer 在監聽的舊 queue（見 unbindLegacyQueue()）。
     * 4. 最後才宣告主 queue（token.password_changed.v2），帶 quorum 型別、
     *    delivery-limit（3 次）、並指向前面已建好的 DLX。
     *
     * basic_qos(null, 1, null) 限制同時只處理一則未確認的訊息，確保訊息
     * 依序處理，不會併發搶著撤銷同一個 user 的 refresh token。
     *
     * @return int 命令執行結果（Command::SUCCESS，代表 consumer 正常結束迴圈）
     */
    public function handle(): int
    {
        $connection = new AMQPStreamConnection(
            config('rabbitmq.host'),
            config('rabbitmq.port'),
            config('rabbitmq.user'),
            config('rabbitmq.password'),
            config('rabbitmq.vhost')
        );

        $channel = $connection->channel();

        // 1. 先建 DLX，再建 DLQ、綁定
        $channel->exchange_declare(
            'token.password_changed.dlx',
            'fanout',
            false,
            true,
            false
        );

        $channel->queue_declare(
            'token.password_changed.dlq',
            false,
            true,
            false,
            false
        );

        $channel->queue_bind(
            'token.password_changed.dlq',
            'token.password_changed.dlx',
            ''
        );

        // 2. 主 exchange
        $channel->exchange_declare(
            config('rabbitmq.exchange'),
            'topic',
            false,
            true,
            false
        );

        // 2.5 解除舊版 queue 的 binding，避免訊息繼續進入沒有 consumer 的舊 queue
        $this->unbindLegacyQueue($connection);

        // 3. 主 queue，帶 quorum + delivery-limit + dead-letter-exchange
        $arguments = new AMQPTable([
            'x-queue-type' => 'quorum',
            'x-delivery-limit' => 3,
            'x-dead-letter-exchange' => 'token.password_changed.dlx',
        ]);

        $channel->queue_declare(
            'token.password_changed.v2',
            false,
            true,
            false,
            false,
            false,
            $arguments
        );

        $channel->queue_bind(
            'token.password_changed.v2',
            config('rabbitmq.exchange'),
            'account.password_changed'
        );

        $channel->basic_qos(null, 1, null);

        $channel->basic_consume(
            'token.password_changed.v2',
            '',
            false,
            false,
            false,
            false,
            function (AMQPMessage $message) {
                $this->processMessage($message);
            }
        );

        $this->info('Consumer started, waiting for messages...');

        while ($channel->is_consuming()) {
            $channel->wait();
        }

        $channel->close();
        $connection->close();

        return self::SUCCESS;
    }

    /**
     * 解除舊版 queue（token.password_changed）與主 exchange 的綁定。
     *
     * 用 passive 模式（queue_declare 第二個參數 true）宣告，代表只檢查該 queue
     * 是否存在，不會嘗試建立它。若該 queue 不存在，AMQP server 回傳 404，
     * 這是預期中的正常情況（例如全新環境、舊版 queue 從未建立過）——予以放過；
     * 其他錯誤碼代表非預期的問題，重新拋出讓呼叫端知道。
     */
    private function unbindLegacyQueue(AMQPStreamConnection $connection): void
    {
        $legacyChannel = $connection->channel();

        try {
            $legacyChannel->queue_declare('token.password_changed', true);
            $legacyChannel->queue_unbind(
                'token.password_changed',
                config('rabbitmq.exchange'),
                'account.password_changed'
            );
        } catch (AMQPProtocolChannelException $e) {
            if ($e->getCode() !== 404) {
                throw $e;
            }
        } finally {
            if ($legacyChannel->is_open()) {
                $legacyChannel->close();
            }
        }
    }

    /**
     * 處理單則 PasswordChanged 訊息，依錯誤性質決定 ack/nack 策略。
     *
     * nack() 的第二個參數（$requeue）決定訊息命運：
     * - true：放回佇列，等待重新投遞。用於 TransientException 與未預期的
     *   \Throwable——這類錯誤有可能只是暫時性的（例如資料庫短暫斷線），
     *   換個時間點重試可能成功。若連續失敗達 x-delivery-limit（3 次），
     *   RabbitMQ 會自動將訊息轉入 DLQ，不需要這裡額外處理。
     * - false：不放回佇列，直接轉入 DLQ。用於 PermanentException（例如
     *   payload 缺少 user_id）與 JSON 格式錯誤——這類錯誤不管重試幾次
     *   結果都一樣，立即轉 DLQ 交由人工排查。
     */
    private function processMessage(AMQPMessage $message): void
    {
        try {
            $payload = json_decode($message->getBody(), true, 512, JSON_THROW_ON_ERROR);

            if (! isset($payload['user_id'])) {
                throw new PermanentException('Missing user_id in payload');
            }

            $this->revokeService->revokeAllByUserId((int) $payload['user_id']);

            $message->ack();
        } catch (PermanentException $e) {
            Log::error('PasswordChanged consumer: permanent failure, sending to DLQ', [
                'exception' => $e->getMessage(),
                'body' => $message->getBody(),
            ]);
            $message->nack(false, false);
        } catch (TransientException $e) {
            Log::warning('PasswordChanged consumer: transient failure, requeueing', [
                'exception' => $e->getMessage(),
                'body' => $message->getBody(),
            ]);
            $message->nack(false, true);
        } catch (\JsonException $e) {
            Log::error('PasswordChanged consumer: invalid JSON payload, sending to DLQ', [
                'exception' => $e->getMessage(),
                'body' => $message->getBody(),
            ]);
            $message->nack(false, false);
        } catch (\Throwable $e) {
            Log::error('PasswordChanged consumer: unexpected error, requeueing', [
                'exception' => $e->getMessage(),
                'body' => $message->getBody(),
            ]);
            $message->nack(false, true);
        }
    }
}
