<?php

namespace Vladmeh\RabbitMQ\Tests\Services;

use Mockery;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Exception\AMQPIOException;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use Vladmeh\RabbitMQ\Exceptions\RpcConnectionException;
use Vladmeh\RabbitMQ\Exceptions\RpcPublishException;
use Vladmeh\RabbitMQ\Exceptions\RpcTimeoutException;
use Vladmeh\RabbitMQ\Tests\Support\RpcDouble;
use Vladmeh\RabbitMQ\Tests\TestCase;

class RpcRetryTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_connection_failure_is_retried_and_request_succeeds(): void
    {
        $channel = $this->callbackChannel();
        $rpc = $this->rpcDouble($channel);
        $this->respondWith($channel, $rpc);
        $rpc->connection_failures = 1;

        $result = $rpc->requestWithOptions('ping', 'rpc-queue', [
            'attempts' => 2,
            'backoff_ms' => [100],
        ]);

        $this->assertSame($rpc, $result);
        $this->assertSame(2, $rpc->connection_attempts);
        $this->assertSame([100], $rpc->sleeps);
    }

    public function test_connection_failure_is_retried_until_attempts_are_exhausted(): void
    {
        $rpc = $this->rpcDouble(Mockery::mock(AMQPChannel::class));
        $rpc->connection_failures = 5;

        try {
            $rpc->requestWithOptions('ping', 'rpc-queue', [
                'attempts' => 2,
                'backoff_ms' => [100, 300],
            ]);
            $this->fail('RpcConnectionException expected');
        } catch (RpcConnectionException $e) {
            $this->assertSame(2, $rpc->connection_attempts);
            $this->assertSame([100], $rpc->sleeps);
        }
    }

    public function test_retry_options_are_read_from_rabbit_rpc_config(): void
    {
        config(['rabbit.rpc' => [
            'attempts' => 2,
            'backoff_ms' => [7],
        ]]);

        $channel = $this->callbackChannel();
        $rpc = $this->rpcDouble($channel);
        $this->respondWith($channel, $rpc);
        $rpc->connection_failures = 1;

        $rpc->request('ping', 'rpc-queue');

        $this->assertSame(2, $rpc->connection_attempts);
        $this->assertSame([7], $rpc->sleeps);
    }

    public function test_timeout_is_not_retried_by_default(): void
    {
        $channel = $this->callbackChannel();
        $channel->shouldReceive('basic_publish')->once();
        $channel->shouldReceive('wait')->once()->andThrow(new AMQPTimeoutException('timed out'));

        $rpc = $this->rpcDouble($channel);

        try {
            $rpc->requestWithOptions('ping', 'rpc-queue', [
                'attempts' => 3,
                'backoff_ms' => [100],
            ]);
            $this->fail('RpcTimeoutException expected');
        } catch (RpcTimeoutException $e) {
            $this->assertSame(1, $rpc->connection_attempts);
            $this->assertSame([], $rpc->sleeps);
        }
    }

    public function test_timeout_is_retried_when_ambiguous_retries_are_enabled(): void
    {
        $channel = $this->callbackChannel();
        $channel->shouldReceive('basic_publish')->twice();
        $channel->shouldReceive('wait')->twice()->andThrow(new AMQPTimeoutException('timed out'));

        $rpc = $this->rpcDouble($channel);

        try {
            $rpc->requestWithOptions('ping', 'rpc-queue', [
                'attempts' => 2,
                'backoff_ms' => [10],
                'retry_ambiguous' => true,
            ]);
            $this->fail('RpcTimeoutException expected');
        } catch (RpcTimeoutException $e) {
            $this->assertSame(2, $rpc->connection_attempts);
            $this->assertSame([10], $rpc->sleeps);
        }
    }

    public function test_publish_failure_is_retried_when_ambiguous_retries_are_enabled(): void
    {
        $channel = $this->callbackChannel();
        $channel->shouldReceive('basic_publish')->twice()->andThrow(new AMQPIOException('broken pipe'));

        $rpc = $this->rpcDouble($channel);

        try {
            $rpc->requestWithOptions('ping', 'rpc-queue', [
                'attempts' => 2,
                'backoff_ms' => [10],
                'retry_ambiguous' => true,
            ]);
            $this->fail('RpcPublishException expected');
        } catch (RpcPublishException $e) {
            $this->assertSame(2, $rpc->connection_attempts);
            $this->assertSame([10], $rpc->sleeps);
        }
    }

    private function callbackChannel(): AMQPChannel
    {
        $channel = Mockery::mock(AMQPChannel::class);
        $channel->shouldReceive('queue_declare')->andReturn(['callback-queue']);
        $channel->shouldReceive('basic_consume');

        return $channel;
    }

    private function rpcDouble(AMQPChannel $channel): RpcDouble
    {
        return new RpcDouble(
            $channel,
            Mockery::mock(AMQPStreamConnection::class)->shouldIgnoreMissing()
        );
    }

    private function respondWith(AMQPChannel $channel, RpcDouble $rpc, string $body = 'pong'): void
    {
        $correlation_id = null;

        $channel->shouldReceive('basic_publish')->andReturnUsing(
            function (AMQPMessage $message) use (&$correlation_id) {
                $correlation_id = $message->get('correlation_id');
            }
        );
        $channel->shouldReceive('wait')->andReturnUsing(
            function () use (&$correlation_id, $rpc, $body) {
                $rpc->onResponse(new AMQPMessage($body, ['correlation_id' => $correlation_id]));
            }
        );
    }
}
