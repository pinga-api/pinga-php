<?php

declare(strict_types=1);

namespace Pinga;

use Pinga\Exception\WebhookVerificationException;

/**
 * Verificação de `X-Webhook-Signature` (`t=<unix>,v1=<hmac-sha256 hex>`).
 *
 * A assinatura é o HMAC-SHA256 de `{t}.{corpo bruto}` com o segredo do webhook. A comparação usa
 * `hash_equals`, em tempo constante, e confere todas as combinações de segredo e `v1` em vez de
 * parar na primeira, para o tempo não depender de qual delas bateu.
 */
final class Webhook
{
    /** Tolerância padrão entre o `t` da assinatura e o relógio local: 5 minutos. */
    public const DEFAULT_TOLERANCE_SECONDS = 300;

    /**
     * `true` se a assinatura confere com algum dos segredos dentro da tolerância.
     *
     * @param string $payload Corpo **bruto** da requisição, exatamente como chegou.
     * @param string|list<string> $secret Segredo (`whsec_...`). Durante a rotação, passe `[novo, antigo]`.
     * @param int|null $now Relógio (unix, segundos) usado na checagem de tolerância. Padrão: agora.
     */
    public static function verifySignature(
        string $payload,
        ?string $signature,
        string|array $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $now = null,
    ): bool {
        return self::check($payload, $signature, $secret, $toleranceSeconds, $now) === null;
    }

    /**
     * Verifica a assinatura e devolve o evento já decodificado (array associativo). Lança
     * WebhookVerificationException quando não confere.
     *
     * ```php
     * $event = Webhook::constructEvent(
     *     file_get_contents('php://input'),
     *     $_SERVER['HTTP_X_WEBHOOK_SIGNATURE'] ?? null,
     *     getenv('PINGA_WEBHOOK_SECRET'),
     * );
     * ```
     *
     * @param string|list<string> $secret
     * @return array<string, mixed>
     */
    public static function constructEvent(
        string $payload,
        ?string $signature,
        string|array $secret,
        int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
        ?int $now = null,
    ): array {
        $failure = self::check($payload, $signature, $secret, $toleranceSeconds, $now);
        if ($failure !== null) {
            throw new WebhookVerificationException($failure);
        }
        $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        return is_array($event) ? $event : [];
    }

    /** @param string|list<string> $secret */
    private static function check(string $payload, ?string $signature, string|array $secret, int $tolerance, ?int $now): ?string
    {
        if ($signature === null || $signature === '') {
            return WebhookVerificationException::MISSING_SIGNATURE;
        }
        $parsed = self::parseHeader($signature);
        if ($parsed === null) {
            return WebhookVerificationException::MALFORMED_SIGNATURE;
        }
        [$timestamp, $signatures] = $parsed;

        if (abs(($now ?? time()) - $timestamp) > $tolerance) {
            return WebhookVerificationException::TIMESTAMP_OUT_OF_TOLERANCE;
        }

        $secrets = array_values(array_filter(is_string($secret) ? [$secret] : $secret, static fn ($s) => is_string($s) && $s !== ''));
        if ($secrets === []) {
            throw new \InvalidArgumentException('Nenhum segredo de webhook informado.');
        }

        $signed = $timestamp . '.' . $payload;
        $matched = false;
        foreach ($secrets as $s) {
            $expected = hash_hmac('sha256', $signed, $s);
            foreach ($signatures as $candidate) {
                if (hash_equals($expected, $candidate)) {
                    $matched = true;
                }
            }
        }
        return $matched ? null : WebhookVerificationException::SIGNATURE_MISMATCH;
    }

    /**
     * Lê `t=<unix>,v1=<hex>[,v1=<hex>...]`. Esquemas desconhecidos (`v2=`) são ignorados.
     *
     * @return array{0: int, 1: list<string>}|null
     */
    private static function parseHeader(string $header): ?array
    {
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            $index = strpos($part, '=');
            if ($index === false) {
                continue;
            }
            $key = trim(substr($part, 0, $index));
            $value = trim(substr($part, $index + 1));
            if ($key === 't' && preg_match('/^\d+$/', $value) === 1) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && preg_match('/^[0-9a-fA-F]{64}$/', $value) === 1) {
                $signatures[] = strtolower($value);
            }
        }
        return $timestamp === null || $signatures === [] ? null : [$timestamp, $signatures];
    }
}
