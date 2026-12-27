<?php

declare(strict_types=1);

namespace TitusOne\Z\Exception;

/** A API respondeu com um código HTTP fora de 2xx. */
final class ApiException extends ZTitusException
{
    /**
     * @param int                   $status  código HTTP (400, 401, 402, 403, 404, 405, 415, 429, 5xx, 501…)
     * @param string|null           $error   texto do campo `error` da resposta
     * @param string|null           $errorCode código estável do campo `code` (ex.: nas rotas 501 «Não disponível»)
     * @param mixed                 $body    corpo da resposta (array se for JSON, senão o texto)
     * @param array<string, string> $headers cabeçalhos da resposta (nomes em minúsculas)
     */
    public function __construct(
        public readonly int $status,
        public readonly ?string $error,
        public readonly ?string $errorCode,
        public readonly mixed $body,
        public readonly string $method,
        public readonly string $route,
        public readonly array $headers = [],
    ) {
        $detail = $error ?? (is_string($body) && $body !== '' ? substr($body, 0, 200) : '');
        $msg = "Z·TitusOne {$method} {$route} → HTTP {$status}";
        if ($errorCode !== null) {
            $msg .= " [{$errorCode}]";
        }
        if ($detail !== '') {
            $msg .= ": {$detail}";
        }
        parent::__construct($msg, $status);
    }

    /** O campo `code` da resposta (o `getCode()` do PHP devolve o código HTTP). */
    public function getErrorCode(): ?string
    {
        return $this->errorCode;
    }
}
