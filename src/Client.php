<?php

declare(strict_types=1);

namespace TitusOne\Z;

use TitusOne\Z\Http\HttpClient;

/**
 * Cliente de uma instância do Z·TitusOne.
 *
 * ```php
 * $zt = new \TitusOne\Z\Client($instanceId, $token, $clientToken);
 * $zt->sendText('351912345678', 'Olá!');
 * ```
 *
 * Os envios devolvem `['zaapId' => …, 'messageId' => …, 'id' => …]`.
 * As opções de cada envio usam os nomes da API (ex.: `['delayMessage' => 3]`).
 */
final class Client
{
    public const VERSION = HttpClient::VERSION;

    private HttpClient $http;
    private string $prefix;

    /**
     * @param string $instanceId  ID da instância (painel › Dados da instância)
     * @param string $token       token da instância
     * @param string $clientToken Client-Token da instância
     * @param array{
     *     baseUrl?: string,
     *     timeout?: float|int,
     *     maxRetries?: int,
     *     retryBaseDelay?: float|int,
     *     headers?: array<string, string>,
     *     transport?: Http\TransportInterface,
     *     sleep?: callable(float): void
     * } $options timeout em segundos (30); maxRetries (2) só em GET, PUT e DELETE — um POST de envio nunca se repete
     */
    public function __construct(
        public readonly string $instanceId,
        string $token,
        string $clientToken,
        array $options = [],
    ) {
        if ($instanceId === '' || $token === '' || $clientToken === '') {
            throw new \InvalidArgumentException('Client: instanceId, token e clientToken são obrigatórios');
        }
        $this->http = new HttpClient(['Client-Token' => $clientToken], $options);
        $this->prefix = '/instances/' . rawurlencode($instanceId) . '/token/' . rawurlencode($token);
    }

    /**
     * Chama qualquer rota da instância (as 216 da referência em https://z.titusone.pt/docs).
     * `$route` é o que vem depois de `/instances/{id}/token/{token}/`, ex.: 'send-poll'.
     *
     * @param array<string, scalar|null> $query
     * @param array{timeout?: float|int, retry?: bool, headers?: array<string, string>} $opts
     */
    public function request(string $method, string $route, ?array $body = null, array $query = [], array $opts = []): mixed
    {
        return $this->http->request($method, $this->prefix . '/' . ltrim($route, '/'), $body, $query, $opts);
    }

    /** @param array<string, mixed> $body */
    private function send(string $route, array $body): array
    {
        return (array) $this->request('POST', $route, array_filter($body, static fn ($v) => $v !== null));
    }

    // ------------------------------------------------------------------ instância

    /** Estado da ligação ao WhatsApp. */
    public function status(): array
    {
        return (array) $this->request('GET', 'status');
    }

    // ------------------------------------------------------------------ mensagens

    /** @param array<string, mixed> $options delayMessage, delayTyping, editMessageId */
    public function sendText(string $phone, string $message, array $options = []): array
    {
        return $this->send('send-text', ['phone' => $phone, 'message' => $message] + $options);
    }

    /**
     * @param string $image URL ou Base64 (data:image/png;base64,…)
     * @param array<string, mixed> $options caption, messageId, delayMessage, viewOnce
     */
    public function sendImage(string $phone, string $image, array $options = []): array
    {
        return $this->send('send-image', ['phone' => $phone, 'image' => $image] + $options);
    }

    /**
     * @param string $document  URL ou Base64
     * @param string $extension extensão do ficheiro (ex.: 'pdf'), que vai no caminho
     * @param array<string, mixed> $options fileName, caption, messageId, delayMessage
     */
    public function sendDocument(string $phone, string $document, string $extension, array $options = []): array
    {
        $ext = ltrim($extension, '.');
        if ($ext === '') {
            throw new \InvalidArgumentException("sendDocument: a extensão é obrigatória (ex.: 'pdf')");
        }
        return $this->send('send-document/' . rawurlencode($ext), ['phone' => $phone, 'document' => $document] + $options);
    }

    /** @param array<string, mixed> $options delayMessage, delayTyping, viewOnce, waveform, async */
    public function sendAudio(string $phone, string $audio, array $options = []): array
    {
        return $this->send('send-audio', ['phone' => $phone, 'audio' => $audio] + $options);
    }

    /** @param array<string, mixed> $options caption, messageId, delayMessage, viewOnce, async */
    public function sendVideo(string $phone, string $video, array $options = []): array
    {
        return $this->send('send-video', ['phone' => $phone, 'video' => $video] + $options);
    }

    /** @param array<string, mixed> $options messageId, delayMessage */
    public function sendLocation(
        string $phone,
        string $title,
        string $address,
        float|string $latitude,
        float|string $longitude,
        array $options = [],
    ): array {
        return $this->send('send-location', [
            'phone' => $phone,
            'title' => $title,
            'address' => $address,
            'latitude' => (string) $latitude,
            'longitude' => (string) $longitude,
        ] + $options);
    }

