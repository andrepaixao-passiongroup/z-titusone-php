<?php

declare(strict_types=1);

namespace TitusOne\Z\Http;

/** Resposta HTTP crua devolvida por um transporte. */
final class Response
{
    /**
     * @param array<string, string> $headers nomes em minúsculas
     */
    public function __construct(
        public readonly int $status,
        public readonly string $body,
        public readonly array $headers = [],
    ) {
    }
}
