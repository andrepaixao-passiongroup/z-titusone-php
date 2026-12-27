<?php

declare(strict_types=1);

namespace TitusOne\Z\Event;

/**
 * Base dos eventos de webhook. Os campos mais usados vêm em propriedades tipadas;
 * o JSON completo fica em `$data` (e em `get('campo')`).
 */
abstract class WebhookEvent
{
    public readonly string $type;
    public readonly ?string $instanceId;
    /** Instante do evento (o nome leva dois «m», por compatibilidade com a Z-API). */
    public readonly ?int $momment;

    /** @param array<string, mixed> $data */
    public function __construct(public readonly array $data)
    {
        $this->type = (string) ($data['type'] ?? '');
        $this->instanceId = isset($data['instanceId']) ? (string) $data['instanceId'] : null;
        $this->momment = isset($data['momment']) && is_numeric($data['momment']) ? (int) $data['momment'] : null;
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return match ($data['type'] ?? null) {
            'ReceivedCallback' => new ReceivedCallback($data),
            'DeliveryCallback' => new DeliveryCallback($data),
            'MessageStatusCallback' => new MessageStatusCallback($data),
            'ConnectedCallback' => new ConnectedCallback($data),
            'DisconnectedCallback' => new DisconnectedCallback($data),
            default => new GenericEvent($data),
        };
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    protected static function str(array $data, string $key): ?string
    {
        return isset($data[$key]) && is_scalar($data[$key]) ? (string) $data[$key] : null;
    }
}
