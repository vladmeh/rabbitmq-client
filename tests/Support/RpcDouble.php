<?php

namespace Vladmeh\RabbitMQ\Tests\Support;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Exception\AMQPIOException;
use Vladmeh\RabbitMQ\Services\Rpc;

class RpcDouble extends Rpc
{
    /**
     * @var AMQPChannel
     */
    private $channel;

    /**
     * @var AMQPStreamConnection
     */
    private $connection;

    /**
     * @var array
     */
    private $connect_options;

    /**
     * @var int
     */
    public $connection_attempts = 0;

    /**
     * Сколько первых попыток соединения должны упасть.
     *
     * @var int
     */
    public $connection_failures = 0;

    /**
     * @var int[]
     */
    public $sleeps = [];

    public function __construct(AMQPChannel $channel, AMQPStreamConnection $connection, array $connect_options = [])
    {
        // Намеренно не вызываем родительский конструктор: он открывает соединение.
        $this->setProperties((array) config(self::CONFIG_KEY, []));
        $this->channel = $channel;
        $this->connection = $connection;
        $this->connect_options = array_replace_recursive(
            ['channel_rpc_timeout' => 5.0],
            $connect_options
        );
    }

    public function connection()
    {
        $this->connection_attempts++;

        if ($this->connection_failures > 0) {
            $this->connection_failures--;

            throw new AMQPIOException('Connection refused');
        }
    }

    public function getChannel(): AMQPChannel
    {
        return $this->channel;
    }

    public function getConnection(): AMQPStreamConnection
    {
        return $this->connection;
    }

    public function getConnectOptions(): array
    {
        return $this->connect_options;
    }

    protected function sleep(int $milliseconds): void
    {
        $this->sleeps[] = $milliseconds;
    }
}
