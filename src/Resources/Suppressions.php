<?php

declare(strict_types=1);

namespace Pinga\Resources;

use Pinga\Page;
use Pinga\RequestOptions;

/** Supressões: endereços que não recebem mais nada (bounce, reclamação ou bloqueio manual). */
final class Suppressions extends Resource
{
    /**
     * Suprime um endereço. Responde 200 se ele já estava suprimido.
     *
     * @param array<string, mixed> $params @return array<string, mixed>
     */
    public function create(array $params, RequestOptions|array|null $options = null): array
    {
        return (array) $this->http->request('createSuppression', ['body' => $params, 'options' => $options]);
    }

    /** @param array<string, mixed> $params */
    public function list(array $params = [], RequestOptions|array|null $options = null): Page
    {
        return $this->http->paginate('listSuppressions', ['query' => $params, 'options' => $options]);
    }

    public function delete(string $email, RequestOptions|array|null $options = null): void
    {
        $this->http->request('deleteSuppression', ['path' => ['email' => $email], 'options' => $options]);
    }
}
