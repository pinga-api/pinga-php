<?php

declare(strict_types=1);

namespace Pinga;

/**
 * Resultado de `$pinga->emails->validate()`: se o endereço pode receber email, pelas mesmas regras
 * que o envio aplica. Imutável.
 *
 * `result` e `reason` ficam como texto: um valor que a API venha a acrescentar chega aqui como
 * veio, sem exceção. Compare com as constantes da classe.
 */
final class EmailValidation
{
    public const RESULT_DELIVERABLE = 'deliverable';
    public const RESULT_UNDELIVERABLE = 'undeliverable';
    public const RESULT_UNKNOWN = 'unknown';

    public const REASON_INVALID_SYNTAX = 'invalid_syntax';
    public const REASON_LIKELY_TYPO = 'likely_typo';
    public const REASON_UNDELIVERABLE_DOMAIN = 'undeliverable_domain';

    /**
     * @param string $email Endereço avaliado, como a API o devolveu.
     * @param string $result `deliverable`, `undeliverable` ou `unknown` (ou um valor novo da API).
     * @param string|null $reason Por que o endereço foi recusado: `invalid_syntax`, `likely_typo`, `undeliverable_domain`.
     * @param string|null $suggestion Endereço corrigido provável, quando o motivo é erro de digitação.
     */
    public function __construct(
        public readonly string $email,
        public readonly string $result,
        public readonly ?string $reason = null,
        public readonly ?string $suggestion = null,
    ) {
    }

    /**
     * Monta a partir do corpo da resposta. Tolerante: campo ausente ou de tipo inesperado vira o
     * padrão (`$fallbackEmail`, `unknown`, `null`) em vez de lançar.
     *
     * @internal
     */
    public static function fromResponse(mixed $response, string $fallbackEmail): self
    {
        $data = is_array($response) ? $response : [];
        $str = static fn (string $key): ?string => isset($data[$key]) && is_string($data[$key]) && $data[$key] !== '' ? $data[$key] : null;

        return new self(
            email: $str('email') ?? $fallbackEmail,
            result: $str('result') ?? self::RESULT_UNKNOWN,
            reason: $str('reason'),
            suggestion: $str('suggestion'),
        );
    }

    public function isDeliverable(): bool
    {
        return $this->result === self::RESULT_DELIVERABLE;
    }

    public function isUndeliverable(): bool
    {
        return $this->result === self::RESULT_UNDELIVERABLE;
    }
}
