<?php

declare(strict_types=1);

namespace Pinga\Exception;

use Psr\Http\Message\ResponseInterface;

/**
 * Erro de toda chamada do SDK. Para lógica de programa, use `$type`: é a URI estável do Problem
 * Details (RFC 9457) e não muda entre versões. `$title` e `$detail` são texto para humanos.
 *
 * A mensagem nunca carrega a API key nem headers da requisição.
 */
class PingaException extends \RuntimeException
{
    /**
     * @param int $status Status HTTP. `0` quando o erro nasceu no SDK, sem resposta (ver SdkErrorType).
     * @param string $type URI estável do tipo do erro, ou um valor de SdkErrorType.
     * @param string|null $traceId Identificador do trace da requisição. Mande junto ao pedir suporte.
     * @param string|null $code Código legível por máquina presente em alguns erros (`error`).
     * @param array<mixed>|null $errors Validação (422): campo → mensagens; renderização: lista com etapa/linha/coluna.
     * @param list<array<string, mixed>>|null $variableErrors Variáveis de template ausentes ou inválidas.
     * @param array<string, list<string>> $headers Headers da resposta.
     * @param mixed $body Corpo da resposta já interpretado, quando houver.
     */
    public function __construct(
        public readonly int $status,
        public readonly string $type,
        public readonly ?string $title = null,
        public readonly ?string $detail = null,
        public readonly ?string $instance = null,
        public readonly ?string $traceId = null,
        public readonly ?string $errorCode = null,
        public readonly ?array $errors = null,
        public readonly ?array $variableErrors = null,
        public readonly array $headers = [],
        public readonly mixed $body = null,
        ?\Throwable $previous = null,
    ) {
        $head = $status > 0 ? sprintf('%d %s', $status, $title ?? $type) : ($title ?? $type);
        parent::__construct($detail !== null ? "{$head}: {$detail}" : $head, 0, $previous);
    }

    /** Monta o erro a partir de uma resposta HTTP não-2xx e do corpo já lido. */
    public static function fromResponse(ResponseInterface $response, string $bodyText): self
    {
        $parsed = self::tryParseJson($bodyText);
        $problem = is_array($parsed) && !array_is_list($parsed) ? $parsed : null;

        $str = static fn (string $key): ?string => isset($problem[$key]) && is_string($problem[$key]) && $problem[$key] !== '' ? $problem[$key] : null;

        $detail = $str('detail');
        if ($detail === null && $problem === null && $bodyText !== '') {
            $detail = mb_substr($bodyText, 0, 500);
        }
        $reason = $response->getReasonPhrase();

        return new self(
            status: $response->getStatusCode(),
            type: $str('type') ?? 'about:blank',
            title: $str('title') ?? ($reason !== '' ? $reason : null),
            detail: $detail,
            instance: $str('instance'),
            traceId: $str('trace_id'),
            errorCode: $str('error'),
            errors: isset($problem['errors']) && is_array($problem['errors']) ? $problem['errors'] : null,
            variableErrors: isset($problem['variable_errors']) && is_array($problem['variable_errors']) ? $problem['variable_errors'] : null,
            headers: $response->getHeaders(),
            body: $parsed ?? ($bodyText !== '' ? $bodyText : null),
        );
    }

    /** @internal */
    public static function tryParseJson(string $text): mixed
    {
        if ($text === '') {
            return null;
        }
        try {
            return json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }
}
