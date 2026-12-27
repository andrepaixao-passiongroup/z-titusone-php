<?php

declare(strict_types=1);

namespace TitusOne\Z\Http;

/** Transporte por omissão, com a extensão cURL (sem dependências). */
final class CurlTransport implements TransportInterface
{
    public function send(string $method, string $url, array $headers, ?string $body, float $timeout): Response
    {
        $ch = curl_init();
        if ($ch === false) {
            throw new TransportException('não foi possível iniciar o cURL');
        }

        $lines = [];
        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }
        // Sem «Expect: 100-continue» em corpos grandes.
        $lines[] = 'Expect:';

        $responseHeaders = [];
        $timeoutMs = max(1, (int) round($timeout * 1000));

        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $lines,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_TIMEOUT_MS => $timeoutMs,
            CURLOPT_CONNECTTIMEOUT_MS => $timeoutMs,
            CURLOPT_NOSIGNAL => true,
            CURLOPT_ENCODING => '',
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$responseHeaders): int {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }

        $result = curl_exec($ch);
        if ($result === false) {
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            unset($ch); // PHP 8+: o handle liberta-se sozinho (curl_close está obsoleto no 8.5)
            throw new TransportException($error !== '' ? $error : "cURL erro {$errno}", $errno === CURLE_OPERATION_TIMEDOUT);
        }
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        unset($ch); // PHP 8+: o handle liberta-se sozinho (curl_close está obsoleto no 8.5)

        return new Response($status, (string) $result, $responseHeaders);
    }
}
