<?php

declare(strict_types=1);

namespace TitusOne\Z;

use TitusOne\Z\Event\WebhookEvent;
use TitusOne\Z\Exception\WebhookVerificationException;

/**
 * Verificação dos webhooks assinados do Z·TitusOne.
 *
 * Cada entrega com segredo leva `X-ZTitus-Timestamp` e
 * `X-ZTitus-Signature: sha256=<hex HMAC-SHA256 de "<timestamp>.<corpo cru>">`.
 */
final class Webhook
{
    public const SIGNATURE_HEADER = 'X-ZTitus-Signature';
    public const TIMESTAMP_HEADER = 'X-ZTitus-Timestamp';
    public const EVENT_HEADER = 'X-ZTitus-Event';
    public const DELIVERY_HEADER = 'X-ZTitus-Delivery';

    /** Calcula a assinatura `sha256=<hex>` de um corpo, tal como o Z·TitusOne a envia. */
    public static function computeSignature(string $rawBody, string|int $timestamp, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $timestamp . '.' . $rawBody, $secret);
    }

    /**
     * Confirma que um webhook partiu do Z·TitusOne.
     *
     * @param string               $rawBody o corpo **tal como chegou** (`file_get_contents('php://input')`)
     * @param array<string, mixed> $headers `getallheaders()`, os cabeçalhos do seu framework ou o próprio `$_SERVER`
     * @param string               $secret  o segredo definido no painel › Webhooks
     * @param int                  $tolerance janela aceite, em segundos (300 = 5 minutos)
     */
    public static function verify(string $rawBody, array $headers, string $secret, int $tolerance = 300, ?int $now = null): bool
    {
        try {
            self::check($rawBody, $headers, $secret, $tolerance, $now);
            return true;
        } catch (WebhookVerificationException) {
            return false;
        }
    }

    /**
     * Verifica a assinatura e devolve o evento (ReceivedCallback, DeliveryCallback, MessageStatusCallback,
     * ConnectedCallback, DisconnectedCallback ou GenericEvent).
     *
     * @param array<string, mixed> $headers
     *
     * @throws WebhookVerificationException
     */
    public static function parse(string $rawBody, array $headers, string $secret, int $tolerance = 300, ?int $now = null): WebhookEvent
    {
        self::check($rawBody, $headers, $secret, $tolerance, $now);
        try {
            $data = json_decode($rawBody, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw new WebhookVerificationException('O corpo do webhook não é JSON válido', 0, $e);
        }
        if (!is_array($data)) {
            throw new WebhookVerificationException('O corpo do webhook não é um objeto JSON');
        }
        return WebhookEvent::fromArray($data);
    }

    /** @param array<string, mixed> $headers */
    private static function check(string $rawBody, array $headers, string $secret, int $tolerance, ?int $now): void
    {
        if ($secret === '') {
            throw new WebhookVerificationException('Falta o segredo do webhook');
        }
        $signature = trim((string) self::header($headers, self::SIGNATURE_HEADER));
        $timestamp = trim((string) self::header($headers, self::TIMESTAMP_HEADER));
        if ($signature === '') {
            throw new WebhookVerificationException('Falta o cabeçalho X-ZTitus-Signature');
        }
        if ($timestamp === '' || !ctype_digit($timestamp)) {
            throw new WebhookVerificationException('X-ZTitus-Timestamp em falta ou inválido');
        }
        $ts = (int) $timestamp;
        if ($ts > 1_000_000_000_000) { // tolera milissegundos
            $ts = intdiv($ts, 1000);
        }
        if (abs(($now ?? time()) - $ts) > $tolerance) {
            throw new WebhookVerificationException('X-ZTitus-Timestamp fora da janela permitida');
        }
        if (!hash_equals(self::computeSignature($rawBody, $timestamp, $secret), strtolower($signature))) {
            throw new WebhookVerificationException('Assinatura do webhook inválida');
        }
    }

    /** @param array<string, mixed> $headers */
    private static function header(array $headers, string $name): ?string
    {
        $wanted = strtolower($name);
        $server = 'HTTP_' . strtoupper(str_replace('-', '_', $name));
        foreach ($headers as $k => $v) {
            $key = (string) $k;
            if (strtolower($key) === $wanted || $key === $server) {
                if (is_array($v)) {
                    $v = $v[0] ?? null;
                }
                return $v === null ? null : (string) $v;
            }
        }
        return null;
    }
}
