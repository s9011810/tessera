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

class ConsumePasswordChangedCommand extends Command
{
    protected $signature = 'consume:password-changed';

    protected $description = 'Consume PasswordChanged events from RabbitMQ and revoke refresh tokens';

    public function __construct(private RevokeService $revokeService)
    {
        parent::__construct();
    }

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
