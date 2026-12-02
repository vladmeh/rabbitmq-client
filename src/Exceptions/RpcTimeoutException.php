<?php

namespace Vladmeh\RabbitMQ\Exceptions;

/**
 * Ответ не был получен за channel_rpc_timeout.
 *
 * Повтор безопасен только для идемпотентных запросов.
 */
class RpcTimeoutException extends RpcException
{
}
