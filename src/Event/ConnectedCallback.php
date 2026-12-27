<?php

declare(strict_types=1);

namespace TitusOne\Z\Event;

/** A instância ligou-se ao WhatsApp. */
final class ConnectedCallback extends WebhookEvent
{
    public readonly bool $connected;
    public readonly ?string $phone;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->connected = (bool) ($data['connected'] ?? true);
        $this->phone = self::str($data, 'phone');
    }
}
