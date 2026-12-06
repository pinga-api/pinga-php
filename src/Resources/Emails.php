<?php

declare(strict_types=1);

namespace Pinga\Resources;

use Pinga\RequestOptions;

final class Emails extends Resource
{
    /**
     * Enfileira um envio: HTML direto (`html`/`text` + `subject`) ou por template (`template` +
     * `variables`). Responde 202 com o `delivery_id`; acompanhe a entrega por `deliveries->get`.
     *
     * @param array<string, mixed> $params Campos do wire, em snake_case.
     * @param bool $test Envio de teste: renderiza o rascunho do template em vez da versão publicada.
     * @return array<string, mixed>
     */
    public function send(array $params, RequestOptions|array|null $options = null, ?bool $test = null): array
    {
        return (array) $this->http->request('sendEmail', ['body' => $params, 'query' => ['test' => $test], 'options' => $options]);
    }
}
