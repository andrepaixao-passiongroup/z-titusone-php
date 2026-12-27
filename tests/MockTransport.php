<?php

declare(strict_types=1);

namespace TitusOne\Z\Tests;

use TitusOne\Z\Http\Response;
use TitusOne\Z\Http\TransportException;
use TitusOne\Z\Http\TransportInterface;

/** Transporte falso: grava os pedidos e devolve as respostas da fila (ou 200 {}). */
final class MockTransport implements TransportInterface
{
    /** @var list<array{method: string, url: string, headers: array<string, string>, body: ?string, timeout: float}> */
    public array $requests = [];
    /** @var list<Response|TransportException> */
    public array $queue = [];

    public function push(int $status, mixed $body = [], array $headers = []): void
    {
        $this->queue[] = new Response($status, is_string($body) ? $body : json_encode($body, JSON_UNESCAPED_UNICODE), $headers);
    }

    public function pushFailure(TransportException $e): void
    {
        $this->queue[] = $e;
    }

    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $this->requests[] = compact('method', 'url', 'headers', 'body', 'timeout');
        $next = array_shift($this->queue) ?? new Response(200, '{}');
        if ($next instanceof TransportException) {
            throw $next;
        }
        return $next;
    }

    public function json(int $i): mixed
    {
        $b = $this->requests[$i]['body'];
        return $b === null ? null : json_decode($b, true);
    }

    public function path(int $i, string $strip = ''): string
    {
        $u = parse_url($this->requests[$i]['url']);
        $p = ($u['path'] ?? '') . (isset($u['query']) ? '?' . $u['query'] : '');
        return $strip !== '' ? str_replace($strip, '', $p) : $p;
    }
}
