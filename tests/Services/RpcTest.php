<?php

namespace Vladmeh\RabbitMQ\Tests\Services;

use Vladmeh\RabbitMQ\Exceptions\RpcConnectionException;
use Vladmeh\RabbitMQ\Exceptions\RpcTimeoutException;
use Vladmeh\RabbitMQ\Facades\Rabbit;
use Vladmeh\RabbitMQ\Tests\TestCase;

class RpcTest extends TestCase
{
    const QUEUE = 'rpc-queue';

    public function test_client()
    {
        try {
            $response = Rabbit::rpc('ping', self::QUEUE, ['connection' => [
                'read_write_timeout'  => 3.0,
                'channel_rpc_timeout' => 3.0,
            ]]);
            $this->assertEquals('pong', $response);
        } catch (RpcConnectionException $e) {
            $this->markTestSkipped(
                'Для теста необходимо установить RabbitMQ'
            );
        } catch (RpcTimeoutException $e) {
            $this->markTestSkipped(
                'Для теста необходим RabbitMQ RPC server'
            );
        }
    }
}
