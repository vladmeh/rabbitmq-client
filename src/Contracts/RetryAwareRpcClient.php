<?php

namespace Vladmeh\RabbitMQ\Contracts;

interface RetryAwareRpcClient extends RpcClient
{
    /**
     * @param string $message
     * @param string $queue
     * @param array  $options
     *
     * @return self
     */
    public function requestWithOptions($message, $queue, array $options = []): self;
}
