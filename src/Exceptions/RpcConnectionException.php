<?php

namespace Vladmeh\RabbitMQ\Exceptions;

/**
 * Отказ до публикации запроса: connect, channel, queue_declare, basic_consume.
 *
 * Повтор безопасен: запрос ещё не был отправлен.
 */
class RpcConnectionException extends RpcException
{
}
