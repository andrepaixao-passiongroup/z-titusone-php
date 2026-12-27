<?php

declare(strict_types=1);

namespace TitusOne\Z\Http;

/** Falha do transporte (rede ou tempo limite), antes de haver resposta HTTP. */
final class TransportException extends \RuntimeException
{
    public function __construct(string $message, public readonly bool $timedOut = false)
    {
        parent::__construct($message);
    }
}
