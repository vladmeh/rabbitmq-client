<?php

namespace Vladmeh\RabbitMQ\Tests\Services;

use Illuminate\Support\Facades\Event;
use Mockery;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Exception\AMQPIOException;
use PhpAmqpLib\Message\AMQPMessage;
use Vladmeh\RabbitMQ\Events\RpcFailed;
use Vladmeh\RabbitMQ\Exceptions\RpcConnectionException;
use Vladmeh\RabbitMQ\Exceptions\RpcResponseException;
use Vladmeh\RabbitMQ\Tests\Support\RpcDouble;
use Vladmeh\RabbitMQ\Tests\TestCase;

class RpcFailureTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    public function test_queue_declare_failure_is_wrapped_into_connection_exception(): void
    {
        $channel = Mockery::mock(AMQPChannel::class);
        $channel->shouldReceive('queue_declare')
            ->once()
            ->andThrow(new AMQPIOException('Connection refused'));

        $rpc = $this->rpcDouble($channel);

        $this->expectException(RpcConnectionException::class);

        $rpc->request('ping', 'rpc-queue');
    }

    public function test_empty_response_is_reported_as_response_exception(): void
    {
        $channel = $this->callbackChannel();
        $channel->shouldReceive('basic_publish')->once();
        $channel->shouldReceive('wait')->once();

        $rpc = $this->rpcDouble($channel);

        $this->expectException(RpcResponseException::class);

        $rpc->request('ping', 'rpc-queue');
    }

    public function test_get_response_throws_when_nothing_was_received(): void
    {
        $rpc = $this->rpcDouble(Mockery::mock(AMQPChannel::class));

        $this->expectException(RpcResponseException::class);

        $rpc->getResponse();
    }

    public function test_response_body_is_returned_from_callback(): void
    {
        $channel = $this->callbackChannel();
        $rpc = $this->rpcDouble($channel);
        $this->respondWith($channel, $rpc);

        $rpc->request('ping', 'rpc-queue');

        $this->assertSame('pong', $rpc->getResponse());
    }

    public function test_failure_event_is_dispatched_once_on_final_failure(): void
    {
        Event::fake([RpcFailed::class]);

        $channel = Mockery::mock(AMQPChannel::class);
        $channel->shouldReceive('queue_declare')
            ->twice()
            ->andThrow(new AMQPIOException('Connection refused'));

        $rpc = $this->rpcDouble($channel);

        try {
            $rpc->requestWithOptions('ping', 'rpc-queue', [
                'attempts' => 2,
                'backoff_ms' => [0],
            ]);
            $this->fail('RpcConnectionException expected');
        } catch (RpcConnectionException $e) {
            // Ожидаемый финальный отказ.
        }

        Event::assertDispatchedTimes(RpcFailed::class, 1);
        Event::assertDispatched(RpcFailed::class, function (RpcFailed $event) {
            return $event->queue === 'rpc-queue'
                && $event->message === 'ping'
                && $event->attempts === 2
                && $event->exception instanceof RpcConnectionException;
        });
    }

    public function test_failure_event_is_not_dispatched_on_success(): void
    {
        Event::fake([RpcFailed::class]);

        $channel = $this->callbackChannel();
        $rpc = $this->rpcDouble($channel);
        $this->respondWith($channel, $rpc);

        $rpc->request('ping', 'rpc-queue');

        Event::assertNotDispatched(RpcFailed::class);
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
