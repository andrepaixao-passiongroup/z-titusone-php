# titusone/z — SDK oficial do Z·TitusOne para PHP

Cliente da **API de WhatsApp do Z·TitusOne** (<https://z.titusone.pt>), compatível com a Z-API.
PHP 8.1 ou superior, PSR-4, com cURL e **sem dependências**.

- Métodos prontos para o essencial (texto, imagem, documento, áudio, vídeo, localização, link, botões, listas, reações, grupos, webhooks, fila).
- `request()` para **todas** as outras rotas da referência (216 operações).
- Verificação dos webhooks assinados, com `hash_equals` (tempo constante) e janela de 5 minutos.
- Exceções tipadas, tempo limite configurável e novas tentativas automáticas em 429/5xx (nunca num envio).

Documentação completa da API: <https://z.titusone.pt/docs>

## Instalação

```bash
composer require titusone/z
```

> O pacote ainda não está publicado no Packagist. Até lá, instale a partir da pasta ou do repositório,
> acrescentando ao `composer.json` do seu projeto:
>
> ```json
> {
>     "repositories": [
>         { "type": "path", "url": "../sdk/php" }
>     ],
>     "require": { "titusone/z": "*@dev" }
> }
> ```
>
> ou, a partir do git: `{ "type": "vcs", "url": "https://github.com/andrepaixao-passiongroup/z-titusone-php" }` e `composer require titusone/z:dev-main`.
>
> Sem Composer: `require 'caminho/para/php/tests/bootstrap.php';` carrega as classes com um autoloader PSR-4 mínimo.

## Em 5 linhas

```php
<?php
require 'vendor/autoload.php';

$zt = new \TitusOne\Z\Client('SEU_ID', 'SEU_TOKEN', 'SEU_CLIENT_TOKEN');
$res = $zt->sendText('351912345678', 'Olá! Isto foi enviado pelo Z·TitusOne.');
echo 'Na fila: ' . $res['messageId'];
```

> Guarde o token e o Client-Token só no servidor (variáveis de ambiente). Quem os tiver controla o número.

## Configuração

```php
$zt = new \TitusOne\Z\Client(getenv('ZT_ID'), getenv('ZT_TOKEN'), getenv('ZT_CLIENT_TOKEN'), [
    'timeout'        => 15,    // segundos, por tentativa (por omissão 30)
    'maxRetries'     => 2,     // novas tentativas em 429/5xx/falha de rede, só em GET/PUT/DELETE
    'retryBaseDelay' => 0.5,   // espera base, duplica a cada tentativa (respeita o Retry-After)
    // 'baseUrl' => 'https://z.titusone.pt', 'headers' => [...], 'transport' => new MeuTransporte()
]);
```

Os **envios (POST) nunca se repetem automaticamente**, para não haver mensagens em duplicado.

## Métodos

Todos devolvem arrays (o JSON da resposta). As opções usam os nomes da API.

| Método | Rota |
|---|---|
| `status()` | `GET /status` |
| `sendText($phone, $message, ['delayMessage' => 2, 'delayTyping' => 1])` | `POST /send-text` |
| `sendImage($phone, $image, ['caption' => '…', 'viewOnce' => true])` | `POST /send-image` |
| `sendDocument($phone, $document, 'pdf', ['fileName' => 'fatura.pdf'])` | `POST /send-document/{extension}` |
| `sendAudio($phone, $audio, ['waveform' => true])` | `POST /send-audio` |
| `sendVideo($phone, $video, ['caption' => '…'])` | `POST /send-video` |
| `sendLocation($phone, $title, $address, $latitude, $longitude)` | `POST /send-location` |
| `sendLink($phone, $message, $image, $linkUrl, $title, $linkDescription, ['linkType' => 'LARGE'])` | `POST /send-link` |
| `sendButtonList($phone, $message, [['id' => '1', 'label' => 'Sim']], ['image' => '…'])` | `POST /send-button-list` |
| `sendOptionList($phone, $message, $title, $buttonLabel, [['id' => 'a', 'title' => 'A']])` | `POST /send-option-list` |
| `sendReaction($phone, $messageId, '👍')` | `POST /send-reaction` |
| `deleteMessage($phone, $messageId, $owner, $deleteForMe)` | `DELETE /messages` |
| `phoneExists($phone)` → `['exists' => …, 'phone' => …, 'lid' => …]` | `GET /phone-exists/{phone}` |
| `chats($page, $pageSize)`, `contacts(...)`, `groups(...)` | `GET /chats`, `/contacts`, `/groups` |
| `createGroup($groupName, $phones, $autoInvite = true)` | `POST /create-group` |
| `setWebhooks($url, $notifySentByMe)` | `PUT /update-every-webhooks` |
| `queue($page, $pageSize)` | `GET /queue` |

Imagens, documentos, áudios e vídeos aceitam um URL ou Base64. Os números escrevem-se só com dígitos e o indicativo (`351912345678`); os grupos terminam em `-group`.

### Qualquer outra rota

```php
$zt->request('POST', 'send-poll', ['phone' => '351912345678', 'message' => 'Almoço?', 'poll' => [['name' => 'Sim'], ['name' => 'Não']]]);
$chat = $zt->request('GET', 'chats/351912345678');
```

## Erros

```php
use TitusOne\Z\Exception\ApiException;
use TitusOne\Z\Exception\TimeoutException;
use TitusOne\Z\Exception\ConnectionException;

try {
    $zt->sendText('351912345678', 'Olá');
} catch (ApiException $e) {
    echo $e->status, ' ', $e->error, ' ', $e->errorCode;   // ex.: 501 "…" NOT_AVAILABLE
} catch (TimeoutException $e) {
    // sem resposta dentro do tempo limite
} catch (ConnectionException $e) {
    // falha de rede
}
```

Todas herdam de `ZTitusException`. O campo `code` da resposta está em `$e->errorCode` (o `getCode()` do PHP devolve o código HTTP); `$e->body` traz o corpo completo.

## Webhooks

```php
$zt->setWebhooks('https://o-seu-sistema.pt/webhooks/whatsapp');
```

Se definir um **segredo** no painel › Webhooks, cada entrega leva `X-ZTitus-Timestamp` e `X-ZTitus-Signature`. Confirme-a com o corpo **cru**:

```php
<?php
use TitusOne\Z\Webhook;
use TitusOne\Z\Event\ReceivedCallback;
use TitusOne\Z\Exception\WebhookVerificationException;

$corpo = file_get_contents('php://input');
try {
    $ev = Webhook::parse($corpo, $_SERVER, getenv('ZT_WEBHOOK_SECRET'));   // ou getallheaders()
} catch (WebhookVerificationException $e) {
    http_response_code(401);
    exit;
}
http_response_code(200);   // responda depressa (menos de 10 s)

if ($ev instanceof ReceivedCallback && !$ev->fromMe && $ev->text !== null) {
    error_log("WhatsApp de {$ev->phone}: {$ev->text}");
}
```

- `Webhook::verify($rawBody, $headers, $secret)` devolve `true`/`false`.
- `Webhook::parse(...)` verifica e devolve `ReceivedCallback`, `DeliveryCallback`, `MessageStatusCallback`, `ConnectedCallback`, `DisconnectedCallback` ou `GenericEvent` (o JSON completo fica em `$ev->data`), ou lança `WebhookVerificationException`.
- Aceita `$_SERVER`, `getallheaders()` ou os cabeçalhos do Laravel/Symfony (`$request->headers->all()`). Janela de 5 minutos.

## Integradores (criar instâncias por API)

```php
$integ = new \TitusOne\Z\IntegratorClient(getenv('ZT_INTEGRATOR_TOKEN'));   // ztp_…
$nova  = $integ->createInstance('Loja do Porto', ['receivedCallbackUrl' => 'https://…/wh']);
$lista = $integ->listInstances(page: 1, pageSize: 20);
$integ->deleteInstance($nova['id'], $nova['token']);
```

## Vem da Z-API?

O Z·TitusOne usa os mesmos caminhos, corpos, respostas e webhooks. Troque as credenciais e o endereço base; o resto continua igual. Guia na documentação, secção «Migrar da Z-API»: <https://z.titusone.pt/docs>.

## Desenvolvimento

```bash
composer test     # ou: php tests/run.php — transporte falso + servidor embutido do PHP em 127.0.0.1
```

## Licença

MIT © TitusOne
