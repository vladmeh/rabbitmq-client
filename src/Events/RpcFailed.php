<?php

namespace Vladmeh\RabbitMQ\Events;

use Vladmeh\RabbitMQ\Exceptions\RpcException;

class RpcFailed
{
    /**
     * @var string
     */
    public $queue;

    /**
     * @var string
     */
    public $message;

    /**
     * @var int
     */
    public $attempts;

    /**
     * @var RpcException
     */
    public $exception;

    public function __construct(string $queue, string $message, int $attempts, RpcException $exception)
    {
        $this->queue = $queue;
        $this->message = $message;
        $this->attempts = $attempts;
        $this->exception = $exception;
    }
}
