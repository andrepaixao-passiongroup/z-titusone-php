<?php

declare(strict_types=1);

namespace TitusOne\Z\Event;

/** Mudança de estado de mensagens: SENT, RECEIVED, READ, READ_BY_ME ou PLAYED. */
final class MessageStatusCallback extends WebhookEvent
{
    public readonly ?string $status;
    /** @var list<string> */
    public readonly array $ids;
    public readonly ?string $phone;
    public readonly bool $isGroup;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->status = self::str($data, 'status');
        $this->ids = array_values(array_map('strval', (array) ($data['ids'] ?? [])));
        $this->phone = self::str($data, 'phone');
        $this->isGroup = (bool) ($data['isGroup'] ?? false);
    }
}
