<?php

declare(strict_types=1);

namespace TitusOne\Z\Exception;

/** Falha de rede (DNS, ligação recusada, TLS…). */
final class ConnectionException extends ZTitusException
{
    public function __construct(string $method, string $route, string $reason, ?\Throwable $previous = null)
    {
        parent::__construct("Z·TitusOne {$method} {$route}: falha de ligação ({$reason})", 0, $previous);
    }
}
