<?php

declare(strict_types=1);

/*
 * Testes do SDK PHP, sem dependências: `php tests/run.php` (ou `composer test`).
 * Nunca tocam na API real: usam um transporte falso e, para o cURL, o servidor embutido do PHP em 127.0.0.1.
 */

require __DIR__ . '/bootstrap.php';

use TitusOne\Z\Client;
use TitusOne\Z\Event\DeliveryCallback;
use TitusOne\Z\Event\GenericEvent;
use TitusOne\Z\Event\MessageStatusCallback;
use TitusOne\Z\Event\ReceivedCallback;
use TitusOne\Z\Exception\ApiException;
use TitusOne\Z\Exception\ConnectionException;
use TitusOne\Z\Exception\TimeoutException;
use TitusOne\Z\Exception\WebhookVerificationException;
use TitusOne\Z\Exception\ZTitusException;
use TitusOne\Z\Http\TransportException;
use TitusOne\Z\IntegratorClient;
use TitusOne\Z\Tests\MockTransport;
use TitusOne\Z\Webhook;

error_reporting(E_ALL);
set_error_handler(static function (int $no, string $str, string $file, int $line): bool {
    if (!(error_reporting() & $no)) {
        return false; // erro silenciado com @
    }
    throw new ErrorException($str, 0, $no, $file, $line);
});

// ------------------------------------------------------------------ mini-framework

$tests = [];
$assertions = 0;
function test(string $name, callable $fn): void
{
    global $tests;
    $tests[$name] = $fn;
}
function eq(mixed $expected, mixed $actual, string $msg = ''): void
{
    global $assertions;
    $assertions++;
    if ($expected !== $actual) {
        throw new RuntimeException(($msg !== '' ? "$msg\n" : '') . 'esperado: ' . var_export($expected, true) . "\nobtido:   " . var_export($actual, true));
    }
}
function ok(bool $cond, string $msg = 'condição falsa'): void
{
    global $assertions;
    $assertions++;
    if (!$cond) {
        throw new RuntimeException($msg);
    }
}
/** @template T of Throwable @param class-string<T> $class @return T */
function throws(string $class, callable $fn): Throwable
{
    global $assertions;
    $assertions++;
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $class) {
            return $e;
        }
        throw new RuntimeException("esperava $class, veio " . get_class($e) . ': ' . $e->getMessage());
    }
    throw new RuntimeException("esperava $class, não houve exceção");
}

const PREFIX = '/instances/INST123/token/TOK456';

function client(MockTransport $t, array $extra = []): Client
{
    return new Client('INST123', 'TOK456', 'CT789', $extra + [
        'baseUrl' => 'https://teste.local',
        'transport' => $t,
        'sleep' => static function (float $s): void {
        },
    ]);
}

// ------------------------------------------------------------------ cliente

test('status(): GET com Client-Token e URL certo', function () {
    $t = new MockTransport();
    $t->push(200, ['connected' => true]);
    eq(['connected' => true], client($t)->status());
    $r = $t->requests[0];
    eq('GET', $r['method']);
    eq('https://teste.local' . PREFIX . '/status', $r['url']);
    eq('CT789', $r['headers']['Client-Token']);
    eq('application/json', $r['headers']['Accept']);
    ok(str_starts_with($r['headers']['User-Agent'], 'ztitusone-php/'));
    ok(!isset($r['headers']['Content-Type']), 'GET sem Content-Type');
    eq(null, $r['body']);
    eq(30.0, $r['timeout']);
});

test('sendText(): POST com corpo JSON (UTF-8 sem escapes)', function () {
    $t = new MockTransport();
    $t->push(200, ['zaapId' => 'Z1', 'messageId' => 'M1', 'id' => 'M1']);
    $res = client($t)->sendText('351912345678', 'Olá €', ['delayMessage' => 2]);
    eq('M1', $res['messageId']);
    $r = $t->requests[0];
    eq('POST', $r['method']);
    eq(PREFIX . '/send-text', $t->path(0));
    eq('application/json', $r['headers']['Content-Type']);
    eq('{"phone":"351912345678","message":"Olá €","delayMessage":2}', $r['body']);
});

