<?php

declare(strict_types=1);

namespace Pinga\Resources;

use Pinga\Page;
use Pinga\RequestOptions;
use Pinga\Webhook;

/** Webhooks de saída: a Pinga chama o seu endpoint a cada evento de entrega. */
final class Webhooks extends Resource
{
    /**
     * Cria o webhook. O `secret` vem em texto puro só nesta resposta: guarde-o.
     *
     * @param array<string, mixed> $params @return array<string, mixed>
     */
    public function create(array $params, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('createWebhook', ['body' => $params, 'options' => $options]);
    }

    /** @param array<string, mixed> $params */
    public function list(array $params = [], RequestOptions|array|null $options = null): Page
    {
        return $this->http->paginate('listWebhooks', ['query' => $params, 'options' => $options]);
    }

    /** @return array<string, mixed> */
    public function get(string $id, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('getWebhook', ['path' => ['id' => $id], 'options' => $options]);
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function update(string $id, array $params, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('updateWebhook', ['path' => ['id' => $id], 'body' => $params, 'options' => $options]);
    }

    public function delete(string $id, RequestOptions|array|null $options = null): void
    {
        $this->http->request('deleteWebhook', ['path' => ['id' => $id], 'options' => $options]);
    }

    /**
     * Gera um segredo novo, que passa a valer na próxima entrega, sem janela de graça. Aceite os dois
     * segredos por alguns minutos (`verifySignature(..., [$novo, $antigo])`).
     *
     * @return array<string, mixed>
     */
    public function rotateSecret(string $id, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('rotateWebhookSecret', ['path' => ['id' => $id], 'options' => $options]);
    }

    /** Dispara um evento `test`, assinado como os reais. @return array<string, mixed> */
    public function test(string $id, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('testWebhook', ['path' => ['id' => $id], 'options' => $options]);
    }

    /** @param array<string, mixed> $params */
    public function listAttempts(string $id, array $params = [], RequestOptions|array|null $options = null): Page
    {
        return $this->http->paginate('listWebhookAttempts', ['path' => ['id' => $id], 'query' => $params, 'options' => $options]);
    }

    /** Reativa um webhook desativado por falhas seguidas. @return array<string, mixed> */
    public function reactivate(string $id, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('reactivateWebhook', ['path' => ['id' => $id], 'options' => $options]);
    }

    /**
     * Reenfileira as tentativas que esgotaram as retentativas.
     *
     * @param array<string, mixed> $params @return array<string, mixed>
     */
    public function replayFailed(string $id, array $params = [], RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('replayFailedWebhookAttempts', ['path' => ['id' => $id], 'query' => $params, 'options' => $options]);
    }

    /** Atalho para `Webhook::verifySignature`. Não faz chamada à API. @param string|list<string> $secret */
    public function verifySignature(string $payload, ?string $signature, string|array $secret, int $toleranceSeconds = Webhook::DEFAULT_TOLERANCE_SECONDS): bool
    {
        return Webhook::verifySignature($payload, $signature, $secret, $toleranceSeconds);
    }

    /**
     * Atalho para `Webhook::constructEvent`. Não faz chamada à API.
     *
     * @param string|list<string> $secret @return array<string, mixed>
     */
    public function constructEvent(string $payload, ?string $signature, string|array $secret, int $toleranceSeconds = Webhook::DEFAULT_TOLERANCE_SECONDS): array
    {
        return Webhook::constructEvent($payload, $signature, $secret, $toleranceSeconds);
    }
}
