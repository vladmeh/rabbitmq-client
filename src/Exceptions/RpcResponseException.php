<?php

namespace Vladmeh\RabbitMQ\Exceptions;

/**
 * Ответ получен, но пустой.
 *
 * Повтор безопасен только для идемпотентных запросов.
 */
class RpcResponseException extends RpcException
{
}
