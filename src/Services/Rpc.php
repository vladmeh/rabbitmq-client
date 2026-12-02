<?php

namespace Vladmeh\RabbitMQ\Services;

use ErrorException;
use Illuminate\Support\Arr;
use PhpAmqpLib\Exception\AMQPExceptionInterface;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use Vladmeh\RabbitMQ\AbstractRabbit;
use Vladmeh\RabbitMQ\Contracts\RetryAwareRpcClient;
use Vladmeh\RabbitMQ\Events\RpcFailed;
use Vladmeh\RabbitMQ\Exceptions\RpcConnectionException;
use Vladmeh\RabbitMQ\Exceptions\RpcException;
use Vladmeh\RabbitMQ\Exceptions\RpcPublishException;
use Vladmeh\RabbitMQ\Exceptions\RpcResponseException;
use Vladmeh\RabbitMQ\Exceptions\RpcTimeoutException;

class Rpc extends AbstractRabbit implements RetryAwareRpcClient
{
    /**
     * @var string
     */
    private $callback_queue;

    /**
     * @var string|null
     */
    private $response;

    /**
     * @var string
     */
    private $corr_id;

    /**
     * @param $message
     * @param $queue
     *
     * @return Rpc
     */
    public function request($message, $queue): self
    {
        return $this->requestWithOptions($message, $queue, []);
    }

    /**
     * @param $message
     * @param $queue
     * @param array $options
     *
     * @return Rpc
     */
    public function requestWithOptions($message, $queue, array $options = []): self
    {
        $policy = RetryPolicy::fromArray(array_merge(
            (array) $this->getProperty('rpc'),
            $options
        ));

        $attempt = 0;
        $exception = null;

        while ($attempt < $policy->attempts()) {
            $attempt++;

            try {
                return $this->attempt($message, $queue);
            } catch (RpcException $e) {
                $exception = $e;
            }

            if (! $policy->shouldRetry($exception, $attempt)) {
                break;
            }

            $this->sleep($policy->backoff($attempt));
        }

        if ($exception === null) {
            throw new RpcException('RPC request failed');
        }

        event(new RpcFailed($queue, $message, $attempt, $exception));

        throw $exception;
    }

    /**
     * Соединение открывается в первой попытке запроса, чтобы отказ брокера
     * можно было обработать и повторить с переподключением.
     *
     * @return bool
     */
    protected function connectOnConstruct(): bool
    {
        return false;
    }

    /**
     * @param string $message
     * @param string $queue
     *
     * @return Rpc
     */
    private function attempt($message, $queue): self
    {
        $this->connect();

        $this->callback_queue = $this->declareCallbackQueue();

        $this->consumeCallbackQueue();

        $this->call($message, $queue);

        // Пустой ответ — такой же отказ попытки: учитывается политикой повторов.
        $this->getResponse();

        return $this;
    }

    private function connect(): void
    {
        try {
            $this->connection();
        } catch (AMQPExceptionInterface $e) {
            throw new RpcConnectionException(
                'Failed to connect to RabbitMQ: '.$e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    private function declareCallbackQueue(): string
    {
        try {
            $this->getConnection()->set_close_on_destruct();

            [$queue] = $this->getChannel()->queue_declare(
                '',
                false,
                false,
                true,
                false
            );
        } catch (AMQPExceptionInterface $e) {
            throw new RpcConnectionException(
                'Failed to declare RPC callback queue: '.$e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }

        return $queue;
    }

    private function consumeCallbackQueue(): void
    {
        try {
            $this->getChannel()->basic_consume(
                $this->callback_queue,
                '',
                false,
                true,
                false,
                false,
                [
                    $this,
                    'onResponse',
                ]
            );
        } catch (AMQPExceptionInterface $e) {
            throw new RpcConnectionException(
                'Failed to start RPC response consumer: '.$e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }
    }

    /**
     * @param string $message
     * @param string $queue
     *
     * @return Rpc
     */
    private function call(string $message, string $queue): Rpc
    {
        $this->response = null;
        $this->corr_id = uniqid();

        $msg = new AMQPMessage(
            $message,
            [
                'correlation_id' => $this->corr_id,
                'reply_to' => $this->callback_queue,
            ]
        );

        try {
            $this->getChannel()->basic_publish(
                $msg,
                '',
                $queue
            );
        } catch (AMQPExceptionInterface $e) {
            throw new RpcPublishException(
                'Failed to publish RPC request: '.$e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }

        try {
            $this->getChannel()->wait(null, false, Arr::get($this->getConnectOptions(), 'channel_rpc_timeout'));
        } catch (AMQPTimeoutException $e) {
            throw new RpcTimeoutException(
                'RPC response timeout: '.$e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        } catch (ErrorException $e) {
            throw new RpcPublishException(
                'Connection lost while waiting for RPC response: '.$e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        } catch (AMQPExceptionInterface $e) {
            throw new RpcPublishException(
                'Connection lost while waiting for RPC response: '.$e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }

        return $this;
    }

    /**
     * @param int $milliseconds
     */
    protected function sleep(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            usleep($milliseconds * 1000);
        }
    }

    /**
     * @param AMQPMessage $rep
     */
    public function onResponse(AMQPMessage $rep): void
    {
        if ($rep->get('correlation_id') == $this->corr_id) {
            $this->response = $rep->body;
        }
    }

    /**
     * @return string
     */
    public function getResponse(): string
    {
        if ($this->response === null || $this->response === '') {
            throw new RpcResponseException('Empty RPC response received');
        }

        return $this->response;
    }
}
