<?php

declare(strict_types=1);

namespace TitusOne\Z\Http;

/**
 * Envia um pedido HTTP. A implementação por omissão é CurlTransport;
 * pode trocar-se (testes, proxies, PSR-18) passando `transport` nas opções do cliente.
 */
interface TransportInterface
{
    /**
     * @param array<string, string> $headers
     *
     * @throws TransportException em falhas de rede ou tempo limite
     */
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response;
}
