<?php

declare(strict_types=1);

namespace Pinga\Resources;

use Pinga\Page;
use Pinga\RequestOptions;

/** Entregas: cada envio aceito, com status e linha do tempo de eventos. */
final class Deliveries extends Resource
{
    /** @param array<string, mixed> $params */
    public function list(array $params = [], RequestOptions|array|null $options = null): Page
    {
        return $this->http->paginate('listDeliveries', ['query' => $params, 'options' => $options]);
    }

    /** @return array<string, mixed> */
    public function get(string $id, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('getDelivery', ['path' => ['id' => $id], 'options' => $options]);
    }

    /**
     * Reenvia a entrega como uma nova, opcionalmente para outro destinatário.
     *
     * @param array<string, mixed>|null $params @return array<string, mixed>
     */
    public function resend(string $id, ?array $params = null, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('resendDelivery', ['path' => ['id' => $id], 'body' => $params, 'options' => $options]);
    }

    /** @param array<string, mixed> $params */
    public function listWebhookAttempts(string $id, array $params = [], RequestOptions|array|null $options = null): Page
    {
        return $this->http->paginate('listDeliveryWebhookAttempts', ['path' => ['id' => $id], 'query' => $params, 'options' => $options]);
    }
}