test('envios de multimédia, localização, link, botões, lista e reação', function () {
    $t = new MockTransport();
    $z = client($t);
    $p = '351900000001';
    $z->sendImage($p, 'https://x/y.png', ['caption' => 'c']);
    $z->sendDocument($p, 'https://x/f.pdf', '.pdf', ['fileName' => 'f.pdf']);
    $z->sendAudio($p, 'https://x/a.ogg');
    $z->sendVideo($p, 'https://x/v.mp4', ['caption' => 'v']);
    $z->sendLocation($p, 'Sede', 'Rua 1', 41.1, -8.6);
    $z->sendLink($p, 'Veja https://z.titusone.pt', 'https://x/i.png', 'https://z.titusone.pt', 'Z', 'API');
    $z->sendButtonList($p, 'Escolha', [['id' => '1', 'label' => 'Sim']], ['image' => 'https://x/b.png']);
    $z->sendOptionList($p, 'Escolha', 'T', 'Abrir', [['id' => 'a', 'title' => 'A']]);
    $z->sendReaction($p, 'MSG1', '👍');

    $got = [];
    foreach ($t->requests as $i => $r) {
        $got[] = [$r['method'], $t->path($i, PREFIX), $t->json($i)];
    }
    eq([
        ['POST', '/send-image', ['phone' => $p, 'image' => 'https://x/y.png', 'caption' => 'c']],
        ['POST', '/send-document/pdf', ['phone' => $p, 'document' => 'https://x/f.pdf', 'fileName' => 'f.pdf']],
        ['POST', '/send-audio', ['phone' => $p, 'audio' => 'https://x/a.ogg']],
        ['POST', '/send-video', ['phone' => $p, 'video' => 'https://x/v.mp4', 'caption' => 'v']],
        ['POST', '/send-location', ['phone' => $p, 'title' => 'Sede', 'address' => 'Rua 1', 'latitude' => '41.1', 'longitude' => '-8.6']],
        ['POST', '/send-link', ['phone' => $p, 'message' => 'Veja https://z.titusone.pt', 'image' => 'https://x/i.png', 'linkUrl' => 'https://z.titusone.pt', 'title' => 'Z', 'linkDescription' => 'API']],
        ['POST', '/send-button-list', ['phone' => $p, 'message' => 'Escolha', 'buttonList' => ['buttons' => [['id' => '1', 'label' => 'Sim']], 'image' => 'https://x/b.png']]],
        ['POST', '/send-option-list', ['phone' => $p, 'message' => 'Escolha', 'optionList' => ['title' => 'T', 'buttonLabel' => 'Abrir', 'options' => [['id' => 'a', 'title' => 'A']]]]],
        ['POST', '/send-reaction', ['phone' => $p, 'messageId' => 'MSG1', 'reaction' => '👍']],
    ], $got);
});

test('deleteMessage(): DELETE com parâmetros na query', function () {
    $t = new MockTransport();
    $t->push(200, ['value' => true]);
    eq(['value' => true], client($t)->deleteMessage('351912345678', 'ABC', true, false));
    eq('DELETE', $t->requests[0]['method']);
    eq(PREFIX . '/messages?messageId=ABC&phone=351912345678&owner=true&deleteForMe=false', $t->path(0));
    eq(null, $t->requests[0]['body']);
});

test('phoneExists(): normaliza a resposta em lista para um objeto', function () {
    $t = new MockTransport();
    $t->push(200, [['exists' => true, 'phone' => '351912345678', 'lid' => '9@lid']]);
    $t->push(200, ['exists' => false]);
    eq(['exists' => true, 'phone' => '351912345678', 'lid' => '9@lid'], client($t)->phoneExists('351912345678'));
    eq(['exists' => false], client($t)->phoneExists('351900000000'));
    eq(PREFIX . '/phone-exists/351912345678', $t->path(0));
});

test('chats/contacts/groups/queue: paginação', function () {
    $t = new MockTransport();
    $z = client($t);
    $z->chats();
    $z->contacts(2, 50);
    $z->groups(pageSize: 5);
    $z->queue();
    eq(['/chats?page=1&pageSize=20', '/contacts?page=2&pageSize=50', '/groups?page=1&pageSize=5', '/queue?page=1&pageSize=20'],
        array_map(fn ($i) => $t->path($i, PREFIX), [0, 1, 2, 3]));
});

test('createGroup() e setWebhooks()', function () {
    $t = new MockTransport();
    $z = client($t);
    $z->createGroup('Equipa', ['351900000001', '351900000002']);
    $z->setWebhooks('https://exemplo.pt/wh', true);
    eq(['groupName' => 'Equipa', 'phones' => ['351900000001', '351900000002'], 'autoInvite' => true], $t->json(0));
    eq('PUT', $t->requests[1]['method']);
    eq(PREFIX . '/update-every-webhooks', $t->path(1));
    eq('{"value":"https://exemplo.pt/wh","notifySentByMe":true}', $t->requests[1]['body']);
});

