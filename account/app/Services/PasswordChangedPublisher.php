<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;

class PasswordChangedPublisher
{
    /**
     * 發布 PasswordChanged 事件到 RabbitMQ。
     *
     * 若 publisher confirm 逾時（訊息可能未真正送達 RabbitMQ），不會讓密碼變更
     * 這個核心動作失敗——密碼本身已經成功變更，這裡只是附加的通知機制。
     * 失敗時記錄完整的結構化 log，包含 user_id 與觸發時間，供事後人工排查
     * 並補發此事件。這是已知限制：目前沒有自動重試佇列，仰賴人工介入。
     *
     * @param int $userId 密碼被變更的使用者 ID
     *
     * @return void
     */
    public function publish(int $userId): void
    {
        $occurredAt = now()->toIso8601String();

        try {
            $connection = new AMQPStreamConnection(
                config('rabbitmq.host'),
                config('rabbitmq.port'),
                config('rabbitmq.user'),
                config('rabbitmq.password'),
                config('rabbitmq.vhost')
            );

            $channel = $connection->channel();
            $channel->confirm_select();

            $channel->exchange_declare(
                config('rabbitmq.exchange'),
                'topic',
                false,
                true,
                false
            );

            $message = new AMQPMessage(
                json_encode([
                    'user_id' => $userId,
                    'occurred_at' => $occurredAt,
                ]),
                ['delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT]
            );

            $channel->basic_publish($message, config('rabbitmq.exchange'), 'account.password_changed');
            $channel->wait_for_pending_acks(config('rabbitmq.confirm_timeout'));

            $channel->close();
            $connection->close();
        } catch (AMQPTimeoutException $e) {
            $this->logPublishFailure($userId, $occurredAt, 'confirm_timeout', $e->getMessage());
        } catch (\Throwable $e) {
            $this->logPublishFailure($userId, $occurredAt, 'connection_or_publish_error', $e->getMessage());
        }
    }

    /**
     * 記錄事件發布失敗的完整資訊，供事後人工排查並手動補發此事件。
     *
     * @param int $userId 密碼被變更的使用者 ID
     * @param string $occurredAt 事件原本應該發生的時間（ISO8601）
     * @param string $reason 失敗類型，用於區分逾時 vs 連線/發布錯誤
     * @param string $exceptionMessage 原始例外訊息
     *
     * @return void
     */
    private function logPublishFailure(int $userId, string $occurredAt, string $reason, string $exceptionMessage): void
    {
        Log::error('PasswordChanged event publish failed — manual replay may be required', [
            'event' => 'PasswordChanged',
            'user_id' => $userId,
            'occurred_at' => $occurredAt,
            'failure_reason' => $reason,
            'exception_message' => $exceptionMessage,
            'replay_hint' => "app(App\Services\PasswordChangedPublisher::class)->publish({$userId})",
        ]);
    }
}
