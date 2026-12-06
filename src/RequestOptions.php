<?php

declare(strict_types=1);

namespace Pinga;

/**
 * Opções por chamada. Todo método de recurso aceita, como último argumento, uma instância desta
 * classe ou um array com as mesmas chaves em snake_case:
 * `['idempotency_key' => 'pedido-123-recibo', 'max_retries' => 0, 'timeout' => 10, 'headers' => [...]]`.
 */
final class RequestOptions
{
    /**
     * @param string|null $idempotencyKey Chave de idempotência desta chamada. Prefira uma derivada do
     *     seu domínio (ex.: `pedido-123-recibo`): ela protege também contra o reenvio do seu próprio
     *     processo. Sem ela, o SDK gera uma por chamada e reaproveita a mesma em todas as retentativas.
     * @param float|null $timeout Tempo máximo de cada tentativa, em segundos.
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly ?string $idempotencyKey = null,
        public readonly ?int $maxRetries = null,
        public readonly ?float $timeout = null,
        public readonly array $headers = [],
    ) {
    }

    /** @param self|array<string, mixed>|null $options */
    public static function from(self|array|null $options): self
    {
        if ($options instanceof self) {
            return $options;
        }
        $options ??= [];
        $known = ['idempotency_key', 'max_retries', 'timeout', 'headers'];
        $unknown = array_diff(array_keys($options), $known);
        if ($unknown !== []) {
            throw new \InvalidArgumentException('Opção de chamada desconhecida: ' . implode(', ', $unknown));
        }
        return new self(
            idempotencyKey: $options['idempotency_key'] ?? null,
            maxRetries: $options['max_retries'] ?? null,
            timeout: isset($options['timeout']) ? (float) $options['timeout'] : null,
            headers: $options['headers'] ?? [],
        );
    }
}
