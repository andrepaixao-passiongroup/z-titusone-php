<?php

declare(strict_types=1);

namespace TitusOne\Z;

use TitusOne\Z\Http\HttpClient;

/**
 * Cliente de parceiro/integrador: cria, lista e apaga instâncias por API
 * (cabeçalho `Authorization: Bearer ztp_…`, gerado no painel › Dados da conta).
 */
final class IntegratorClient
{
    private HttpClient $http;

    /**
     * @param array<string, mixed> $options as mesmas do Client (baseUrl, timeout, maxRetries, transport…)
     */
    public function __construct(string $integratorToken, array $options = [])
    {
        if ($integratorToken === '') {
            throw new \InvalidArgumentException('IntegratorClient: o token de integrador é obrigatório');
        }
        $this->http = new HttpClient(['Authorization' => 'Bearer ' . $integratorToken], $options);
    }

    /**
     * Chama qualquer rota com o token de integrador. `$path` é absoluto, ex.: '/instances'.
     *
     * @param array<string, scalar|null> $query
     * @param array{timeout?: float|int, retry?: bool, headers?: array<string, string>} $opts
     */
    public function request(string $method, string $path, ?array $body = null, array $query = [], array $opts = []): mixed
    {
        return $this->http->request($method, $path, $body, $query, $opts);
    }

    /** @param string|null $middleware 'web' ou 'mobile' */
    public function listInstances(int $page = 1, int $pageSize = 20, ?string $query = null, ?string $middleware = null): array
    {
        return (array) $this->request('GET', '/instances', null, [
            'page' => $page,
            'pageSize' => $pageSize,
            'query' => $query,
            'middleware' => $middleware,
        ]);
    }

    /**
     * Cria uma instância. As opções usam os nomes da API (ex.: `['receivedCallbackUrl' => 'https://…']`).
     *
     * @param array<string, mixed> $options
     */
    public function createInstance(string $name, array $options = []): array
    {
        if ($name === '') {
            throw new \InvalidArgumentException('createInstance: o nome é obrigatório');
        }
        return (array) $this->request('POST', '/instances/integrator/on-demand', ['name' => $name] + $options);
    }

    /** Apaga uma instância (precisa do ID e do token da instância). */
    public function deleteInstance(string $instanceId, string $instanceToken): mixed
    {
        return $this->request(
            'DELETE',
            '/instances/' . rawurlencode($instanceId) . '/token/' . rawurlencode($instanceToken) . '/integrator/on-demand/delete',
        );
    }

    /**
     * Apaga até 100 instâncias num só pedido.
     *
     * @param list<array{id: string, token?: string}> $instances
     */
    public function deleteInstances(array $instances): array
    {
        return (array) $this->request('POST', '/instances/integrator/on-demand/batch-delete', ['instances' => array_values($instances)]);
    }
}
