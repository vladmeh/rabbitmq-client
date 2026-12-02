<?php

namespace Vladmeh\RabbitMQ\Exceptions;

/**
 * Отказ при публикации или обрыв соединения до получения ответа.
 *
 * Повтор безопасен только для идемпотентных запросов.
 */
class RpcPublishException extends RpcException
{
}
