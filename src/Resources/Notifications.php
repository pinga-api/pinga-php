<?php

declare(strict_types=1);

namespace Pinga\Resources;

use Pinga\Page;
use Pinga\RequestOptions;

/** Tipos de notificação: um evento do seu produto (ex.: "Cliente resgatou brinde") ligado a um template. */
final class Notifications extends Resource
{
    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function create(array $params, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('createNotificationType', ['body' => $params, 'options' => $options]);
    }

    /** @param array<string, mixed> $params */
    public function list(array $params = [], RequestOptions|array|null $options = null): Page
    {
        return $this->http->paginate('listNotificationTypes', ['query' => $params, 'options' => $options]);
    }

    /** @return array<string, mixed> */
    public function get(string $slug, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('getNotificationType', ['path' => ['slug' => $slug], 'options' => $options]);
    }

    /** @param array<string, mixed> $params @return array<string, mixed> */
    public function update(string $slug, array $params, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('updateNotificationType', ['path' => ['slug' => $slug], 'body' => $params, 'options' => $options]);
    }

    public function delete(string $slug, RequestOptions|array|null $options = null): void
    {
        $this->http->request('deleteNotificationType', ['path' => ['slug' => $slug], 'options' => $options]);
    }

    /**
     * Dispara o tipo de notificação para um destinatário. Responde 202 com o `delivery_id`.
     *
     * @param array<string, mixed> $params @return array<string, mixed>
     */
    public function trigger(string $slug, array $params, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('triggerNotification', ['path' => ['slug' => $slug], 'body' => $params, 'options' => $options]);
    }
}
