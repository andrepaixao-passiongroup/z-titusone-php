<?php

// Router do servidor embutido do PHP (php -S 127.0.0.1:PORTA router.php), usado só nos testes.
// Devolve em JSON o pedido que recebeu, para o teste confirmar URL, cabeçalhos e corpo.

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (str_ends_with($path, '/lento')) {
    usleep(1_500_000);
}

$headers = [];
foreach ($_SERVER as $k => $v) {
    if (str_starts_with($k, 'HTTP_')) {
        $headers[strtolower(str_replace('_', '-', substr($k, 5)))] = $v;
    }
}
if (isset($_SERVER['CONTENT_TYPE'])) {
    $headers['content-type'] = $_SERVER['CONTENT_TYPE'];
}

header('Content-Type: application/json');
echo json_encode([
    'zaapId' => 'Z',
    'messageId' => 'M',
    'id' => 'M',
    'echo' => [
        'method' => $_SERVER['REQUEST_METHOD'],
        'uri' => $_SERVER['REQUEST_URI'],
        'headers' => $headers,
        'body' => file_get_contents('php://input'),
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
