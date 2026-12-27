<?php

declare(strict_types=1);

namespace TitusOne\Z\Event;

/** Mensagem recebida (ou enviada pelo próprio número, com notifySentByMe). */
final class ReceivedCallback extends WebhookEvent
{
    public readonly ?string $phone;
    public readonly ?string $messageId;
    public readonly bool $fromMe;
    public readonly bool $isGroup;
    public readonly ?string $senderName;
    public readonly ?string $chatName;
    public readonly ?string $participantPhone;
    /** Texto da mensagem (`text.message`), quando é uma mensagem de texto. */
    public readonly ?string $text;

    public function __construct(array $data)
    {
        parent::__construct($data);
        $this->phone = self::str($data, 'phone');
        $this->messageId = self::str($data, 'messageId');
        $this->fromMe = (bool) ($data['fromMe'] ?? false);
        $this->isGroup = (bool) ($data['isGroup'] ?? false);
        $this->senderName = self::str($data, 'senderName');
        $this->chatName = self::str($data, 'chatName');
        $this->participantPhone = self::str($data, 'participantPhone');
        $this->text = isset($data['text']['message']) ? (string) $data['text']['message'] : null;
    }

    /**
     * O tipo de conteúdo: text, image, audio, video, document, sticker, location, contact, reaction,
     * buttonsResponseMessage, listResponseMessage… (o primeiro objeto de conteúdo presente), ou null.
     */
    public function contentType(): ?string
    {
        foreach (['text', 'image', 'audio', 'video', 'document', 'sticker', 'location', 'contact', 'reaction',
            'buttonsResponseMessage', 'listResponseMessage', 'carouselMessage', 'poll', 'pollVote', 'notification'] as $k) {
            if (isset($this->data[$k])) {
                return $k;
            }
        }
        return null;
    }
}
