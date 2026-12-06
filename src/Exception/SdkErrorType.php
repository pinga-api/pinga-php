<?php

declare(strict_types=1);

namespace Pinga\Exception;

/**
 * `type` dos erros que nascem no próprio SDK, sem resposta HTTP (`status` é `0`). Os erros que a
 * API devolve trazem o `type` do Problem Details, uma URI como
 * `https://pinga.api.br/errors/validation`.
 */
final class SdkErrorType
{
    /** Falha de rede: DNS, conexão recusada, TLS. */
    public const CONNECTION = 'connection_error';
    /** A requisição passou do timeout. */
    public const TIMEOUT = 'timeout';
    /** Resposta 2xx com corpo que não é JSON válido. */
    public const INVALID_RESPONSE = 'invalid_response';
}
