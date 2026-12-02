<?php

namespace Vladmeh\RabbitMQ\Services;

use Vladmeh\RabbitMQ\Exceptions\RpcConnectionException;
use Vladmeh\RabbitMQ\Exceptions\RpcException;

class RetryPolicy
{
    /**
     * @var int
     */
    private $attempts;

    /**
     * @var int[]
     */
    private $backoff_ms;

    /**
     * @var bool
     */
    private $retry_ambiguous;

    /**
     * @param int   $attempts
     * @param int[] $backoff_ms
     * @param bool  $retry_ambiguous
     */
    public function __construct(int $attempts = 1, array $backoff_ms = [100, 300], bool $retry_ambiguous = false)
    {
        $this->attempts = max(1, $attempts);
        $this->backoff_ms = array_map('intval', array_values($backoff_ms));
        $this->retry_ambiguous = $retry_ambiguous;
    }

    /**
     * @param array $config
     *
     * @return self
     */
    public static function fromArray(array $config): self
    {
        return new self(
            isset($config['attempts']) ? (int) $config['attempts'] : 1,
            isset($config['backoff_ms']) && is_array($config['backoff_ms'])
                ? $config['backoff_ms']
                : [100, 300],
            isset($config['retry_ambiguous']) ? (bool) $config['retry_ambiguous'] : false
        );
    }

    public function attempts(): int
    {
        return $this->attempts;
    }

    public function shouldRetry(RpcException $e, int $attempt): bool
    {
        if ($attempt >= $this->attempts) {
            return false;
        }

        if ($e instanceof RpcConnectionException) {
            return true;
        }

        return $this->retry_ambiguous;
    }

    /**
     * Задержка перед следующей попыткой. Для попыток за пределами массива
     * используется последнее значение.
     */
    public function backoff(int $attempt): int
    {
        if ($this->backoff_ms === []) {
            return 0;
        }

        $index = min(max($attempt - 1, 0), count($this->backoff_ms) - 1);

        return $this->backoff_ms[$index];
    }
}
