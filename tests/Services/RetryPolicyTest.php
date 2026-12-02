<?php

namespace Vladmeh\RabbitMQ\Tests\Services;

use Vladmeh\RabbitMQ\Exceptions\RpcConnectionException;
use Vladmeh\RabbitMQ\Exceptions\RpcPublishException;
use Vladmeh\RabbitMQ\Exceptions\RpcResponseException;
use Vladmeh\RabbitMQ\Exceptions\RpcTimeoutException;
use Vladmeh\RabbitMQ\Services\RetryPolicy;
use Vladmeh\RabbitMQ\Tests\TestCase;

class RetryPolicyTest extends TestCase
{
    public function test_defaults_keep_single_attempt_without_ambiguous_retries(): void
    {
        $policy = RetryPolicy::fromArray([]);

        $this->assertSame(1, $policy->attempts());
        $this->assertFalse($policy->shouldRetry(new RpcConnectionException('down'), 1));
    }

    public function test_connection_failures_are_retried_within_attempt_limit(): void
    {
        $policy = RetryPolicy::fromArray(['attempts' => 3]);

        $this->assertTrue($policy->shouldRetry(new RpcConnectionException('down'), 1));
        $this->assertTrue($policy->shouldRetry(new RpcConnectionException('down'), 2));
        $this->assertFalse($policy->shouldRetry(new RpcConnectionException('down'), 3));
    }

    public function test_ambiguous_failures_are_not_retried_by_default(): void
    {
        $policy = RetryPolicy::fromArray(['attempts' => 3]);

        foreach ($this->ambiguous_failures() as $exception) {
            $this->assertFalse($policy->shouldRetry($exception, 1));
        }
    }

    public function test_ambiguous_failures_are_retried_when_enabled(): void
    {
        $policy = RetryPolicy::fromArray(['attempts' => 3, 'retry_ambiguous' => true]);

        foreach ($this->ambiguous_failures() as $exception) {
            $this->assertTrue($policy->shouldRetry($exception, 1));
            $this->assertFalse($policy->shouldRetry($exception, 3));
        }
    }

    public function test_backoff_uses_attempt_index_and_repeats_last_value(): void
    {
        $policy = RetryPolicy::fromArray(['backoff_ms' => [100, 300]]);

        $this->assertSame(100, $policy->backoff(1));
        $this->assertSame(300, $policy->backoff(2));
        $this->assertSame(300, $policy->backoff(3));
    }

    public function test_backoff_without_values_is_zero(): void
    {
        $policy = RetryPolicy::fromArray(['backoff_ms' => []]);

        $this->assertSame(0, $policy->backoff(1));
    }

    public function test_attempts_are_clamped_to_at_least_one(): void
    {
        $this->assertSame(1, RetryPolicy::fromArray(['attempts' => 0])->attempts());
    }

    /**
     * @return RpcPublishException[]|RpcTimeoutException[]|RpcResponseException[]
     */
    private function ambiguous_failures(): array
    {
        return [
            new RpcPublishException('publish failed'),
            new RpcTimeoutException('timeout'),
            new RpcResponseException('empty response'),
        ];
    }
}