test('request(): método genérico; corpo vazio vai como {}', function () {
    $t = new MockTransport();
    $t->push(200, ['ok' => 1]);
    eq(['ok' => 1], client($t)->request('POST', '/send-poll', ['phone' => '1', 'message' => '?'], ['x' => 'y z']));
    eq(PREFIX . '/send-poll?x=y%20z', $t->path(0));
    client($t)->request('POST', 'read-message', []);
    eq('{}', $t->requests[1]['body']);
});

test('erro tipado: status, error e code', function () {
    $t = new MockTransport();
    $t->push(501, ['error' => 'Não disponível', 'code' => 'NOT_AVAILABLE']);
    $e = throws(ApiException::class, fn () => client($t)->request('POST', 'send-button-pix', []));
    ok($e instanceof ZTitusException);
    eq(501, $e->status);
    eq(501, $e->getCode());
    eq('Não disponível', $e->error);
    eq('NOT_AVAILABLE', $e->errorCode);
    eq('NOT_AVAILABLE', $e->getErrorCode());
    eq(['error' => 'Não disponível', 'code' => 'NOT_AVAILABLE'], $e->body);
    eq(1, count($t->requests), '501 não se repete');
});

test('401 com corpo de texto não se repete', function () {
    $t = new MockTransport();
    $t->push(401, 'unauthorized');
    $e = throws(ApiException::class, fn () => client($t)->status());
    eq(401, $e->status);
    eq('unauthorized', $e->body);
    eq(null, $e->error);
    eq(1, count($t->requests));
});

test('GET repete em 429 e 5xx, respeita Retry-After e acaba com sucesso', function () {
    $t = new MockTransport();
    $waits = [];
    $z = client($t, ['sleep' => function (float $s) use (&$waits) {
        $waits[] = $s;
    }]);
    $t->push(503, ['error' => 'x']);
    $t->push(429, ['error' => 'lento'], ['retry-after' => '3']);
    $t->push(200, ['connected' => true]);
    eq(['connected' => true], $z->status());
    eq(3, count($t->requests));
    eq(3.0, $waits[1]);
    ok($waits[0] >= 0.5 && $waits[0] <= 0.625, 'espera exponencial base×2^0: ' . $waits[0]);
});

test('GET esgota as tentativas e lança o último erro', function () {
    $t = new MockTransport();
    for ($i = 0; $i < 3; $i++) {
        $t->push(500, ['error' => 'boom']);
    }
    $e = throws(ApiException::class, fn () => client($t)->chats());
    eq(500, $e->status);
    eq(3, count($t->requests));
});

test('POST de envio NUNCA se repete (5xx, 429 e falha de rede)', function () {
    $t = new MockTransport();
    $z = client($t);
    $t->push(503, ['error' => 'x']);
    throws(ApiException::class, fn () => $z->sendText('1', 'a'));
    $t->push(429, ['error' => 'x']);
    throws(ApiException::class, fn () => $z->sendText('1', 'a'));
    $t->pushFailure(new TransportException('ligação recusada'));
    throws(ConnectionException::class, fn () => $z->sendText('1', 'a'));
    eq(3, count($t->requests));
});

test('falha de rede em GET repete; tempo limite vira TimeoutException', function () {
    $t = new MockTransport();
    $z = client($t);
    $t->pushFailure(new TransportException('reset'));
    $t->push(200, ['connected' => true]);
    eq(['connected' => true], $z->status());
    for ($i = 0; $i < 3; $i++) {
        $t->pushFailure(new TransportException('timeout', true));
    }
    $e = throws(TimeoutException::class, fn () => $z->status());
    eq(30.0, $e->timeout);
    eq(5, count($t->requests));
});

test('tempo limite configurável chega ao transporte', function () {
    $t = new MockTransport();
    client($t, ['timeout' => 5])->status();
    client($t)->request('GET', 'status', null, [], ['timeout' => 2.5]);
    eq(5.0, $t->requests[0]['timeout']);
    eq(2.5, $t->requests[1]['timeout']);
});

test('construtores validam as credenciais', function () {
    throws(InvalidArgumentException::class, fn () => new Client('a', '', 'c'));
    throws(InvalidArgumentException::class, fn () => new IntegratorClient(''));
});

