<?php

declare(strict_types=1);

namespace TitusOne\Z\Event;

/** Aviso de envio: a mensagem saiu (ou falhou, com o motivo em `$error`). */
final class DeliveryCallback extends WebhookEvent
{
    public readonly ?string $phone;
    public readonly ?string $messageId;
    public readonly ?string $zaapId;
    /** Só existe quando o envio falhou. */
    public readonly ?string $error;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->phone = self::str($data, 'phone');
        $this->messageId = self::str($data, 'messageId');
        $this->zaapId = self::str($data, 'zaapId');
        $this->error = self::str($data, 'error');
    }

    public function failed(): bool
    {
        return $this->error !== null && $this->error !== '';
    }
}