    /**
     * Link com pré-visualização. `$message` tem de terminar com o mesmo endereço de `$linkUrl`.
     *
     * @param array<string, mixed> $options linkType (SMALL|MEDIUM|LARGE), messageId, delayMessage, delayTyping
     */
    public function sendLink(
        string $phone,
        string $message,
        string $image,
        string $linkUrl,
        string $title,
        string $linkDescription,
        array $options = [],
    ): array {
        return $this->send('send-link', [
            'phone' => $phone,
            'message' => $message,
            'image' => $image,
            'linkUrl' => $linkUrl,
            'title' => $title,
            'linkDescription' => $linkDescription,
        ] + $options);
    }

    /**
     * Botões de resposta rápida.
     *
     * @param list<array{label: string, id?: string}> $buttons
     * @param array<string, mixed> $options image (URL a mostrar por cima dos botões), delayMessage
     */
    public function sendButtonList(string $phone, string $message, array $buttons, array $options = []): array
    {
        $buttonList = ['buttons' => array_values($buttons)];
        if (isset($options['image'])) {
            $buttonList['image'] = $options['image'];
            unset($options['image']);
        }
        return $this->send('send-button-list', ['phone' => $phone, 'message' => $message, 'buttonList' => $buttonList] + $options);
    }

    /**
     * @param list<array{title: string, description?: string, id?: string}> $choices
     * @param array<string, mixed> $options delayMessage
     */
    public function sendOptionList(
        string $phone,
        string $message,
        string $title,
        string $buttonLabel,
        array $choices,
        array $options = [],
    ): array {
        return $this->send('send-option-list', [
            'phone' => $phone,
            'message' => $message,
            'optionList' => ['title' => $title, 'buttonLabel' => $buttonLabel, 'options' => array_values($choices)],
        ] + $options);
    }

    /** @param array<string, mixed> $options delayMessage */
    public function sendReaction(string $phone, string $messageId, string $reaction, array $options = []): array
    {
        return $this->send('send-reaction', ['phone' => $phone, 'messageId' => $messageId, 'reaction' => $reaction] + $options);
    }

    /**
     * Apaga uma mensagem. `$owner`: true se foi enviada por esta instância, false se foi recebida.
     * Com `$deleteForMe = true` apaga só do seu lado.
     */
    public function deleteMessage(string $phone, string $messageId, bool $owner, ?bool $deleteForMe = null): array
    {
        return (array) $this->request('DELETE', 'messages', null, [
            'messageId' => $messageId,
            'phone' => $phone,
            'owner' => $owner,
            'deleteForMe' => $deleteForMe,
        ]);
    }

    // ------------------------------------------------------------------ contactos e conversas

    /** Indica se o número tem WhatsApp: `['exists' => bool, 'phone' => …, 'lid' => …]`. */
    public function phoneExists(string $phone): array
    {
        $res = $this->request('GET', 'phone-exists/' . rawurlencode($phone));
        if (is_array($res) && array_is_list($res)) {
            return $res[0] ?? ['exists' => false, 'phone' => $phone];
        }
        return (array) $res;
    }

    public function chats(int $page = 1, int $pageSize = 20): array
    {
        return (array) $this->request('GET', 'chats', null, ['page' => $page, 'pageSize' => $pageSize]);
    }

    public function contacts(int $page = 1, int $pageSize = 20): array
    {
        return (array) $this->request('GET', 'contacts', null, ['page' => $page, 'pageSize' => $pageSize]);
    }

    // ------------------------------------------------------------------ grupos

    public function groups(int $page = 1, int $pageSize = 20): array
    {
        return (array) $this->request('GET', 'groups', null, ['page' => $page, 'pageSize' => $pageSize]);
    }

    /**
     * Cria um grupo. Com `$autoInvite` (true), quem não puder ser adicionado recebe um convite privado.
     *
     * @param list<string> $phones
     */
    public function createGroup(string $groupName, array $phones, bool $autoInvite = true): array
    {
        return (array) $this->request('POST', 'create-group', [
            'groupName' => $groupName,
            'phones' => array_values($phones),
            'autoInvite' => $autoInvite,
        ]);
    }

    // ------------------------------------------------------------------ webhooks e fila

    /**
     * Aponta todos os webhooks da instância para o mesmo URL (PUT /update-every-webhooks).
     * Com `$notifySentByMe = true`, recebe também as mensagens enviadas pelo próprio número.
     */
    public function setWebhooks(string $url, ?bool $notifySentByMe = null): array
    {
        $body = ['value' => $url];
        if ($notifySentByMe !== null) {
            $body['notifySentByMe'] = $notifySentByMe;
        }
        return (array) $this->request('PUT', 'update-every-webhooks', $body);
    }

    /** Mensagens à espera na fila da instância. */
    public function queue(int $page = 1, int $pageSize = 20): array
    {
        return (array) $this->request('GET', 'queue', null, ['page' => $page, 'pageSize' => $pageSize]);
    }
}