test('integrador: Bearer, listar, criar e apagar', function () {
    $t = new MockTransport();
    $i = new IntegratorClient('ztp_abc', ['baseUrl' => 'https://teste.local', 'transport' => $t]);
    $t->push(200, ['total' => 0, 'totalPage' => 0, 'pageSize' => 10, 'page' => 1, 'content' => []]);
    $t->push(200, ['id' => 'NEW', 'token' => 'NT', 'due' => 1]);
    $t->push(200, '');
    $t->push(200, ['total' => 1, 'deleted' => 1, 'rejected' => 0, 'results' => []]);

    eq(0, $i->listInstances(pageSize: 10, middleware: 'web')['total']);
    eq(['id' => 'NEW', 'token' => 'NT', 'due' => 1], $i->createInstance('Loja', ['receivedCallbackUrl' => 'https://x/wh']));
    eq(null, $i->deleteInstance('NEW', 'NT'));
    $i->deleteInstances([['id' => 'A', 'token' => 'B']]);

    foreach ($t->requests as $r) {
        eq('Bearer ztp_abc', $r['headers']['Authorization']);
        ok(!isset($r['headers']['Client-Token']));
    }
    eq('/instances?page=1&pageSize=10&middleware=web', $t->path(0));
    eq('/instances/integrator/on-demand', $t->path(1));
    eq(['name' => 'Loja', 'receivedCallbackUrl' => 'https://x/wh'], $t->json(1));
    eq('DELETE', $t->requests[2]['method']);
    eq('/instances/NEW/token/NT/integrator/on-demand/delete', $t->path(2));
    eq(['instances' => [['id' => 'A', 'token' => 'B']]], $t->json(3));
});

test('credenciais com caracteres especiais vão codificadas no caminho', function () {
    $t = new MockTransport();
    (new Client('a/b', 'c d', 'x', ['baseUrl' => 'https://teste.local', 'transport' => $t]))->status();
    eq('/instances/a%2Fb/token/c%20d/status', $t->path(0));
});

// ------------------------------------------------------------------ webhooks (vetor comum aos 3 SDKs, confirmado com openssl)

const SECRET = 'whsec_teste_ztitus';
const TS = '1767225600';
const BODY = '{"type":"ReceivedCallback","instanceId":"INST123","phone":"351912345678","fromMe":false,"momment":1767225600000,"text":{"message":"Olá, mundo! €"}}';
const SIG = 'sha256=6edc5ab2f54a812334aa36bfbe222409640d0b07b0a0f054f48e0e672436ace1';
const NOW = 1767225600 + 60;
const HEADERS = ['X-ZTitus-Signature' => SIG, 'X-ZTitus-Timestamp' => TS, 'X-ZTitus-Event' => 'ReceivedCallback'];

test('computeSignature() reproduz o vetor de teste', function () {
    eq(SIG, Webhook::computeSignature(BODY, TS, SECRET));
    eq(SIG, Webhook::computeSignature(BODY, (int) TS, SECRET));
});

test('verify(): válido com cabeçalhos normais, minúsculos, em lista e $_SERVER', function () {
    ok(Webhook::verify(BODY, HEADERS, SECRET, now: NOW));
    ok(Webhook::verify(BODY, ['x-ztitus-signature' => SIG, 'x-ztitus-timestamp' => TS], SECRET, now: NOW));
    ok(Webhook::verify(BODY, ['X-ZTitus-Signature' => [SIG], 'X-ZTitus-Timestamp' => [TS]], SECRET, now: NOW));
    ok(Webhook::verify(BODY, ['HTTP_X_ZTITUS_SIGNATURE' => SIG, 'HTTP_X_ZTITUS_TIMESTAMP' => TS], SECRET, now: NOW));
});

test('verify(): recusa corpo alterado, segredo errado e assinatura em falta', function () {
    ok(!Webhook::verify(str_replace('Olá', 'Ola', BODY), HEADERS, SECRET, now: NOW));
    ok(!Webhook::verify(BODY, HEADERS, 'outro', now: NOW));
    ok(!Webhook::verify(BODY, ['X-ZTitus-Timestamp' => TS], SECRET, now: NOW));
    ok(!Webhook::verify(BODY, ['X-ZTitus-Signature' => 'sha256=abc'] + HEADERS, SECRET, now: NOW));
    ok(!Webhook::verify(BODY, ['X-ZTitus-Timestamp' => 'abc'] + HEADERS, SECRET, now: NOW));
    ok(!Webhook::verify(BODY, HEADERS, '', now: NOW));
});

