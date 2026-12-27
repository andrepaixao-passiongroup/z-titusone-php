<?php

declare(strict_types=1);

namespace TitusOne\Z\Http;

use TitusOne\Z\Exception\ApiException;
use TitusOne\Z\Exception\ConnectionException;
use TitusOne\Z\Exception\TimeoutException;

/**
 * Núcleo HTTP comum ao cliente da instância e ao cliente de integrador:
 * JSON, erros tipados, tempo limite e novas tentativas (só em métodos idempotentes).
 *
 * @internal
 */
final class HttpClient
{
    public const VERSION = '0.1.0';
    public const DEFAULT_BASE_URL = 'https://z.titusone.pt';

    private const IDEMPOTENT = ['GET', 'HEAD', 'PUT', 'DELETE', 'OPTIONS'];
    private const MAX_DELAY = 8.0;

    private string $baseUrl;
    private float $timeout;
    private int $maxRetries;
    private float $retryBaseDelay;
    /** @var array<string, string> */
    private array $headers;
    private TransportInterface $transport;
    /** @var callable(float): void */
    private $sleep;

    /**
     * @param array<string, string> $authHeaders
     * @param array{
     *     baseUrl?: string,
     *     timeout?: float|int,
     *     maxRetries?: int,
     *     retryBaseDelay?: float|int,
     *     headers?: array<string, string>,
     *     transport?: TransportInterface,
     *     sleep?: callable(float): void
     * } $options
     */
    public function __construct(array $authHeaders, array $options = [])
    {
        $this->baseUrl = rtrim($options['baseUrl'] ?? self::DEFAULT_BASE_URL, '/');
        $this->timeout = (float) ($options['timeout'] ?? 30.0);
        $this->maxRetries = max(0, (int) ($options['maxRetries'] ?? 2));
        $this->retryBaseDelay = (float) ($options['retryBaseDelay'] ?? 0.5);
        $this->transport = $options['transport'] ?? new CurlTransport();
        $this->sleep = $options['sleep'] ?? static function (float $seconds): void {
            usleep((int) round($seconds * 1_000_000));
        };
        $this->headers = array_merge(
            ['Accept' => 'application/json', 'User-Agent' => 'ztitusone-php/' . self::VERSION],
            $options['headers'] ?? [],
            $authHeaders,
        );
    }

    /**
     * @param array<string, scalar|null> $query
     * @param array{timeout?: float|int, retry?: bool, headers?: array<string, string>} $opts
     */
    public function request(string $method, string $path, mixed $body = null, array $query = [], array $opts = []): mixed
    {
        $m = strtoupper($method);
        $url = $this->baseUrl . (str_starts_with($path, '/') ? $path : '/' . $path) . self::encodeQuery($query);
        $headers = array_merge($this->headers, $opts['headers'] ?? []);
        $payload = null;
        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
            $payload = ($body === [] ? '{}' : json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        }
        $canRetry = $opts['retry'] ?? in_array($m, self::IDEMPOTENT, true);
        $attempts = $canRetry ? $this->maxRetries + 1 : 1;
        $timeout = (float) ($opts['timeout'] ?? $this->timeout);

        for ($attempt = 0; ; $attempt++) {
            $last = $attempt >= $attempts - 1;
            try {
                $res = $this->transport->send($m, $url, $headers, $payload, $timeout);
            } catch (TransportException $e) {
                if ($last) {
                    throw $e->timedOut
                        ? new TimeoutException($m, $path, $timeout, $e)
                        : new ConnectionException($m, $path, $e->getMessage(), $e);
                }
                ($this->sleep)($this->backoff($attempt));
                continue;
            }

            $parsed = self::parseBody($res->body);
            if ($res->status >= 200 && $res->status < 300) {
                return $parsed;
            }

            $retryable = $res->status === 429 || ($res->status >= 500 && $res->status !== 501);
            if ($retryable && !$last) {
                ($this->sleep)($this->backoff($attempt, $res->headers['retry-after'] ?? null));
                continue;
            }

            $obj = is_array($parsed) ? $parsed : [];
            $error = is_string($obj['error'] ?? null) ? $obj['error'] : (is_string($obj['message'] ?? null) ? $obj['message'] : null);
            $code = is_string($obj['code'] ?? null) ? $obj['code'] : null;
            throw new ApiException($res->status, $error, $code, $parsed, $m, $path, $res->headers);
        }
    }

    private function backoff(int $attempt, ?string $retryAfter = null): float
    {
        if ($retryAfter !== null && $retryAfter !== '') {
            if (is_numeric($retryAfter)) {
                return min(max(0.0, (float) $retryAfter), self::MAX_DELAY);
            }
            $ts = strtotime($retryAfter);
            if ($ts !== false) {
                return min(max(0.0, $ts - time()), self::MAX_DELAY);
            }
        }
        $base = $this->retryBaseDelay * (2 ** $attempt);
        return min($base + (mt_rand() / mt_getrandmax()) * $this->retryBaseDelay * 0.25, self::MAX_DELAY);
    }

    /** @param array<string, scalar|null> $query */
    private static function encodeQuery(array $query): string
    {
        $out = [];
        foreach ($query as $k => $v) {
            if ($v === null) {
                continue;
            }
            $out[$k] = is_bool($v) ? ($v ? 'true' : 'false') : (string) $v;
        }
        return $out === [] ? '' : '?' . http_build_query($out, '', '&', PHP_QUERY_RFC3986);
    }

    private static function parseBody(string $text): mixed
    {
        if ($text === '') {
            return null;
        }
        try {
            return json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $text;
        }
    }
}
