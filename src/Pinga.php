<?php

declare(strict_types=1);

namespace Pinga;

use Pinga\Resources\Deliveries;
use Pinga\Resources\Emails;
use Pinga\Resources\Notifications;
use Pinga\Resources\Suppressions;
use Pinga\Resources\Templates;
use Pinga\Resources\Webhooks;

/**
 * Cliente da API da Pinga.
 *
 * ```php
 * $pinga = new Pinga\Pinga(); // lê PINGA_API_KEY
 * $pinga->emails->send([...], ['idempotency_key' => "pedido-{$id}"]);
 * foreach ($pinga->deliveries->list(['status' => 'bounced']) as $delivery) { ... }
 * ```
 */
final class Pinga
{
    public const VERSION = Version::VERSION;

    public readonly Emails $emails;
    public readonly Notifications $notifications;
    public readonly Templates $templates;
    public readonly Deliveries $deliveries;
    public readonly Webhooks $webhooks;
    public readonly Suppressions $suppressions;

    /**
     * @param array{
     *     api_key?: string|null,
     *     base_url?: string|null,
     *     max_retries?: int|null,
     *     timeout?: float|int|null,
     *     http_client?: \GuzzleHttp\ClientInterface|null,
     *     default_headers?: array<string, string>|null,
     * }|string $options Opções, ou só a API key.
     */
    public function __construct(#[\SensitiveParameter] array|string $options = [])
    {
        $http = new HttpClient(is_string($options) ? ['api_key' => $options] : $options);
        $this->emails = new Emails($http);
        $this->notifications = new Notifications($http);
        $this->templates = new Templates($http);
        $this->deliveries = new Deliveries($http);
        $this->webhooks = new Webhooks($http);
        $this->suppressions = new Suppressions($http);
    }

    /**
     * `print_r` e `var_dump` mostram só os recursos, sem o transporte que guarda a API key.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['version' => self::VERSION, 'resources' => ['emails', 'notifications', 'templates', 'deliveries', 'webhooks', 'suppressions']];
    }
}
