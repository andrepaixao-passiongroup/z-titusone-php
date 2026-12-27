<?php

declare(strict_types=1);

namespace TitusOne\Z\Event;

/** A instância perdeu a ligação ao WhatsApp. */
final class DisconnectedCallback extends WebhookEvent
{
    public readonly bool $disconnected;
    public readonly ?string $error;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->disconnected = (bool) ($data['disconnected'] ?? true);
        $this->error = self::str($data, 'error');
    }
}
