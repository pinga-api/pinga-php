<?php

declare(strict_types=1);

namespace Pinga\Resources;

use Pinga\HttpClient;

abstract class Resource
{
    public function __construct(protected readonly HttpClient $http)
    {
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['http' => $this->http->__debugInfo()];
    }
}
