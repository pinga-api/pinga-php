<?php

declare(strict_types=1);

namespace Pinga\Exception;

/** A assinatura do webhook não confere. `$reason` diz por quê; a mensagem nunca carrega o segredo. */
final class WebhookVerificationException extends \RuntimeException
{
    public const MISSING_SIGNATURE = 'missing_signature';
    public const MALFORMED_SIGNATURE = 'malformed_signature';
    public const TIMESTAMP_OUT_OF_TOLERANCE = 'timestamp_out_of_tolerance';
    public const SIGNATURE_MISMATCH = 'signature_mismatch';

    private const MESSAGES = [
        self::MISSING_SIGNATURE => 'Header X-Webhook-Signature ausente',
        self::MALFORMED_SIGNATURE => 'Header X-Webhook-Signature malformado: esperado t=<unix>,v1=<hex>',
        self::TIMESTAMP_OUT_OF_TOLERANCE => 'Timestamp da assinatura fora da tolerância (possível replay)',
        self::SIGNATURE_MISMATCH => 'Assinatura não confere com nenhum dos segredos',
    ];

    public function __construct(public readonly string $reason)
    {
        parent::__construct(self::MESSAGES[$reason] ?? $reason);
    }
}
