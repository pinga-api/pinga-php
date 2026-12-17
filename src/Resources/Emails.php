<?php

declare(strict_types=1);

namespace Pinga\Resources;

use Pinga\EmailValidation;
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

    /**
     * Confere se um endereço pode receber email, com as mesmas regras do envio: sintaxe, erro de
     * digitação provável no domínio e domínio sem MX. Não grava nada nem envia email, por isso não
     * leva `Idempotency-Key`. Endereço recusado é um retorno normal (`result` `undeliverable`), não
     * exceção; a PingaException fica para requisição malformada (422), autenticação e limites.
     *
     * ```php
     * $validacao = $pinga->emails->validate('ana@gmial.com');
     * $validacao->result;     // "undeliverable"
     * $validacao->reason;     // "likely_typo"
     * $validacao->suggestion; // "ana@gmail.com"
     * ```
     *
     * @param RequestOptions|array<string, mixed>|null $options `timeout`, `max_retries` e `headers`; `idempotency_key` é recusado.
     */
    public function validate(string $email, RequestOptions|array|null $options = null): EmailValidation
    {
        $response = $this->http->request('validateEmail', ['body' => ['email' => $email], 'options' => $options]);
        return EmailValidation::fromResponse($response, $email);
    }
}
