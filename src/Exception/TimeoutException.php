<?php

declare(strict_types=1);

namespace TitusOne\Z\Exception;

/** O pedido excedeu o tempo limite configurado. */
final class TimeoutException extends ZTitusException
{
    public function __construct(string $method, string $route, public readonly float $timeout, ?\Throwable $previous = null)
    {
        parent::__construct("Z·TitusOne {$method} {$route}: sem resposta em {$timeout} s", 0, $previous);
    }
}