test('verify(): janela de 5 minutos', function () {
    ok(Webhook::verify(BODY, HEADERS, SECRET, now: 1767225600 + 300));
    ok(!Webhook::verify(BODY, HEADERS, SECRET, now: 1767225600 + 301));
    ok(!Webhook::verify(BODY, HEADERS, SECRET, now: 1767225600 - 301));
    ok(Webhook::verify(BODY, HEADERS, SECRET, 2000, 1767225600 + 1000));
});

test('parse(): devolve o evento tipado ou lança exceção', function () {
    $ev = Webhook::parse(BODY, HEADERS, SECRET, now: NOW);
    ok($ev instanceof ReceivedCallback);
    eq('ReceivedCallback', $ev->type);
    eq('Olá, mundo! €', $ev->text);
    eq('351912345678', $ev->phone);
    eq(false, $ev->fromMe);
    eq(1767225600000, $ev->momment);
    eq('text', $ev->contentType());
    throws(WebhookVerificationException::class, fn () => Webhook::parse(BODY, HEADERS, 'errado', now: NOW));
});

test('parse(): outros tipos de evento', function () {
    $mk = function (array $data) {
        $raw = json_encode($data);
        return Webhook::parse($raw, ['X-ZTitus-Timestamp' => TS, 'X-ZTitus-Signature' => Webhook::computeSignature($raw, TS, SECRET)], SECRET, now: NOW);
    };
    $d = $mk(['type' => 'DeliveryCallback', 'phone' => '1', 'messageId' => 'M', 'error' => 'falhou']);
    ok($d instanceof DeliveryCallback && $d->failed() && $d->error === 'falhou');
    $s = $mk(['type' => 'MessageStatusCallback', 'status' => 'READ', 'ids' => ['A', 'B'], 'phone' => '1']);
    ok($s instanceof MessageStatusCallback);
    eq(['A', 'B'], $s->ids);
    eq('READ', $s->status);
    ok($mk(['type' => 'PresenceChatCallback']) instanceof GenericEvent);
});

// ------------------------------------------------------------------ cURL contra um servidor local (php -S 127.0.0.1)

test('CurlTransport: pedido real a um servidor local e tempo limite', function () {
    $sock = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) substr(strrchr(stream_socket_get_name($sock, false), ':'), 1);
    fclose($sock);
    $proc = proc_open(
        [PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/server/router.php'],
        [0 => ['pipe', 'r'], 1 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'], 2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w']],
        $pipes,
    );
    ok(is_resource($proc), 'não arrancou o php -S');
    try {
        $deadline = microtime(true) + 10;
        while (true) {
            $c = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2);
            if ($c) {
                fclose($c);
                break;
            }
            if (microtime(true) > $deadline) {
                throw new RuntimeException('o servidor local não respondeu');
            }
            usleep(100_000);
        }
        $z = new Client('INST123', 'TOK456', 'CT789', ['baseUrl' => "http://127.0.0.1:$port"]);
        $res = $z->sendText('351912345678', 'Olá');
        eq('M', $res['messageId']);
        eq('POST', $res['echo']['method']);
        eq(PREFIX . '/send-text', $res['echo']['uri']);
        eq('CT789', $res['echo']['headers']['client-token']);
        eq('application/json', $res['echo']['headers']['content-type']);
        eq(['phone' => '351912345678', 'message' => 'Olá'], json_decode($res['echo']['body'], true));

        $lento = new Client('INST123', 'TOK456', 'CT789', ['baseUrl' => "http://127.0.0.1:$port", 'timeout' => 0.3, 'maxRetries' => 0]);
        throws(TimeoutException::class, fn () => $lento->request('GET', 'lento'));
    } finally {
        proc_terminate($proc);
        proc_close($proc);
    }
});

// ------------------------------------------------------------------ correr

$failed = 0;
$start = microtime(true);
foreach ($tests as $name => $fn) {
    try {
        $fn();
        echo "ok   - $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL - $name\n     " . str_replace("\n", "\n     ", get_class($e) . ': ' . $e->getMessage()) . "\n";
    }
}
printf("\n%d testes, %d asserções, %d falhas (%.2f s) — PHP %s\n", count($tests), $assertions, $failed, microtime(true) - $start, PHP_VERSION);
exit($failed === 0 ? 0 : 1);
